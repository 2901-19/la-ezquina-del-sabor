<?php

namespace App\Http\Requests\Sistema;

use Illuminate\Foundation\Http\FormRequest;

class ActualizarPuntosRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('permiso', 'configurar');
    }

    public function rules(): array
    {
        return [
            'regla_puntos' => 'required|integer|min:0',
            'puntos_valor_usd' => 'required|numeric|min:0',
        ];
    }
}
