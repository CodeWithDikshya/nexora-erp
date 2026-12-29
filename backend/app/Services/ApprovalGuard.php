<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Model;

/** Separation of duties: the person who created a request does not approve it. */
class ApprovalGuard
{
    public function __construct(private readonly Tenant $tenant) {}

    /** @return bool true when this is a permitted self-approval, so the audit log can say so */
    public function check(Model $record, User $approver): bool
    {
        if ((int) $record->getAttribute('created_by') !== $approver->id) {
            return false;
        }
        if (! $this->tenant->organization()->setting('allow_self_approval')) {
            throw new BusinessRuleException('You created this, so someone else must approve it.', 'self_approval', 403);
        }

        return true;
    }
}
