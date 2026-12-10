<?php

namespace App\Services;

use App\Models\Cliente;
use App\Models\TarjetaRegalo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TarjetaRegaloService
{
    /**
     * Emite una tarjeta de regalo canjeando puntos del cliente.
     */
    public function emitir(Cliente $cliente, int $puntos, ?string $fechaExpiracion = null): TarjetaRegalo
    {
        return DB::transaction(function () use ($cliente, $puntos, $fechaExpiracion) {
            // El lock serializa emisiones concurrentes del mismo cliente para
            // que no puedan canjear los mismos puntos dos veces.
            $cliente = Cliente::whereKey($cliente->id)->lockForUpdate()->firstOrFail();

            $puntosService = app(PuntosService::class);
            $valor = $puntosService->valorEnUsd($puntos);

            if ($valor <= 0) {
                throw ValidationException::withMessages([
                    'puntos' => 'La tarjeta debe tener un valor mayor a cero.',
                ]);
            }

            if (! $puntosService->canjearPuntos($cliente, $puntos, null, 'Emisión de tarjeta de regalo')) {
                throw ValidationException::withMessages([
                    'puntos' => 'El cliente no tiene puntos suficientes.',
                ]);
            }

            $tarjeta = TarjetaRegalo::create([
                'cliente_id' => $cliente->id,
                'codigo' => $this->codigoUnico(),
                'valor_usd' => $valor,
                'saldo_usd' => $valor,
                'estado' => 'activa',
                'fecha_emision' => now()->toDateString(),
                'fecha_expiracion' => $fechaExpiracion,
            ]);

            AuditoriaService::registrarAccion('emitir_tarjeta', $tarjeta, [
                'puntos_canjeados' => $puntos,
                'valor_usd' => $tarjeta->valor_usd,
            ]);

            return $tarjeta;
        });
    }

    public function consultar(string $codigo): ?TarjetaRegalo
    {
        $tarjeta = TarjetaRegalo::where('codigo', $codigo)->first();

        if (! $tarjeta) {
            return null;
        }

        if ($tarjeta->estado === 'activa'
            && $tarjeta->fecha_expiracion
            && $tarjeta->fecha_expiracion->lt(now()->startOfDay())) {
            $tarjeta->update(['estado' => 'vencida']);
        }

        return $tarjeta->fresh();
    }

    /**
     * Aplica saldo de la tarjeta y devuelve el monto realmente cubierto.
     */
    public function redimir(TarjetaRegalo $tarjeta, float $montoUsd): float
    {
        if ($tarjeta->estado !== 'activa') {
            throw ValidationException::withMessages([
                'tarjeta_regalo_id' => 'La tarjeta de regalo no está activa.',
            ]);
        }

        $aplicado = round(min($montoUsd, (float) $tarjeta->saldo_usd), 2);

        if ($aplicado <= 0) {
            throw ValidationException::withMessages([
                'tarjeta_regalo_id' => 'La tarjeta de regalo no tiene saldo disponible.',
            ]);
        }

        $nuevoSaldo = round((float) $tarjeta->saldo_usd - $aplicado, 2);

        $tarjeta->update([
            'saldo_usd' => $nuevoSaldo,
            'estado' => $nuevoSaldo <= 0 ? 'canjeada' : 'activa',
        ]);

        return $aplicado;
    }

    private function codigoUnico(): string
    {
        do {
            $codigo = 'TRG-'.strtoupper(Str::random(8));
        } while (TarjetaRegalo::where('codigo', $codigo)->exists());

        return $codigo;
    }
}
