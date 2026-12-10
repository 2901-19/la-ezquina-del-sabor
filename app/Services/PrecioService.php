<?php

namespace App\Services;

use App\Models\Configuracion;
use App\Models\Producto;

class PrecioService
{
    /**
     * Margen por defecto (%) configurado en `params_precios.margen_default`.
     */
    public function margenDefault(): float
    {
        $params = json_decode((string) Configuracion::obtener('params_precios', '{"margen_default":30}'), true);

        return (float) ($params['margen_default'] ?? 30);
    }

    public function calcularPrecioMargen(float $costo, float $margen): float
    {
        return $costo + ($costo * ($margen / 100));
    }

    public function calcularPrecioBs(float $precioUsd, float $tasaBcv): float
    {
        return $precioUsd * $tasaBcv;
    }

    public function getPrecio(Producto $producto, float $tasaBcv): array
    {
        if ($producto->tipo_precio === 'margen') {
            $margen = (float) $producto->margen_ganancia;

            if ($margen <= 0) {
                $margen = $this->margenDefault();
            }

            $precioUsd = $this->calcularPrecioMargen((float) $producto->costo_usd, $margen);
        } else {
            $precioUsd = (float) $producto->precio_usd;
        }

        return [
            'precio_usd' => round($precioUsd, 2),
            'precio_bs' => round($this->calcularPrecioBs($precioUsd, $tasaBcv), 2),
            'margen_aplicado' => $producto->tipo_precio === 'margen'
                ? ((float) $producto->margen_ganancia > 0 ? (float) $producto->margen_ganancia : $this->margenDefault())
                : null,
        ];
    }
}
