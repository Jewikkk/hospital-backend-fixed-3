<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PatientResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'patient_no' => $this->patient_no,
            'name' => trim("{$this->first_name} {$this->middle_name} {$this->last_name}"),
            'birth_date' => $this->birth_date?->toDateString(),
            'gender' => $this->gender,
            'contact_number' => $this->contact_number,
            'status' => $this->status,
            'last_visit_at' => $this->last_visit_at?->toIso8601String(),
        ];
    }
}
