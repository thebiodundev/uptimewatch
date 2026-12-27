<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class UpdateGlobalSlaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $minSla = (float) config('reports.min_sla_target', 50.0);
        $maxSla = (float) config('reports.max_sla_target', 99.999);

        return [
            'global_sla_target_percent' => [
                'required',
                'numeric',
                "min:{$minSla}",
                "max:{$maxSla}",
            ],
        ];
    }
}
