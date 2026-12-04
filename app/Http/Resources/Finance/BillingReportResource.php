<?php

namespace App\Http\Resources\Finance;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BillingReportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'success' => true,
            'request_id' => $this['request_id'],
            'generated_at' => $this['generated_at'],
            'data' => $this['data'],
        ];
    }
}
