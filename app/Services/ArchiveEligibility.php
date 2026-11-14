<?php

namespace App\Services;

use App\Models\Admission;
use App\Models\Claim;
use App\Models\DischargeClearance;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\ScheduledReport;
use App\Models\User;

/**
 * Whether a record may leave the active workflow for the archive.
 *
 * Archive is for closed, erroneous or superseded records — never a way to
 * clear active clinical or financial state. Each check returns the list of
 * blocks; an empty list means the record is eligible outright. Patients
 * alone have a restricted-override path (System/Hospital Administrator +
 * mandatory reason) for hospital-policy exceptions; every other block is
 * a hard stop for every role.
 */
final class ArchiveEligibility
{
    /**
     * Roles allowed to archive a patient as a restricted exception when
     * blocks are present. Ordinary EMR editors get a hard block.
     *
     * @var array<int,string>
     */
    public const PATIENT_OVERRIDE_ROLES = ['System Administrator', 'Hospital Administrator'];

    /** Claim statuses that are still live work and must never archive. */
    public const CLAIM_LIVE_STATUSES = [
        'Pending',
        'For Review',
        'Awaiting Requirements',
        'Document Verification',
        'Pending Authorization',
    ];

    /**
     * @return array{eligible: bool, blocks: array<int,string>, override_allowed: bool}
     */
    public function forPatient(Patient $patient, User $actor): array
    {
        $blocks = [];

        $admitted = Admission::where('patient_id', $patient->id)
            ->where('status', 'Admitted')
            ->exists();
        if ($admitted) {
            $blocks[] = 'The patient has an active admission. Discharge them first — archiving must not hide a patient from clinical workflows.';
        }

        $openClearance = DischargeClearance::where('patient_id', $patient->id)
            ->where('status', '!=', 'Ready for Discharge')
            ->exists();
        if ($openClearance) {
            $blocks[] = 'The patient has an open discharge clearance. Finalize or close it first.';
        }

        $outstanding = (new PatientBalance)->outstandingForDischarge((int) $patient->id);
        if ($outstanding > PatientBalance::EPSILON) {
            $blocks[] = 'The patient has an outstanding balance of PHP '.number_format($outstanding, 2).'. Archiving does not settle or erase a balance.';
        }

        return [
            'eligible' => $blocks === [],
            'blocks' => $blocks,
            'override_allowed' => in_array($actor->role, self::PATIENT_OVERRIDE_ROLES, true),
        ];
    }

    /**
     * Draft discard is for superseded drafts only: a stay's sole fresh
     * draft is never eligible, because discarding it would destroy the
     * only bill assembled for that stay.
     *
     * @return array{eligible: bool, blocks: array<int,string>}
     */
    public function forDraft(Invoice $draft): array
    {
        if (! $draft->isDraft()) {
            return [
                'eligible' => false,
                'blocks' => ['Only drafts can be discarded. Finalized invoices leave the ledger through a controlled void, not a discard.'],
            ];
        }

        $superseded = [];

        if (app(BillGenerator::class)->isStale($draft)) {
            $superseded[] = 'stale';
        }

        $siblingDrafts = Invoice::drafts()
            ->where('patient_id', $draft->patient_id)
            ->when(
                $draft->admission_id,
                fn ($q) => $q->where('admission_id', $draft->admission_id),
                fn ($q) => $q->whereNull('admission_id')->whereDate('invoice_date', $draft->invoice_date?->toDateString()),
            )
            ->where('id', '!=', $draft->id)
            ->exists();
        if ($siblingDrafts) {
            $superseded[] = 'superseded by another draft for the same stay';
        }

        $receivableExists = Invoice::where('patient_id', $draft->patient_id)
            ->when(
                $draft->admission_id,
                fn ($q) => $q->where('admission_id', $draft->admission_id),
                fn ($q) => $q->whereNull('admission_id'),
            )
            ->exists();
        if ($receivableExists) {
            $superseded[] = 'covered by a finalized bill for the same stay';
        }

        if ($superseded === []) {
            return [
                'eligible' => false,
                'blocks' => ["This is the stay's only current draft and nothing finalized covers it. Discarding it would destroy the only bill assembled for this stay."],
            ];
        }

        return ['eligible' => true, 'blocks' => []];
    }

    /**
     * Duplicate or administratively-closed claims only. Live claims are
     * never eligible, whatever the reason given.
     *
     * @return array{eligible: bool, blocks: array<int,string>}
     */
    public function forClaim(Claim $claim): array
    {
        if (in_array($claim->status, self::CLAIM_LIVE_STATUSES, true)) {
            return [
                'eligible' => false,
                'blocks' => ["Claim {$claim->claim_no} is still {$claim->status}. Only decided (Approved/Rejected) or administratively-closed claims may archive."],
            ];
        }

        if (! in_array($claim->status, ['Approved', 'Rejected'], true)) {
            return [
                'eligible' => false,
                'blocks' => ["Claim {$claim->claim_no} has status \"{$claim->status}\", which is not eligible for archiving."],
            ];
        }

        return ['eligible' => true, 'blocks' => []];
    }

    /**
     * A schedule must be paused before it can archive: archiving an
     * Active schedule would silently stop report generation with no trace
     * of who turned it off.
     *
     * @return array{eligible: bool, blocks: array<int,string>}
     */
    public function forSchedule(ScheduledReport $schedule): array
    {
        if ($schedule->status === ScheduledReport::STATUS_ACTIVE) {
            return [
                'eligible' => false,
                'blocks' => ["Schedule \"{$schedule->report_name}\" is still Active. Pause it first — archiving must not silently stop report generation."],
            ];
        }

        return ['eligible' => true, 'blocks' => []];
    }
}
