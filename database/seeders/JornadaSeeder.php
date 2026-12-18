<?php

namespace Database\Seeders;

use App\Models\Jornada;
use App\Models\Usuario;
use Illuminate\Database\Seeder;

class JornadaSeeder extends Seeder
{
    public function run(): void
    {
        if (Jornada::query()->exists()) {
            return;
        }

        $admin = Usuario::where('username', 'admin')->first();
        $recepcion = Usuario::where('username', 'recepcion')->first();
        $tasaHoy = (float) config('negocio.tasa_bcv_fallback');

        // 4 jornadas cerradas
        Jornada::create([
            'usuario_apertura_id' => $admin->id,
            'usuario_cierre_id' => $admin->id,
            'fecha_apertura' => now()->subDays(4)->setTime(8, 0),
            'fecha_cierre' => now()->subDays(4)->setTime(17, 0),
            'tasa_bcv_apertura' => 815.00,
            'tasa_bcv_cierre' => 815.00,
            'monto_inicial' => 100.00,
            'monto_final' => 250.00,
            'estado' => 'cerrada',
        ]);

        Jornada::create([
            'usuario_apertura_id' => $recepcion->id,
            'usuario_cierre_id' => $recepcion->id,
            'fecha_apertura' => now()->subDays(3)->setTime(8, 0),
            'fecha_cierre' => now()->subDays(3)->setTime(17, 30),
            'tasa_bcv_apertura' => 816.00,
            'tasa_bcv_cierre' => 816.00,
            'monto_inicial' => 100.00,
            'monto_final' => 180.00,
            'estado' => 'cerrada',
        ]);

        Jornada::create([
            'usuario_apertura_id' => $admin->id,
            'usuario_cierre_id' => $admin->id,
            'fecha_apertura' => now()->subDays(2)->setTime(8, 0),
            'fecha_cierre' => now()->subDays(2)->setTime(16, 45),
            'tasa_bcv_apertura' => 817.00,
            'tasa_bcv_cierre' => 817.00,
            'monto_inicial' => 100.00,
            'monto_final' => 320.00,
            'estado' => 'cerrada',
        ]);

        Jornada::create([
            'usuario_apertura_id' => $recepcion->id,
            'usuario_cierre_id' => $recepcion->id,
            'fecha_apertura' => now()->subDay()->setTime(8, 0),
            'fecha_cierre' => now()->subDay()->setTime(17, 15),
            'tasa_bcv_apertura' => $tasaHoy,
            'tasa_bcv_cierre' => $tasaHoy,
            'monto_inicial' => 100.00,
            'monto_final' => 275.00,
            'estado' => 'cerrada',
        ]);

        // 1 jornada abierta (hoy)
        Jornada::create([
            'usuario_apertura_id' => $admin->id,
            'usuario_cierre_id' => null,
            'fecha_apertura' => now()->setTime(8, 0),
            'fecha_cierre' => null,
            'tasa_bcv_apertura' => $tasaHoy,
            'tasa_bcv_cierre' => null,
            'monto_inicial' => 100.00,
            'monto_final' => null,
            'estado' => 'abierta',
        ]);
    }
}
