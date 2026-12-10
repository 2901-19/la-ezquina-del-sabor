<?php

namespace App\Services;

use App\Models\AbonoCredito;
use App\Models\Credito;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreditoService
{
    public function crearCredito(array $data): Credito
    {
        return Credito::create([
            'comanda_id' => $data['comanda_id'],
            'cliente_id' => $data['cliente_id'],
            'monto_total_usd' => $data['monto_total_usd'],
            'saldo_pendiente_usd' => $data['monto_total_usd'],
            'estado' => 'pendiente',
            'fecha_emision' => now(),
        ]);
    }

    /**
     * Registra un abono (parcial o total) y actualiza el estado del crédito.
     */
    public function registrarAbono(Credito $credito, float $montoUsd, string $metodoPago = 'efectivo', ?float $tasaBcv = null): AbonoCredito
    {
        return DB::transaction(function () use ($credito, $montoUsd, $metodoPago, $tasaBcv) {
            $credito = Credito::whereKey($credito->id)->lockForUpdate()->firstOrFail();
            $monto = round($montoUsd, 2);
            $saldo = round((float) $credito->saldo_pendiente_usd, 2);

            if ($monto <= 0) {
                throw ValidationException::withMessages([
                    'monto_usd' => 'El abono debe ser mayor que cero.',
                ]);
            }

            if ($monto > $saldo) {
                throw ValidationException::withMessages([
                    'monto_usd' => 'El abono no puede superar el saldo pendiente ($ '.number_format($saldo, 2, ',', '.').').',
                ]);
            }

            $tasa = round((float) ($tasaBcv ?? app(TasaBcvService::class)->getTasaActual()), 2);

            $abono = AbonoCredito::create([
                'credito_id' => $credito->id,
                'metodo_pago' => $metodoPago,
                'monto_usd' => $monto,
                'monto_ve' => round($monto * $tasa, 2),
                'tasa_bcv_aplicada' => $tasa,
                'fecha_abono' => now(),
            ]);

            $nuevoSaldo = round($saldo - $monto, 2);

            $credito->update([
                'saldo_pendiente_usd' => $nuevoSaldo,
                'estado' => $nuevoSaldo <= 0 ? 'pagado' : 'parcial',
            ]);

            AuditoriaService::registrarAccion('abonar_credito', $credito, [
                'abono_id' => $abono->id,
                'monto_usd' => $abono->monto_usd,
                'metodo_pago' => $abono->metodo_pago,
                'saldo_pendiente_usd' => $nuevoSaldo,
            ]);

            return $abono;
        });
    }

    public function getEstadoCredito(Credito $credito): string
    {
        if ($credito->saldo_pendiente_usd <= 0) {
            return 'pagado';
        }
        if ($credito->saldo_pendiente_usd < $credito->monto_total_usd) {
            return 'parcial';
        }

        return 'pendiente';
    }
}
