<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\IntegrationDischargeSummary;
use App\Models\IntegrationEncounter;
use App\Models\IntegrationPatientRef;
use App\Services\AuditLogger;
use App\Services\IntegrationEventService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * EMRS leg of the PatientCare integration — HIMS is the receiver.
 *
 * PatientCare's outbound calls carry a Bearer token (checked by
 * integration.partner middleware), an Idempotency-Key and X-Request-ID. Only
 * opaque references and metadata are accepted; no patient identity, contact
 * detail or clinical narrative ever arrives here.
 */
class EmrsIntegrationController extends Controller
{
    private const PARTNER = 'emrs';

    public function __construct(private readonly IntegrationEventService $events) {}

    public function encounter(Request $request): JsonResponse
    {
        $key = trim((string) $request->header('Idempotency-Key', ''));
        if ($key === '') {
            return $this->error($request, 'idempotency_key_required', 'An Idempotency-Key header is required.', 422);
        }

        if ($cached = $this->events->find(self::PARTNER, $key)) {
            return $this->replay($request, $cached->response_body, (int) $cached->response_status);
        }

        $validated = $request->validate([
            'patient_ref' => ['required', 'string', 'max:255'],
            'encounter_ref' => ['required', 'string', 'max:255'],
            'encounter_type' => ['nullable', 'string', 'max:100'],
            'started_at' => ['nullable', 'date'],
            'ended_at' => ['nullable', 'date', 'after_or_equal:started_at'],
            'diagnosis_code' => ['nullable', 'string', 'max:50'],
        ]);

        $mapping = IntegrationPatientRef::where('partner', self::PARTNER)
            ->where('patient_ref', $validated['patient_ref'])
            ->first();

        if (! $mapping) {
            return $this->rememberError($request, $key, 'unknown_patient_ref', 'No HIMS patient is mapped to that patient_ref.', 404);
        }

        $existing = IntegrationEncounter::where('partner', self::PARTNER)
            ->where('encounter_ref', $validated['encounter_ref'])
            ->first();

        if ($existing && $existing->patient_ref !== $validated['patient_ref']) {
            return $this->rememberError($request, $key, 'encounter_ref_conflict', 'That encounter_ref belongs to another patient_ref.', 409);
        }

        if ($existing) {
            $encounter = $existing;
            $duplicate = true;
        } else {
            $encounter = IntegrationEncounter::create([
                'partner' => self::PARTNER,
                'patient_ref' => $validated['patient_ref'],
                'patient_id' => $mapping->patient_id,
                'encounter_ref' => $validated['encounter_ref'],
                'encounter_type' => $validated['encounter_type'] ?? null,
                'started_at' => $validated['started_at'] ?? null,
                'ended_at' => $validated['ended_at'] ?? null,
                'diagnosis_code' => $validated['diagnosis_code'] ?? null,
                'status' => 'RECEIVED',
            ]);
            $duplicate = false;
        }

        $body = $this->encounterResponse($encounter, $request, $duplicate);
        AuditLogger::log(
            "EMRS encounter {$encounter->encounter_ref} ".($duplicate ? 'acknowledged again' : 'received'),
            'Integrations',
            ['patient_id' => $encounter->patient_id, 'encounter_ref' => $encounter->encounter_ref, 'status' => $encounter->status]
        );

        return $this->remember($request, $key, 200, $body);
    }

