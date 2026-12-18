<?php

namespace App\Http\Requests\Inventario;

use Illuminate\Foundation\Http\FormRequest;

class StoreCompraRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('permiso', 'comprar');
    }

    public function rules(): array
    {
        return [
            'materia_prima_id' => 'required|exists:materias_primas,id',
            'modo_cantidad' => 'nullable|in:unidad,paquete',
            'cantidad' => 'required_if:modo_cantidad,unidad,null|nullable|numeric|min:0.01',
            'costo_unitario_usd' => 'required_if:modo_cantidad,unidad,null|nullable|numeric|min:0',
            'cantidad_paquetes' => 'required_if:modo_cantidad,paquete|nullable|numeric|min:0.01',
            'precio_paquete' => 'required_if:modo_cantidad,paquete|nullable|numeric|min:0.01',
            'fecha_compra' => 'nullable|date',
            'nota' => 'nullable|string|max:500',
        ];
    }

    public function messages(): array
    {
        return [
            'materia_prima_id.required' => 'Debes seleccionar una materia prima.',
            'materia_prima_id.exists' => 'La materia prima seleccionada no existe.',
            'cantidad.required_if' => 'La cantidad es obligatoria.',
            'cantidad_paquetes.required_if' => 'Indica cuántos paquetes compraste.',
            'precio_paquete.required_if' => 'Indica el precio del paquete.',
            'cantidad.min' => 'La cantidad debe ser mayor a cero.',
            'costo_unitario_usd.required' => 'El costo unitario es obligatorio.',
        ];
    }
}
