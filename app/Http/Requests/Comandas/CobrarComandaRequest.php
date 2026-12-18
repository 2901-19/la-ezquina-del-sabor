<?php

namespace App\Http\Requests\Comandas;

use App\Models\Comanda;
use App\Services\PagoService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class CobrarComandaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('permiso', 'cobrar');
    }

    public function rules(): array
    {
        return [
            'pagos' => 'required|array|min:1',
            'pagos.*.metodo_pago' => 'required|in:efectivo,punto,transferencia,tarjeta,credito',
            'pagos.*.monto_usd' => 'required|numeric|min:0.01',
            'pagos.*.tarjeta_regalo_id' => 'nullable|integer|exists:tarjetas_regalo,id',
            'imprimir' => 'nullable|boolean',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $comanda = $this->route('comanda');

            if (! $comanda instanceof Comanda) {
                return;
            }

            $usaCredito = collect($this->input('pagos', []))
                ->contains(fn ($pago) => ($pago['metodo_pago'] ?? null) === 'credito');

            if ($usaCredito && ! $comanda->cliente_id) {
                $validator->errors()->add(
                    'pagos',
                    'Para vender a crédito la comanda debe tener un cliente registrado.'
                );
            }

            $montoCredito = round((float) collect($this->input('pagos', []))
                ->filter(fn ($pago) => ($pago['metodo_pago'] ?? null) === 'credito')
                ->sum(fn ($pago) => (float) ($pago['monto_usd'] ?? 0)), 2);

            if ($montoCredito > 0 && $montoCredito > app(PagoService::class)->saldoPendiente($comanda)) {
                $validator->errors()->add(
                    'pagos',
                    'El monto a crédito no puede superar el saldo pendiente de la comanda.'
                );
            }
        });
    }

    public function messages(): array
    {
        return [
            'pagos.required' => 'Registra al menos un pago.',
            'pagos.min' => 'Registra al menos un pago.',
            'pagos.*.metodo_pago.required' => 'Indica el método de pago.',
            'pagos.*.metodo_pago.in' => 'Método de pago inválido.',
            'pagos.*.monto_usd.required' => 'Indica el monto del pago.',
            'pagos.*.monto_usd.min' => 'El monto debe ser mayor que cero.',
        ];
    }
}
