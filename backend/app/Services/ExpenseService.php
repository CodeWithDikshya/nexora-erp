<?php

namespace App\Services;

use App\Enums\ExpenseStatus;
use App\Models\Expense;
use App\Models\User;
use App\Support\Status;
use App\Support\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ExpenseService
{
    public function __construct(
        private readonly NumberGenerator $numbers,
        private readonly AuditLogger $audit,
        private readonly ApprovalGuard $approvals,
        private readonly Tenant $tenant,
    ) {}

    /** @param array<string, mixed> $data */
    public function save(?Expense $expense, array $data, ?UploadedFile $file, User $user): Expense
    {
        $old = $expense?->attachment_path;
        if ($file) {
            $data['attachment_path'] = $file->store("organizations/{$this->tenant->id()}/expenses", 'local');
            $data['attachment_name'] = $file->getClientOriginalName();
        }

        $saved = DB::transaction(function () use ($expense, $data, $user) {
            if ($expense === null) {
                $expense = Expense::create([...$data, 'number' => $this->numbers->document('EXP'), 'created_by' => $user->id]);
                $this->audit->record('expense.created', $expense, ['amount' => $expense->amount]);

                return $expense;
            }
            $expense = Expense::lockForUpdate()->findOrFail($expense->id);
            Status::require($expense, 'edit this expense', ExpenseStatus::Pending, ExpenseStatus::Rejected);
            $this->audit->update('expense.updated', $expense, [...$data, 'status' => ExpenseStatus::Pending]);

            return $expense;
        });

        if ($file && $old) {
            Storage::disk('local')->delete($old);
        }

        return $saved;
    }

    public function review(Expense $expense, ExpenseStatus $status, ?string $note, User $user): Expense
    {
        return DB::transaction(function () use ($expense, $status, $note, $user) {
            $expense = Expense::lockForUpdate()->findOrFail($expense->id);
            Status::require($expense, 'review this expense', ExpenseStatus::Pending);
            $self = $status === ExpenseStatus::Approved && $this->approvals->check($expense, $user);
            $expense->update(['status' => $status, 'reviewed_by' => $user->id, 'reviewed_at' => now(), 'review_note' => $note]);
            $this->audit->record("expense.{$status->value}", $expense, ['amount' => $expense->amount, ...($self ? ['self_approved' => true] : [])]);

            return $expense;
        });
    }
}
