<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\BusinessRuleException;
use App\Http\Requests\PayrollRuleSetRequest;
use App\Http\Resources\RecordResource;
use App\Models\Payroll;
use App\Models\PayrollRuleSet;

class PayrollRuleSetController extends MasterDataController
{
    protected string $model = PayrollRuleSet::class;

    protected string $request = PayrollRuleSetRequest::class;

    protected array $sort = ['effective_from'];

    protected string $default = '-effective_from';

    /** Rules that already produced a payroll stay as they were. Add a new dated set instead. */
    public function update(int $id): RecordResource
    {
        if (Payroll::where('payroll_rule_set_id', $id)->exists()) {
            throw new BusinessRuleException('These rules were used in a payroll. Add a new rule set with a later start date.', 'rules_in_use');
        }

        return parent::update($id);
    }
}
