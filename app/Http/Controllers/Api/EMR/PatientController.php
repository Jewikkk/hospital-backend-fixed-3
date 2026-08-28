<?php

namespace App\Http\Controllers\Api\EMR;

use App\Http\Controllers\Controller;
use App\Http\Resources\PatientResource;
use App\Models\Patient;
use Illuminate\Http\Request;

class PatientController extends Controller
{
    public function index(Request $request)
    {
        $patients = Patient::withCount('admissions')
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->orderByDesc('created_at')
            ->paginate(min($request->integer('per_page', 25), 100));

        return PatientResource::collection($patients);
    }

    public function show(Request $request, Patient $patient)
    {
        // IDOR defense: verify the user has EMR module access before
        // returning a specific patient record.
        abort_unless(
            $request->user()->canAccessModule('emr'),
            403,
            'You do not have access to this patient record.'
        );

        return new PatientResource($patient);
    }
}
