<?php

namespace App\Services;

use App\Models\IntegrationClinicalDocument;
use App\Models\IntegrationEncounter;
use Illuminate\Support\Str;

/**
 * Register an opaque clinical-document reference against an external (EMRS)
 * encounter and queue the signed PatientCare webhook.
 *
 * Metadata-only: no clinical narrative, no remote file, no patient identity.
 */
class EmrsClinicalDocumentService
{
    public const PARTNER = IntegrationClinicalDocument::PARTNER;

    public function __construct(private readonly IntegrationWebhookService $webhooks) {}

    /**
     * @param  array<string,mixed>  $attributes
     */
    public function register(
        string $encounterRef,
        ?string $documentRef = null,
        string $status = IntegrationClinicalDocument::STATUS_AVAILABLE,
        ?string $source = null,
    ): IntegrationClinicalDocument {
        $encounterRef = trim($encounterRef);
        $documentRef = $documentRef !== null ? trim($documentRef) : null;
        $status = strtoupper(trim($status));

        $this->assertReference($encounterRef, IntegrationClinicalDocument::ENCOUNTER_REF_MAX, 'encounter_ref');
        if (! in_array($status, IntegrationClinicalDocument::STATUSES, true)) {
            throw new \InvalidArgumentException('Unsupported clinical-document status.');
        }

        $encounter = IntegrationEncounter::where('partner', self::PARTNER)
            ->where('encounter_ref', $encounterRef)
            ->first();

        if (! $encounter) {
            throw new \RuntimeException("No external encounter is mapped to encounter_ref [{$encounterRef}].");
        }

        if ($documentRef === null || $documentRef === '') {
            $documentRef = (string) Str::uuid();
        } else {
            $this->assertReference($documentRef, IntegrationClinicalDocument::DOCUMENT_REF_MAX, 'document_ref');
        }

        // Partner rejects a document_ref reused against another encounter.
        $existing = IntegrationClinicalDocument::where('partner', self::PARTNER)
            ->where('document_ref', $documentRef)
            ->first();

        if ($existing && $existing->encounter_ref !== $encounterRef) {
            throw new \RuntimeException("document_ref [{$documentRef}] is already linked to another encounter.");
        }

        if ($existing) {
            // Same encounter + same ref: refresh status, re-notify, no dup row.
            $existing->forceFill(['status' => $status, 'source' => $source ?? $existing->source])->save();
            $document = $existing->refresh();
        } else {
            $document = IntegrationClinicalDocument::create([
                'partner' => self::PARTNER,
                'encounter_id' => $encounter->id,
                'encounter_ref' => $encounterRef,
                'document_ref' => $documentRef,
                'status' => $status,
                'source' => $source,
            ]);
        }

        $this->webhooks->queueClinicalDocument($document);

        return $document;
    }

    private function assertReference(string $value, int $max, string $field): void
    {
        if ($value === '' || strlen($value) > $max
            || ! preg_match(IntegrationClinicalDocument::REFERENCE_PATTERN, $value)) {
            throw new \InvalidArgumentException("Invalid {$field}; opaque reference required.");
        }
    }
}
