<?php

namespace Tests\Feature;

use App\Models\Comanda;
use App\Models\Jornada;
use App\Models\Role;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_las_ventas_del_dia_solo_cuentan_comandas_cerradas_de_hoy(): void
    {
        $rol = Role::create(['nombre' => 'Admin', 'descripcion' => 'Admin']);
        $usuario = Usuario::create([
            'rol_id' => $rol->id,
            'username' => 'admin',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Admin',
            'activo' => true,
        ]);

        $jornada = Jornada::create([
            'usuario_apertura_id' => $usuario->id,
            'fecha_apertura' => now(),
            'tasa_bcv_apertura' => 818,
            'monto_inicial' => 100,
            'estado' => 'abierta',
        ]);

        $base = [
            'jornada_id' => $jornada->id,
            'usuario_id' => $usuario->id,
            'tasa_bcv_aplicada' => 818,
        ];

        Comanda::create($base + [
            'numero_correlativo_diario' => 1,
            'estado_comanda' => 'cerrada',
            'total_usd' => 10.50,
            'fecha_creacion' => now(),
        ]);

        Comanda::create($base + [
            'numero_correlativo_diario' => 2,
            'estado_comanda' => 'cerrada',
            'total_usd' => 99,
            'fecha_creacion' => now()->subDay(),
        ]);

        Comanda::create($base + [
            'numero_correlativo_diario' => 3,
            'estado_comanda' => 'cobrar',
            'total_usd' => 7,
            'fecha_creacion' => now(),
        ]);

        $this->actingAs($usuario)
            ->get('/dashboard')
            ->assertStatus(200)
            ->assertViewHas('ventasHoy', fn ($valor) => (float) $valor === 10.50)
            ->assertViewHas('pedidosHoy', 2);
    }
}
