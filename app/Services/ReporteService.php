<?php

namespace App\Services;

use App\Models\Cliente;
use App\Models\Comanda;
use App\Models\Credito;
use App\Models\MateriaPrima;
use App\Models\MovimientoInventario;
use Illuminate\Support\Carbon;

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
        $base = Comanda::whereBetween('fecha_creacion', [$fechaInicio.' 00:00:00', $fechaFin.' 23:59:59'])
            ->where('estado_comanda', 'cerrada');

        $dias = (clone $base)
            ->selectRaw('DATE(fecha_creacion) as fecha, SUM(total_usd) as total, COUNT(*) as cantidad')
            ->groupByRaw('DATE(fecha_creacion)')
            ->orderBy('fecha')
            ->get()
            ->map(fn ($fila) => [
                'fecha' => (string) $fila->fecha,
                'total' => round((float) $fila->total, 2),
                'cantidad' => (int) $fila->cantidad,
            ])
            ->all();

        return [
            'dias' => $dias,
            'total_usd' => round(array_sum(array_column($dias, 'total')), 2),
            'comandas' => array_sum(array_column($dias, 'cantidad')),
            'promedio_usd' => count($dias) > 0
                ? round(array_sum(array_column($dias, 'total')) / array_sum(array_column($dias, 'cantidad')), 2)
                : 0,
        ];
    }

    /**
     * Productos más vendidos en el período (solo comandas cerradas).
     *
     * @return array<int, array{producto: string, cantidad: float, total_usd: float}>
     */
    public function topProductos(string $fechaInicio, string $fechaFin, int $limite = 20): array
    {
        return \DB::table('comanda_detalles')
            ->join('comandas', 'comandas.id', '=', 'comanda_detalles.comanda_id')
            ->join('productos', 'productos.id', '=', 'comanda_detalles.producto_id')
            ->where('comandas.estado_comanda', 'cerrada')
            ->whereBetween('comandas.fecha_creacion', [$fechaInicio.' 00:00:00', $fechaFin.' 23:59:59'])
            ->selectRaw('productos.nombre as producto, SUM(comanda_detalles.cantidad) as cantidad, SUM(comanda_detalles.cantidad * comanda_detalles.precio_unitario_usd) as total_usd')
            ->groupBy('productos.nombre')
            ->orderByDesc('cantidad')
            ->limit($limite)
            ->get()
            ->map(fn ($fila) => [
                'producto' => (string) $fila->producto,
                'cantidad' => round((float) $fila->cantidad, 2),
                'total_usd' => round((float) $fila->total_usd, 2),
            ])
            ->all();
    }

    /**
     * Clientes con más compras en el período.
     *
     * @return array<int, array{cliente: string, compras: int, total_usd: float}>
     */
    public function clientesFrecuentes(string $fechaInicio, string $fechaFin, int $limite = 20): array
    {
        return Cliente::query()
            ->join('comandas', 'comandas.cliente_id', '=', 'clientes.id')
            ->where('comandas.estado_comanda', 'cerrada')
            ->whereBetween('comandas.fecha_creacion', [$fechaInicio.' 00:00:00', $fechaFin.' 23:59:59'])
            ->selectRaw('clientes.nombre as cliente, COUNT(*) as compras, SUM(comandas.total_usd) as total_usd')
            ->groupBy('clientes.nombre')
            ->orderByDesc('total_usd')
            ->limit($limite)
            ->get()
            ->map(fn ($fila) => [
                'cliente' => (string) $fila->cliente,
                'compras' => (int) $fila->compras,
                'total_usd' => round((float) $fila->total_usd, 2),
            ])
            ->all();
    }

    /**
     * Créditos otorgados y abonados en el período.
     *
     * @return array{otorgados: array<int, array{cliente: string, monto: float, abonado: float, saldo: float, estado: string, fecha: string}>, total_otorgado: float, total_abonado: float, total_pendiente: float}
     */
    public function creditosPorPeriodo(string $fechaInicio, string $fechaFin): array
    {
        $creditos = Credito::with('cliente')
            ->whereBetween('fecha_emision', [$fechaInicio.' 00:00:00', $fechaFin.' 23:59:59'])
            ->orderByDesc('id')
            ->get();

        $otorgados = $creditos->map(fn (Credito $c) => [
            'cliente' => $c->cliente?->nombre ?? '—',
            'monto' => round((float) $c->monto_total_usd, 2),
            'abonado' => round((float) $c->monto_total_usd - (float) $c->saldo_pendiente_usd, 2),
            'saldo' => round((float) $c->saldo_pendiente_usd, 2),
            'estado' => (string) $c->estado,
            'fecha' => $c->fecha_emision?->toDateString(),
        ])->all();

        return [
            'otorgados' => $otorgados,
            'total_otorgado' => round(array_sum(array_column($otorgados, 'monto')), 2),
            'total_abonado' => round(array_sum(array_column($otorgados, 'abonado')), 2),
            'total_pendiente' => round(array_sum(array_column($otorgados, 'saldo')), 2),
        ];
    }

    /**
     * Estado actual del inventario valorizado.
     *
     * @return array<int, array{materia: string, stock: float, minimo: float, costo_unitario: float, valor_usd: float, estado: string}>
     */
    public function inventarioValorizado(): array
    {
        $stockService = app(StockService::class);

        return MateriaPrima::orderBy('nombre')->get()->map(fn (MateriaPrima $mp) => [
            'materia' => $mp->nombre,
            'stock' => round((float) $mp->stock_actual, 2),
            'minimo' => round((float) $mp->stock_minimo, 2),
            'costo_unitario' => round((float) $mp->costo_unitario_usd, 2),
            'valor_usd' => round((float) $mp->stock_actual * (float) $mp->costo_unitario_usd, 2),
            'estado' => $stockService->estadoStock($mp),
        ])->all();
    }

    /**
     * Comparación del período contra el período anterior de igual duración.
     *
     * @return array<string, array{actual: float, anterior: float, variacion_pct: float}>
     */
    public function comparacion(string $fechaInicio, string $fechaFin): array
    {
        $inicio = Carbon::parse($fechaInicio);
        $fin = Carbon::parse($fechaFin);
        $dias = $inicio->diffInDays($fin) + 1;

        $anteriorInicio = $inicio->copy()->subDays($dias);
        $anteriorFin = $inicio->copy()->subDay();

        $actual = $this->obtenerVentasPeriodo($inicio->toDateString(), $fin->toDateString());
        $previo = $this->obtenerVentasPeriodo($anteriorInicio->toDateString(), $anteriorFin->toDateString());

        $variacion = fn (float $a, float $b) => $b > 0 ? round((($a - $b) / $b) * 100, 2) : ($a > 0 ? 100.0 : 0.0);

        return [
            'ventas_usd' => [
                'actual' => $actual['total_usd'],
                'anterior' => $previo['total_usd'],
                'variacion_pct' => $variacion($actual['total_usd'], $previo['total_usd']),
            ],
            'comandas' => [
                'actual' => (float) $actual['comandas'],
                'anterior' => (float) $previo['comandas'],
                'variacion_pct' => $variacion((float) $actual['comandas'], (float) $previo['comandas']),
            ],
            'promedio_usd' => [
                'actual' => $actual['promedio_usd'],
                'anterior' => $previo['promedio_usd'],
                'variacion_pct' => $variacion($actual['promedio_usd'], $previo['promedio_usd']),
            ],
        ];
    }
}
