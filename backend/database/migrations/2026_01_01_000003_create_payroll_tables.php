<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salary_components', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('name');
            $table->string('type', 20); // allowance | deduction
            $table->string('calculation', 30); // fixed | percent_of_basic
            $table->boolean('affects_taxable_income')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['organization_id', 'name']);
        });

        Schema::create('salary_structures', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantRef('employee_id', 'employees');
            $table->decimal('basic_salary', 15, 2);
            $table->date('effective_from');
            $table->timestamps();
            $table->unique(['employee_id', 'effective_from']);
        });

        Schema::create('salary_structure_items', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantRef('salary_structure_id', 'salary_structures', onDelete: 'cascade');
            $table->tenantRef('salary_component_id', 'salary_components');
            $table->decimal('value', 15, 2);
            $table->unique(['salary_structure_id', 'salary_component_id'], 'structure_component_unique');
        });

        Schema::create('payroll_rule_sets', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('name');
            $table->date('effective_from');
            $table->json('tax_brackets');
            $table->decimal('overtime_multiplier', 4, 2)->default(1.5);
            $table->boolean('deduct_absence')->default(true);
            $table->timestamps();
            $table->unique(['organization_id', 'effective_from']);
        });

        Schema::create('payrolls', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('number', 40);
            $table->date('period_start');
            $table->date('period_end');
            $table->string('status', 20)->default('draft');
            $table->tenantRef('payroll_rule_set_id', 'payroll_rule_sets');
            $table->unsignedInteger('employee_count')->default(0);
            $table->decimal('gross_total', 15, 2)->default(0);
            $table->decimal('deduction_total', 15, 2)->default(0);
            $table->decimal('tax_total', 15, 2)->default(0);
            $table->decimal('net_total', 15, 2)->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'number']);
            $table->unique(['organization_id', 'period_start', 'period_end']);
        });

        Schema::create('payslips', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantRef('payroll_id', 'payrolls', onDelete: 'cascade');
            $table->tenantRef('employee_id', 'employees');
            $table->decimal('basic_salary', 15, 2);
            $table->decimal('gross_pay', 15, 2);
            $table->decimal('total_deductions', 15, 2);
            $table->decimal('tax', 15, 2);
            $table->decimal('net_pay', 15, 2);
            $table->json('calculation');
            $table->timestamps();
            $table->unique(['payroll_id', 'employee_id']);
        });

        Schema::create('payroll_items', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->tenantRef('payslip_id', 'payslips', onDelete: 'cascade');
            $table->string('type', 20); // earning | deduction | tax
            $table->string('name');
            $table->decimal('amount', 15, 2);
        });
    }

    public function down(): void
    {
        foreach (['payroll_items', 'payslips', 'payrolls', 'payroll_rule_sets', 'salary_structure_items', 'salary_structures', 'salary_components'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
