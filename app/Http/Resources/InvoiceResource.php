<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InvoiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'invoice_no' => $this->invoice_no,
            'patient' => new PatientResource($this->whenLoaded('patient')),
            'department' => $this->department,
            'invoice_date' => $this->invoice_date?->toDateString(),
            'total_amount' => (float) $this->total_amount,
            'paid_amount' => (float) $this->paid_amount,
            'balance' => $this->balance,
            'status' => $this->status,
        ];
    }
}
