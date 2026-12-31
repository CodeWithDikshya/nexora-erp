<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_categories', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('name');
            $table->string('description')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'name']);
        });

        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('name');
            $table->string('code', 20);
            $table->string('address')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['organization_id', 'code']);
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantRef('product_category_id', 'product_categories', nullable: true);
            $table->tenantRef('tax_rate_id', 'tax_rates', nullable: true);
            $table->string('sku', 60);
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('unit', 20)->default('pcs');
            $table->decimal('purchase_price', 15, 2)->default(0);
            $table->decimal('selling_price', 15, 2)->default(0);
            $table->decimal('average_cost', 15, 4)->default(0);
            $table->decimal('reorder_level', 15, 3)->default(0);
            $table->string('image_path')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['organization_id', 'sku']);
            $table->index(['organization_id', 'name']);
        });

        Schema::create('stock_levels', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantRef('product_id', 'products');
            $table->tenantRef('warehouse_id', 'warehouses');
            $table->decimal('on_hand', 15, 3)->default(0);
            $table->decimal('reserved', 15, 3)->default(0);
            $table->timestamps();
            $table->unique(['product_id', 'warehouse_id']);
        });
        DB::statement('ALTER TABLE stock_levels ADD CONSTRAINT stock_levels_not_negative CHECK (reserved >= 0 AND on_hand >= reserved)');

        // Append-only ledger: the reason behind every change to stock_levels.on_hand.
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantRef('product_id', 'products');
            $table->tenantRef('warehouse_id', 'warehouses');
            $table->string('type', 20);
            $table->decimal('quantity', 15, 3);
            $table->decimal('balance_after', 15, 3);
            $table->decimal('unit_cost', 15, 4);
            $table->string('reference_type', 40)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('reference_number', 40)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['organization_id', 'created_at']);
            $table->index(['product_id', 'warehouse_id', 'id']);
        });

        Schema::create('stock_adjustments', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('number', 40);
            $table->tenantRef('product_id', 'products');
            $table->tenantRef('warehouse_id', 'warehouses');
            $table->decimal('quantity_change', 15, 3);
            $table->string('reason', 40);
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['organization_id', 'number']);
        });

        Schema::create('stock_transfers', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('number', 40);
            $table->tenantRef('from_warehouse_id', 'warehouses');
            $table->tenantRef('to_warehouse_id', 'warehouses');
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['organization_id', 'number']);
        });

        Schema::create('stock_transfer_items', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantRef('stock_transfer_id', 'stock_transfers', onDelete: 'cascade');
            $table->tenantRef('product_id', 'products');
            $table->decimal('quantity', 15, 3);
        });
    }

    public function down(): void
    {
        foreach (['stock_transfer_items', 'stock_transfers', 'stock_adjustments', 'stock_movements', 'stock_levels', 'products', 'warehouses', 'product_categories'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
