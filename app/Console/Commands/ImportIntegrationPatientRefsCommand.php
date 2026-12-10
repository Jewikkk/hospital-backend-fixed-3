<?php

namespace App\Console\Commands;

use App\Models\IntegrationPatientRef;
use App\Models\Patient;
use App\Services\AuditLogger;
use Illuminate\Console\Command;

/**
 * Seed the opaque partner patient_ref -> HIMS patient_no mapping.
 *
 * CSV columns: patient_ref, patient_no (a `partner` column is optional).
 * This is the output of PatientCare's `integrations:export-patient-refs`
 * (their input's patient_no must be OUR P-… number — see crosswalk note in
 * docs/integration/emrs-integration.md). This is the ONLY way a received
 * encounter can be attached to a real patient without exchanging names or
 * identifiers over the integration.
 */
class ImportIntegrationPatientRefsCommand extends Command
{
    protected $signature = 'integrations:import-patient-refs
                            {file : CSV path with patient_ref,patient_no columns}
                            {--partner=emrs : Partner code}
                            {--dry-run : Validate and report without writing}';

    protected $description = 'Import the partner patient_ref -> HIMS patient_no mapping';

    public function handle(): int
    {
        $path = (string) $this->argument('file');
        if (! is_file($path) || ! is_readable($path)) {
            $this->error("Cannot read [{$path}].");

            return self::FAILURE;
        }

        $partner = trim((string) $this->option('partner')) ?: 'emrs';
        $dryRun = (bool) $this->option('dry-run');
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            $this->error("Could not open [{$path}].");

            return self::FAILURE;
        }

        $header = fgetcsv($handle) ?: [];
        // An Excel re-save can prepend a UTF-8 BOM to the first header cell;
        // strip it so `patient_ref` still matches.
        if (isset($header[0])) {
            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
        }
        $header = array_map(fn ($h) => strtolower(trim((string) $h)), $header);
        $refIndex = array_search('patient_ref', $header, true);
        $noIndex = array_search('patient_no', $header, true);
        $partnerIndex = array_search('partner', $header, true);

        if ($refIndex === false || $noIndex === false) {
            fclose($handle);
            $this->error('CSV must have patient_ref and patient_no columns.');

            return self::FAILURE;
        }

        $imported = 0;
        $updated = 0;
        $rejected = 0;
        $reasons = [];

        while (($row = fgetcsv($handle)) !== false) {
            $ref = trim((string) ($row[$refIndex] ?? ''));
            $patientNo = trim((string) ($row[$noIndex] ?? ''));
            $rowPartner = $partnerIndex !== false ? trim((string) ($row[$partnerIndex] ?? '')) : '';
            $rowPartner = $rowPartner !== '' ? $rowPartner : $partner;

            if ($ref === '' || $patientNo === '') {
                $rejected++;
                $reasons[] = 'empty ref or patient_no';

                continue;
            }

            $patient = Patient::withTrashed()->where('patient_no', $patientNo)->first();
            if (! $patient) {
                $rejected++;
                $reasons[] = "unknown patient_no {$patientNo}";

                continue;
            }

            if ($dryRun) {
                $imported++;

                continue;
            }

            $mapping = IntegrationPatientRef::where('partner', $rowPartner)->where('patient_ref', $ref)->first();
            if ($mapping) {
                if ($mapping->patient_id !== $patient->id) {
                    $mapping->forceFill(['patient_id' => $patient->id])->save();
                    $updated++;
                }

                continue;
            }

            IntegrationPatientRef::create([
                'partner' => $rowPartner,
                'patient_ref' => $ref,
                'patient_id' => $patient->id,
            ]);
            $imported++;
        }
        fclose($handle);

        $summary = "Patient-ref import ({$partner}): {$imported} new, {$updated} updated, {$rejected} rejected"
            .($dryRun ? ' (dry run — nothing written)' : '');
        $this->info($summary);
        if ($reasons !== []) {
            $this->warn('Reasons: '.implode('; ', array_slice(array_unique($reasons), 0, 10)));
        }

        if (! $dryRun) {
            AuditLogger::log($summary, 'Integrations', [
                'partner' => $partner, 'imported' => $imported, 'updated' => $updated, 'rejected' => $rejected,
            ]);
        }

        return self::SUCCESS;
    }
}
