<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['suppliers', 'customers'] as $party) {
            Schema::create($party, function (Blueprint $table) {
                $table->id();
                $table->tenant();
                $table->string('name');
                $table->string('contact_person')->nullable();
                $table->string('email')->nullable();
                $table->string('phone', 40)->nullable();
                $table->string('address')->nullable();
                $table->string('tax_number', 60)->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->softDeletes();
                $table->index(['organization_id', 'name']);
            });
        }

        Schema::create('purchase_requisitions', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('number', 40);
            $table->string('status', 20)->default('pending');
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'number']);
        });

        Schema::create('purchase_requisition_items', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantRef('purchase_requisition_id', 'purchase_requisitions', onDelete: 'cascade');
            $table->tenantRef('product_id', 'products');
            $table->decimal('quantity', 15, 3);
        });

        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('number', 40);
            $table->tenantRef('supplier_id', 'suppliers');
            $table->tenantRef('warehouse_id', 'warehouses');
            $table->tenantRef('purchase_requisition_id', 'purchase_requisitions', nullable: true);
            $table->string('status', 30)->default('draft');
            $table->date('order_date');
            $table->date('expected_date')->nullable();
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('discount_total', 15, 2)->default(0);
            $table->decimal('tax_total', 15, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);
            $table->decimal('received_value', 15, 2)->default(0);
            $table->decimal('paid_total', 15, 2)->default(0);
            $table->string('notes', 1000)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'number']);
            $table->index(['organization_id', 'status', 'order_date']);
        });

        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantRef('purchase_order_id', 'purchase_orders', onDelete: 'cascade');
            $table->tenantRef('product_id', 'products');
            $this->lineColumns($table);
            $table->decimal('received_quantity', 15, 3)->default(0);
        });
        DB::statement('ALTER TABLE purchase_order_items ADD CONSTRAINT po_items_received_check CHECK (received_quantity >= 0 AND received_quantity <= quantity)');

        Schema::create('goods_receipts', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('number', 40);
            $table->tenantRef('purchase_order_id', 'purchase_orders');
            $table->uuid('request_key');
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['organization_id', 'number']);
            $table->unique(['organization_id', 'request_key']);
        });

        Schema::create('goods_receipt_items', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantRef('goods_receipt_id', 'goods_receipts', onDelete: 'cascade');
            $table->tenantRef('purchase_order_item_id', 'purchase_order_items');
            $table->decimal('quantity', 15, 3);
        });

        Schema::create('sales_orders', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('number', 40);
            $table->tenantRef('customer_id', 'customers');
            $table->tenantRef('warehouse_id', 'warehouses');
            $table->string('status', 30)->default('draft');
            $table->date('order_date');
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('discount_total', 15, 2)->default(0);
            $table->decimal('tax_total', 15, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);
            $table->string('notes', 1000)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'number']);
            $table->index(['organization_id', 'status', 'order_date']);
        });

        Schema::create('sales_order_items', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantRef('sales_order_id', 'sales_orders', onDelete: 'cascade');
            $table->tenantRef('product_id', 'products');
            $this->lineColumns($table);
            $table->decimal('delivered_quantity', 15, 3)->default(0);
        });
        DB::statement('ALTER TABLE sales_order_items ADD CONSTRAINT so_items_delivered_check CHECK (delivered_quantity >= 0 AND delivered_quantity <= quantity)');

        Schema::create('deliveries', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('number', 40);
            $table->tenantRef('sales_order_id', 'sales_orders');
            $table->uuid('request_key');
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['organization_id', 'number']);
            $table->unique(['organization_id', 'request_key']);
        });

        Schema::create('delivery_items', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantRef('delivery_id', 'deliveries', onDelete: 'cascade');
            $table->tenantRef('sales_order_item_id', 'sales_order_items');
            $table->decimal('quantity', 15, 3);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('number', 40)->nullable(); // assigned when issued, so numbers have no gaps
            $table->tenantRef('customer_id', 'customers');
            $table->tenantRef('sales_order_id', 'sales_orders', nullable: true);
            $table->string('status', 20)->default('draft');
            $table->date('issue_date')->nullable();
            $table->date('due_date')->nullable();
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('discount_total', 15, 2)->default(0);
            $table->decimal('tax_total', 15, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);
            $table->decimal('paid_total', 15, 2)->default(0);
            $table->string('notes', 1000)->nullable();
            $table->string('void_reason', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['organization_id', 'number']);
            $table->index(['organization_id', 'status', 'due_date']);
            $table->index(['organization_id', 'issue_date']);
        });

        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantRef('invoice_id', 'invoices', onDelete: 'cascade');
            $table->tenantRef('product_id', 'products', nullable: true);
            $this->lineColumns($table);
        });

        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('name');
            $table->string('description')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'name']);
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('number', 40);
            $table->tenantRef('expense_category_id', 'expense_categories');
            $table->string('description', 500);
            $table->decimal('amount', 15, 2);
            $table->decimal('paid_total', 15, 2)->default(0);
            $table->date('expense_date');
            $table->string('status', 20)->default('pending');
            $table->string('attachment_path')->nullable();
            $table->string('attachment_name')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'number']);
            $table->index(['organization_id', 'status', 'expense_date']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('number', 40);
            $table->string('direction', 3); // in | out
            $table->tenantRef('invoice_id', 'invoices', nullable: true);
            $table->tenantRef('purchase_order_id', 'purchase_orders', nullable: true);
            $table->tenantRef('expense_id', 'expenses', nullable: true);
            $table->decimal('amount', 15, 2);
            $table->string('method', 30);
            $table->string('reference', 120)->nullable();
            $table->date('paid_on');
            $table->uuid('request_key');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['organization_id', 'number']);
            $table->unique(['organization_id', 'request_key']);
            $table->index(['organization_id', 'paid_on']);
        });
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_one_target CHECK (amount > 0 AND (invoice_id IS NOT NULL) + (purchase_order_id IS NOT NULL) + (expense_id IS NOT NULL) = 1)');
    }

    /** Pricing columns shared by purchase order, sales order and invoice lines. */
    private function lineColumns(Blueprint $table): void
    {
        $table->string('description');
        $table->decimal('quantity', 15, 3);
        $table->decimal('unit_price', 15, 2);
        $table->decimal('discount_percent', 6, 3)->default(0);
        $table->decimal('tax_percent', 6, 3)->default(0);
        $table->decimal('discount_amount', 15, 2)->default(0);
        $table->decimal('tax_amount', 15, 2)->default(0);
        $table->decimal('line_total', 15, 2);
    }

    public function down(): void
    {
        foreach (['payments', 'expenses', 'expense_categories', 'invoice_items', 'invoices', 'delivery_items', 'deliveries', 'sales_order_items', 'sales_orders', 'goods_receipt_items', 'goods_receipts', 'purchase_order_items', 'purchase_orders', 'purchase_requisition_items', 'purchase_requisitions', 'customers', 'suppliers'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