    public function dischargeSummary(Request $request): JsonResponse
    {
        $key = trim((string) $request->header('Idempotency-Key', ''));
        if ($key === '') {
            return $this->error($request, 'idempotency_key_required', 'An Idempotency-Key header is required.', 422);
        }

        if ($cached = $this->events->find(self::PARTNER, $key)) {
            return $this->replay($request, $cached->response_body, (int) $cached->response_status);
        }

        $validated = $request->validate([
            'patient_ref' => ['nullable', 'string', 'max:255'],
            'encounter_ref' => ['required', 'string', 'max:255'],
            'discharge_ref' => ['required', 'string', 'max:255'],
            'discharged_at' => ['required', 'date'],
        ]);

        $encounter = IntegrationEncounter::where('partner', self::PARTNER)
            ->where('encounter_ref', $validated['encounter_ref'])
            ->first();

        if (! $encounter) {
            return $this->rememberError($request, $key, 'unknown_encounter_ref', 'No encounter is mapped to that encounter_ref.', 404);
        }

        if (! empty($validated['patient_ref']) && $validated['patient_ref'] !== $encounter->patient_ref) {
            return $this->rememberError($request, $key, 'patient_ref_conflict', 'patient_ref does not match the encounter.', 409);
        }

        $existing = IntegrationDischargeSummary::where('partner', self::PARTNER)
            ->where('discharge_ref', $validated['discharge_ref'])
            ->first();

        if ($existing && $existing->encounter_id !== $encounter->id) {
            return $this->rememberError($request, $key, 'discharge_ref_conflict', 'That discharge_ref belongs to another encounter.', 409);
        }

        if ($existing) {
            $summary = $existing;
            $duplicate = true;
        } else {
            $summary = IntegrationDischargeSummary::create([
                'partner' => self::PARTNER,
                'encounter_id' => $encounter->id,
                'discharge_ref' => $validated['discharge_ref'],
                'discharged_at' => $validated['discharged_at'],
            ]);
            $duplicate = false;
        }

        $body = $this->dischargeResponse($summary, $request, $duplicate);
        AuditLogger::log(
            "EMRS discharge summary {$summary->discharge_ref} ".($duplicate ? 'acknowledged again' : 'received'),
            'Integrations',
            ['encounter_id' => $encounter->id, 'discharge_ref' => $summary->discharge_ref]
        );

        return $this->remember($request, $key, 200, $body);
    }

    /** @param  array<string,mixed>  $body */
    private function remember(Request $request, string $key, int $status, array $body): JsonResponse
    {
        $this->events->remember(self::PARTNER, $key, $this->requestId($request), $status, $body);

        return response()->json($body, $status);
    }

    private function rememberError(Request $request, string $key, string $code, string $message, int $status): JsonResponse
    {
        $body = [
            'success' => false,
            'code' => $code,
            'message' => $message,
            'request_id' => $this->requestId($request),
        ];
        $this->events->remember(self::PARTNER, $key, $body['request_id'], $status, $body);

        return response()->json($body, $status);
    }

    /** @param  array<string,mixed>|null  $body */
    private function replay(Request $request, ?array $body, int $status): JsonResponse
    {
        $body = $body ?? [];
        // The duplicate belongs to the current HTTP attempt, so it may carry
        // a fresh request id even though the business result is unchanged.
        $body['request_id'] = $this->requestId($request);

        return response()->json($body, $status);
    }

    /** @return array<string,mixed> */
    private function encounterResponse(IntegrationEncounter $encounter, Request $request, bool $duplicate): array
    {
        $requestId = $this->requestId($request);

        return [
            'success' => true,
            'external_id' => (string) $encounter->id,
            'status' => $encounter->status,
            'data' => [
                'encounter_ref' => $encounter->encounter_ref,
                'status' => $encounter->status,
                'duplicate' => $duplicate,
            ],
            'request_id' => $requestId,
        ];
    }

    /** @return array<string,mixed> */
    private function dischargeResponse(IntegrationDischargeSummary $summary, Request $request, bool $duplicate): array
    {
        return [
            'success' => true,
            'external_id' => (string) $summary->id,
            'status' => 'RECEIVED',
            'data' => [
                'discharge_ref' => $summary->discharge_ref,
                'status' => 'RECEIVED',
                'duplicate' => $duplicate,
            ],
            'request_id' => $this->requestId($request),
        ];
    }

    private function error(Request $request, string $code, string $message, int $status): JsonResponse
    {
        return response()->json([
            'success' => false,
            'code' => $code,
            'message' => $message,
            'request_id' => $request->header('X-Request-ID'),
        ], $status);
    }

    private function requestId(Request $request): string
    {
        return (string) ($request->header('X-Request-ID') ?: (string) Str::uuid());
    }
}
