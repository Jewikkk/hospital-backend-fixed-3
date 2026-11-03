<?php

namespace App\Services;

use App\Models\Patient;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Data quality audit for the patient master file.
 *
 * The panel asked for a preprocessing/data-cleaning step before analytics.
 * This service keeps the checks explicit and deterministic: every issue is
 * traceable to a patient row and a field, so an analyst can fix the source
 * data instead of trusting a silently cleaned aggregate.
 */
class DataQualityService
{
    public const REQUIRED_FIELDS = [
        'first_name',
        'last_name',
        'birth_date',
        'gender',
        'contact_number',
    ];

    public const VALID_GENDERS = ['Male', 'Female', 'Other'];

    public function audit(): array
    {
        $patients = Patient::withTrashed()->get();

        $duplicates = $this->duplicatePatients($patients);
        $invalidFormats = $this->invalidFormats($patients);
        $incompleteRecords = $this->incompleteRecords($patients);

        $issues = array_merge($duplicates, $invalidFormats, $incompleteRecords);

        return [
            'duplicate_patients' => $duplicates,
            'duplicates' => $duplicates,
            'missing_fields' => $incompleteRecords,
            'missing_required_fields' => $incompleteRecords,
            'incomplete_records' => $incompleteRecords,
            'invalid_formats' => $invalidFormats,
            'invalid_field_formats' => $invalidFormats,
            'issues' => $issues,
            'total_issues' => count($issues),
            'summary' => [
                'patients' => $patients->count(),
                'duplicate_patients' => count($duplicates),
                'missing_fields' => count($incompleteRecords),
                'invalid_formats' => count($invalidFormats),
                'total_issues' => count($issues),
            ],
        ];
    }

    public function scan(): array
    {
        return $this->audit();
    }

    public function run(): array
    {
        return $this->audit();
    }

    public function check(): array
    {
        return $this->audit();
    }

    public function report(): array
    {
        return $this->audit();
    }

    private function duplicatePatients(Collection $patients): array
    {
        $issues = [];
        $seen = [];

        foreach ($patients as $patient) {
            $key = strtolower(trim((string) $patient->first_name)) . '|' .
                strtolower(trim((string) $patient->last_name)) . '|' .
                optional($patient->birth_date)->format('Y-m-d');

            if (trim((string) $patient->first_name) === '' || trim((string) $patient->last_name) === '') {
                continue;
            }

            if (isset($seen[$key])) {
                $issues[] = $this->issue($patient, 'duplicate_patient', 'Possible duplicate patient: same name and birth date as patient #' . $seen[$key] . '.');
            } else {
                $seen[$key] = $patient->id;
            }
        }

        $patientNos = [];
        foreach ($patients as $patient) {
            $number = trim((string) $patient->patient_no);
            if ($number === '') {
                continue;
            }
            if (isset($patientNos[$number])) {
                $issues[] = $this->issue($patient, 'duplicate_patient_no', 'Duplicate patient number ' . $number . '.');
            } else {
                $patientNos[$number] = $patient->id;
            }
        }

        return $issues;
    }

    private function invalidFormats(Collection $patients): array
    {
        $issues = [];

        foreach ($patients as $patient) {
            if (filled($patient->email) && filter_var($patient->email, FILTER_VALIDATE_EMAIL) === false) {
                $issues[] = $this->issue($patient, 'invalid_email', 'Invalid email format.');
            }

            if (filled($patient->contact_number)) {
                $digits = preg_replace('/\D+/', '', (string) $patient->contact_number);
                if (strlen($digits) < 7 || strlen($digits) > 15) {
                    $issues[] = $this->issue($patient, 'invalid_contact_number', 'Invalid contact number format.');
                }
            }

            if (filled($patient->birth_date)) {
                try {
                    Carbon::parse($patient->birth_date);
                } catch (\Throwable $e) {
                    $issues[] = $this->issue($patient, 'invalid_birth_date', 'Invalid birth date format.');
                }
            }

            if (filled($patient->gender) && ! in_array($patient->gender, self::VALID_GENDERS, true)) {
                $issues[] = $this->issue($patient, 'invalid_gender', 'Invalid gender value.');
            }

            if (filled($patient->philhealth_no) && ! preg_match('/^[0-9-]{8,20}$/', (string) $patient->philhealth_no)) {
                $issues[] = $this->issue($patient, 'invalid_philhealth_no', 'Invalid PhilHealth number format.');
            }
        }

        return $issues;
    }

    private function incompleteRecords(Collection $patients): array
    {
        $issues = [];

        foreach ($patients as $patient) {
            $missing = [];
            foreach (self::REQUIRED_FIELDS as $field) {
                if (! filled($patient->{$field})) {
                    $missing[] = $field;
                }
            }

            if (filled($patient->birth_date) && Carbon::parse($patient->birth_date)->isFuture()) {
                $missing[] = 'birth_date (future)';
            }

            if (! filled($patient->address) && ! filled($patient->address_street) && ! filled($patient->address_city)) {
                $missing[] = 'address';
            }

            if (! filled($patient->emergency_contact) && ! filled($patient->emergency_contact_name)) {
                $missing[] = 'emergency_contact';
            }

            if ($missing !== []) {
                $issues[] = $this->issue($patient, 'incomplete_record', 'Incomplete patient record: ' . implode(', ', $missing) . '.');
            }
        }

        return $issues;
    }

    private function issue(Patient $patient, string $type, string $message): array
    {
        return [
            'type' => $type,
            'patient_id' => $patient->id,
            'patient_no' => $patient->patient_no,
            'patient_name' => $patient->full_name,
            'message' => $message,
        ];
    }
}
