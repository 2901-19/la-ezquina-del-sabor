<?php

namespace App\Services;

use App\Models\Comanda;
use App\Models\ComandaDetalle;
use App\Models\MateriaPrima;
use App\Models\MovimientoInventario;
use App\Models\Receta;

class StockService
{
    public function actualizarStock(MateriaPrima $mp, float $cantidad, string $tipo): void
    {
        if ($tipo === 'entrada') {
            $mp->increment('stock_actual', $cantidad);
        } elseif ($tipo === 'salida') {
            $mp->decrement('stock_actual', $cantidad);
        } elseif ($tipo === 'merma') {
            $mp->decrement('stock_actual', $cantidad);
        }
        $mp->update(['ultima_actualizacion' => now()]);
    }

    public function verificarStock(MateriaPrima $mp): array
    {
        return ['estado' => $this->estadoStock($mp), 'stock' => (float) $mp->stock_actual];
    }

    /**
     * Regla única de estado de stock usada por UI, filtros y alertas:
     * crítico <= 50% del mínimo, bajo <= 150% del mínimo.
     */
    public function estadoStock(MateriaPrima $mp): string
    {
        $minimo = (float) $mp->stock_minimo;
        $actual = (float) $mp->stock_actual;

        if ($minimo <= 0) {
            return $actual <= 0 ? 'critico' : 'optimo';
        }

        if ($actual <= 0 || $actual <= $minimo * 0.5) {
            return 'critico';
        }

        if ($actual <= $minimo * 1.5) {
            return 'bajo';
        }

        return 'optimo';
    }

    /**
     * @return array{criticos: int, bajos: int, total: int, materias: array<int, array{id: int, nombre: string, stock_actual: float, stock_minimo: float, unidad_medida: string, estado: string}>}
     */
    public function alertas(): array
    {
        $materias = MateriaPrima::orderBy('nombre')->get();

        $alerta = $materias
            ->map(fn (MateriaPrima $mp) => [
                'id' => $mp->id,
                'nombre' => $mp->nombre,
                'stock_actual' => (float) $mp->stock_actual,
                'stock_minimo' => (float) $mp->stock_minimo,
                'unidad_medida' => $mp->unidad_medida,
                'estado' => $this->estadoStock($mp),
            ])
            ->filter(fn (array $mp) => $mp['estado'] !== 'optimo')
            ->values();

        return [
            'criticos' => $alerta->where('estado', 'critico')->count(),
            'bajos' => $alerta->where('estado', 'bajo')->count(),
            'total' => $materias->count(),
            'materias' => $alerta->all(),
        ];
    }

    /**
     * Descuenta la materia prima consumida por cada línea de la comanda que
     * todavía no generó su salida. Es idempotente por línea.
     *
     * No bloquea la operación por falta de stock: devuelve los faltantes para
     * que la UI advierta.
     *
     * @return array<int, array{materia_prima: string, requerido: float, disponible: float}>
     */
    public function descontarPorComanda(Comanda $comanda): array
    {
        // Comandas descontadas antes de existir `comanda_detalle_id`: su salida
        // no se puede asociar a una línea. Se respeta el descuento ya hecho.
        if ($this->tieneSalidasSinDetalle($comanda)) {
            return [];
        }

        $faltantes = [];

        foreach ($comanda->comandaDetalles()->with('producto.receta')->get() as $detalle) {
            $faltantes = array_merge($faltantes, $this->descontarDetalle($detalle));
        }

        return $faltantes;
    }

    /**
     * @return array<int, array{materia_prima: string, requerido: float, disponible: float}>
     */
    public function descontarDetalle(ComandaDetalle $detalle): array
    {
        $consumo = $this->consumoPorDetalle($detalle);

        if ($consumo === []) {
            return [];
        }

        $yaDescontado = MovimientoInventario::where('comanda_detalle_id', $detalle->id)
            ->where('tipo_movimiento', 'salida')
            ->exists();

        if ($yaDescontado) {
            return [];
        }

        return $this->aplicarConsumo($detalle, $consumo);
    }

