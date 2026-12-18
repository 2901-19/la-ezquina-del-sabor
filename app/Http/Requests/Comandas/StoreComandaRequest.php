<?php

namespace App\Http\Requests\Comandas;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreComandaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('permiso', 'crear_comanda');
    }

    public function rules(): array
    {
        return [
            'cliente_id' => 'nullable|integer|exists:clientes,id',
            'nombre_cliente_temporal' => 'nullable|string|max:255',
            'telefono_delivery' => 'nullable|string|max:20',
            'notas_generales' => 'nullable|string|max:500',
            'lineas' => 'required|array|min:1',
            'lineas.*.producto_id' => 'required|integer|exists:productos,id',
            'lineas.*.cantidad' => 'required|integer|min:1|max:99',
            'lineas.*.tipo_entrega' => 'required|in:comer_aqui,llevar,delivery',
            'lineas.*.nota' => 'nullable|string|max:255',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $tieneCliente = $this->filled('cliente_id') || $this->filled('nombre_cliente_temporal');

            if (! $tieneCliente) {
                $validator->errors()->add(
                    'nombre_cliente_temporal',
                    'Indica el cliente registrado o el nombre del cliente.'
                );
            }

            $hayDelivery = collect($this->input('lineas', []))
                ->contains(fn ($linea) => ($linea['tipo_entrega'] ?? null) === 'delivery');

            if ($hayDelivery && ! $this->filled('telefono_delivery')) {
                $validator->errors()->add(
                    'telefono_delivery',
                    'El teléfono es obligatorio cuando hay productos para delivery.'
                );
            }
        });
    }

    public function messages(): array
    {
        return [
            'lineas.required' => 'Agrega al menos un producto a la comanda.',
            'lineas.min' => 'Agrega al menos un producto a la comanda.',
            'lineas.*.producto_id.required' => 'Cada línea debe tener un producto.',
            'lineas.*.producto_id.exists' => 'El producto seleccionado no existe.',
            'lineas.*.cantidad.required' => 'Indica la cantidad de cada producto.',
            'lineas.*.cantidad.min' => 'La cantidad mínima es 1.',
            'lineas.*.tipo_entrega.required' => 'Indica el tipo de entrega de cada producto.',
            'lineas.*.tipo_entrega.in' => 'El tipo de entrega debe ser comer aquí, llevar o delivery.',
        ];
    }
}
