<?php

namespace App\Http\Controllers\EMR;

use App\Http\Controllers\Controller;

use App\Models\Admission;
use App\Models\LaboratoryRequest;
use App\Models\Patient;
use App\Models\PatientAllergy;
use App\Models\PatientCondition;
use App\Models\PatientFamilyHistory;
use App\Models\PatientImmunization;
use App\Models\PatientMedication;
use App\Models\PatientSurgery;
use App\Models\Prescription;
use App\Models\VitalSign;

class EmrController extends Controller
{
    public function patientRegistry()
    {
        $search = trim((string) request('search'));
        $status = request('status');
        $gender = request('gender');
        $ageGroup = request('age');

        $query = Patient::withCount('admissions');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('patient_no', 'like', "%{$search}%")
                    ->orWhere('first_name', 'like', "%{$search}%")
                    ->orWhere('middle_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('contact_number', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if (in_array($status, ['Inpatient', 'Outpatient', 'Discharged'])) {
            $query->where('status', $status);
        }

        if (in_array($gender, ['Male', 'Female'])) {
            $query->where('gender', $gender);
        }

        if (in_array($ageGroup, ['0-17', '18-40', '41-60', '60-plus'])) {
            $now = now();
            switch ($ageGroup) {
                case '0-17':
                    $query->whereDate('birth_date', '>', $now->copy()->subYears(17));
                    break;
                case '18-40':
                    $query->whereDate('birth_date', '<=', $now->copy()->subYears(17))
                        ->whereDate('birth_date', '>', $now->copy()->subYears(40));
                    break;
                case '41-60':
                    $query->whereDate('birth_date', '<=', $now->copy()->subYears(40))
                        ->whereDate('birth_date', '>', $now->copy()->subYears(60));
                    break;
                case '60-plus':
                    $query->whereDate('birth_date', '<=', $now->copy()->subYears(60));
                    break;
            }
        }

        $patients = $query->orderByDesc('created_at')->paginate(10)->withQueryString();

        $totalPatients = Patient::count();
        $activePatients = Patient::where('status', '!=', 'Discharged')->count();
        $inpatients = Patient::where('status', 'Inpatient')->count();
        $outpatients = Patient::where('status', 'Outpatient')->count();
        $discharged = Patient::where('status', 'Discharged')->count();

        $totalLastMonth = Patient::where('created_at', '<', now()->startOfMonth())->count();
        $newToday = Patient::whereDate('created_at', today())->count();
        $newYesterday = Patient::whereDate('created_at', today()->subDay())->count();
        $dischargedLastMonth = Patient::where('status', 'Discharged')
            ->where('created_at', '<', now()->startOfMonth())->count();

        $stats = [
            'total_patients' => $totalPatients,
            'total_delta' => $totalLastMonth > 0
                ? round((($totalPatients - $totalLastMonth) / $totalLastMonth) * 100, 1) : 0,
            'new_patients' => $newToday,
            'new_delta' => $newYesterday > 0
                ? round((($newToday - $newYesterday) / $newYesterday) * 100, 1) : 0,
            'active_patients' => $activePatients,
            'active_pct' => $totalPatients > 0 ? round(($activePatients / $totalPatients) * 100, 1) : 0,
            'inpatients' => $inpatients,
            'inpatients_pct' => $totalPatients > 0 ? round(($inpatients / $totalPatients) * 100, 1) : 0,
            'outpatients' => $outpatients,
            'outpatients_pct' => $totalPatients > 0 ? round(($outpatients / $totalPatients) * 100, 1) : 0,
            'discharged' => $discharged,
            'discharged_delta' => $dischargedLastMonth > 0
                ? round((($discharged - $dischargedLastMonth) / $dischargedLastMonth) * 100, 1) : 0,
        ];

        $summaryPatient = Patient::orderByDesc('created_at')->first();
        $recentPatients = Patient::orderByDesc('created_at')->limit(3)->get();

        return view('pages.emr.patient-registry', compact('patients', 'stats', 'summaryPatient', 'recentPatients'));
    }

    public function patientRecords()
    {
        // SECURITY: previously defaulted to patient ID 1 when no `patient`
        // query param was supplied, so simply visiting the page with no
        // parameters exposed a specific patient's chart by default. Now
        // the param is required and validated, and a missing/invalid one
        // sends the user back to pick a patient explicitly instead of
        // silently disclosing a record.
        $validated = request()->validate([
            'patient' => ['required', 'integer', 'exists:patients,id'],
        ]);

        $patient = Patient::findOrFail($validated['patient']);
        $conditions = PatientCondition::where('patient_id', $patient->id)->get();
        $allergies = PatientAllergy::where('patient_id', $patient->id)->get();
        $vitals = VitalSign::where('patient_id', $patient->id)->orderByDesc('recorded_at')->get();
        $medications = PatientMedication::where('patient_id', $patient->id)->get();

        return view('pages.emr.patient-records', compact('patient', 'conditions', 'allergies', 'vitals', 'medications'));
    }

    public function admissionHistory()
    {
        $admissions = Admission::with('patient')->orderByDesc('admission_date')->get();

        $completed = $admissions->whereNotNull('discharge_date');
        $avgStay = $completed->isNotEmpty()
            ? round($completed->avg(fn ($a) => $a->admission_date->diffInDays($a->discharge_date)), 1)
            : 0;

        $readmissionPatientIds = Admission::where('admission_date', '>=', now()->subDays(30))
            ->select('patient_id')
            ->groupBy('patient_id')
            ->havingRaw('COUNT(*) >= 2')
            ->pluck('patient_id');

        $totalPatients = $admissions->pluck('patient_id')->unique()->count();

        $stats = [
            'total_admissions' => Admission::count(),
            'this_month' => Admission::whereMonth('admission_date', now()->month)->count(),
            'avg_stay' => $avgStay,
            'readmissions_30' => $readmissionPatientIds->count(),
            'readmission_rate' => $totalPatients > 0 ? round(($readmissionPatientIds->count() / $totalPatients) * 100, 1) : 0,
        ];

        return view('pages.emr.admission-history', compact('admissions', 'stats'));
    }

    public function medicalHistory()
    {
        $validated = request()->validate([
            'patient' => ['required', 'integer', 'exists:patients,id'],
        ]);

        $patient = Patient::findOrFail($validated['patient']);
        $conditions = PatientCondition::where('patient_id', $patient->id)->get();
        $surgeries = PatientSurgery::where('patient_id', $patient->id)->get();
        $allergies = PatientAllergy::where('patient_id', $patient->id)->get();
        $familyHistory = PatientFamilyHistory::where('patient_id', $patient->id)->get();
        $immunizations = PatientImmunization::where('patient_id', $patient->id)->get();
        $medications = PatientMedication::where('patient_id', $patient->id)->get();

        return view('pages.emr.medical-history', compact('patient', 'conditions', 'surgeries', 'allergies', 'familyHistory', 'immunizations', 'medications'));
    }

    public function laboratoryResults()
    {
        $requests = LaboratoryRequest::with('patient')->orderByDesc('date_requested')->get();

        return view('pages.emr.laboratory-results', compact('requests'));
    }

    public function prescriptions()
    {
        $prescriptions = Prescription::with('patient')->orderByDesc('date_prescribed')->get();

        return view('pages.emr.prescriptions', compact('prescriptions'));
    }
}