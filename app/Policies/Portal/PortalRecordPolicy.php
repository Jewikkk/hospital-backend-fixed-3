<?php

namespace App\Policies\Portal;

use App\Models\Patient;
use App\Models\PatientAccount;

/**
 * Record-ownership policy for the Patient Portal.
 *
 * Every readable row carries patient_id (or IS the patient row), and a
 * portal account may view it only when it is the verified owner: Active
 * status plus a staff-verified link to that exact patient. Registered in
 * AppServiceProvider for each portal-readable model. Controllers resolve
 * through Gate::forUser($account) — the default guard holds staff, so the
 * implicit Gate::authorize() would check the wrong person.
 */
class PortalRecordPolicy
{
    public function view(PatientAccount $account, object $record): bool
    {
        if (! $account->canAccessRecords()) {
            return false;
        }

        if ($record instanceof Patient) {
            return (int) $record->id === (int) $account->patient_id;
        }

        // Every other portal-readable row carries patient_id.
        return isset($record->patient_id)
            && (int) $record->patient_id === (int) $account->patient_id;
    }
}
