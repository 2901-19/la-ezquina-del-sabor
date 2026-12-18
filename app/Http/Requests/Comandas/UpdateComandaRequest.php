<?php

namespace App\Http\Requests\Comandas;

use Illuminate\Foundation\Http\FormRequest;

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
            'lineas' => 'required|array|min:1',
            'lineas.*.id' => 'nullable|integer|exists:comanda_detalles,id',
            'lineas.*.producto_id' => 'required|integer|exists:productos,id',
            'lineas.*.cantidad' => 'required|integer|min:1|max:99',
            'lineas.*.tipo_entrega' => 'required|in:comer_aqui,llevar,delivery',
            'lineas.*.nota' => 'nullable|string|max:255',
        ];
    }

    public function messages(): array
    {
        return [
            'lineas.required' => 'La comanda debe tener al menos un producto.',
            'lineas.min' => 'La comanda debe tener al menos un producto.',
            'lineas.*.producto_id.required' => 'Cada línea debe tener un producto.',
            'lineas.*.cantidad.min' => 'La cantidad debe ser al menos 1.',
            'lineas.*.tipo_entrega.in' => 'Tipo de entrega inválido.',
        ];
    }
}
