<?php

namespace App\Services;

use App\Models\AbonoCredito;
use App\Models\Comanda;
use App\Models\Credito;
use App\Models\Jornada;
use App\Models\MovimientoInventario;
use App\Models\Pago;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CierreJornadaService
{
    /**
     * Resumen de la jornada: ventas por método, efectivo esperado, fiado y mermas.
     *
     * @return array<string, mixed>
     */
    public function resumen(Jornada $jornada): array
    {
        $comandas = Comanda::where('jornada_id', $jornada->id);

        $pagos = Pago::whereHas('comanda', fn ($q) => $q->where('jornada_id', $jornada->id));

        $porMetodo = (clone $pagos)
            ->selectRaw('metodo_pago, SUM(monto_usd) as total, COUNT(*) as cantidad')
            ->groupBy('metodo_pago')
            ->get()
            ->mapWithKeys(fn ($fila) => [
                $fila->metodo_pago => [
                    'total' => round((float) $fila->total, 2),
                    'cantidad' => (int) $fila->cantidad,
                ],
            ])
            ->all();

        $abonos = AbonoCredito::whereBetween('fecha_abono', [
            $jornada->fecha_apertura,
            $jornada->fecha_cierre ?? now(),
        ]);

        $abonosPorMetodo = (clone $abonos)
            ->selectRaw('metodo_pago, SUM(monto_usd) as total')
            ->groupBy('metodo_pago')
            ->get()
            ->mapWithKeys(fn ($fila) => [$fila->metodo_pago => round((float) $fila->total, 2)])
            ->all();

        $efectivoVentas = (float) ($porMetodo['efectivo']['total'] ?? 0);
        $efectivoAbonos = (float) ($abonosPorMetodo['efectivo'] ?? 0);
        $efectivoEsperado = round((float) $jornada->monto_inicial + $efectivoVentas + $efectivoAbonos, 2);

        $mermas = MovimientoInventario::where('tipo_movimiento', 'merma')
            ->whereBetween('fecha_movimiento', [
                $jornada->fecha_apertura,
                $jornada->fecha_cierre ?? now(),
            ]);

        return [
            'jornada_id' => $jornada->id,
            'fecha_apertura' => $jornada->fecha_apertura?->toDateTimeString(),
            'comandas_total' => (clone $comandas)->count(),
            'comandas_cerradas' => (clone $comandas)->where('estado_comanda', 'cerrada')->count(),
            'comandas_abiertas' => (clone $comandas)->whereNotIn('estado_comanda', ['cerrada', 'anulada'])->count(),
            'ventas_usd' => round(array_sum(array_column($porMetodo, 'total')), 2),
            'por_metodo' => $porMetodo,
            'abonos_por_metodo' => $abonosPorMetodo,
            'abonos_usd' => round(array_sum($abonosPorMetodo), 2),
            'credito_otorgado_usd' => round((float) Credito::whereBetween('fecha_emision', [
                $jornada->fecha_apertura,
                $jornada->fecha_cierre ?? now(),
            ])->sum('monto_total_usd'), 2),
            'monto_inicial' => round((float) $jornada->monto_inicial, 2),
            'efectivo_ventas' => round($efectivoVentas, 2),
            'efectivo_abonos' => round($efectivoAbonos, 2),
            'efectivo_esperado' => $efectivoEsperado,
            'mermas_costo_usd' => round((float) (clone $mermas)->sum(DB::raw('cantidad_movimiento * costo_unitario')), 2),
        ];
    }

    public function cerrar(Jornada $jornada, float $montoFinal, ?float $tasaCierre = null): Jornada
    {
        return DB::transaction(function () use ($jornada, $montoFinal, $tasaCierre) {
            $jornada = Jornada::whereKey($jornada->id)->lockForUpdate()->firstOrFail();

            if ($jornada->estado !== 'abierta') {
                throw ValidationException::withMessages([
                    'jornada' => 'La jornada ya está cerrada.',
                ]);
            }

            $pendientes = Comanda::where('jornada_id', $jornada->id)
                ->whereNotIn('estado_comanda', ['cerrada', 'anulada'])
                ->count();

            if ($pendientes > 0) {
                throw ValidationException::withMessages([
                    'jornada' => "No se puede cerrar la jornada: quedan {$pendientes} comanda(s) sin cerrar.",
                ]);
            }

            $resumen = $this->resumen($jornada);
            $resumen['monto_final'] = round($montoFinal, 2);
            $resumen['diferencia'] = round($montoFinal - $resumen['efectivo_esperado'], 2);

            $jornada->update([
                'usuario_cierre_id' => auth()->id(),
                'fecha_cierre' => now(),
                'tasa_bcv_cierre' => $tasaCierre ?? $jornada->tasa_bcv_apertura,
                'monto_final' => $montoFinal,
                'estado' => 'cerrada',
                'resumen_cierre_json' => $resumen,
            ]);

            $jornada = $jornada->fresh();

            AuditoriaService::registrarAccion('cerrar_jornada', $jornada, [
                'monto_final' => $resumen['monto_final'],
                'diferencia' => $resumen['diferencia'],
            ]);

            return $jornada;
        });
    }
}
