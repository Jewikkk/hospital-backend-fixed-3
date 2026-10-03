<?php

namespace App\Services;

use App\Models\LaboratoryRequest;
use App\Models\LaboratoryResult;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

/**
 * Recording a laboratory result, in one place.
 *
 * Results are no longer typed into the request screen: they arrive from the
 * laboratory system. That makes the write path an integration seam, and an
 * integration seam needs the validation rules to live somewhere both callers
 * share - otherwise the API and the web form drift apart and the looser one
 * becomes the way in.
 *
 * The web endpoint remains for now (the seeded data and several tests use it)
 * but the form that called it is gone. Anything calling this validates the same
 * rules and gets the same status transition.
 */
class LabResultRecorder
{
    /**
     * A result without a reference range cannot be interpreted, and the
     * interpretation column is NOT NULL, so both are required rather than
     * defaulted.
     */
    public const INTERPRETATIONS = ['Normal', 'Low', 'High', 'Critical', 'Abnormal'];

    /** Statuses a result may no longer be added to. */
    public const CLOSED_STATUSES = ['Released', 'Cancelled'];

    /**
     * @param  array<string,mixed>  $data
     * @return LaboratoryResult
     *
     * @throws ValidationException-ish RuntimeException on bad input
     */
    public function record(LaboratoryRequest $labRequest, array $data, ?object $actor = null): LaboratoryResult
    {
        $this->guardOpen($labRequest);

        $validated = Validator::make($data, [
            'parameter' => ['required', 'string', 'max:255'],
            'result' => ['required', 'string', 'max:255'],
            'reference_range' => ['required', 'string', 'max:255'],
            'interpretation' => ['required', 'string', 'in:'.implode(',', self::INTERPRETATIONS)],
        ])->validate();

        $result = $labRequest->results()->create($validated);

        // A result implies work started. Released and Cancelled are terminal, so
        // the guard above has already excluded them.
        if ($labRequest->status === 'Pending') {
            $labRequest->update(['status' => 'Processing']);
        }

        // Audit attribution. A result arriving from the laboratory system and one
        // typed by a clinician are different events and should not look identical
        // in the log, so the source is named.
        AuditLogger::log(
            "Recorded lab result {$validated['parameter']} for request {$labRequest->request_no}",
            'EMR',
            [
                'request_id' => $labRequest->id,
                'request_no' => $labRequest->request_no,
                'result_id' => $result->id,
                'parameter' => $validated['parameter'],
                'interpretation' => $validated['interpretation'],
                'source' => $actor === null ? 'system' : 'user',
            ],
            'Info',
            'Success',
            $actor
        );

        return $result;
    }

    /**
     * @throws RuntimeException when the request can no longer take results
     */
    public function guardOpen(LaboratoryRequest $labRequest): void
    {
        if (in_array($labRequest->status, self::CLOSED_STATUSES, true)) {
            throw new RuntimeException(
                "Request {$labRequest->request_no} is {$labRequest->status} and cannot accept further results."
            );
        }
    }
}