<?php

namespace Tests\Feature;

use App\Models\IntegrationClinicalDocument;
use App\Models\IntegrationEncounter;
use App\Models\IntegrationPatientRef;
use App\Models\IntegrationWebhookOutbox;
use App\Models\Patient;
use App\Models\User;
use App\Services\EmrsClinicalDocumentService;
use App\Services\WebhookSigner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Outbound (HIMS -> PatientCare) signed clinical-document webhook.
 */
class EmrsClinicalDocumentWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const ENCOUNTER_REF = 'opaque-enc-1';

    private const WEBHOOK_URL = 'https://patientaccess.djnrmhs.com/api/v1/integrations/emrs/webhooks/clinical-document';

    private const INTEGRATION_KEY = 'partner-key';

    private const WEBHOOK_SECRET = 'webhook-secret';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set([
            'integrations.partners.emrs.code' => 'emrs',
            'integrations.partners.emrs.webhook_enabled' => true,
            'integrations.partners.emrs.webhook_url' => self::WEBHOOK_URL,
            'integrations.partners.emrs.integration_key' => self::INTEGRATION_KEY,
            'integrations.partners.emrs.webhook_secret' => self::WEBHOOK_SECRET,
            'integrations.webhook_max_attempts' => 8,
        ]);
    }

    private function makeEncounter(string $encounterRef = self::ENCOUNTER_REF): IntegrationEncounter
    {
        $patient = Patient::create([
            'patient_no' => 'P-'.uniqid(),
            'first_name' => 'Juan',
            'last_name' => 'Dela Cruz',
            'birth_date' => '1990-01-01',
            'gender' => 'Male',
        ]);
        IntegrationPatientRef::create(['partner' => 'emrs', 'patient_ref' => 'opaque-pat-'.uniqid(), 'patient_id' => $patient->id]);

        return IntegrationEncounter::create([
            'partner' => 'emrs',
            'patient_ref' => 'opaque-pat-1',
            'patient_id' => $patient->id,
            'encounter_ref' => $encounterRef,
            'encounter_type' => 'OUTPATIENT',
            'status' => 'RECEIVED',
        ]);
    }

    public function test_registers_document_and_sends_correctly_signed_webhook(): void
    {
        $this->makeEncounter();

        Http::fake(fn () => Http::response(['success' => true, 'data' => ['status' => 'AVAILABLE']], 200));

        $document = app(EmrsClinicalDocumentService::class)->register(
            self::ENCOUNTER_REF,
            null,
            'AVAILABLE',
            'lab_result'
        );

        // Local opaque record created; no clinical content.
        $this->assertSame('AVAILABLE', $document->status);
        $this->assertSame(self::ENCOUNTER_REF, $document->encounter_ref);
        $this->assertSame(IntegrationClinicalDocument::class, $document::class);
        $this->assertDatabaseHas('integration_clinical_documents', [
            'partner' => 'emrs',
            'encounter_ref' => self::ENCOUNTER_REF,
            'document_ref' => $document->document_ref,
            'status' => 'AVAILABLE',
            'source' => 'lab_result',
        ]);

        Http::assertSent(function ($request) use ($document) {
            // Exact URL + no Authorization header.
            if ($request->url() !== self::WEBHOOK_URL) {
                return false;
            }
            if ($request->hasHeader('Authorization')) {
                return false;
            }

            // Required partner headers. (HTTP client header() returns array.)
            $header = fn (string $name) => $request->header($name)[0] ?? null;
            if ($header('X-Partner-Code') !== 'emrs') {
                return false;
            }
            if ($header('X-Integration-Key') !== self::INTEGRATION_KEY) {
                return false;
            }
            if ($header('X-Event-Id') === null) {
                return false;
            }
            $timestamp = $header('X-Webhook-Timestamp');
            $signature = $header('X-Webhook-Signature');
            if (! ctype_digit((string) $timestamp)) {
                return false;
            }
            if (! preg_match('/^[a-f0-9]{64}$/', (string) $signature)) {
                return false;
            }

            // Body is exactly the contract fields.
            $body = $request->body();
            $decoded = json_decode($body, true);
            if ($decoded !== [
                'event_id' => $header('X-Event-Id'),
                'encounter_ref' => self::ENCOUNTER_REF,
                'document_ref' => $document->document_ref,
                'status' => 'AVAILABLE',
            ]) {
                return false;
            }

            // X-Event-Id header matches body event_id.
            if ($header('X-Event-Id') !== $decoded['event_id']) {
                return false;
            }

            // Signature verifies against the EXACT raw body bytes.
            $signer = new WebhookSigner;

            return $signer->verify($body, self::WEBHOOK_SECRET, (int) $timestamp, (string) $signature);
        });

        // Outbox row marked SENT; no human session/authorization used.
        $outbox = IntegrationWebhookOutbox::where('partner', 'emrs')->firstOrFail();
        $this->assertSame(IntegrationWebhookOutbox::STATUS_SENT, $outbox->status);
        $this->assertSame(200, $outbox->response_status);
    }

    public function test_nothing_is_sent_when_webhook_leg_disabled(): void
    {
        config()->set('integrations.partners.emrs.webhook_enabled', false);
        $this->makeEncounter();
        Http::fake();
        Http::preventStrayRequests();

        $document = app(EmrsClinicalDocumentService::class)->register(self::ENCOUNTER_REF, 'doc-1', 'AVAILABLE');

        Http::assertNothingSent();
        $this->assertSame(0, IntegrationWebhookOutbox::count());
        // Local metadata is still recorded even when not notifying the partner.
        $this->assertDatabaseHas('integration_clinical_documents', ['document_ref' => 'doc-1']);
        $this->assertSame('AVAILABLE', $document->status);
    }

    public function test_unknown_encounter_is_rejected(): void
    {
        $this->expectException(\RuntimeException::class);
        app(EmrsClinicalDocumentService::class)->register('nope', 'doc-1');
    }

    public function test_duplicate_document_ref_same_encounter_is_idempotent_and_reuse_other_encounter_conflicts(): void
    {
        $this->makeEncounter(self::ENCOUNTER_REF);
        $this->makeEncounter('opaque-enc-2');
        Http::fake(fn () => Http::response(['success' => true], 200));

        $service = app(EmrsClinicalDocumentService::class);
        $first = $service->register(self::ENCOUNTER_REF, 'doc-9', 'AVAILABLE');
        $second = $service->register(self::ENCOUNTER_REF, 'doc-9', 'AVAILABLE');

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, IntegrationClinicalDocument::where('document_ref', 'doc-9')->count());

        $this->expectException(\RuntimeException::class);
        $service->register('opaque-enc-2', 'doc-9', 'AVAILABLE');
    }

    public function test_invalid_reference_and_status_are_rejected_before_queueing(): void
    {
        $this->makeEncounter();
        Http::fake();
        Http::preventStrayRequests();

        $service = app(EmrsClinicalDocumentService::class);

        try {
            $service->register(self::ENCOUNTER_REF, 'bad ref with spaces', 'AVAILABLE');
            $this->fail('expected invalid document_ref');
        } catch (\InvalidArgumentException) {
            $this->assertTrue(true);
        }

        try {
            $service->register(self::ENCOUNTER_REF, 'doc-1', 'TRANSFERRED');
            $this->fail('expected invalid status');
        } catch (\InvalidArgumentException) {
            $this->assertTrue(true);
        }

        Http::assertNothingSent();
        $this->assertSame(0, IntegrationClinicalDocument::count());
    }

    public function test_terminal_4xx_marks_dead(): void
    {
        $this->makeEncounter();
        Http::fake(fn () => Http::response(['success' => false], 422));
        app(EmrsClinicalDocumentService::class)->register(self::ENCOUNTER_REF, 'doc-422', 'AVAILABLE');
        $this->assertSame(IntegrationWebhookOutbox::STATUS_DEAD, IntegrationWebhookOutbox::latest('id')->first()->status);
    }

    public function test_5xx_is_retryable_and_schedules_retry(): void
    {
        $this->makeEncounter();
        Http::fake(fn () => Http::response('err', 500));
        app(EmrsClinicalDocumentService::class)->register(self::ENCOUNTER_REF, 'doc-500', 'AVAILABLE');
        $row = IntegrationWebhookOutbox::latest('id')->first();
        $this->assertSame(IntegrationWebhookOutbox::STATUS_FAILED, $row->status);
        $this->assertNotNull($row->next_attempt_at);
        $this->assertSame(1, $row->attempts);
    }

    public function test_disabled_or_unconfigured_does_not_poison_queued_rows(): void
    {
        $payload = json_encode([
            'event_id' => 'evt-1', 'encounter_ref' => self::ENCOUNTER_REF,
            'document_ref' => 'doc-1', 'status' => 'AVAILABLE',
        ]);
        $outbox = IntegrationWebhookOutbox::create([
            'partner' => 'emrs', 'event_id' => 'evt-1', 'endpoint' => self::WEBHOOK_URL,
            'payload' => (string) $payload, 'status' => IntegrationWebhookOutbox::STATUS_PENDING,
        ]);

        Http::fake();
        Http::preventStrayRequests();

        // Disabled + nothing else checked.
        config()->set('integrations.partners.emrs.webhook_enabled', false);
        $this->artisan('integrations:push-webhooks')->assertExitCode(0);
        Http::assertNothingSent();
        $this->assertSame(IntegrationWebhookOutbox::STATUS_PENDING, $outbox->refresh()->status);
        $this->assertSame(0, (int) $outbox->attempts);

        // Flag on but secrets missing -> still untouched.
        config()->set('integrations.partners.emrs.webhook_enabled', true);
        config()->set('integrations.partners.emrs.integration_key', null);
        config()->set('integrations.partners.emrs.webhook_secret', null);
        $this->artisan('integrations:push-webhooks')->assertExitCode(0);
        Http::assertNothingSent();
        $this->assertSame(IntegrationWebhookOutbox::STATUS_PENDING, $outbox->refresh()->status);
    }

    public function test_patient_records_page_lists_external_clinical_documents(): void
    {
        $encounter = $this->makeEncounter();
        Http::fake(fn () => Http::response(['success' => true], 200));
        app(EmrsClinicalDocumentService::class)->register(self::ENCOUNTER_REF, 'doc-view-1', 'AVAILABLE');

        $user = User::factory()->create();
        $user->forceFill(['role' => 'Medical Records Officer', 'status' => 'Active'])->save();

        $html = $this->actingAs($user->refresh())
            ->get(route('emr.patient-records', ['patient' => $encounter->patient_id]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('doc-view-1', $html);
        $this->assertStringContainsString('Clinical documents', $html);
    }
}
