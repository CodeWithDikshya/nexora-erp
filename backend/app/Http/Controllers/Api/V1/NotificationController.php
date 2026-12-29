<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function __construct(private readonly Tenant $tenant) {}

    public function index(Request $request): JsonResponse
    {
        $page = $request->user()->notifications()->where('organization_id', $this->tenant->id())->paginate(min(max($request->integer('per_page', 15), 1), 50));

        return response()->json([
            'data' => collect($page->items())->map(fn ($n) => ['id' => $n->id, ...$n->data, 'read_at' => $n->read_at, 'created_at' => $n->created_at]),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
            'unread' => $this->unread($request)->count(),
        ]);
    }

    public function read(Request $request, string $id): JsonResponse
    {
        $request->user()->notifications()->where('organization_id', $this->tenant->id())->findOrFail($id)->markAsRead();

        return response()->json(status: 204);
    }

    public function readAll(Request $request): JsonResponse
    {
        $this->unread($request)->update(['read_at' => now()]);

        return response()->json(status: 204);
    }

    private function unread(Request $request): mixed
    {
        return $request->user()->unreadNotifications()->where('organization_id', $this->tenant->id());
    }
}
