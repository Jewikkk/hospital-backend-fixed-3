<?php

namespace App\Services;

use Illuminate\Support\Str;

/**
 * Resolves HIMS billing concepts onto the chart of accounts FIN-CORE sends us.
 *
 * No account code is hardcoded in a controller: the placeholders live in
 * config/finance.php and are replaced by env values from FIN-CORE's COA. A
 * missing mapping is never silently defaulted to a wrong account - callers
 * surface it in the outbox error instead.
 */
class FinanceAccountMap
{
    public function accountsReceivable(): string
    {
        return $this->require('accounts_receivable');
    }

    public function revenue(?string $department = null): string
    {
        if ($department !== null && $department !== '') {
            $override = config("finance.accounts.revenue_by_department.{$department}");
            if ($override !== null && $override !== '') {
                return (string) $override;
            }
        }

        return $this->require('revenue');
    }

    public function outputVat(): string
    {
        return $this->require('output_vat');
    }

    public function insuranceReceivable(): string
    {
        return $this->require('insurance_receivable');
    }

    /** Cash/bank/clearing account for the payment method on the receipt. */
    public function forPaymentMethod(?string $method): string
    {
        $key = Str::lower(trim((string) $method));
        $mapped = config("finance.accounts.cash_by_method.{$key}");

        if ($mapped !== null && $mapped !== '') {
            return (string) $mapped;
        }

        // Legacy method names (GCash, Maya, BDO Bank) and anything a cashier
        // typed before the list was narrowed still resolve to a sane account.
        return match (true) {
            Str::contains($key, ['card']) => $this->require('cash_by_method.card'),
            Str::contains($key, ['bank', 'bdo']) => $this->require('cash_by_method.bank transfer'),
            Str::contains($key, ['wallet', 'gcash', 'maya']) => $this->require('cash_by_method.e-wallet'),
            // An insurer remittance is cash arriving, so it debits the remittance
            // (cash/bank) account — never the insurance receivable itself.
            Str::contains($key, ['insurance', 'philhealth', 'hmo']) => $this->require('cash_by_method.insurance'),
            default => $this->require('cash_by_method.cash'),
        };
    }

    private function require(string $key): string
    {
        $value = config("finance.accounts.{$key}");

        if ($value === null || $value === '') {
            throw new \RuntimeException("FIN-CORE account mapping [{$key}] is empty. Set the COA code in config/finance.php.");
        }

        return (string) $value;
    }
}
