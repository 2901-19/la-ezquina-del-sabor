<?php

namespace App\Http\Requests\Sistema;

use Illuminate\Foundation\Http\FormRequest;

class ActualizarTasaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('permiso', 'configurar');
    }

    public function rules(): array
    {
        return [
            'tasa_bcv' => 'required|numeric|min:0',
        ];
    }
}
