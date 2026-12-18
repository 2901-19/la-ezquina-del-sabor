<?php

namespace App\Http\Requests\Catalogo;

use App\Models\Producto;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateComboRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('permiso', 'editar_catalogo');
    }

    public function rules(): array
    {
        return [
            'nombre' => [
                'required',
                'string',
                'max:255',
                Rule::unique('productos', 'nombre')->ignore($this->route('combo')?->id),
            ],
            'tipo_descuento' => 'required|in:porcentaje,monto',
            'valor_descuento' => 'required|numeric|min:0',
            'componentes' => 'required|array|min:1',
            'componentes.*.producto_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('productos', 'id')->where(fn ($query) => $query->whereRaw('es_combo = false')),
            ],
            'componentes.*.cantidad' => 'required|integer|min:1|max:99',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $ids = collect($this->input('componentes', []))
                ->pluck('producto_id')
                ->filter()
                ->map(fn ($id) => (int) $id)
                ->all();

            if (in_array((int) $this->route('combo')?->id, $ids, true)) {
                $validator->errors()->add('componentes', 'Un combo no puede incluirse a sí mismo.');
            }

            if ($this->input('tipo_descuento') === 'porcentaje' && (float) $this->input('valor_descuento', 0) > 100) {
                $validator->errors()->add('valor_descuento', 'El porcentaje de descuento no puede superar 100%.');
            }

            if ($this->input('tipo_descuento') === 'monto' && ! $validator->errors()->has('componentes')) {
                $componentes = collect($this->input('componentes', []));
                $ids = $componentes->pluck('producto_id')->filter()->map(fn ($id) => (int) $id)->all();

                if (! empty($ids)) {
                    $precios = Producto::whereIn('id', $ids)->pluck('precio_usd', 'id');
                    $suma = $componentes->sum(function ($componente) use ($precios) {
                        return (int) ($componente['cantidad'] ?? 0) * (float) ($precios[(int) ($componente['producto_id'] ?? 0)] ?? 0);
                    });

                    if ((float) $this->input('valor_descuento', 0) > round($suma, 2)) {
                        $validator->errors()->add('valor_descuento', 'El descuento no puede superar el precio del combo ($ '.number_format($suma, 2, ',', '.').').');
                    }
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'nombre.required' => 'El nombre del combo es obligatorio.',
            'nombre.unique' => 'Ya existe un producto con ese nombre.',
            'componentes.required' => 'El combo debe tener al menos un componente.',
            'componentes.min' => 'El combo debe tener al menos un componente.',
            'componentes.*.producto_id.required' => 'Selecciona un producto en cada componente.',
            'componentes.*.producto_id.distinct' => 'Un producto no puede repetirse como componente.',
            'componentes.*.producto_id.exists' => 'El producto seleccionado no existe o es un combo.',
            'componentes.*.cantidad.required' => 'Indica la cantidad de cada componente.',
            'componentes.*.cantidad.min' => 'La cantidad mínima es 1.',
        ];
    }
}
