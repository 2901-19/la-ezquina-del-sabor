<?php

namespace App\Services;

use App\Models\ComboDetalle;
use App\Models\Producto;
use Illuminate\Support\Facades\DB;

class ComboService
{
    /**
     * El descuento es del combo y se replica en cada línea de `combo_detalles`
     * (el esquema guarda el porcentaje a nivel de detalle).
     */
    public function sincronizar(Producto $combo, array $componentes, float $porcentajeDescuento): void
    {
        DB::transaction(function () use ($combo, $componentes, $porcentajeDescuento) {
            $combo->comboDetalles()->delete();

            foreach ($componentes as $componente) {
                ComboDetalle::create([
                    'combo_producto_id' => $combo->id,
                    'componente_producto_id' => $componente['producto_id'],
                    'cantidad' => $componente['cantidad'],
                    'porcentaje_descuento' => $porcentajeDescuento,
                ]);
            }

            $this->recalcularPrecio($combo);
        });
    }

    public function recalcularPrecio(Producto $combo): float
    {
        $precio = $this->calcularPrecio($combo);
        $combo->update(['precio_usd' => $precio]);

        return $precio;
    }

    public function calcularPrecio(Producto $combo): float
    {
        $detalles = $combo->comboDetalles()->with('componenteProducto')->get();

        $suma = $detalles->sum(
            fn (ComboDetalle $detalle) => $detalle->cantidad * (float) ($detalle->componenteProducto?->precio_usd ?? 0)
        );

        $descuento = $this->descuentoDe($combo);

        return round($suma * (1 - $descuento / 100), 2);
    }

    public function descuentoDe(Producto $combo): float
    {
        return (float) ($combo->comboDetalles()->value('porcentaje_descuento') ?? 0);
    }

    public function sumaComponentes(Producto $combo): float
    {
        return round($combo->comboDetalles()->with('componenteProducto')->get()->sum(
            fn (ComboDetalle $detalle) => $detalle->cantidad * (float) ($detalle->componenteProducto?->precio_usd ?? 0)
        ), 2);
    }

    /**
     * Recalcula el precio de los combos que usan el producto indicado.
     */
    public function recalcularCombosConComponente(Producto $producto): void
    {
        Producto::where('es_combo', true)
            ->whereHas('comboDetalles', fn ($query) => $query->where('componente_producto_id', $producto->id))
            ->get()
            ->each(fn (Producto $combo) => $this->recalcularPrecio($combo));
    }
}
