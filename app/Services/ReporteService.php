<?php

namespace App\Services;

use App\Models\Comanda;
use App\Models\MovimientoInventario;

class ReporteService
{
    public function obtenerResumenJornada(int $jornadaId): array
    {
        $jornada = Comanda::where('jornada_id', $jornadaId)->firstOrFail();

        return [
            'total_ventas' => Comanda::where('jornada_id', $jornadaId)
                ->where('estado_comanda', 'cerrada')
                ->sum('total_usd'),
            'total_comandas' => Comanda::where('jornada_id', $jornadaId)->count(),
            'total_pagado' => Comanda::where('jornada_id', $jornadaId)
                ->where('estado_comanda', 'cerrada')
                ->sum('total_usd'),
            'promedio_pedido' => Comanda::where('jornada_id', $jornadaId)
                ->where('estado_comanda', 'cerrada')
                ->avg('total_usd') ?? 0,
        ];
    }

    /**
     * Mermas agrupadas por día y por materia prima para un período.
     *
     * @return array{dias: array<int, array{fecha: string, cantidad: float, costo: float}>, materias: array<int, array{nombre: string, cantidad: float, costo: float}>, total_cantidad: float, total_costo: float}
     */
    public function mermasPorPeriodo(string $fechaInicio, string $fechaFin): array
    {
        $base = MovimientoInventario::where('tipo_movimiento', 'merma')
            ->whereBetween('fecha_movimiento', [$fechaInicio.' 00:00:00', $fechaFin.' 23:59:59']);

        $dias = (clone $base)
            ->selectRaw('DATE(fecha_movimiento) as fecha, SUM(cantidad_movimiento) as cantidad, SUM(cantidad_movimiento * costo_unitario) as costo')
            ->groupByRaw('DATE(fecha_movimiento)')
            ->orderBy('fecha')
            ->get()
            ->map(fn ($fila) => [
                'fecha' => (string) $fila->fecha,
                'cantidad' => round((float) $fila->cantidad, 2),
                'costo' => round((float) $fila->costo, 2),
            ])
            ->all();

        $materias = (clone $base)
            ->join('materias_primas', 'materias_primas.id', '=', 'movimientos_inventario.materia_prima_id')
            ->selectRaw('materias_primas.nombre as nombre, SUM(cantidad_movimiento) as cantidad, SUM(cantidad_movimiento * costo_unitario) as costo')
            ->groupBy('materias_primas.nombre')
            ->orderByDesc('costo')
            ->get()
            ->map(fn ($fila) => [
                'nombre' => (string) $fila->nombre,
                'cantidad' => round((float) $fila->cantidad, 2),
                'costo' => round((float) $fila->costo, 2),
            ])
            ->all();

        return [
            'dias' => $dias,
            'materias' => $materias,
            'total_cantidad' => round(array_sum(array_column($dias, 'cantidad')), 2),
            'total_costo' => round(array_sum(array_column($dias, 'costo')), 2),
        ];
    }

    public function obtenerVentasPeriodo(string $fechaInicio, string $fechaFin): array
    {
        return Comanda::whereBetween('fecha_creacion', [$fechaInicio, $fechaFin])
            ->where('estado_comanda', 'cerrada')
            ->selectRaw('DATE(fecha_creacion) as fecha, SUM(total_usd) as total, COUNT(*) as cantidad')
            ->groupBy('fecha')
            ->get()
            ->toArray();
    }
}
