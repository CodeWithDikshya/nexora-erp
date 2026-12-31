<?php

namespace App\Services;

use App\Support\Tenant;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Gapless document numbers, one sequence per organization, type and fiscal year.
 * The sequence row stays locked until the caller's transaction ends, so a failed
 * document gives its number back.
 */
class NumberGenerator
{
    public function __construct(private readonly Tenant $tenant) {}

    /** e.g. INV-2026-00001, where 2026 is the year the fiscal year started in. */
    public function document(string $prefix): string
    {
        $year = (string) $this->fiscalYear();

        return sprintf('%s-%s-%05d', $prefix, $year, $this->next($prefix, $year));
    }

    /** e.g. EMP-0001, never restarted. */
    public function code(string $prefix): string
    {
        return sprintf('%s-%04d', $prefix, $this->next($prefix, 'all'));
    }

    private function next(string $type, string $period): int
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Document numbers must be generated inside a transaction.');
        }

        $key = ['organization_id' => $this->tenant->id(), 'type' => $type, 'period' => $period];
        DB::table('number_sequences')->insertOrIgnore([...$key, 'last_number' => 0]);
        $next = DB::table('number_sequences')->where($key)->lockForUpdate()->value('last_number') + 1;
        DB::table('number_sequences')->where($key)->update(['last_number' => $next]);

        return $next;
    }

    private function fiscalYear(): int
    {
        $org = $this->tenant->organization();
        $today = $this->tenant->now();
        $start = $today->setDate($today->year, $org->fiscal_year_start_month, $org->fiscal_year_start_day)->startOfDay();

        return $today->lt($start) ? $today->year - 1 : $today->year;
    }
}
