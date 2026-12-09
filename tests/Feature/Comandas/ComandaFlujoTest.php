<?php

namespace Tests\Feature\Comandas;

use App\Models\Categoria;
use App\Models\Comanda;
use App\Models\Jornada;
use App\Models\MateriaPrima;
use App\Models\MovimientoInventario;
use App\Models\Pago;
use App\Models\Permiso;
use App\Models\Producto;
use App\Models\Receta;
use App\Models\RecetaDetalle;
use App\Models\Role;
use App\Models\Usuario;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ComandaFlujoTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $user;

    private Jornada $jornada;

    private Producto $hamburguesa;

    private MateriaPrima $carne;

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

        $categoria = Categoria::create(['nombre' => 'Comidas', 'activa' => true]);

        $this->carne = MateriaPrima::create([
            'nombre' => 'Carne molida',
            'unidad_medida' => 'kg',
            'stock_actual' => 10,
            'stock_minimo' => 2,
            'costo_unitario_usd' => 4.00,
        ]);

        $receta = Receta::create(['nombre' => 'Receta Hamburguesa', 'descripcion' => 'Carne']);
        RecetaDetalle::create([
            'receta_id' => $receta->id,
            'materia_prima_id' => $this->carne->id,
            'cantidad_requerida' => 0.5,
        ]);
        $receta->recalcularCosto();

        $this->hamburguesa = Producto::create([
            'categoria_id' => $categoria->id,
            'receta_id' => $receta->id,
            'nombre' => 'Hamburguesa',
            'tipo_precio' => 'definido',
            'precio_usd' => 5.50,
            'es_combo' => false,
            'activo' => true,
        ]);
    }

    private function crearComanda(int $cantidad = 2): Comanda
    {
        $response = $this->actingAs($this->user)->postJson('/comandas', [
            'nombre_cliente_temporal' => 'Mesa 1',
            'lineas' => [
                ['producto_id' => $this->hamburguesa->id, 'cantidad' => $cantidad, 'tipo_entrega' => 'comer_aqui'],
            ],
        ]);

        $response->assertStatus(200);

        return Comanda::latest('id')->firstOrFail();
    }

    public function test_transicion_montar_a_entrega(): void
    {
        $comanda = $this->crearComanda();

        $this->actingAs($this->user)
            ->postJson("/comandas/{$comanda->id}/estado", ['estado' => 'entrega'])
            ->assertStatus(200)
            ->assertJsonPath('data.estado', 'entrega');
    }

    public function test_no_permite_saltar_estados(): void
    {
        $comanda = $this->crearComanda();

        $this->actingAs($this->user)
            ->postJson("/comandas/{$comanda->id}/estado", ['estado' => 'cobrar'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('estado');
    }

    public function test_no_permite_retroceder(): void
    {
        $comanda = $this->crearComanda();
        $this->actingAs($this->user)->postJson("/comandas/{$comanda->id}/estado", ['estado' => 'entrega']);

        $this->actingAs($this->user)
            ->postJson("/comandas/{$comanda->id}/estado", ['estado' => 'montar'])
            ->assertStatus(422);
    }

    public function test_cerrar_requiere_pago(): void
    {
        $comanda = $this->crearComanda();
        $this->actingAs($this->user)->postJson("/comandas/{$comanda->id}/estado", ['estado' => 'entrega']);
        $this->actingAs($this->user)->postJson("/comandas/{$comanda->id}/estado", ['estado' => 'cobrar']);

        $this->actingAs($this->user)
            ->postJson("/comandas/{$comanda->id}/estado", ['estado' => 'cerrada'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('estado');

        Pago::create([
            'comanda_id' => $comanda->id,
            'metodo_pago' => 'efectivo',
            'monto_usd' => $comanda->total_usd,
            'monto_ve' => $comanda->total_ve,
        ]);

        $this->actingAs($this->user)
            ->postJson("/comandas/{$comanda->id}/estado", ['estado' => 'cerrada'])
            ->assertStatus(200)
            ->assertJsonPath('data.estado', 'cerrada');
    }

    public function test_requiere_jornada_abierta_para_mover_estado(): void
    {
        $comanda = $this->crearComanda();
        $this->jornada->update(['estado' => 'cerrada']);

        $this->actingAs($this->user)
            ->postJson("/comandas/{$comanda->id}/estado", ['estado' => 'entrega'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('jornada');
    }

    public function test_descuenta_stock_al_pasar_a_entrega(): void
    {
        $comanda = $this->crearComanda(2);

        $this->actingAs($this->user)
            ->postJson("/comandas/{$comanda->id}/estado", ['estado' => 'entrega'])
            ->assertStatus(200)
            ->assertJsonPath('data.faltantes_stock', []);

        // 2 hamburguesas * 0.5 kg = 1 kg
        $this->assertEqualsWithDelta(9.0, (float) $this->carne->fresh()->stock_actual, 0.0001);

        $movimiento = MovimientoInventario::where('comanda_id', $comanda->id)->firstOrFail();
        $this->assertSame('salida', $movimiento->tipo_movimiento);
        $this->assertEqualsWithDelta(1.0, (float) $movimiento->cantidad_movimiento, 0.0001);
    }

    public function test_no_descuenta_stock_dos_veces(): void
    {
        $comanda = $this->crearComanda(2);
        $stock = app(StockService::class);

        $stock->descontarPorComanda($comanda);
        $stock->descontarPorComanda($comanda);

        $this->assertEqualsWithDelta(9.0, (float) $this->carne->fresh()->stock_actual, 0.0001);
        $this->assertSame(1, MovimientoInventario::where('comanda_id', $comanda->id)->count());
    }

    public function test_descuenta_subrecetas(): void
    {
        $subReceta = Receta::create(['nombre' => 'Salsa', 'descripcion' => 'Base']);
        RecetaDetalle::create(['receta_id' => $subReceta->id, 'materia_prima_id' => $this->carne->id, 'cantidad_requerida' => 0.2]);
        $subReceta->recalcularCosto();

        $principal = Receta::create(['nombre' => 'Hamburguesa doble', 'descripcion' => 'Con salsa']);
        RecetaDetalle::create(['receta_id' => $principal->id, 'materia_prima_id' => $this->carne->id, 'cantidad_requerida' => 0.3]);
        RecetaDetalle::create(['receta_id' => $principal->id, 'receta_base_id' => $subReceta->id, 'cantidad_requerida' => 1]);
        $principal->recalcularCosto();

        $producto = Producto::create([
            'categoria_id' => $this->hamburguesa->categoria_id,
            'receta_id' => $principal->id,
            'nombre' => 'Hamburguesa Doble',
            'tipo_precio' => 'definido',
            'precio_usd' => 7.00,
            'es_combo' => false,
            'activo' => true,
        ]);

        $comanda = Comanda::create([
            'jornada_id' => $this->jornada->id,
            'usuario_id' => $this->user->id,
            'tasa_bcv_aplicada' => 818,
            'numero_correlativo_diario' => 99,
            'nombre_cliente_temporal' => 'Mesa 9',
            'estado_comanda' => 'montar',
            'total_usd' => 7,
            'total_ve' => 5726,
        ]);
        $comanda->comandaDetalles()->create([
            'producto_id' => $producto->id,
            'cantidad' => 1,
            'precio_unitario_usd' => 7,
            'tipo_entrega' => 'comer_aqui',
            'entregado' => false,
        ]);

        app(StockService::class)->descontarPorComanda($comanda);

        // 0.3 + 0.2 = 0.5 kg
        $this->assertEqualsWithDelta(9.5, (float) $this->carne->fresh()->stock_actual, 0.0001);
    }

    public function test_advierte_stock_insuficiente_sin_bloquear(): void
    {
        $this->carne->update(['stock_actual' => 0.1]);
        $comanda = $this->crearComanda(2);

        $response = $this->actingAs($this->user)
            ->postJson("/comandas/{$comanda->id}/estado", ['estado' => 'entrega'])
            ->assertStatus(200);

        $this->assertNotEmpty($response->json('data.faltantes_stock'));
        $this->assertSame('entrega', $comanda->fresh()->estado_comanda);
    }

    public function test_entregar_linea_parcial(): void
    {
        $comanda = $this->crearComanda(1);
        $linea = $comanda->comandaDetalles()->firstOrFail();

        $this->actingAs($this->user)
            ->postJson("/comandas/{$comanda->id}/lineas/{$linea->id}/entregar")
            ->assertStatus(200)
            ->assertJsonPath('data.entregado', true);

        $linea->refresh();
        $this->assertTrue($linea->entregado);
        $this->assertNotNull($linea->fecha_entrega);
    }

    public function test_entregar_linea_de_otra_comanda_falla(): void
    {
        $comanda = $this->crearComanda(1);
        $otra = $this->crearComanda(1);
        $lineaOtra = $otra->comandaDetalles()->firstOrFail();

        $this->actingAs($this->user)
            ->postJson("/comandas/{$comanda->id}/lineas/{$lineaOtra->id}/entregar")
            ->assertStatus(422);
    }

    public function test_buscar_comanda_por_numero_y_cliente(): void
    {
        $comanda = $this->crearComanda(1);

        $this->actingAs($this->user)
            ->getJson('/comandas/buscar?q='.$comanda->numero_correlativo_diario)
            ->assertStatus(200)
            ->assertJsonPath('data.0.id', $comanda->id);

        $this->actingAs($this->user)
            ->getJson('/comandas/buscar?q=Mesa')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');
    }

    public function test_cocina_data_agrupa_por_estado(): void
    {
        $comanda = $this->crearComanda(1);
        $this->actingAs($this->user)->postJson("/comandas/{$comanda->id}/estado", ['estado' => 'entrega']);

        $response = $this->actingAs($this->user)->getJson('/cocina/data');

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.0.estado', 'entrega')
            ->assertJsonPath('data.0.detalles.0.entregado', false);
    }

    public function test_cocina_renderiza_el_kanban(): void
    {
        $this->actingAs($this->user)
            ->get('/cocina')
            ->assertStatus(200)
            ->assertSee('Montar')
            ->assertSee('Entrega')
            ->assertSee('Cobrar');
    }

    public function test_cocina_requiere_permiso(): void
    {
        $role = Role::create(['nombre' => 'Sin permisos', 'descripcion' => 'Nada']);
        $usuario = Usuario::create([
            'rol_id' => $role->id,
            'username' => 'nadie',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Nadie',
            'activo' => true,
        ]);

        $this->actingAs($usuario)->get('/cocina')->assertStatus(403);
        $this->actingAs($usuario)->getJson('/cocina/data')->assertStatus(403);
    }

    public function test_mover_estado_requiere_permiso(): void
    {
        $comanda = $this->crearComanda(1);

        $role = Role::create(['nombre' => 'Solo cocina', 'descripcion' => 'Cocina']);
        $marcar = Permiso::where('codigo', 'marcar_entrega')->firstOrFail();
        $role->permisos()->sync([$marcar->id]);

        $usuario = Usuario::create([
            'rol_id' => $role->id,
            'username' => 'cocina',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Cocina',
            'activo' => true,
        ]);

        $this->actingAs($usuario)
            ->postJson("/comandas/{$comanda->id}/estado", ['estado' => 'entrega'])
            ->assertStatus(403);
    }
}
