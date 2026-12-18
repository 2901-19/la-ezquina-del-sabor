<?php

namespace Database\Seeders;

use App\Models\AbonoCredito;
use App\Models\Credito;
use Illuminate\Database\Seeder;

class AbonoCreditoSeeder extends Seeder
{
    public function run(): void
    {
        if (AbonoCredito::query()->exists()) {
            return;
        }

        $creditos = Credito::where('estado', 'parcial')->get();
        $metodos = ['efectivo', 'transferencia', 'punto'];

        foreach ($creditos as $credito) {
            $montoAbono = $credito->monto_total_usd * 0.3;
            AbonoCredito::create([
                'credito_id' => $credito->id,
                'metodo_pago' => $metodos[array_rand($metodos)],
                'monto_usd' => round($montoAbono, 2),
                'monto_ve' => round($montoAbono * (float) config('negocio.tasa_bcv_fallback'), 2),
                'tasa_bcv_aplicada' => (float) config('negocio.tasa_bcv_fallback'),
            ]);
        }
    }
}
