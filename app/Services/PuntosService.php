<?php

namespace App\Services;

use App\Models\Cliente;
use App\Models\Comanda;
use App\Models\Configuracion;
use App\Models\HistorialPunto;

class PuntosService
{
    /**
     * Puntos ganados por un monto en USD según la regla configurada
     * (`configuracion.regla_puntos` = puntos por cada 1 USD).
     */
    public function puntosPorMonto(float $montoUsd): int
    {
        $regla = (float) Configuracion::obtener('regla_puntos', 1);

        return (int) floor(max(0, $montoUsd) * max(0, $regla));
    }

    public function valorPuntoUsd(): float
    {
        return (float) Configuracion::obtener('puntos_valor_usd', 0.10);
    }

    public function valorEnUsd(int $puntos): float
    {
        return round($puntos * $this->valorPuntoUsd(), 2);
    }

    public function acumularPuntos(Cliente $cliente, float $montoUsd, ?Comanda $comanda = null, ?string $motivo = null): int
    {
        $puntos = $this->puntosPorMonto($montoUsd);

        if ($puntos <= 0) {
            return 0;
        }

        $cliente->increment('puntos_acumulados', $puntos);

        HistorialPunto::create([
            'cliente_id' => $cliente->id,
            'comanda_id' => $comanda?->id,
            'puntos_variacion' => $puntos,
            'tipo_operacion' => 'acumulacion',
            'motivo' => $motivo ?? 'Compra',
            'fecha' => now(),
        ]);

        return $puntos;
    }

    public function canjearPuntos(Cliente $cliente, int $puntos, ?Comanda $comanda = null, ?string $motivo = null): bool
    {
        if ($puntos <= 0 || $cliente->puntos_acumulados < $puntos) {
            return false;
        }

        $cliente->decrement('puntos_acumulados', $puntos);

        HistorialPunto::create([
            'cliente_id' => $cliente->id,
            'comanda_id' => $comanda?->id,
            'puntos_variacion' => -$puntos,
            'tipo_operacion' => 'canje',
            'motivo' => $motivo ?? 'Canje de puntos',
            'fecha' => now(),
        ]);

        return true;
    }
}
