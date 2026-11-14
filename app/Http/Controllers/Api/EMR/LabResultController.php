<?php

namespace App\Http\Controllers\Api\EMR;

use App\Http\Controllers\Controller;
use App\Models\LaboratoryRequest;
use App\Services\LabResultRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * The integration seam for laboratory results.
 *
 * The request screen no longer has a form for typing results, because results
 * come from the laboratory system rather than from whoever is looking at the
 * screen. That makes this the only route in.
 *
 * It is authenticated with a Sanctum token and still goes through the same
 * module permission check as the web application, so a token issued to an
 * account without EMR access cannot post a result either.
 */
class LabResultController extends Controller
{
    public function __construct(private readonly LabResultRecorder $recorder) {}

    /**
     * Record one result against a lab request.
     */
    public function store(Request $request, LaboratoryRequest $labRequest): JsonResponse
    {
        abort_unless(
            $request->user()->canEditModule('emr'),
            403,
            'You do not have permission to post laboratory results.'
        );

        // Drafts are excluded by the model's global scope, so a request that has
        // not been released to the lab yet cannot be posted to by id alone.
        abort_if(
            $labRequest->deleted_at !== null || str_contains(mb_strtolower((string) $labRequest->status), 'draft'),
            404,
            'Lab request not found.'
        );

        try {
            $result = $this->recorder->record($labRequest, $request->all(), $request->user());
        } catch (\RuntimeException $e) {
            throw new UnprocessableEntityHttpException($e->getMessage());
        }

        return response()->json([
            'message' => "Result '{$result->parameter}' recorded for {$labRequest->request_no}.",
            'result' => [
                'id' => $result->id,
                'request_id' => $labRequest->id,
                'request_no' => $labRequest->request_no,
                'parameter' => $result->parameter,
                'result' => $result->result,
                'reference_range' => $result->reference_range,
                'interpretation' => $result->interpretation,
            ],
            'request_status' => $labRequest->fresh()->status,
        ], 201);
    }

    /**
     * Results already recorded against a request.
     *
     * The integration polls this to confirm its write landed, which is cheaper
     * and less ambiguous than re-reading the HTML screen.
     */
    public function index(Request $request, LaboratoryRequest $labRequest): JsonResponse
    {
        abort_unless(
            $request->user()->canAccessModule('emr'),
            403,
            'You do not have access to this laboratory request.'
        );

        return response()->json([
            'request_no' => $labRequest->request_no,
            'status' => $labRequest->status,
            'accepts_results' => ! in_array($labRequest->status, LabResultRecorder::CLOSED_STATUSES, true),
            'results' => $labRequest->results()->get()->map(fn ($r) => [
                'parameter' => $r->parameter,
                'result' => $r->result,
                'reference_range' => $r->reference_range,
                'interpretation' => $r->interpretation,
            ]),
        ]);
    }
}
