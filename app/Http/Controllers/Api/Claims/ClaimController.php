<?php

namespace App\Http\Controllers\Api\Claims;

use App\Http\Controllers\Controller;
use App\Http\Resources\ClaimResource;
use App\Models\Claim;
use Illuminate\Http\Request;

class ClaimController extends Controller
{
    public function index(Request $request)
    {
        $claims = Claim::with('patient', 'insuranceProvider', 'insurancePackage')
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->when($request->query('patient_id'), fn ($q, $id) => $q->where('patient_id', $id))
            ->orderByDesc('date_filed')
            ->paginate(min($request->integer('per_page', 25), 100));

        return ClaimResource::collection($claims);
    }

    public function show(Request $request, Claim $claim)
    {
        // IDOR defense: verify the user has claims module access before
        // returning a specific claim.
        abort_unless(
            $request->user()->canAccessModule('claims'),
            403,
            'You do not have access to this claim.'
        );

        return new ClaimResource($claim->load('patient', 'documents', 'insuranceProvider', 'insurancePackage'));
    }
}