    /**
     * Reconcilia el consumo de una línea con su cantidad actual (usado al
     * editar una comanda cuyo stock ya fue descontado).
     */
    public function sincronizarDetalle(ComandaDetalle $detalle): void
    {
        if ($this->tieneSalidasSinDetalle($detalle->comanda)) {
            return;
        }

        $deseado = $this->consumoPorDetalle($detalle);

        $existentes = MovimientoInventario::where('comanda_detalle_id', $detalle->id)
            ->where('tipo_movimiento', 'salida')
            ->get()
            ->keyBy('materia_prima_id');

        $ids = array_unique(array_merge(
            array_keys($deseado),
            $existentes->keys()->map(fn ($id) => (int) $id)->all()
        ));

        foreach ($ids as $materiaPrimaId) {
            $actual = (float) ($existentes[$materiaPrimaId]->cantidad_movimiento ?? 0);
            $nuevo = (float) ($deseado[$materiaPrimaId]['cantidad'] ?? 0);
            $delta = round($nuevo - $actual, 4);

            if (abs($delta) < 0.00005) {
                continue;
            }

            $materia = MateriaPrima::lockForUpdate()->find($materiaPrimaId);

            if (! $materia) {
                continue;
            }

            $costo = (float) ($deseado[$materiaPrimaId]['costo'] ?? $existentes[$materiaPrimaId]->costo_unitario);

            if ($delta > 0) {
                $materia->decrement('stock_actual', $delta);

                if (isset($existentes[$materiaPrimaId])) {
                    $existentes[$materiaPrimaId]->update([
                        'cantidad_movimiento' => round($actual + $delta, 4),
                        'costo_unitario' => $costo,
                    ]);
                } else {
                    $this->registrarSalida($detalle, $materia, $delta, $costo);
                }
            } else {
                $devuelto = abs($delta);
                $materia->increment('stock_actual', $devuelto);

                $this->registrarEntrada($detalle, $materia, $devuelto, $costo, 'Ajuste por edición de comanda');

                $restante = round($actual - $devuelto, 4);

                if ($restante <= 0.00005) {
                    $existentes[$materiaPrimaId]->delete();
                } else {
                    $existentes[$materiaPrimaId]->update(['cantidad_movimiento' => $restante]);
                }
            }

            $materia->update(['ultima_actualizacion' => now()]);
        }
    }

    /**
     * Devuelve al stock el consumo de una línea que se quitó de la comanda.
     */
    public function revertirDetalle(ComandaDetalle $detalle): void
    {
        $salidas = MovimientoInventario::where('comanda_detalle_id', $detalle->id)
            ->where('tipo_movimiento', 'salida')
            ->get();

        foreach ($salidas as $salida) {
            $materia = MateriaPrima::lockForUpdate()->find($salida->materia_prima_id);

            if (! $materia) {
                continue;
            }

            $materia->increment('stock_actual', (float) $salida->cantidad_movimiento);
            $materia->update(['ultima_actualizacion' => now()]);

            $this->registrarEntrada(
                $detalle,
                $materia,
                (float) $salida->cantidad_movimiento,
                (float) $salida->costo_unitario,
                'Reversión por edición de comanda'
            );

            $salida->delete();
        }
    }

    /**
     * Devuelve al stock el consumo de una comanda anulada.
     */
    public function revertirPorComanda(Comanda $comanda): void
    {
        foreach ($comanda->comandaDetalles()->get() as $detalle) {
            $this->revertirDetalle($detalle);
        }

        // Salidas legadas sin línea asociada.
        $legadas = MovimientoInventario::where('comanda_id', $comanda->id)
            ->where('tipo_movimiento', 'salida')
            ->get();

        foreach ($legadas as $salida) {
            $materia = MateriaPrima::lockForUpdate()->find($salida->materia_prima_id);

            if (! $materia) {
                continue;
            }

            $materia->increment('stock_actual', (float) $salida->cantidad_movimiento);
            $materia->update(['ultima_actualizacion' => now()]);

            MovimientoInventario::create([
                'comanda_id' => $comanda->id,
                'materia_prima_id' => $materia->id,
                'fecha_movimiento' => now(),
                'costo_unitario' => $salida->costo_unitario,
                'cantidad_movimiento' => $salida->cantidad_movimiento,
                'tipo_movimiento' => 'entrada',
                'nota' => 'Reversión por anulación de comanda #'.$comanda->numero_correlativo_diario,
            ]);

            $salida->delete();
        }
    }

    public function stockDescontado(Comanda $comanda): bool
    {
        return MovimientoInventario::where('comanda_id', $comanda->id)
            ->where('tipo_movimiento', 'salida')
            ->exists();
    }

    /**
     * Indica si el consumo se puede ajustar por línea. Las comandas con
     * salidas legadas (sin `comanda_detalle_id`) se descontaron a nivel
     * comanda y no admiten reconciliación por línea.
     */
    public function puedeReconciliarPorDetalle(Comanda $comanda): bool
    {
        return $this->stockDescontado($comanda) && ! $this->tieneSalidasSinDetalle($comanda);
    }

