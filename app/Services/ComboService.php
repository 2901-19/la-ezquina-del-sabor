<?php

namespace App\Services;

use App\Models\ComboDetalle;
use App\Models\Producto;
use Illuminate\Support\Facades\DB;

class ComboService
{
    /**
     * El descuento vive en el combo (producto) y aplica al precio final, no a
     * cada componente.
     */
    public function sincronizar(Producto $combo, array $componentes, string $tipoDescuento = 'porcentaje', float $valorDescuento = 0): void
    {
        DB::transaction(function () use ($combo, $componentes, $tipoDescuento, $valorDescuento) {
            $combo->update([
                'tipo_descuento' => $tipoDescuento,
                'valor_descuento' => $valorDescuento,
            ]);

            $combo->comboDetalles()->delete();

            foreach ($componentes as $componente) {
                ComboDetalle::create([
                    'combo_producto_id' => $combo->id,
                    'componente_producto_id' => $componente['producto_id'],
                    'cantidad' => $componente['cantidad'],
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
        $suma = $this->sumaComponentes($combo);
        $montoDescuento = $this->montoDescuento($suma, $combo);

        return round(max(0, $suma - $montoDescuento), 2);
    }

    public function montoDescuento(float $suma, Producto $combo): float
    {
        $valor = (float) ($combo->valor_descuento ?? 0);

        if ($combo->tipo_descuento === 'monto') {
            return round(min($valor, $suma), 2);
        }

        return round($suma * ($valor / 100), 2);
    }

    /**
     * @return array{tipo: string, valor: float}
     */
    public function descuentoDe(Producto $combo): array
    {
        return [
            'tipo' => (string) ($combo->tipo_descuento ?? 'porcentaje'),
            'valor' => (float) ($combo->valor_descuento ?? 0),
        ];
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
