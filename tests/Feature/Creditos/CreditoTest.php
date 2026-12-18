<?php

namespace Tests\Feature\Creditos;

use App\Models\Cliente;
use App\Models\Comanda;
use App\Models\Configuracion;
use App\Models\Credito;
use App\Models\Jornada;
use App\Models\Permiso;
use App\Models\Role;
use App\Models\Usuario;
use App\Services\CreditoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreditoTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $user;

    private Cliente $cliente;

    private Comanda $comanda;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::create(['nombre' => 'Admin', 'descripcion' => 'Admin']);
        $permiso = Permiso::create([
            'codigo' => 'gestionar_creditos',
            'descripcion' => 'Gestionar créditos',
            'modulo' => 'Créditos',
        ]);
        $role->permisos()->sync([$permiso->id]);

        $this->user = Usuario::create([
            'rol_id' => $role->id,
            'username' => 'admin',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Admin',
            'activo' => true,
        ]);

        Configuracion::guardar('tasa_bcv', 500);

        $jornada = Jornada::create([
            'usuario_apertura_id' => $this->user->id,
            'fecha_apertura' => now(),
            'tasa_bcv_apertura' => 500,
            'monto_inicial' => 0,
            'estado' => 'abierta',
        ]);

        $this->cliente = Cliente::create(['nombre' => 'Ana Ríos', 'telefono' => '0424-5551234']);

        $this->comanda = Comanda::create([
            'jornada_id' => $jornada->id,
            'usuario_id' => $this->user->id,
            'cliente_id' => $this->cliente->id,
            'numero_correlativo' => 1,
            'numero_correlativo_diario' => 1,
            'estado_comanda' => 'cobrar',
            'tasa_bcv_aplicada' => 500,
            'subtotal_usd' => 10,
            'total_usd' => 10,
            'fecha_creacion' => now(),
        ]);
    }

    private function crearCredito(float $monto = 10): Credito
    {
        return app(CreditoService::class)->crearCredito([
            'comanda_id' => $this->comanda->id,
            'cliente_id' => $this->cliente->id,
            'monto_total_usd' => $monto,
        ]);
    }

    public function test_abono_parcial_deja_el_credito_en_parcial(): void
    {
        $credito = $this->crearCredito(10);

        $this->actingAs($this->user)
            ->postJson("/creditos/{$credito->id}/abonos", ['monto_usd' => 4, 'metodo_pago' => 'efectivo'])
            ->assertStatus(200)
            ->assertJsonPath('data.estado', 'parcial')
            ->assertJsonPath('data.saldo_pendiente_usd', 6);

        $this->assertDatabaseHas('abonos_credito', [
            'credito_id' => $credito->id,
            'monto_usd' => 4,
            'metodo_pago' => 'efectivo',
        ]);
    }

    public function test_abono_total_marca_el_credito_como_pagado(): void
    {
        $credito = $this->crearCredito(10);

        $this->actingAs($this->user)
            ->postJson("/creditos/{$credito->id}/abonos", ['monto_usd' => 10, 'metodo_pago' => 'punto'])
            ->assertStatus(200)
            ->assertJsonPath('data.estado', 'pagado')
            ->assertJsonPath('data.saldo_pendiente_usd', 0);

        $this->assertSame('pagado', $credito->fresh()->estado);
    }

    public function test_abono_mayor_al_saldo_es_rechazado(): void
    {
        $credito = $this->crearCredito(10);

        $this->actingAs($this->user)
            ->postJson("/creditos/{$credito->id}/abonos", ['monto_usd' => 15, 'metodo_pago' => 'efectivo'])
            ->assertStatus(422);

        $this->assertEqualsWithDelta(10.0, (float) $credito->fresh()->saldo_pendiente_usd, 0.001);
    }

    public function test_no_se_puede_abonar_un_credito_pagado(): void
    {
        $credito = $this->crearCredito(10);
        app(CreditoService::class)->registrarAbono($credito, 10, 'efectivo', 500);

        $this->actingAs($this->user)
            ->postJson("/creditos/{$credito->id}/abonos", ['monto_usd' => 1, 'metodo_pago' => 'efectivo'])
            ->assertStatus(422);
    }

    public function test_el_abono_calcula_bolivares_con_la_tasa(): void
    {
        $credito = $this->crearCredito(10);

        $this->actingAs($this->user)
            ->postJson("/creditos/{$credito->id}/abonos", ['monto_usd' => 2, 'metodo_pago' => 'efectivo'])
            ->assertStatus(200);

        $this->assertDatabaseHas('abonos_credito', [
            'credito_id' => $credito->id,
            'monto_usd' => 2,
            'monto_ve' => 1000,
        ]);
    }

    public function test_show_devuelve_los_abonos(): void
    {
        $credito = $this->crearCredito(10);
        app(CreditoService::class)->registrarAbono($credito, 3, 'efectivo', 500);

        $this->actingAs($this->user)
            ->getJson("/creditos/{$credito->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.cliente.nombre', 'Ana Ríos')
            ->assertJsonCount(1, 'data.abonos');
    }

    public function test_data_filtra_por_estado_y_devuelve_resumen(): void
    {
        $credito = $this->crearCredito(10);
        app(CreditoService::class)->registrarAbono($credito, 10, 'efectivo', 500);

        $this->actingAs($this->user)
            ->getJson('/creditos/data?estado=parcial')
            ->assertStatus(200)
            ->assertJsonPath('recordsTotal', 0)
            ->assertJsonPath('resumen.pendientes', 0);

        $this->actingAs($this->user)
            ->getJson('/creditos/data?estado=pagado')
            ->assertStatus(200)
            ->assertJsonPath('recordsTotal', 1);
    }

    public function test_creditos_requieren_permiso(): void
    {
        $role = Role::create(['nombre' => 'Sin permisos', 'descripcion' => 'Nada']);
        $usuario = Usuario::create([
            'rol_id' => $role->id,
            'username' => 'nadie',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Nadie',
            'activo' => true,
        ]);
        $credito = $this->crearCredito(10);

        $this->actingAs($usuario)->getJson('/creditos/data')->assertStatus(403);
        $this->actingAs($usuario)
            ->postJson("/creditos/{$credito->id}/abonos", ['monto_usd' => 1, 'metodo_pago' => 'efectivo'])
            ->assertStatus(403);
    }
}
