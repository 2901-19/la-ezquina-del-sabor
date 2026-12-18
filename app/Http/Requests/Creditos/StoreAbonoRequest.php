<?php

namespace App\Http\Requests\Creditos;

use Illuminate\Foundation\Http\FormRequest;

class StoreAbonoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('permiso', 'gestionar_creditos');
    }

    public function rules(): array
    {
        return [
            'monto_usd' => 'required|numeric|min:0.01',
            'metodo_pago' => 'required|in:efectivo,punto,transferencia,tarjeta',
        ];
    }

    public function messages(): array
    {
        return [
            'monto_usd.required' => 'Indica el monto del abono.',
            'monto_usd.min' => 'El abono debe ser mayor que cero.',
            'metodo_pago.required' => 'Selecciona el método de pago.',
            'metodo_pago.in' => 'Método de pago inválido.',
        ];
    }
}
