<?php

namespace App\Http\Requests\Inventario;

use Illuminate\Foundation\Http\FormRequest;

class UpdateMateriaPrimaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('permiso', 'editar_inventario');
    }

    public function rules(): array
    {
        return [
            'nombre' => 'required|string|max:255|unique:materias_primas,nombre,'.$this->route('materias_prima')?->id,
            'unidad_medida' => 'required|in:ud,kg,g,lb,lt,ml',
            'stock_actual' => 'required|numeric|min:0',
            'stock_minimo' => 'required|numeric|min:0',
            'costo_unitario_usd' => 'required|numeric|min:0',
            'unidades_por_paquete' => 'nullable|numeric|min:0.01',
        ];
    }

    public function messages(): array
    {
        return [
            'nombre.required' => 'El nombre de la materia prima es obligatorio.',
            'nombre.unique' => 'Ya existe una materia prima con ese nombre.',
            'unidad_medida.required' => 'La unidad de medida es obligatoria.',
        ];
    }
}
