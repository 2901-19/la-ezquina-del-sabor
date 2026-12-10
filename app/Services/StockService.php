<?php

namespace App\Services;

use App\Models\Comanda;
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
     * Descuenta la materia prima consumida por las recetas de la comanda y
     * registra los movimientos de inventario.
     *
     * Es idempotente: si la comanda ya generó salidas, no vuelve a descontar.
     * No bloquea la operación por falta de stock: devuelve los faltantes para
     * que la UI advierta.
     *
     * @return array<int, array{materia_prima: string, requerido: float, disponible: float}>
     */
    public function descontarPorComanda(Comanda $comanda): array
    {
        $yaDescontado = MovimientoInventario::where('comanda_id', $comanda->id)
            ->where('tipo_movimiento', 'salida')
            ->exists();

        if ($yaDescontado) {
            return [];
        }

        $consumo = $this->consumoPorComanda($comanda);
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

            MovimientoInventario::create([
                'comanda_id' => $comanda->id,
                'materia_prima_id' => $materia->id,
                'fecha_movimiento' => now(),
                'costo_unitario' => $datos['costo'],
                'cantidad_movimiento' => $requerido,
                'tipo_movimiento' => 'salida',
                'nota' => 'Consumo comanda #'.$comanda->numero_correlativo_diario,
            ]);
        }

        return $faltantes;
    }

    /**
     * Devuelve al stock el consumo de una comanda anulada. Elimina las
     * salidas de esa comanda y registra la entrada de reversión.
     */
    public function revertirPorComanda(Comanda $comanda): void
    {
        $salidas = MovimientoInventario::where('comanda_id', $comanda->id)
            ->where('tipo_movimiento', 'salida')
            ->get();

        foreach ($salidas as $salida) {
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
