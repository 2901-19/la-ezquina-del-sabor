<?php

namespace App\Http\Requests\Sistema;

use Illuminate\Foundation\Http\FormRequest;

class ActualizarPreciosRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('permiso', 'configurar');
    }

    public function rules(): array
    {
        return [
            'margen_default' => 'required|numeric|min:0|max:100',
        ];
    }
}
