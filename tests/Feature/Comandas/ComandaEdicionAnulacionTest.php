<?php

namespace Tests\Feature\Comandas;

use App\Models\Cliente;
use App\Models\Comanda;
use App\Models\Jornada;
use App\Models\MateriaPrima;
use App\Models\MovimientoInventario;
use App\Models\Permiso;
use App\Models\Producto;
use App\Models\Receta;
use App\Models\RecetaDetalle;
use App\Models\Role;
use App\Models\Usuario;
use App\Services\ComandaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ComandaEdicionAnulacionTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $user;

    private Jornada $jornada;

    private Producto $producto;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::create(['nombre' => 'Recepcionista', 'descripcion' => 'Recepción']);
        $permisos = collect(['crear_comanda', 'editar_comanda', 'anular_comanda', 'cobrar', 'marcar_entrega'])
            ->map(fn (string $codigo) => Permiso::create([
                'codigo' => $codigo,
                'descripcion' => $codigo,
                'modulo' => 'Comandas',
            ]));
        $role->permisos()->sync($permisos->pluck('id'));

        $this->user = Usuario::create([
            'rol_id' => $role->id,
            'username' => 'recepcion',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Recepción',
            'activo' => true,
        ]);

        $this->actingAs($this->user);

        $this->jornada = Jornada::create([
            'usuario_apertura_id' => $this->user->id,
            'fecha_apertura' => now(),
            'tasa_bcv_apertura' => 100,
            'monto_inicial' => 0,
            'estado' => 'abierta',
            'ultimo_numero_comanda' => 0,
        ]);

        $this->producto = Producto::create([
            'nombre' => 'Hamburguesa',
            'tipo_precio' => 'definido',
            'precio_usd' => 10,
            'es_combo' => false,
            'activo' => true,
        ]);
    }

    private function crearComanda(int $cantidad = 1, ?Cliente $cliente = null): Comanda
    {
        $data = ['usuario_id' => $this->user->id, 'nombre_cliente_temporal' => 'Mesa 1'];

        if ($cliente) {
            $data['cliente_id'] = $cliente->id;
            unset($data['nombre_cliente_temporal']);
        }

        return app(ComandaService::class)->crearComandaConLineas($data, [
            ['producto_id' => $this->producto->id, 'cantidad' => $cantidad],
        ]);
    }

    private function lineas(Comanda $comanda): array
    {
        return $comanda->comandaDetalles()->get()->map(fn ($d) => [
            'id' => $d->id,
            'producto_id' => $d->producto_id,
            'cantidad' => (int) $d->cantidad,
            'nota' => $d->nota_producto,
        ])->all();
    }

    public function test_editar_agrega_productos_y_recalcula_el_total(): void
    {
        $comanda = $this->crearComanda(1);

        $lineas = $this->lineas($comanda);
        $lineas[] = ['id' => null, 'producto_id' => $this->producto->id, 'cantidad' => 2, 'nota' => 'sin salsa'];

        $this->putJson("/comandas/{$comanda->id}", [
            'notas_generales' => 'Mesa junto a la ventana',
            'lineas' => $lineas,
        ])->assertStatus(200)->assertJsonPath('data.total_usd', 30);

        $this->assertSame(2, $comanda->comandaDetalles()->count());
        $this->assertSame('Mesa junto a la ventana', $comanda->fresh()->notas_generales);
    }

    public function test_editar_quita_lineas_no_entregadas(): void
    {
        $comanda = $this->crearComanda(2);
        $lineas = $this->lineas($comanda);
        $primera = $lineas[0];
        $primera['cantidad'] = 1;

        $this->putJson("/comandas/{$comanda->id}", ['lineas' => [$primera]])
            ->assertStatus(200)
            ->assertJsonPath('data.total_usd', 10);

        $this->assertSame(1, $comanda->comandaDetalles()->count());
    }

    public function test_editar_bloquea_quitar_o_modificar_lineas_entregadas(): void
    {
        $comanda = $this->crearComanda(1);
        $comanda->comandaDetalles()->first()->update(['entregado' => true]);

        $this->putJson("/comandas/{$comanda->id}", ['lineas' => []])
            ->assertStatus(422);

        $lineas = $this->lineas($comanda);
        $lineas[0]['cantidad'] = 5;

        $this->putJson("/comandas/{$comanda->id}", ['lineas' => $lineas])
            ->assertStatus(422);
    }

    public function test_editar_comanda_cerrada_es_rechazado(): void
    {
        $comanda = $this->crearComanda(1);
        $comanda->comandaDetalles()->update(['entregado' => true]);
        app(ComandaService::class)->cobrar($comanda, [['metodo_pago' => 'efectivo', 'monto_usd' => 10]]);

        $this->assertSame('cerrada', $comanda->fresh()->estado_comanda);

        $lineas = $this->lineas($comanda);
        $lineas[] = ['id' => null, 'producto_id' => $this->producto->id, 'cantidad' => 1];

        $this->putJson("/comandas/{$comanda->id}", ['lineas' => $lineas])
            ->assertStatus(422)
            ->assertJsonValidationErrors('comanda');

        $this->assertSame('cerrada', $comanda->fresh()->estado_comanda);
        $this->assertSame(1, $comanda->fresh()->comandaDetalles()->count());
    }

    public function test_editar_bloquea_un_total_menor_a_lo_pagado(): void
    {
        $comanda = $this->crearComanda(3);
        app(ComandaService::class)->cobrar($comanda, [['metodo_pago' => 'efectivo', 'monto_usd' => 20]]);

        $lineas = $this->lineas($comanda);
        $lineas[0]['cantidad'] = 1;

        $this->putJson("/comandas/{$comanda->id}", ['lineas' => $lineas])
            ->assertStatus(422);
    }

    public function test_editar_no_cambia_el_cliente(): void
    {
        $cliente = Cliente::create(['nombre' => 'Ana', 'telefono' => '0412']);
        $otro = Cliente::create(['nombre' => 'Luis', 'telefono' => '0414']);
        $comanda = $this->crearComanda(1, $cliente);

        $this->putJson("/comandas/{$comanda->id}", [
            'cliente_id' => $otro->id,
            'lineas' => $this->lineas($comanda),
        ])->assertStatus(200);

        $this->assertSame($cliente->id, (int) $comanda->fresh()->cliente_id);
    }

    public function test_editar_delivery_global_y_telefono(): void
    {
        $comanda = $this->crearComanda(1);
        $lineas = $this->lineas($comanda);

        $this->putJson("/comandas/{$comanda->id}", [
            'es_delivery' => true,
            'lineas' => $lineas,
        ])->assertStatus(422)->assertJsonValidationErrors('telefono_delivery');

        $this->putJson("/comandas/{$comanda->id}", [
            'es_delivery' => true,
            'telefono_delivery' => '0414-1234567',
            'lineas' => $lineas,
        ])->assertStatus(200);

        $comanda->refresh();
        $this->assertTrue($comanda->es_delivery);
        $this->assertSame('0414-1234567', $comanda->telefono_delivery);

        $this->putJson("/comandas/{$comanda->id}", [
            'es_delivery' => false,
            'telefono_delivery' => null,
            'lineas' => $lineas,
        ])->assertStatus(200);

        $comanda->refresh();
        $this->assertFalse($comanda->es_delivery);
        $this->assertNull($comanda->telefono_delivery);
    }

    public function test_anular_comanda_sin_pagos_ni_entregas(): void
    {
        $comanda = $this->crearComanda(1);

        $this->postJson("/comandas/{$comanda->id}/anular")
            ->assertStatus(200)
            ->assertJsonPath('data.estado', 'anulada');

        $this->assertSame('anulada', $comanda->fresh()->estado_comanda);
    }

    public function test_anular_bloquea_con_pagos(): void
    {
        $comanda = $this->crearComanda(1);
        app(ComandaService::class)->cobrar($comanda, [['metodo_pago' => 'efectivo', 'monto_usd' => 5]]);

        $this->postJson("/comandas/{$comanda->id}/anular")->assertStatus(422);
    }

    public function test_anular_bloquea_con_productos_entregados(): void
    {
        $comanda = $this->crearComanda(1);
        $comanda->comandaDetalles()->first()->update(['entregado' => true]);

        $this->postJson("/comandas/{$comanda->id}/anular")->assertStatus(422);
    }

    public function test_anular_bloquea_comanda_cerrada(): void
    {
        $comanda = $this->crearComanda(1);
        $comanda->comandaDetalles()->update(['entregado' => true]);
        app(ComandaService::class)->cobrar($comanda, [['metodo_pago' => 'efectivo', 'monto_usd' => 10]]);

        $this->postJson("/comandas/{$comanda->id}/anular")->assertStatus(422);
    }

    public function test_anular_devuelve_el_stock_consumido(): void
    {
        $mp = MateriaPrima::create([
            'nombre' => 'Carne',
            'unidad_medida' => 'kg',
            'stock_actual' => 10,
            'stock_minimo' => 2,
            'costo_unitario_usd' => 2,
        ]);
        $receta = Receta::create(['nombre' => 'Receta', 'descripcion' => null, 'costo_total_usd' => 2]);
        RecetaDetalle::create(['receta_id' => $receta->id, 'materia_prima_id' => $mp->id, 'cantidad_requerida' => 1]);
        $this->producto->update(['receta_id' => $receta->id]);

        $comanda = $this->crearComanda(2);
        app(ComandaService::class)->cambiarEstado($comanda, 'entrega');
        $this->assertEqualsWithDelta(8.0, (float) $mp->fresh()->stock_actual, 0.001);

        $this->postJson("/comandas/{$comanda->id}/anular")->assertStatus(200);

        $this->assertEqualsWithDelta(10.0, (float) $mp->fresh()->stock_actual, 0.001);
        $this->assertSame('anulada', $comanda->fresh()->estado_comanda);
    }

    public function test_el_numero_no_se_reutiliza_al_anular(): void
    {
        $primera = $this->crearComanda(1);
        $this->postJson("/comandas/{$primera->id}/anular")->assertStatus(200);

        $segunda = $this->crearComanda(1);

        $this->assertSame(2, (int) $segunda->numero_correlativo_diario);
        $this->assertNotSame($primera->numero_correlativo_diario, $segunda->numero_correlativo_diario);
    }

    public function test_editar_y_anular_requieren_permiso(): void
    {
        $role = Role::create(['nombre' => 'Sin permisos', 'descripcion' => 'Nada']);
        $usuario = Usuario::create([
            'rol_id' => $role->id,
            'username' => 'nadie',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Nadie',
            'activo' => true,
        ]);
        $comanda = $this->crearComanda(1);

        $this->actingAs($usuario)
            ->putJson("/comandas/{$comanda->id}", ['lineas' => $this->lineas($comanda)])
            ->assertStatus(403);

        $this->actingAs($usuario)
            ->postJson("/comandas/{$comanda->id}/anular")
            ->assertStatus(403);
    }

    private function prepararReceta(float $stock = 10): MateriaPrima
    {
        $mp = MateriaPrima::create([
            'nombre' => 'Carne molida',
            'unidad_medida' => 'kg',
            'stock_actual' => $stock,
            'stock_minimo' => 1,
            'costo_unitario_usd' => 4,
        ]);

        $receta = Receta::create(['nombre' => 'Receta Hamburguesa', 'costo_total_usd' => 4]);
        RecetaDetalle::create([
            'receta_id' => $receta->id,
            'materia_prima_id' => $mp->id,
            'cantidad_requerida' => 1,
        ]);
        $receta->recalcularCosto();

        $this->producto->update(['receta_id' => $receta->id]);

        return $mp;
    }

    public function test_editar_agregar_linea_tras_entrega_descuenta_stock_nuevo(): void
    {
        $mp = $this->prepararReceta(10);
        $comanda = $this->crearComanda(1);

        app(ComandaService::class)->cambiarEstado($comanda, 'entrega');
        $this->assertEqualsWithDelta(9.0, (float) $mp->fresh()->stock_actual, 0.0001);

        $lineas = $this->lineas($comanda);
        $lineas[] = ['id' => null, 'producto_id' => $this->producto->id, 'cantidad' => 2];

        $this->putJson("/comandas/{$comanda->id}", ['lineas' => $lineas])->assertStatus(200);

        $this->assertEqualsWithDelta(7.0, (float) $mp->fresh()->stock_actual, 0.0001);
        $this->assertSame(2, $comanda->fresh()->comandaDetalles()->count());
        $this->assertDatabaseHas('movimientos_inventario', [
            'comanda_id' => $comanda->id,
            'tipo_movimiento' => 'salida',
            'cantidad_movimiento' => 2,
        ]);
    }

    public function test_editar_disminuir_cantidad_devuelve_stock(): void
    {
        $mp = $this->prepararReceta(10);
        $comanda = $this->crearComanda(3);

        app(ComandaService::class)->cambiarEstado($comanda, 'entrega');
        $this->assertEqualsWithDelta(7.0, (float) $mp->fresh()->stock_actual, 0.0001);

        $lineas = $this->lineas($comanda);
        $lineas[0]['cantidad'] = 1;

        $this->putJson("/comandas/{$comanda->id}", ['lineas' => $lineas])->assertStatus(200);

        $this->assertEqualsWithDelta(9.0, (float) $mp->fresh()->stock_actual, 0.0001);
    }

    public function test_editar_quitar_linea_devuelve_stock(): void
    {
        $mp = $this->prepararReceta(10);

        $comanda = app(ComandaService::class)->crearComandaConLineas(
            ['usuario_id' => $this->user->id, 'nombre_cliente_temporal' => 'Mesa 1'],
            [
                ['producto_id' => $this->producto->id, 'cantidad' => 1],
                ['producto_id' => $this->producto->id, 'cantidad' => 1],
            ]
        );

        app(ComandaService::class)->cambiarEstado($comanda, 'entrega');
        $this->assertEqualsWithDelta(8.0, (float) $mp->fresh()->stock_actual, 0.0001);

        $lineas = $this->lineas($comanda);
        $this->putJson("/comandas/{$comanda->id}", ['lineas' => [$lineas[0]]])->assertStatus(200);

        $this->assertEqualsWithDelta(9.0, (float) $mp->fresh()->stock_actual, 0.0001);
        $this->assertSame(1, $comanda->fresh()->comandaDetalles()->count());
    }

    public function test_editar_en_montar_no_descuenta_hasta_la_entrega(): void
    {
        $mp = $this->prepararReceta(10);
        $comanda = $this->crearComanda(1);

        $lineas = $this->lineas($comanda);
        $lineas[] = ['id' => null, 'producto_id' => $this->producto->id, 'cantidad' => 1];

        $this->putJson("/comandas/{$comanda->id}", ['lineas' => $lineas])->assertStatus(200);
        $this->assertEqualsWithDelta(10.0, (float) $mp->fresh()->stock_actual, 0.0001);

        app(ComandaService::class)->cambiarEstado($comanda, 'entrega');
        $this->assertEqualsWithDelta(8.0, (float) $mp->fresh()->stock_actual, 0.0001);
    }

    public function test_no_se_puede_operar_una_comanda_sin_jornada_abierta(): void
    {
        $comanda = $this->crearComanda(1);
        $linea = $comanda->comandaDetalles()->firstOrFail();

        $this->jornada->update(['estado' => 'cerrada']);

        $this->putJson("/comandas/{$comanda->id}", ['lineas' => $this->lineas($comanda)])
            ->assertStatus(422)
            ->assertJsonValidationErrors('jornada');

        $this->postJson("/comandas/{$comanda->id}/anular")
            ->assertStatus(422)
            ->assertJsonValidationErrors('jornada');

        $this->postJson("/comandas/{$comanda->id}/cobrar", [
            'pagos' => [['metodo_pago' => 'efectivo', 'monto_usd' => 10]],
        ])->assertStatus(422)->assertJsonValidationErrors('jornada');

        $this->postJson("/comandas/{$comanda->id}/lineas/{$linea->id}/entregar")
            ->assertStatus(422)
            ->assertJsonValidationErrors('jornada');
    }

    public function test_editar_incrementar_cantidad_descuenta_solo_el_delta(): void
    {
        $mp = $this->prepararReceta(10);
        $comanda = $this->crearComanda(1);

        app(ComandaService::class)->cambiarEstado($comanda, 'entrega');
        $this->assertEqualsWithDelta(9.0, (float) $mp->fresh()->stock_actual, 0.0001);

        $lineas = $this->lineas($comanda);
        $lineas[0]['cantidad'] = 3;

        $this->putJson("/comandas/{$comanda->id}", ['lineas' => $lineas])->assertStatus(200);

        $this->assertEqualsWithDelta(7.0, (float) $mp->fresh()->stock_actual, 0.0001);

        $salidas = MovimientoInventario::where('comanda_detalle_id', $lineas[0]['id'])
            ->where('tipo_movimiento', 'salida')
            ->get();

        $this->assertCount(1, $salidas);
        $this->assertEqualsWithDelta(3.0, (float) $salidas->first()->cantidad_movimiento, 0.0001);
    }

    public function test_editar_no_reconcilia_si_las_salidas_son_legadas(): void
    {
        $mp = $this->prepararReceta(10);
        $comanda = $this->crearComanda(1);

        app(ComandaService::class)->cambiarEstado($comanda, 'entrega');

        // Simula una comanda descontada antes de existir `comanda_detalle_id`.
        MovimientoInventario::where('comanda_id', $comanda->id)
            ->update(['comanda_detalle_id' => null]);

        $lineas = $this->lineas($comanda);
        $lineas[0]['cantidad'] = 2;

        $this->putJson("/comandas/{$comanda->id}", ['lineas' => $lineas])->assertStatus(200);

        // El consumo legado no se puede ajustar por línea: no se vuelve a descontar.
        $this->assertEqualsWithDelta(9.0, (float) $mp->fresh()->stock_actual, 0.0001);
        $this->assertSame(1, MovimientoInventario::where('comanda_id', $comanda->id)
            ->where('tipo_movimiento', 'salida')
            ->count());
    }
}
