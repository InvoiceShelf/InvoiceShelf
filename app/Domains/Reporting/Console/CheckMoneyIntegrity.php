<?php

namespace App\Domains\Reporting\Console;

use App\Domains\Accounts\Models\Company;
use App\Domains\Reporting\Queries\InvoiceBalanceIntegrityQuery;
use Illuminate\Console\Command;

class CheckMoneyIntegrity extends Command
{
    protected $signature = 'money:check
        {--company= : ID of the company to check}
        {--json : Print findings as JSON}';

    protected $description = 'Check invoice balances against allocations and credit notes';

    public function handle(InvoiceBalanceIntegrityQuery $query): int
    {
        $companyId = filter_var($this->option('company'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if ($companyId === false || ! Company::query()->whereKey($companyId)->exists()) {
            $this->error('Pass an existing company ID using --company.');

            return self::INVALID;
        }

        $findings = iterator_to_array($query->findings($companyId));

        if ($this->option('json')) {
            $this->line(json_encode(['company_id' => $companyId, 'findings' => $findings], JSON_THROW_ON_ERROR));
        } elseif ($findings === []) {
            $this->info('No invoice balance discrepancies found.');
        } else {
            $this->table(['Invoice ID', 'Field', 'Stored', 'Expected'], array_map(fn (array $finding): array => [
                ...$finding,
                'stored' => $finding['stored'] ?? 'missing',
                'expected' => $finding['expected'] ?? 'not checkable',
            ], $findings));
        }

        return $findings === [] ? self::SUCCESS : self::FAILURE;
    }
}
