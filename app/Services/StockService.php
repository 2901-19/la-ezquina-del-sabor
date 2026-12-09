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
        $estado = 'optimo';
        if ($mp->stock_actual <= $mp->stock_minimo * 0.5) {
            $estado = 'critico';
        } elseif ($mp->stock_actual <= $mp->stock_minimo) {
            $estado = 'bajo';
        }

        return ['estado' => $estado, 'stock' => $mp->stock_actual];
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
