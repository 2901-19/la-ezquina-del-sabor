<?php

namespace Database\Seeders;

use App\Models\Compra;
use Illuminate\Database\Seeder;

class CompraSeeder extends Seeder
{
    public function run(): void
    {
        if (Compra::query()->exists()) {
            return;
        }

        $compras = [
            ['fecha_compra' => now()->subDays(4)->startOfDay(), 'total' => 67.50,  'nota' => 'Proveedor Los Andes'],
            ['fecha_compra' => now()->subDays(3)->startOfDay(), 'total' => 45.00,  'nota' => 'Distribuidora Central'],
            ['fecha_compra' => now()->subDays(1)->startOfDay(), 'total' => 92.00,  'nota' => 'Proveedor Los Andes'],
            ['fecha_compra' => now()->subHours(3),              'total' => 38.50,  'nota' => 'Abastos Rapid'],
        ];

        foreach ($compras as $c) {
            Compra::create($c);
        }
    }
}
