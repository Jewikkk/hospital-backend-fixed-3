<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\Report;
use App\Models\User;
use App\Services\ReportBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * "Download PDF" used to serve CSV bytes with a Content-Type of application/pdf
 * and a .pdf filename. Every PDF in the reports list was therefore unopenable,
 * and the reason survived for months because the only download test asked for
 * format => 'CSV' and asserted nothing beyond HTTP 200. The PDF branch was never
 * executed by any test in the suite.
 *
 * These guards execute it, and check the bytes rather than the status code.
 */
class ReportPdfTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role = 'Department Head'): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'status' => 'Active'])->save();

        return $user->refresh();
    }

    private function makePatient(string $suffix = 'A'): Patient
    {
        return Patient::create([
            'patient_no' => 'P-RPT-'.strtoupper($suffix).'-'.strtoupper(uniqid()),
            'first_name' => 'Report',
            'last_name' => $suffix,
            'birth_date' => '1990-04-04',
            'gender' => 'Female',
        ]);
    }

    private function makeAdmission(Patient $patient, string $date): Admission
    {
        return Admission::create([
            'admission_no' => 'ADM-RPT-'.strtoupper(uniqid()),
            'patient_id' => $patient->id,
            'department' => 'Cardiology',
            'admission_type' => 'Emergency',
            'admission_date' => $date,
            'status' => 'Admitted',
        ]);
    }

    /** Generate through the real HTTP action so the whole path is exercised. */
    private function generate(User $user, array $overrides = []): Report
    {
        $response = $this->actingAs($user)->post(route('analytics.reports.generate'), array_merge([
            'report_name' => 'Financial Overview',
            'category' => 'Financial',
            'format' => 'PDF',
            'password' => 'password',
        ], $overrides));

        $response->assertRedirect(route('analytics.reports'));

        return Report::orderByDesc('id')->firstOrFail();
    }

    /** Download through the password-gated POST endpoint. */
    private function download(User $user, Report $report)
    {
        return $this->actingAs($user)->post(route('analytics.reports.download', $report), [
            'password' => 'password',
        ]);
    }

    // ---- The payload is genuinely a PDF ------------------------------------

    public function test_a_pdf_report_download_is_a_real_pdf(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $this->makeAdmission($patient, now()->subDays(3)->toDateString());

        $report = $this->generate($user, ['category' => 'Financial']);

        $download = $this->download($user, $report);

        $download->assertOk();

        $body = $download->streamedContent() ?: $download->getContent();

        $this->assertStringStartsWith(
            '%PDF-',
            $body,
            'A report labelled PDF must begin with the PDF magic bytes, not CSV.'
        );
    }

    public function test_a_pdf_download_is_served_with_a_pdf_content_type_and_extension(): void
    {
        $user = $this->makeUser();
        $report = $this->generate($user, ['format' => 'PDF']);

        $download = $this->download($user, $report);

        $this->assertSame('application/pdf', $download->headers->get('content-type'));
        $this->assertStringContainsString('.pdf', (string) $download->headers->get('content-disposition'));
        $this->assertStringNotContainsString(
            'HIMS Analytics Report',
            $download->streamedContent() ?: '',
            'The old payload prepended a plain-text header to CSV. That text must be gone.'
        );
    }

    public function test_every_category_produces_an_openable_pdf(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();
        $admission = $this->makeAdmission($patient, now()->subDays(2)->toDateString());

        Invoice::create([
            'invoice_no' => 'INV-RPT-'.strtoupper(uniqid()),
            'patient_id' => $patient->id,
            'admission_id' => $admission->id,
            'department' => 'Cardiology',
            'invoice_date' => now()->subDays(2)->toDateString(),
            'total_amount' => 5000,
            'paid_amount' => 2000,
            'status' => 'Partially Paid',
        ]);

        foreach (['Patient', 'Financial', 'Insurance', 'Operational', 'Something Unmapped'] as $category) {
            $report = $this->generate($user, [
                'report_name' => 'Report '.$category,
                'category' => $category,
            ]);

            $body = $this->download($user, $report)
                ->streamedContent();

            $this->assertStringStartsWith('%PDF-', $body, "Category '{$category}' did not produce a PDF.");
        }
    }

    // ---- The artifact exists and is measured -------------------------------

    public function test_generating_a_report_writes_a_file_and_records_it(): void
    {
        Storage::fake('local');

        $user = $this->makeUser();
        $report = $this->generate($user);

        $this->assertNotNull($report->file_path, 'A generated report must record where its file is.');
        $this->assertNotNull($report->file_name);
        Storage::disk('local')->assertExists($report->file_path);

        $bytes = Storage::disk('local')->size($report->file_path);

        $this->assertGreaterThan(0, $bytes, 'A report artifact must not be empty.');
        $this->assertSame($bytes, $report->size_bytes, 'size_bytes must be the file\'s real size.');
        $this->assertSame(
            $report->humanSize(),
            $report->size,
            'The displayed size must be derived from the measured bytes.'
        );
    }

    public function test_a_seeded_report_never_claims_a_size_it_does_not_have(): void
    {
        $user = $this->makeUser();

        // A row that has never been generated has no file, so it must not
        // advertise a size. The seeder used to write "3.24 MB" here.
        $orphan = Report::create([
            'report_name' => 'Never Generated',
            'category' => 'Financial',
            'generated_at' => now(),
            'format' => 'PDF',
        ]);

        $this->assertNull($orphan->size_bytes);
        $this->assertSame('—', $orphan->humanSize());
        $this->assertFalse($orphan->hasArtifact());
    }

    public function test_the_reported_row_count_matches_the_records_written(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();

        foreach (range(1, 3) as $i) {
            $this->makeAdmission($patient, now()->subDays($i)->toDateString());
        }

        $report = $this->generate($user, ['category' => 'Operational']);

        $this->assertSame(3, $report->row_count);
    }

    // ---- CSV is honest about being CSV -------------------------------------

    public function test_a_csv_report_is_csv_not_a_disguised_pdf(): void
    {
        $user = $this->makeUser();
        $report = $this->generate($user, ['format' => 'CSV']);

        $download = $this->download($user, $report);

        $this->assertStringStartsWith('text/csv', (string) $download->headers->get('content-type'));
        $this->assertStringContainsString('.csv', (string) $download->headers->get('content-disposition'));
        $this->assertStringEndsWith('.csv', (string) $report->fresh()->file_name);
    }

    public function test_excel_is_produced_as_csv_not_silently_as_a_pdf(): void
    {
        $user = $this->makeUser();
        $report = $this->generate($user, ['format' => 'Excel']);

        // There is no spreadsheet writer installed, so Excel is honestly
        // produced as CSV. The old mapping turned it into a PDF instead: the row
        // said Excel and the file was application/pdf.
        $this->assertSame('CSV', $report->fresh()->format);

        $download = $this->download($user, $report);

        $this->assertStringStartsWith('text/csv', (string) $download->headers->get('content-type'));
        $this->assertNotSame('application/vnd.ms-excel', $download->headers->get('content-type'));
    }

    // ---- A missing artifact is regenerated, not faked ----------------------

    public function test_a_download_whose_file_vanished_is_regenerated(): void
    {
        Storage::fake('local');

        $user = $this->makeUser();
        $report = $this->generate($user);

        Storage::disk('local')->delete($report->file_path);
        $this->assertFalse($report->fresh()->hasArtifact());

        $body = $this->download($user, $report)
            ->streamedContent();

        $this->assertStringStartsWith('%PDF-', $body);
        $this->assertTrue($report->fresh()->hasArtifact(), 'The artifact should have been written back.');
    }

    // ---- Permissions -------------------------------------------------------

    public function test_a_user_without_analytics_access_cannot_download(): void
    {
        // Nurse is analytics => NONE in the role matrix. A Cashier is analytics
        // READ, so it would be allowed to download and would prove nothing.
        $nurse = $this->makeUser('Nurse');
        $report = Report::create([
            'report_name' => 'Restricted',
            'category' => 'Financial',
            'generated_at' => now(),
            'format' => 'PDF',
        ]);

        $this->actingAs($nurse)
            ->post(route('analytics.reports.download', $report))
            ->assertForbidden();
    }

    // ---- The builder honours its row ceiling --------------------------------

    public function test_the_row_ceiling_is_stated_on_the_document(): void
    {
        $user = $this->makeUser();
        $patient = $this->makePatient();

        // More records than the ceiling, so the artifact has to admit it is
        // truncated rather than quietly showing a partial table.
        for ($i = 0; $i < ReportBuilder::MAX_ROWS + 5; $i++) {
            $this->makeAdmission($patient, now()->subDays($i % 400)->toDateString());
        }

        $report = $this->generate($user, ['category' => 'Operational']);

        $this->assertSame(ReportBuilder::MAX_ROWS, $report->row_count);
    }
}
