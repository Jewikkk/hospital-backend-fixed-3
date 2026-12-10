<?php

namespace App\Console\Commands;

use App\Models\IntegrationClinicalDocument;
use App\Services\EmrsClinicalDocumentService;
use Illuminate\Console\Command;

/**
 * Register an opaque clinical-document reference on an external encounter and
 * queue the signed PatientCare `clinical-document` webhook.
 *
 * Usage:
 *   php artisan integrations:notify-clinical-document <encounter_ref> [document_ref]
 *       {--status=AVAILABLE} {--source=}
 */
class NotifyClinicalDocumentCommand extends Command
{
    protected $signature = 'integrations:notify-clinical-document
                            {encounter_ref : Partner opaque encounter reference}
                            {document_ref? : Partner opaque document reference (generated if omitted)}
                            {--status=AVAILABLE : AVAILABLE|RECEIVED|REJECTED}
                            {--source= : Local source label (not sent to the partner)}';

    protected $description = 'Queue a signed clinical-document webhook for PatientCare';

    public function handle(EmrsClinicalDocumentService $service): int
    {
        $status = strtoupper((string) $this->option('status'));
        if (! in_array($status, IntegrationClinicalDocument::STATUSES, true)) {
            $this->error('Invalid status. Use AVAILABLE, RECEIVED, or REJECTED.');

            return self::FAILURE;
        }

        try {
            $document = $service->register(
                (string) $this->argument('encounter_ref'),
                $this->argument('document_ref') !== null ? (string) $this->argument('document_ref') : null,
                $status,
                $this->option('source') !== null ? (string) $this->option('source') : null,
            );
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Clinical document {$document->document_ref} ({$document->status}) registered on encounter {$document->encounter_ref}.");
        $this->line('Webhook queued if the outbound leg is enabled and configured.');

        return self::SUCCESS;
    }
}
