<?php

namespace App\Services;

use App\Models\InsuranceCredit;
use App\Models\Invoice;
use App\Models\Payment;

/**
 * The one definition of "what this patient owes".
 *
 * There were previously three competing answers to that question and they
 * did not agree:
 *   - patientOutstanding() summed invoices (billed - invoice paid_amount)
 *   - the ledger and statement of account used a payment lens
 *   - the dashboard KPI card summed invoices and ignored payments entirely
 * The discharge gate used the first, so the figure blocking a discharge could
 * differ from the one printed on the statement beside it.
 *
 * Insurance is now part of the same number, because before this an approved
 * claim had no financial effect at all: an insured patient still owed the
 * full invoice in cash and was blocked from discharge until they paid it.
 *
 *     outstanding = billed - paid - insurance covered
 *
 * "paid" is invoices.paid_amount, NOT a sum over the payments table. The
 * invoice column is what storePayment maintains transactionally under a row
 * lock, and it is protected by a database CHECK (paid <= total), so it is the
 * trustworthy figure. The payments table is a ledger that also holds
 * reversals, advance payments posted against no invoice, and insurer
 * remittances posted at patient level; summing it here would double-count and
 * disagree with the invoice the cashier is looking at.
 *
 * "insurance covered" is every credit that has not been Voided, whether or not
 * the insurer has remitted yet. That is deliberate. Crediting on approval and
 * turning the credit into a Payment on remittance are two steps, so the
 * balance must not move twice: a Settled credit is still a credit.
 */
class PatientBalance
{
    /** Tolerance for peso rounding, in pesos. */
    public const EPSILON = 0.01;

    public function billed(?int $patientId): float
    {
        if (! $patientId) {
            return 0.0;
        }

        return $this->round(Invoice::where('patient_id', $patientId)->sum('total_amount'));
    }

    /** Amount already settled against invoices. */
    public function paid(?int $patientId): float
    {
        if (! $patientId) {
            return 0.0;
        }

        return $this->round(Invoice::where('patient_id', $patientId)->sum('paid_amount'));
    }

    /** Approved insurance the patient no longer owes, remitted or not. */
    public function insuranceCovered(?int $patientId): float
    {
        if (! $patientId) {
            return 0.0;
        }

        return $this->round(
            InsuranceCredit::where('patient_id', $patientId)->counting()->sum('amount')
        );
    }

    /** Approved credits the insurer has not paid out yet. */
    public function unappliedCredits(?int $patientId): float
    {
        if (! $patientId) {
            return 0.0;
        }

        return $this->round(
            InsuranceCredit::where('patient_id', $patientId)
                ->where('status', InsuranceCredit::STATUS_PENDING)
                ->sum('amount')
        );
    }

    public function settledCredits(?int $patientId): float
    {
        if (! $patientId) {
            return 0.0;
        }

        return $this->round(
            InsuranceCredit::where('patient_id', $patientId)
                ->where('status', InsuranceCredit::STATUS_SETTLED)
                ->sum('amount')
        );
    }

    /**
     * Total actually remitted by insurers. Reporting only: the balance
     * already nets off the credit, so counting the Payment too would
     * double-deduct it.
     */
    public function remittedByInsurers(?int $patientId): float
    {
        if (! $patientId) {
            return 0.0;
        }

        return $this->round(
            Payment::where('patient_id', $patientId)
                ->where('payment_method', 'Insurance')
                ->collected()
                ->sum('amount_paid')
        );
    }

    public function outstanding(?int $patientId): float
    {
        return $this->round(
            $this->billed($patientId) - $this->paid($patientId) - $this->insuranceCovered($patientId)
        );
    }

    public function isSettled(?int $patientId): bool
    {
        return $this->outstanding($patientId) <= self::EPSILON;
    }

    /**
     * Whether unremitted insurance may satisfy the discharge gate. Hospitals
     * that want the stricter rule (the insurer must actually have paid first)
     * can turn this off in System Settings > Billing.
     */
    public function creditsUnblockDischarge(): bool
    {
        return BillingSettings::creditsUnblockDischarge();
    }

    /**
     * The same figure, but excluding unremitted insurance when the setting
     * says so. This is what the discharge gate must use.
     */
    public function outstandingForDischarge(?int $patientId): float
    {
        $credit = $this->creditsUnblockDischarge()
            ? $this->insuranceCovered($patientId)
            : $this->settledCredits($patientId);

        return $this->round($this->billed($patientId) - $this->paid($patientId) - $credit);
    }

    private function round(float $value): float
    {
        return round((float) $value, 2);
    }
}