    private function tieneSalidasSinDetalle(Comanda $comanda): bool
    {
        return MovimientoInventario::where('comanda_id', $comanda->id)
            ->where('tipo_movimiento', 'salida')
            ->whereNull('comanda_detalle_id')
            ->exists();
    }

    /**
     * @param  array<int, array{cantidad: float, costo: float}>  $consumo
     * @return array<int, array{materia_prima: string, requerido: float, disponible: float}>
     */
    private function aplicarConsumo(ComandaDetalle $detalle, array $consumo): array
    {
        $faltantes = [];

        foreach ($consumo as $materiaPrimaId => $datos) {
            $materia = MateriaPrima::lockForUpdate()->find($materiaPrimaId);

            if (! $materia) {
                continue;
            }

            $requerido = round($datos['cantidad'], 4);
            $disponible = (float) $materia->stock_actual;

            if ($disponible < $requerido) {
                $faltantes[] = [
                    'materia_prima' => $materia->nombre,
                    'requerido' => $requerido,
                    'disponible' => $disponible,
                ];
            }

            $materia->decrement('stock_actual', $requerido);
            $materia->update(['ultima_actualizacion' => now()]);

            $this->registrarSalida($detalle, $materia, $requerido, (float) $datos['costo']);
        }

        return $faltantes;
    }

    private function registrarSalida(ComandaDetalle $detalle, MateriaPrima $materia, float $cantidad, float $costo): void
    {
        MovimientoInventario::create([
            'comanda_id' => $detalle->comanda_id,
            'comanda_detalle_id' => $detalle->id,
            'materia_prima_id' => $materia->id,
            'fecha_movimiento' => now(),
            'costo_unitario' => $costo,
            'cantidad_movimiento' => $cantidad,
            'tipo_movimiento' => 'salida',
            'nota' => 'Consumo comanda #'.$detalle->comanda->numero_correlativo_diario,
        ]);
    }

    private function registrarEntrada(ComandaDetalle $detalle, MateriaPrima $materia, float $cantidad, float $costo, string $nota): void
    {
        MovimientoInventario::create([
            'comanda_id' => $detalle->comanda_id,
            'comanda_detalle_id' => $detalle->id,
            'materia_prima_id' => $materia->id,
            'fecha_movimiento' => now(),
            'costo_unitario' => $costo,
            'cantidad_movimiento' => $cantidad,
            'tipo_movimiento' => 'entrada',
            'nota' => $nota.' #'.$detalle->comanda->numero_correlativo_diario,
        ]);
    }

    /**
     * @return array<int, array{cantidad: float, costo: float}>
     */
    public function consumoPorDetalle(ComandaDetalle $detalle): array
    {
        $detalle->loadMissing('producto.receta');

        $receta = $detalle->producto?->receta;

        if (! $receta) {
            return [];
        }

        $consumo = [];

        $this->acumularReceta($receta, (float) $detalle->cantidad, $consumo, 0);

        return $consumo;
    }

    /**
     * @return array<int, array{cantidad: float, costo: float}>
     */
    public function consumoPorComanda(Comanda $comanda): array
    {
        $comanda->loadMissing('comandaDetalles.producto.receta');

        $consumo = [];

        foreach ($comanda->comandaDetalles as $detalle) {
            $receta = $detalle->producto?->receta;

            if (! $receta) {
                continue;
            }

            $this->acumularReceta($receta, (float) $detalle->cantidad, $consumo, 0);
        }

        return $consumo;
    }

    /**
     * Expande la receta (incluidas sub-recetas) acumulando cantidades por
     * materia prima.
     *
     * @param  array<int, array{cantidad: float, costo: float}>  $consumo
     */
    private function acumularReceta(Receta $receta, float $multiplicador, array &$consumo, int $profundidad): void
    {
        if ($profundidad > 10) {
            return;
        }

        $lineas = $receta->recetaDetalles()->with(['materiaPrima', 'recetaBase'])->get();

        foreach ($lineas as $linea) {
            $cantidad = (float) $linea->cantidad_requerida * $multiplicador;

            if ($linea->materia_prima_id && $linea->materiaPrima) {
                $id = (int) $linea->materia_prima_id;
                $consumo[$id] ??= ['cantidad' => 0, 'costo' => (float) $linea->materiaPrima->costo_unitario_usd];
                $consumo[$id]['cantidad'] += $cantidad;

                continue;
            }

            if ($linea->receta_base_id && $linea->recetaBase) {
                $this->acumularReceta($linea->recetaBase, $cantidad, $consumo, $profundidad + 1);
            }
        }
    }
}
