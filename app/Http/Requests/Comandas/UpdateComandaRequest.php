<?php

namespace App\Http\Requests\Comandas;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateComandaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('permiso', 'editar_comanda');
    }

    public function rules(): array
    {
        return [
            'notas_generales' => 'nullable|string|max:500',
            'telefono_delivery' => 'nullable|string|max:20',
            'es_delivery' => 'sometimes|boolean',
            'lineas' => 'required|array|min:1',
            'lineas.*.id' => 'nullable|integer|exists:comanda_detalles,id',
            'lineas.*.producto_id' => 'required|integer|exists:productos,id',
            'lineas.*.cantidad' => 'required|integer|min:1|max:99',
            'lineas.*.nota' => 'nullable|string|max:255',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($this->boolean('es_delivery') && ! $this->filled('telefono_delivery')) {
                $validator->errors()->add(
                    'telefono_delivery',
                    'El teléfono es obligatorio cuando la comanda es delivery.'
                );
            }
        });
    }

    public function messages(): array
    {
        return [
            'lineas.required' => 'La comanda debe tener al menos un producto.',
            'lineas.min' => 'La comanda debe tener al menos un producto.',
            'lineas.*.producto_id.required' => 'Cada línea debe tener un producto.',
            'lineas.*.cantidad.min' => 'La cantidad debe ser al menos 1.',
        ];
    }
}
