<?php

namespace App\Services;

use App\Models\Comanda;
use App\Models\Pago;

class PagoService
{
    /** @var array<int, string> */
    public const METODOS = ['efectivo', 'punto', 'transferencia', 'tarjeta', 'credito'];

    /**
     * Registra los pagos de una comanda. El monto en bolívares se calcula con
     * la tasa congelada de la comanda, no con la tasa del día.
     *
     * @param  array<int, array{metodo_pago: string, monto_usd: float, tarjeta_regalo_id?: int|null}>  $pagos
     * @return array<int, Pago>
     */
    public function registrar(Comanda $comanda, array $pagos): array
    {
        $tasa = (float) $comanda->tasa_bcv_aplicada;
        $creados = [];

        foreach ($pagos as $pago) {
            $montoUsd = round((float) $pago['monto_usd'], 2);

            $creados[] = Pago::create([
                'comanda_id' => $comanda->id,
                'tarjeta_regalo_id' => $pago['tarjeta_regalo_id'] ?? null,
                'metodo_pago' => $pago['metodo_pago'],
                'monto_usd' => $montoUsd,
                'monto_ve' => round($montoUsd * $tasa, 2),
                'fecha_pago' => now(),
            ]);
        }

        return $creados;
    }

    public function totalPagado(Comanda $comanda): float
    {
        return round((float) $comanda->pagos()->sum('monto_usd'), 2);
    }

    public function saldoPendiente(Comanda $comanda): float
    {
        return round((float) $comanda->total_usd - $this->totalPagado($comanda), 2);
    }
}
