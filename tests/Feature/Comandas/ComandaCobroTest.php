<?php

namespace Tests\Feature\Comandas;

use App\Models\Cliente;
use App\Models\Comanda;
use App\Models\Configuracion;
use App\Models\Credito;
use App\Models\Jornada;
use App\Models\MateriaPrima;
use App\Models\Pago;
use App\Models\Permiso;
use App\Models\Producto;
use App\Models\Receta;
use App\Models\RecetaDetalle;
use App\Models\Role;
use App\Models\Usuario;
use App\Services\ComandaService;
use App\Services\PagoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ComandaCobroTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $user;

    private Jornada $jornada;

    private Producto $producto;

    private Cliente $cliente;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::create(['nombre' => 'Recepcionista', 'descripcion' => 'Recepción']);
        $codigos = ['crear_comanda', 'editar_comanda', 'marcar_entrega', 'cobrar'];
        $permisos = collect($codigos)->map(fn (string $codigo) => Permiso::create([
            'codigo' => $codigo,
            'descripcion' => $codigo,
            'modulo' => 'Comandas',
        ]));
        $role->permisos()->sync($permisos->pluck('id')->all());

        $this->user = Usuario::create([
            'rol_id' => $role->id,
            'username' => 'recepcion',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Recepción',
            'activo' => true,
        ]);

        $this->jornada = Jornada::create([
            'usuario_apertura_id' => $this->user->id,
            'fecha_apertura' => now(),
            'tasa_bcv_apertura' => 818.00,
            'monto_inicial' => 100,
            'estado' => 'abierta',
        ]);

        $this->producto = Producto::create([
            'nombre' => 'Hamburguesa',
            'tipo_precio' => 'definido',
            'precio_usd' => 10.00,
            'es_combo' => false,
            'activo' => true,
        ]);

        $this->cliente = Cliente::create(['nombre' => 'Ana Ríos', 'telefono' => '0424-5551234']);
    }

    private function crearComanda(bool $conCliente = false): Comanda
    {
        $payload = [
            'lineas' => [
                ['producto_id' => $this->producto->id, 'cantidad' => 1, 'tipo_entrega' => 'comer_aqui'],
            ],
        ];

        if ($conCliente) {
            $payload['cliente_id'] = $this->cliente->id;
        } else {
            $payload['nombre_cliente_temporal'] = 'Mesa 1';
        }

        $this->actingAs($this->user)->postJson('/comandas', $payload)->assertStatus(200);

        return Comanda::latest('id')->firstOrFail();
    }

    private function entregar(Comanda $comanda): void
    {
        $comanda->comandaDetalles()->update(['entregado' => true, 'fecha_entrega' => now()]);
    }

    private function entregarPorServicio(Comanda $comanda): void
    {
        foreach ($comanda->comandaDetalles()->get() as $linea) {
            app(ComandaService::class)->marcarLineaEntregada($comanda->fresh(), $linea);
        }
    }

    private function cobrar(Comanda $comanda, string $metodo = 'efectivo', float $monto = 10.00)
    {
        return $this->actingAs($this->user)->postJson("/comandas/{$comanda->id}/cobrar", [
            'pagos' => [['metodo_pago' => $metodo, 'monto_usd' => $monto]],
        ]);
    }

    public function test_cobro_completo_cierra_la_comanda_entregada(): void
    {
        $comanda = $this->crearComanda();
        $this->entregar($comanda);

        $this->cobrar($comanda)
            ->assertStatus(200)
            ->assertJsonPath('data.estado', 'cerrada');

        $pago = Pago::where('comanda_id', $comanda->id)->firstOrFail();
        $this->assertEqualsWithDelta(10.0, (float) $pago->monto_usd, 0.001);
        $this->assertEqualsWithDelta(8180.0, (float) $pago->monto_ve, 0.001);
    }

    public function test_cobro_parcial_de_comanda_entregada_la_deja_cerrada_con_saldo(): void
    {
        $comanda = $this->crearComanda();
        $this->entregar($comanda);

        $this->cobrar($comanda, 'efectivo', 4.00)
            ->assertStatus(200)
            ->assertJsonPath('data.estado', 'cerrada');

        $this->cobrar($comanda, 'transferencia', 6.00)
            ->assertStatus(200)
            ->assertJsonPath('data.estado', 'cerrada');

        $this->assertSame(2, Pago::where('comanda_id', $comanda->id)->count());
    }

    public function test_entregar_todos_los_items_cierra_la_comanda_sin_pagar(): void
    {
        $comanda = $this->crearComanda();
        $this->entregarPorServicio($comanda);

        $this->assertSame('cerrada', $comanda->fresh()->estado_comanda);
        $this->assertSame(0, Pago::where('comanda_id', $comanda->id)->count());
    }

    public function test_cobrar_comanda_cerrada_con_saldo_pendiente(): void
    {
        $comanda = $this->crearComanda();
        $this->entregarPorServicio($comanda);

        $this->assertSame('cerrada', $comanda->fresh()->estado_comanda);

        $this->cobrar($comanda)
            ->assertStatus(200)
            ->assertJsonPath('data.estado', 'cerrada');

        $this->assertEqualsWithDelta(0.0, app(PagoService::class)->saldoPendiente($comanda->fresh()), 0.001);
    }

    public function test_acciones_del_listado_siguen_el_saldo_y_el_estado(): void
    {
        $comanda = $this->crearComanda();

        $acciones = fn () => (string) $this->actingAs($this->user)
            ->getJson('/comandas/data')
            ->assertStatus(200)
            ->json('data.0.acciones');

        $this->assertStringContainsString('cobrar-comanda', $acciones());
        $this->assertStringContainsString('editar-comanda', $acciones());

        $this->cobrar($comanda)->assertStatus(200);
        $this->assertStringNotContainsString('cobrar-comanda', $acciones());
        $this->assertStringContainsString('editar-comanda', $acciones());

        $this->entregarPorServicio($comanda);
        $this->assertStringNotContainsString('cobrar-comanda', $acciones());
        $this->assertStringNotContainsString('editar-comanda', $acciones());
    }

    public function test_cobrar_sin_entregar_no_cierra_la_comanda(): void
    {
        $comanda = $this->crearComanda();

        $this->cobrar($comanda)
            ->assertStatus(200)
            ->assertJsonPath('data.estado', 'cobrar');

        $this->assertSame('cobrar', $comanda->fresh()->estado_comanda);
    }

    public function test_no_cobra_una_comanda_sin_saldo(): void
    {
        $comanda = $this->crearComanda();
        $this->entregar($comanda);
        $this->cobrar($comanda)->assertStatus(200);

        $this->cobrar($comanda)
            ->assertStatus(422)
            ->assertJsonValidationErrors('pagos');
    }

    public function test_credito_requiere_cliente_registrado(): void
    {
        $comanda = $this->crearComanda();

        $this->cobrar($comanda, 'credito')
            ->assertStatus(422)
            ->assertJsonValidationErrors('pagos');
    }

    public function test_credito_crea_la_deuda_del_cliente(): void
    {
        $comanda = $this->crearComanda(true);
        $this->entregar($comanda);

        $this->cobrar($comanda, 'credito')
            ->assertStatus(200)
            ->assertJsonPath('data.estado', 'cerrada');

        $credito = Credito::where('comanda_id', $comanda->id)->firstOrFail();
        $this->assertSame($this->cliente->id, $credito->cliente_id);
        $this->assertEqualsWithDelta(10.0, (float) $credito->monto_total_usd, 0.001);
        $this->assertEqualsWithDelta(10.0, (float) $credito->saldo_pendiente_usd, 0.001);
        $this->assertSame('pendiente', $credito->estado);
    }

    public function test_cobrar_descuenta_stock_pendiente(): void
    {
        $carne = MateriaPrima::create([
            'nombre' => 'Carne molida',
            'unidad_medida' => 'kg',
            'stock_actual' => 5,
            'stock_minimo' => 1,
            'costo_unitario_usd' => 4.00,
        ]);
        $receta = Receta::create(['nombre' => 'Receta Hamburguesa', 'descripcion' => 'Carne']);
        RecetaDetalle::create(['receta_id' => $receta->id, 'materia_prima_id' => $carne->id, 'cantidad_requerida' => 0.5]);
        $receta->recalcularCosto();

        $this->producto->update(['receta_id' => $receta->id]);

        $comanda = $this->crearComanda();
        $this->entregar($comanda);
        $this->cobrar($comanda)->assertStatus(200);

        $this->assertEqualsWithDelta(4.5, (float) $carne->fresh()->stock_actual, 0.0001);
    }

    public function test_monto_en_bolivares_usa_la_tasa_de_la_comanda(): void
    {
        $comanda = $this->crearComanda();
        $comanda->update(['tasa_bcv_aplicada' => 800.00]);
        Configuracion::guardar('tasa_bcv', '950');

        $this->entregar($comanda);
        $this->cobrar($comanda)->assertStatus(200);

        $pago = Pago::where('comanda_id', $comanda->id)->firstOrFail();
        $this->assertEqualsWithDelta(8000.0, (float) $pago->monto_ve, 0.001);
    }

    public function test_cobrar_requiere_permiso(): void
    {
        $comanda = $this->crearComanda();

        $role = Role::create(['nombre' => 'Sin cobro', 'descripcion' => 'Nada']);
        $usuario = Usuario::create([
            'rol_id' => $role->id,
            'username' => 'nadie',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Nadie',
            'activo' => true,
        ]);

        $this->actingAs($usuario)
            ->postJson("/comandas/{$comanda->id}/cobrar", [
                'pagos' => [['metodo_pago' => 'efectivo', 'monto_usd' => 10]],
            ])
            ->assertStatus(403);
    }

    public function test_data_filtra_por_rango_de_fechas(): void
    {
        $comanda = $this->crearComanda();
        $comanda->update(['fecha_creacion' => now()->subDays(5)]);

        $this->actingAs($this->user)->postJson('/comandas', [
            'nombre_cliente_temporal' => 'Hoy',
            'lineas' => [['producto_id' => $this->producto->id, 'cantidad' => 1, 'tipo_entrega' => 'llevar']],
        ])->assertStatus(200);

        // Fecha explícita para no depender del default de la BD (zona horaria).
        Comanda::latest('id')->firstOrFail()->update(['fecha_creacion' => now()]);

        $this->actingAs($this->user)
            ->getJson('/comandas/data?desde='.now()->toDateString().'&hasta='.now()->toDateString())
            ->assertStatus(200)
            ->assertJsonPath('recordsTotal', 1)
            ->assertJsonPath('data.0.cliente', 'Hoy');

        $this->actingAs($this->user)
            ->getJson('/comandas/data?desde='.now()->subDays(10)->toDateString().'&hasta='.now()->subDays(4)->toDateString())
            ->assertStatus(200)
            ->assertJsonPath('recordsTotal', 1)
            ->assertJsonPath('data.0.cliente', 'Mesa 1');
    }

    public function test_pago_en_efectivo_mayor_al_total_se_registra_por_lo_aplicado(): void
    {
        $comanda = $this->crearComanda();
        $this->entregar($comanda);

        $this->cobrar($comanda, 'efectivo', 20.00)
            ->assertStatus(200)
            ->assertJsonPath('data.estado', 'cerrada');

        $pago = Pago::where('comanda_id', $comanda->id)->firstOrFail();
        $this->assertEqualsWithDelta(10.0, (float) $pago->monto_usd, 0.001);
        $this->assertEqualsWithDelta(0.0, app(PagoService::class)->saldoPendiente($comanda->fresh()), 0.001);
    }

    public function test_pagos_multiples_no_superan_el_saldo(): void
    {
        $comanda = $this->crearComanda();
        $this->entregar($comanda);

        $this->actingAs($this->user)->postJson("/comandas/{$comanda->id}/cobrar", [
            'pagos' => [
                ['metodo_pago' => 'efectivo', 'monto_usd' => 8.00],
                ['metodo_pago' => 'transferencia', 'monto_usd' => 8.00],
            ],
        ])->assertStatus(200)->assertJsonPath('data.estado', 'cerrada');

        $pagos = Pago::where('comanda_id', $comanda->id)->orderBy('id')->get();
        $this->assertEqualsWithDelta(8.0, (float) $pagos[0]->monto_usd, 0.001);
        $this->assertEqualsWithDelta(2.0, (float) $pagos[1]->monto_usd, 0.001);
    }

    public function test_credito_mayor_al_saldo_es_rechazado(): void
    {
        $comanda = $this->crearComanda(true);
        $this->entregar($comanda);

        $this->cobrar($comanda, 'credito', 100.00)
            ->assertStatus(422)
            ->assertJsonValidationErrors('pagos');

        $this->assertSame(0, Pago::where('comanda_id', $comanda->id)->count());
        $this->assertSame(0, Credito::where('comanda_id', $comanda->id)->count());
    }

    public function test_un_get_a_cobrar_redirige_al_listado_con_el_modal(): void
    {
        $comanda = $this->crearComanda();

        $this->actingAs($this->user)
            ->get("/comandas/{$comanda->id}/cobrar")
            ->assertRedirect(route('comandas.pedidos', [
                'comanda' => $comanda->id,
                'cobrar' => 1,
            ]));
    }
}
