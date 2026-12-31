<?php

namespace Database\Seeders;

use App\Enums\ExpenseStatus;
use App\Enums\RoleKey;
use App\Exceptions\BusinessRuleException;
use App\Models\AttendanceRecord;
use App\Models\Customer;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\ExpenseCategory;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\PayrollRuleSet;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\PurchaseOrderItem;
use App\Models\Role;
use App\Models\SalaryComponent;
use App\Models\SalaryStructure;
use App\Models\SubscriptionPlan;
use App\Models\Supplier;
use App\Models\TaxRate;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ExpenseService;
use App\Services\InvoiceService;
use App\Services\LeaveService;
use App\Services\NumberGenerator;
use App\Services\OrganizationProvisioner;
use App\Services\PaymentService;
use App\Services\PayrollService;
use App\Services\PurchasingService;
use App\Services\SalesService;
use App\Services\StockService;
use App\Services\WorkCalendar;
use App\Support\Money;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Five months of invented trading for a fictional company.
 *
 * Documents go through the real services, day by day, so demo stock, balances and
 * payslips obey the same rules as anything entered by hand. All names are made up.
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'Password123';

    private Tenant $tenant;

    /** @var array<string, User> */
    private array $users = [];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Demo data must not be loaded in production.');
        }
        config(['queue.default' => 'sync']);
        mt_srand(2026);
        $this->tenant = app(Tenant::class);

        $starter = SubscriptionPlan::firstOrCreate(['name' => 'Starter'], ['monthly_price' => 2500, 'max_users' => 5, 'max_employees' => 25]);
        $growth = SubscriptionPlan::firstOrCreate(['name' => 'Growth'], ['monthly_price' => 7500, 'max_users' => 25, 'max_employees' => 150]);
        SubscriptionPlan::firstOrCreate(['name' => 'Scale'], ['monthly_price' => 18000]);

        (new User)->forceFill(['name' => 'Platform Owner', 'email' => 'super@nexora.test', 'password' => self::PASSWORD, 'is_platform_admin' => true])->save();

        $org = app(OrganizationProvisioner::class)->create([
            'name' => 'Sagarmatha Supplies', 'email' => 'hello@sagarmatha.example', 'phone' => '01-5550100', 'address' => 'New Road, Kathmandu',
            'currency' => 'NPR', 'timezone' => 'Asia/Kathmandu', 'subscription_plan_id' => $growth->id,
            'admin_name' => 'Asmita Rai', 'admin_email' => 'admin@nexora.test', 'admin_password' => self::PASSWORD,
        ]);
        $org->update(['tax_number' => '000000000']);
        $second = app(OrganizationProvisioner::class)->create([
            'name' => 'Lakeside Traders', 'email' => 'hello@lakeside.example', 'address' => 'Lakeside, Pokhara', 'currency' => 'NPR', 'timezone' => 'Asia/Kathmandu',
            'subscription_plan_id' => $starter->id, 'admin_name' => 'Nabin Gurung', 'admin_email' => 'nabin@nexora.test', 'admin_password' => self::PASSWORD,
        ]);
        $this->users['admin'] = User::firstWhere('email', 'admin@nexora.test');
        $this->join($second, $this->users['admin'], RoleKey::OrganizationAdmin);

        foreach (['hr' => ['Pratima Shrestha', RoleKey::HrManager], 'inventory' => ['Bikash Tamang', RoleKey::InventoryManager], 'accountant' => ['Sunita Karki', RoleKey::Accountant], 'sales' => ['Rojan Maharjan', RoleKey::SalesManager], 'employee' => ['Kabita Thapa', RoleKey::Employee]] as $key => [$name, $role]) {
            $this->users[$key] = User::create(['name' => $name, 'email' => "$key@nexora.test", 'password' => self::PASSWORD]);
            $this->join($org, $this->users[$key], $role);
        }

        $this->tenant->enter($org, Membership::where('organization_id', $org->id)->where('user_id', $this->users['admin']->id)->first());
        $today = $this->tenant->now()->startOfDay();
        $start = $today->subMonths(5)->startOfMonth();
        $now = CarbonImmutable::now();

        try {
            $this->people($start);
            $this->attendanceAndLeave($start, $today, $now);
            $this->payroll($start, $today);
            $this->catalogue();
            $this->trading($start, $today);
            $this->expenses($start, $today);
            DB::table('notifications')->where('created_at', '<', $today->subDays(4))->update(['read_at' => $now]);
        } finally {
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();
        }

        $this->tenant->run($second, function () {
            $category = ProductCategory::create(['name' => 'Outdoor']);
            foreach (['Trekking poles' => 2400, 'Rain poncho' => 950, 'Water bottle 1L' => 650] as $name => $price) {
                Product::create(['name' => $name, 'sku' => 'OUT-'.Str::upper(Str::random(4)), 'product_category_id' => $category->id, 'purchase_price' => $price * 0.6, 'selling_price' => $price, 'reorder_level' => 5]);
            }
            Customer::create(['name' => 'Fewa Guest House', 'phone' => '061-555010']);
        });
        $this->tenant->leave();
        Auth::guard('web')->forgetUser();
    }

    private function join(Organization $org, User $user, RoleKey $role): void
    {
        Membership::create(['organization_id' => $org->id, 'user_id' => $user->id])->roles()->sync([Role::firstWhere('key', $role->value)->id]);
    }

    /** Act as a user at a moment in the past. */
    private function as(string $user, CarbonImmutable $at): User
    {
        Carbon::setTestNow($at);
        CarbonImmutable::setTestNow($at);
        Auth::guard('web')->setUser($this->users[$user]);

        return $this->users[$user];
    }

    private function pick(array $items): mixed
    {
        return $items[mt_rand(0, count($items) - 1)];
    }

    private function people(CarbonImmutable $start): void
    {
        $this->as('hr', $start->setTime(9, 0));
        $departments = collect(['Management', 'Sales', 'Warehouse', 'Finance', 'Human resources', 'Support'])->mapWithKeys(fn ($n) => [$n => Department::create(['name' => $n])->id]);
        $designations = collect(['Director', 'Manager', 'Senior officer', 'Officer', 'Assistant'])->mapWithKeys(fn ($n) => [$n => Designation::create(['name' => $n])->id]);
        PayrollRuleSet::create([
            'name' => 'Nepal FY 2083/84', 'effective_from' => '2026-07-17', 'overtime_multiplier' => '1.5', 'deduct_absence' => true,
            'tax_brackets' => [['up_to' => '1000000', 'rate' => '1'], ['up_to' => '1500000', 'rate' => '10'], ['up_to' => '2500000', 'rate' => '20'], ['up_to' => '4000000', 'rate' => '27'], ['up_to' => null, 'rate' => '29']],
        ]);
        $allowance = SalaryComponent::firstWhere('name', 'Dearness allowance');
        $fund = SalaryComponent::firstWhere('name', 'Provident fund');

        $staff = [
            ['Asmita', 'Rai', 'Management', 'Director', 165000, 'admin'], ['Pratima', 'Shrestha', 'Human resources', 'Manager', 92000, 'hr'],
            ['Bikash', 'Tamang', 'Warehouse', 'Manager', 88000, 'inventory'], ['Sunita', 'Karki', 'Finance', 'Manager', 95000, 'accountant'],
            ['Rojan', 'Maharjan', 'Sales', 'Manager', 90000, 'sales'], ['Kabita', 'Thapa', 'Support', 'Officer', 46000, 'employee'],
            ['Dipesh', 'Adhikari', 'Sales', 'Senior officer', 62000, null], ['Anjali', 'Lama', 'Sales', 'Officer', 45000, null], ['Suresh', 'Bhandari', 'Sales', 'Officer', 44000, null],
            ['Manisha', 'KC', 'Sales', 'Assistant', 32000, null], ['Ramesh', 'Magar', 'Warehouse', 'Senior officer', 54000, null], ['Gita', 'Chaudhary', 'Warehouse', 'Assistant', 30000, null],
            ['Prakash', 'BK', 'Warehouse', 'Assistant', 30000, null], ['Sarita', 'Limbu', 'Warehouse', 'Assistant', 29000, null], ['Nirajan', 'Poudel', 'Finance', 'Officer', 48000, null],
            ['Rekha', 'Dahal', 'Finance', 'Assistant', 34000, null], ['Sandeep', 'Joshi', 'Support', 'Senior officer', 58000, null], ['Mina', 'Rana', 'Support', 'Assistant', 31000, null],
            ['Arjun', 'Basnet', 'Support', 'Officer', 43000, null], ['Puja', 'Neupane', 'Human resources', 'Officer', 47000, null],
        ];
        foreach ($staff as $i => [$first, $last, $department, $designation, $salary, $login]) {
            $joined = $start->subMonths(mt_rand(2, 40))->addDays(mt_rand(0, 25));
            $employee = Employee::create([
                'employee_code' => DB::transaction(fn () => app(NumberGenerator::class)->code('EMP')), 'first_name' => $first, 'last_name' => $last,
                'email' => Str::lower("$first.$last@sagarmatha.example"), 'phone' => sprintf('98000%05d', 10000 + $i * 37), 'gender' => null,
                'department_id' => $departments[$department], 'designation_id' => $designations[$designation], 'joining_date' => $joined->toDateString(),
                'user_id' => $login ? $this->users[$login]->id : null, 'address' => $this->pick(['Kathmandu', 'Lalitpur', 'Bhaktapur', 'Kirtipur']),
            ]);
            $structure = SalaryStructure::create(['employee_id' => $employee->id, 'basic_salary' => $salary, 'effective_from' => $joined->toDateString()]);
            $structure->items()->createMany([['salary_component_id' => $allowance->id, 'value' => 5000], ['salary_component_id' => $fund->id, 'value' => 10]]);
        }
    }

    private function attendanceAndLeave(CarbonImmutable $start, CarbonImmutable $today, CarbonImmutable $now): void
    {
        Holiday::create(['name' => 'Company anniversary', 'date' => $start->addMonth()->day(20)->toDateString()]);
        $leaveService = app(LeaveService::class);
        $types = LeaveType::where('is_paid', true)->get()->all();
        $employees = Employee::with('user')->orderBy('id')->get();

        foreach ($employees as $i => $employee) {
            foreach (range(0, 3) as $month) {
                if (($i + $month) % 3 !== 0) {
                    continue;
                }
                $from = $start->addMonths($month)->addDays(6 + ($i % 14));
                $this->as('hr', $from->subDays(5)->setTime(11, 0));
                try {
                    $request = $leaveService->request($employee, ['leave_type_id' => $this->pick($types)->id, 'start_date' => $from->toDateString(), 'end_date' => $from->addDays($i % 3)->toDateString(), 'reason' => $this->pick(['Family function', 'Not feeling well', 'Personal work', 'Travelling home'])]);
                    $leaveService->review($request, $i % 7 !== 6, null, $this->users[$employee->user_id === $this->users['hr']->id ? 'admin' : 'hr']);
                } catch (BusinessRuleException) {
                    // a day off fell on a weekend, so there was nothing to request
                }
            }
        }

        $approved = LeaveRequest::where('status', 'approved')->get()->groupBy('employee_id');
        $zone = $this->tenant->organization()->timezone;
        $rows = [];
        foreach (app(WorkCalendar::class)->workingDays($start->toDateString(), $today->toDateString()) as $day) {
            foreach ($employees as $i => $employee) {
                $onLeave = $approved->get($employee->id, collect())->contains(fn ($l) => $l->start_date->toDateString() <= $day && $l->end_date->toDateString() >= $day);
                if ($onLeave || mt_rand(1, 100) <= 2) {
                    continue;
                }
                $lateness = mt_rand(1, 100) <= 12 ? mt_rand(12, 55) : mt_rand(-18, 8);
                $in = CarbonImmutable::parse("$day 10:00", $zone)->addMinutes($lateness);
                $isToday = $day === $today->toDateString();
                $out = CarbonImmutable::parse("$day 18:00", $zone)->addMinutes(mt_rand(1, 100) <= 10 ? mt_rand(30, 120) : mt_rand(-5, 8));
                if ($isToday && ($employee->user_id === $this->users['employee']->id || $in->gt($now))) {
                    continue; // leaves the demo employee free to try checking in
                }
                $out = $isToday && $out->gt($now) ? null : $out;
                $worked = $out ? max(0, (int) $in->diffInMinutes($out) - 60) : 0;
                $rows[] = [
                    'organization_id' => $this->tenant->id(), 'employee_id' => $employee->id, 'work_date' => $day,
                    'check_in_at' => $in->utc()->toDateTimeString(), 'check_out_at' => $out?->utc()->toDateTimeString(),
                    'late_minutes' => $lateness > 10 ? $lateness : 0, 'worked_minutes' => $worked, 'overtime_minutes' => max(0, $worked - 420),
                    'created_at' => $in->utc()->toDateTimeString(), 'updated_at' => $in->utc()->toDateTimeString(),
                ];
            }
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            AttendanceRecord::insert($chunk);
        }

        $this->as('employee', $today->setTime(9, 30));
        $from = $today->addDays(2);
        if ($from->year !== $today->year) {
            $from = $from->startOfYear()->addDays(4); // one request stays inside one year
        }
        $leaveService->request($employees->firstWhere('user_id', $this->users['employee']->id), [
            'leave_type_id' => $types[0]->id, 'start_date' => $from->toDateString(), 'end_date' => max($from, $from->addDay()->year === $from->year ? $from->addDay() : $from)->toDateString(), 'reason' => 'Visiting family',
        ]);
    }

    private function payroll(CarbonImmutable $start, CarbonImmutable $today): void
    {
        $service = app(PayrollService::class);
        for ($month = $start; $month->endOfMonth()->lt($today); $month = $month->addMonth()) {
            $close = $month->endOfMonth();
            $payroll = $service->generate($month->toDateString(), $close->toDateString(), $this->as('hr', $close->setTime(18, 0)));
            $service->submit($payroll);
            if ($month->addMonth()->endOfMonth()->lt($today)) {
                $admin = $this->as('admin', $close->addDay()->setTime(11, 0));
                $service->approve($payroll, $admin);
                $service->markPaid($payroll);
            }
        }
    }

    private function catalogue(): void
    {
        $vat = TaxRate::firstWhere('rate', 13)->id;
        Warehouse::create(['name' => 'Bhaktapur store', 'code' => 'BKT', 'address' => 'Suryabinayak, Bhaktapur']);
        $catalogue = [
            'Stationery' => [['A4 paper ream', 'ream', 420, 560], ['Gel pen, box of 12', 'box', 180, 260], ['Spiral notebook A5', 'pcs', 75, 120], ['Permanent marker', 'pcs', 38, 60], ['Box file', 'pcs', 145, 210]],
            'Electronics' => [['LED monitor 24 inch', 'pcs', 17500, 21900], ['Wireless keyboard', 'pcs', 1650, 2400], ['Wireless mouse', 'pcs', 720, 1150], ['USB-C hub', 'pcs', 2100, 3200], ['Laser printer', 'pcs', 18900, 23800], ['Extension cord 5m', 'pcs', 540, 820]],
            'Furniture' => [['Office chair', 'pcs', 7800, 11200], ['Study desk 120 cm', 'pcs', 9600, 13800], ['Filing cabinet', 'pcs', 8400, 11900], ['Bookshelf', 'pcs', 5200, 7600]],
            'Pantry' => [['Tea bags, box of 100', 'box', 310, 430], ['Instant coffee 200 g', 'jar', 620, 840], ['Drinking water 20 L', 'jar', 55, 90], ['Paper cups, pack of 50', 'pack', 95, 150]],
        ];
        foreach ($catalogue as $name => $products) {
            $category = ProductCategory::create(['name' => $name]);
            foreach ($products as [$product, $unit, $cost, $price]) {
                Product::create([
                    'sku' => DB::transaction(fn () => app(NumberGenerator::class)->code(Str::upper(Str::substr($name, 0, 3)))), 'name' => $product, 'unit' => $unit, 'product_category_id' => $category->id,
                    'tax_rate_id' => $vat, 'purchase_price' => $cost, 'selling_price' => $price, 'reorder_level' => $price > 5000 ? 6 : 40,
                ]);
            }
        }
        foreach ([['Himal Paper House', 'Teku, Kathmandu'], ['Tri-Star Electronics', 'Putalisadak, Kathmandu'], ['Woodline Furniture', 'Balaju, Kathmandu'], ['Ilam Pantry Goods', 'Kalimati, Kathmandu'], ['Valley Office Import', 'Patan, Lalitpur']] as $i => [$name, $address]) {
            Supplier::create(['name' => $name, 'address' => $address, 'phone' => '01-55502'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'contact_person' => $this->pick(['Mr. Pradhan', 'Ms. Subedi', 'Mr. Ghale'])]);
        }
        foreach (['Greenfield School', 'Everline Clinic', 'Cafe Aangan', 'Pinnacle Consulting', 'Mandala Hostel', 'Bluebird Travels', 'Kathmandu Cowork', 'Sunrise Academy', 'Patan Design Studio', 'Metro Diagnostics', 'Annapurna Books', 'Orchid Hotel'] as $i => $name) {
            Customer::create(['name' => $name, 'address' => $this->pick(['Baneshwor', 'Lazimpat', 'Jhamsikhel', 'Thamel', 'Bouddha']).', Kathmandu valley', 'phone' => '01-55503'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'email' => Str::slug($name).'@customer.example']);
        }
    }

    private function trading(CarbonImmutable $start, CarbonImmutable $today): void
    {
        [$purchasing, $sales, $invoices, $payments, $stock] = [app(PurchasingService::class), app(SalesService::class), app(InvoiceService::class), app(PaymentService::class), app(StockService::class)];
        $main = Warehouse::firstWhere('code', 'MAIN');
        $products = Product::with('category')->orderBy('id')->get();
        $suppliers = Supplier::orderBy('id')->pluck('id')->all();
        $customers = Customer::orderBy('id')->pluck('id')->all();

        foreach ($products as $product) {
            $stock->adjust(['product_id' => $product->id, 'warehouse_id' => $main->id, 'quantity_change' => (string) ($product->selling_price > 5000 ? 14 : 160), 'reason' => 'opening_stock', 'note' => 'Opening balance'], $this->as('inventory', $start->setTime(10, 0)));
        }

        for ($day = $start->addDays(3); $day->lte($today); $day = $day->addDay()) {
            if ($day->isSaturday()) {
                continue;
            }
            $age = (int) $day->diffInDays($today);

            if ($day->day % 9 === 4) {
                $group = $products->groupBy('product_category_id')->values();
                $lines = $group[intdiv($day->dayOfYear, 9) % $group->count()];
                $order = $purchasing->create([
                    'supplier_id' => $suppliers[intdiv($day->dayOfYear, 9) % count($suppliers)], 'warehouse_id' => $main->id, 'order_date' => $day->toDateString(), 'expected_date' => $day->addDays(5)->toDateString(),
                    'items' => $lines->map(fn ($p) => ['product_id' => $p->id, 'quantity' => (string) ($p->selling_price > 5000 ? mt_rand(8, 14) : mt_rand(90, 170)), 'unit_price' => Money::percent($p->purchase_price, mt_rand(97, 104))])->all(),
                ], $this->as('inventory', $day->setTime(11, 0)));
                $purchasing->submit($order);
                if ($age > 6) {
                    $purchasing->approve($order, $this->as('admin', $day->setTime(15, 0)));
                }
                if ($age > 10) {
                    $partial = $age < 22;
                    $inventory = $this->as('inventory', $day->addDays(4)->setTime(12, 0));
                    $purchasing->receive($order, ['request_key' => (string) Str::uuid(), 'items' => PurchaseOrderItem::where('purchase_order_id', $order->id)->get()->map(fn ($i) => ['purchase_order_item_id' => $i->id, 'quantity' => $partial ? (string) intdiv((int) $i->quantity, 2) : $i->quantity])->all()], $inventory);
                    if ($age > 30) {
                        $order->refresh();
                        $payments->paySupplier($order, ['request_key' => (string) Str::uuid(), 'amount' => $order->received_value, 'method' => 'bank_transfer', 'paid_on' => $day->addDays(12)->toDateString()], $this->as('accountant', $day->addDays(12)->setTime(14, 0)));
                    }
                }
            }

            for ($n = mt_rand(0, 2); $n > 0; $n--) {
                $chosen = collect(range(1, mt_rand(1, 4)))->map(fn () => $this->pick($products->all()))->unique('id');
                $order = $sales->create([
                    'customer_id' => $this->pick($customers), 'warehouse_id' => $main->id, 'order_date' => $day->toDateString(),
                    'items' => $chosen->values()->map(fn ($p) => ['product_id' => $p->id, 'quantity' => (string) ($p->selling_price > 5000 ? mt_rand(1, 3) : mt_rand(4, 26)), 'discount_percent' => $this->pick(['0', '0', '0', '5'])])->all(),
                ], $this->as('sales', $day->setTime(12, 0)));
                if ($age < 2) {
                    continue;
                }
                try {
                    $sales->confirm($order);
                } catch (BusinessRuleException) {
                    $sales->cancel($order);

                    continue;
                }
                $invoice = $invoices->createFromOrder($order, $this->as('accountant', $day->setTime(15, 0)));
                $invoices->issue($invoice);
                if ($age > 4) {
                    $sales->deliver($order, ['request_key' => (string) Str::uuid(), 'items' => $order->items()->get()->map(fn ($i) => ['sales_order_item_id' => $i->id, 'quantity' => $i->quantity])->all()], $this->as('inventory', $day->addDay()->setTime(11, 0)));
                }
                $delay = mt_rand(3, 45);
                if ($age > $delay && mt_rand(1, 100) <= 88) {
                    $invoice->refresh();
                    $payments->receive($invoice, ['request_key' => (string) Str::uuid(), 'amount' => mt_rand(1, 100) <= 15 ? Money::percent($invoice->total, 50) : $invoice->total, 'method' => $this->pick(['bank_transfer', 'cash', 'cheque', 'wallet']), 'paid_on' => $day->addDays($delay)->toDateString()], $this->as('accountant', $day->addDays($delay)->setTime(13, 0)));
                }
            }
        }

        // Always leave a few products to reorder, so the low-stock views have something to show.
        foreach ($products->slice(4, 3) as $product) {
            $product->update(['reorder_level' => (string) (1 + (int) ceil(1.2 * (float) $product->stockLevels()->sum('on_hand')))]);
        }

        $inventory = $this->as('inventory', $today->setTime(9, 0));
        $stock->transfer(['from_warehouse_id' => $main->id, 'to_warehouse_id' => Warehouse::firstWhere('code', 'BKT')->id, 'note' => 'Stock for the new store', 'items' => $products->take(3)->map(fn ($p) => ['product_id' => $p->id, 'quantity' => '5'])->all()], $inventory);
        $purchasing->createRequisition(['note' => 'Running low before the new year', 'items' => $products->slice(5, 2)->map(fn ($p) => ['product_id' => $p->id, 'quantity' => '10'])->values()->all()], $inventory);
    }

    private function expenses(CarbonImmutable $start, CarbonImmutable $today): void
    {
        $service = app(ExpenseService::class);
        $categories = ExpenseCategory::pluck('id', 'name');
        $enter = function (CarbonImmutable $day, string $category, string $text, int $amount) use ($service, $categories, $today) {
            if ($day->gt($today)) {
                return;
            }
            $expense = $service->save(null, ['expense_category_id' => $categories[$category], 'description' => $text, 'amount' => (string) $amount, 'expense_date' => $day->toDateString()], null, $this->as('accountant', $day->setTime(16, 0)));
            if ($day->diffInDays($today) > 6) {
                $service->review($expense, ExpenseStatus::Approved, null, $this->as('admin', $day->addDay()->setTime(10, 0)));
                app(PaymentService::class)->payExpense($expense, ['request_key' => (string) Str::uuid(), 'amount' => (string) $amount, 'method' => 'bank_transfer', 'paid_on' => $day->addDays(2)->toDateString()], $this->as('accountant', $day->addDays(2)->setTime(10, 0)));
            }
        };
        for ($month = $start; $month->lte($today); $month = $month->addMonth()) {
            $enter($month->addDays(2), 'Rent', 'Showroom and warehouse rent', 85000);
            $enter($month->addDays(8), 'Utilities', 'Electricity and internet', mt_rand(14000, 22000));
            $enter($month->addDays(13), 'Office supplies', 'Cleaning and office supplies', mt_rand(4000, 9000));
            $enter($month->addDays(19), 'Travel', 'Delivery fuel and local travel', mt_rand(11000, 19000));
            $enter($month->addDays(25), 'Marketing', 'Printed flyers and online ads', mt_rand(8000, 26000));
        }
    }
}
