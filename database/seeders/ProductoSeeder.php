<?php

namespace Database\Seeders;

use App\Models\Categoria;
use App\Models\ComboDetalle;
use App\Models\Producto;
use App\Models\Receta;
use App\Services\ComboService;
use Illuminate\Database\Seeder;

class ProductoSeeder extends Seeder
{
    public function run(): void
    {
        $categoria = fn (string $nombre) => Categoria::where('nombre', $nombre)->firstOrFail()->id;
        $receta = fn (string $nombre) => Receta::where('nombre', $nombre)->firstOrFail();

        $productos = [
            ['categoria' => 'Hamburguesas',    'receta' => 'Receta Hamburguesa Esquina', 'nombre' => 'Hamburguesa Esquina',   'tipo_precio' => 'margen',   'margen_ganancia' => 35.00, 'precio_usd' => 0],
            ['categoria' => 'Perros calientes', 'receta' => 'Receta Perro Caliente',      'nombre' => 'Perro Caliente',        'tipo_precio' => 'margen',   'margen_ganancia' => 30.00, 'precio_usd' => 0],
            ['categoria' => 'Arepas',          'receta' => 'Receta Arepa Dominó',        'nombre' => 'Arepa Dominó',          'tipo_precio' => 'margen',   'margen_ganancia' => 32.00, 'precio_usd' => 0],
            ['categoria' => 'Arepas',          'receta' => 'Receta Arepa Reina Pepiada', 'nombre' => 'Arepa Reina Pepiada',   'tipo_precio' => 'margen',   'margen_ganancia' => 28.00, 'precio_usd' => 0],
            ['categoria' => 'Extras',          'receta' => 'Receta Papas Fritas',        'nombre' => 'Papas Fritas Extra',    'tipo_precio' => 'margen',   'margen_ganancia' => 25.00, 'precio_usd' => 0],
            ['categoria' => 'Bebidas',         'receta' => 'Receta Refresco',            'nombre' => 'Refresco 500ml',        'tipo_precio' => 'definido', 'margen_ganancia' => null,  'precio_usd' => 1.25],
            ['categoria' => 'Bebidas',         'receta' => 'Receta Jugo Natural',        'nombre' => 'Jugo Natural',          'tipo_precio' => 'definido', 'margen_ganancia' => null,  'precio_usd' => 1.75],
            ['categoria' => 'Hamburguesas',    'receta' => 'Receta Hamburguesa Especial', 'nombre' => 'Hamburguesa Especial', 'tipo_precio' => 'margen',   'margen_ganancia' => 40.00, 'precio_usd' => 0],
            ['categoria' => 'Extras',          'receta' => 'Receta Tocineta Extra',      'nombre' => 'Tocineta Extra',        'tipo_precio' => 'definido', 'margen_ganancia' => null,  'precio_usd' => 1.50],
            ['categoria' => 'Arepas',          'receta' => 'Receta Arepa Dominó Especial', 'nombre' => 'Arepa Dominó Especial', 'tipo_precio' => 'margen', 'margen_ganancia' => 30.00, 'precio_usd' => 0],
        ];

        foreach ($productos as $p) {
            $recetaModel = $receta($p['receta']);
            $costo = $recetaModel->costo_total_usd;
            $precio = $p['tipo_precio'] === 'margen'
                ? round($costo + ($costo * $p['margen_ganancia'] / 100), 2)
                : $p['precio_usd'];

            Producto::updateOrCreate(
                ['nombre' => $p['nombre']],
                [
                    'categoria_id' => $categoria($p['categoria']),
                    'receta_id' => $recetaModel->id,
                    'indexar_costo_receta' => $p['tipo_precio'] === 'margen',
                    'tipo_precio' => $p['tipo_precio'],
                    'costo_usd' => $p['tipo_precio'] === 'margen' ? $costo : null,
                    'margen_ganancia' => $p['margen_ganancia'],
                    'precio_usd' => $precio,
                    'es_combo' => false,
                    'activo' => true,
                ]
            );
        }

        $combo = Producto::updateOrCreate(
            ['nombre' => 'Combo Esquina'],
            [
                'categoria_id' => $categoria('Combos'),
                'receta_id' => null,
                'indexar_costo_receta' => false,
                'tipo_precio' => 'definido',
                'costo_usd' => null,
                'margen_ganancia' => null,
                'precio_usd' => 8.00,
                'es_combo' => true,
                'activo' => true,
            ]
        );

        $componentes = ['Hamburguesa Esquina', 'Papas Fritas Extra', 'Refresco 500ml'];

        foreach ($componentes as $nombreComponente) {
            $componente = Producto::where('nombre', $nombreComponente)->firstOrFail();

            ComboDetalle::updateOrCreate(
                [
                    'combo_producto_id' => $combo->id,
                    'componente_producto_id' => $componente->id,
                ],
                ['cantidad' => 1, 'porcentaje_descuento' => 0]
            );
        }

        app(ComboService::class)->recalcularPrecio($combo);
    }
}
