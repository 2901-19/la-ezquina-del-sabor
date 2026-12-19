<?php

namespace App\Http\Requests\Sistema;

use Illuminate\Foundation\Http\FormRequest;

class ActualizarDatosNegocioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('permiso', 'configurar');
    }

    public function rules(): array
    {
        return [
            'nombre_negocio' => 'required|string|max:255',
            'telefono_negocio' => 'nullable|string|max:50',
            'direccion_negocio' => 'nullable|string|max:255',
        ];
    }
}
