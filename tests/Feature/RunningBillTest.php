<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\Claim;
use App\Models\InsuranceCredit;
use App\Models\Invoice;
use App\Models\LaboratoryRequest;
use App\Models\Patient;
use App\Models\ServiceCatalog;
use App\Services\BillGenerator;
use App\Services\BillingSettings;
use App\Services\ChargeCatalog;
use App\Services\RunningBill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RunningBillTest extends TestCase
{
    use RefreshDatabase;

    private function catalog(string $code, string $name, string $category, float $price, string $unit = 'item', string $department = ''): ServiceCatalog
    {
        return ServiceCatalog::create([
            'code' => $code,
            'name' => $name,
            'category' => $category,
            'unit' => $unit,
            'price' => $price,
            'department' => $department,
        ]);
    }

    private function patient(): Patient
    {
        return Patient::create([
            'patient_no' => 'P-RB-'.uniqid(),
            'first_name' => 'Running',
            'last_name' => 'Bill',
            'birth_date' => '1990-01-01',
            'gender' => 'Female',
        ]);
    }

    private function admission(Patient $patient): Admission
    {
        return Admission::create([
            'admission_no' => 'ADM-RB-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_date' => now()->subDays(2)->startOfDay(),
            'discharge_date' => null,
            'admission_type' => 'Emergency',
            'department' => 'Surgery',
            'status' => 'Admitted',
        ]);
    }

    public function test_running_bill_groups_live_charges_per_stay(): void
    {
        ChargeCatalog::flush();
        BillingSettings::flushCache();
        $this->catalog('ROOM', 'Room & Board', ServiceCatalog::CATEGORY_ROOM, 1000.00, 'day', 'Surgery');
        $this->catalog('PF', 'Professional Fee', ServiceCatalog::CATEGORY_PROFESSIONAL, 2000.00, 'procedure', 'Surgery');
        $this->catalog('CBC', 'CBC', ServiceCatalog::CATEGORY_LABORATORY, 500.00);

        $patient = $this->patient();
        $admission = $this->admission($patient);

        LaboratoryRequest::create([
            'request_no' => 'LAB-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
            'test_type' => 'CBC',
            'requested_by' => 'Dr. Probe',
            'priority' => 'Routine',
            'status' => 'Released',
            'date_requested' => now()->subDay(),
        ]);

        $running = app(RunningBill::class)->forAdmission($admission->fresh());

        // 3 occupied days (2 days ago through today) x 1000 + 2000 fee + 500 lab = 5500 subtotal.
        $this->assertSame(3, $running['billable_days']);
        $this->assertEquals(3000.00, $running['groups']['room']['subtotal']);
        $this->assertEquals(2000.00, $running['groups']['professional']['subtotal']);
        $this->assertEquals(500.00, $running['groups']['lab']['subtotal']);
        $this->assertEquals(5500.00, $running['live_subtotal']);
        $this->assertEquals(0.0, $running['finalized_total']);
        $this->assertEquals($running['live_total'], $running['gross']);
        // Net of nothing paid / nothing insured equals gross.
        $this->assertEquals($running['gross'], $running['net_due']);
    }

    public function test_draft_snapshot_is_not_double_counted(): void
    {
        ChargeCatalog::flush();
        BillingSettings::flushCache();
        $this->catalog('ROOM', 'Room & Board', ServiceCatalog::CATEGORY_ROOM, 1000.00, 'day', 'Surgery');
        $this->catalog('PF', 'Professional Fee', ServiceCatalog::CATEGORY_PROFESSIONAL, 2000.00, 'procedure', 'Surgery');

        $patient = $this->patient();
        $admission = $this->admission($patient);

        $result = app(BillGenerator::class)->ensureDraft($patient, $admission->fresh());
        $this->assertNotNull($result['invoice']);
        $draftTotal = (float) $result['invoice']->total_amount;

        $running = app(RunningBill::class)->forAdmission($admission->fresh());

        // The draft is reported, but gross equals the live build — not live + draft.
        $this->assertNotNull($running['draft']);
        $this->assertEquals($draftTotal, (float) $running['draft']->total_amount);
        $this->assertEquals($running['live_total'], $running['gross']);
    }

    public function test_net_due_subtracts_payments_and_stay_credits(): void
    {
        ChargeCatalog::flush();
        BillingSettings::flushCache();
        $this->catalog('ROOM', 'Room & Board', ServiceCatalog::CATEGORY_ROOM, 1000.00, 'day', 'Surgery');
        $this->catalog('PF', 'Professional Fee', ServiceCatalog::CATEGORY_PROFESSIONAL, 2000.00, 'procedure', 'Surgery');

        $patient = $this->patient();
        $admission = $this->admission($patient);

        // One finalized receivable for this stay, partially paid, plus an
        // approved insurance credit tied to the stay.
        $invoice = Invoice::withoutGlobalScopes()->create([
            'invoice_no' => 'INV-RB-'.uniqid(),
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
            'department' => 'Surgery',
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(7)->toDateString(),
            'total_amount' => 1000.00,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'paid_amount' => 400.00,
            'status' => Invoice::STATUS_PARTIAL,
        ]);
        $invoice->items()->create(['description' => 'Prior bill', 'amount' => 1000.00, 'source_type' => 'manual']);

        InsuranceCredit::create([
            'claim_id' => Claim::create([
                'claim_no' => 'CLM-RB-'.uniqid(),
                'patient_id' => $patient->id,
                'admission_id' => $admission->id,
                'insurance_provider' => 'PhilHealth',
                'date_filed' => now()->toDateString(),
                'status' => 'Approved',
            ])->id,
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
            'amount' => 100.00,
            'status' => InsuranceCredit::STATUS_PENDING,
        ]);

        $running = app(RunningBill::class)->forAdmission($admission->fresh());

        $this->assertEquals(1000.00, $running['finalized_total']);
        $this->assertEquals(400.00, $running['payments_applied']);
        $this->assertEquals(100.00, $running['insurance_counting']);
        $this->assertEquals(
            round($running['gross'] - 400.00 - 100.00, 2),
            $running['net_due']
        );
    }
}
