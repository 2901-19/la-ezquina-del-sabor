<?php

namespace Database\Seeders;

use App\Models\Categoria;
use Illuminate\Database\Seeder;

class CategoriaSeeder extends Seeder
{
    public function run(): void
    {
        $categorias = ['Hamburguesas', 'Perros calientes', 'Arepas', 'Combos', 'Bebidas', 'Extras'];

        foreach ($categorias as $nombre) {
            Categoria::updateOrCreate(['nombre' => $nombre], ['activa' => true]);
        }
    }
}
