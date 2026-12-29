<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ProductImageRequest;
use App\Http\Requests\ProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Services\AuditLogger;
use App\Services\DashboardService;
use App\Services\NumberGenerator;
use App\Support\ListQuery;
use App\Support\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductController extends Controller
{
    public function __construct(private readonly AuditLogger $audit, private readonly Tenant $tenant) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Product::with('category', 'taxRate')->withSum('stockLevels', 'on_hand')->withSum('stockLevels', 'reserved')
            ->when($request->boolean('low_stock'), fn ($q) => $q->whereIn('products.id', DB::query()->fromSub(DashboardService::lowStock()->toBase(), 'low')->select('low.id')));

        return ProductResource::collection(ListQuery::paginate($query, $request, search: ['name', 'sku'],
            sort: ['name', 'sku', 'selling_price', 'purchase_price', 'created_at'], filter: ['product_category_id', 'is_active'], default: 'name'));
    }

    public function show(Product $product): ProductResource
    {
        return ProductResource::make($product->load('category', 'taxRate', 'stockLevels.warehouse')->loadSum('stockLevels', 'on_hand')->loadSum('stockLevels', 'reserved'));
    }

    public function store(ProductRequest $request, NumberGenerator $numbers): JsonResponse
    {
        $product = DB::transaction(function () use ($request, $numbers) {
            $data = $request->validated();
            if (empty($data['sku'])) {
                $category = isset($data['product_category_id']) ? ProductCategory::find($data['product_category_id'])?->name : null;
                $prefix = Str::upper(Str::substr(preg_replace('/[^A-Za-z]/', '', Str::ascii($category ?? 'Product')), 0, 3)) ?: 'PRD';
                do {
                    $data['sku'] = $numbers->code($prefix);
                } while (Product::withTrashed()->where('sku', $data['sku'])->exists());
            }
            $product = Product::create($data);
            $this->audit->record('product.created', $product);

            return $product;
        });

        return $this->show($product->refresh())->response()->setStatusCode(201);
    }

    public function update(ProductRequest $request, Product $product): ProductResource
    {
        $data = $request->validated();
        if (empty($data['sku'])) {
            unset($data['sku']);
        }
        DB::transaction(fn () => $this->audit->update('product.updated', $product, $data));

        return $this->show($product);
    }

    public function destroy(Product $product): JsonResponse
    {
        if ($product->stockLevels()->where('on_hand', '>', 0)->exists()) {
            throw new BusinessRuleException('This product still has stock. Adjust it to zero, or mark the product inactive.', 'has_stock');
        }
        DB::transaction(function () use ($product) {
            $product->delete();
            $this->audit->record('product.deleted', $product);
        });

        return response()->json(status: 204);
    }

    public function uploadImage(ProductImageRequest $request, Product $product): ProductResource
    {
        $old = $product->image_path;
        $product->update(['image_path' => $request->file('image')->store("organizations/{$this->tenant->id()}/products", 'local')]);
        if ($old) {
            Storage::disk('local')->delete($old);
        }

        return $this->show($product);
    }

    public function image(Product $product): StreamedResponse
    {
        abort_if($product->image_path === null, 404);

        return Storage::disk('local')->response($product->image_path, headers: ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=300']);
    }
}
