<?php

namespace Database\Seeders;

use App\Models\Comanda;
use App\Models\ComandaDetalle;
use App\Models\Producto;
use Illuminate\Database\Seeder;

class ComandaDetalleSeeder extends Seeder
{
    public function run(): void
    {
        if (ComandaDetalle::query()->exists()) {
            return;
        }

        $productos = Producto::where('activo', true)->get();
        $comandas = Comanda::all();
        $notas = [null, 'Comer aquí', 'Llevar', 'Comer aquí, sin cebolla', 'Llevar, sin salsa'];

        foreach ($comandas as $comanda) {
            $numItems = rand(1, 4);
            $totalUsd = 0;

            for ($i = 0; $i < $numItems; $i++) {
                $producto = $productos->random();
                $cantidad = rand(1, 3);
                $precioUnit = $producto->precio_usd;
                $subtotal = $precioUnit * $cantidad;
                $totalUsd += $subtotal;

                ComandaDetalle::create([
                    'comanda_id' => $comanda->id,
                    'producto_id' => $producto->id,
                    'cantidad' => $cantidad,
                    'precio_unitario_usd' => $precioUnit,
                    'entregado' => $comanda->estado_comanda === 'cerrada',
                    'fecha_entrega' => $comanda->estado_comanda === 'cerrada' ? $comanda->fecha_creacion->copy()->addMinutes(rand(15, 60)) : null,
                    'nota_producto' => $notas[array_rand($notas)],
                ]);
            }

            // Update comanda total
            $comanda->update([
                'total_usd' => round($totalUsd, 2),
                'total_ve' => round($totalUsd * $comanda->tasa_bcv_aplicada, 2),
            ]);
        }
    }
}
