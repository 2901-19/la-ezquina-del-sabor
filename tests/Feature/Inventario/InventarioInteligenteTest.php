<?php

namespace Tests\Feature\Inventario;

use App\Models\Categoria;
use App\Models\Compra;
use App\Models\Configuracion;
use App\Models\MateriaPrima;
use App\Models\MovimientoInventario;
use App\Models\Permiso;
use App\Models\Producto;
use App\Models\Receta;
use App\Models\RecetaDetalle;
use App\Models\Role;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventarioInteligenteTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $user;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::create(['nombre' => 'Admin', 'descripcion' => 'Admin']);
        $codigos = ['ver_inventario', 'editar_inventario', 'comprar', 'registrar_merma', 'ver_reportes', 'configurar'];
        $permisos = collect($codigos)->map(fn (string $codigo) => Permiso::create([
            'codigo' => $codigo,
            'descripcion' => $codigo,
            'modulo' => 'Testing',
        ]));
        $role->permisos()->sync($permisos->pluck('id')->all());

        $this->user = Usuario::create([
            'rol_id' => $role->id,
            'username' => 'admin',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Admin',
            'activo' => true,
        ]);
    }

    private function materia(string $nombre, float $stock, float $minimo): MateriaPrima
    {
        return MateriaPrima::create([
            'nombre' => $nombre,
            'unidad_medida' => 'kg',
            'stock_actual' => $stock,
            'stock_minimo' => $minimo,
            'costo_unitario_usd' => 2.00,
        ]);
    }

    public function test_alertas_de_stock_clasifica_critico_bajo_y_optimo(): void
    {
        $this->materia('Critica', 0.4, 10);   // <= 50%
        $this->materia('Baja', 8, 10);        // <= 150%
        $this->materia('Optima', 50, 10);     // > 150%

        $response = $this->actingAs($this->user)->getJson('/inventario/alertas');

        $response->assertStatus(200)
            ->assertJsonPath('data.criticos', 1)
            ->assertJsonPath('data.bajos', 1)
            ->assertJsonPath('data.total', 3)
            ->assertJsonCount(2, 'data.materias');
    }

    public function test_dashboard_muestra_alertas_de_stock(): void
    {
        $this->materia('Critica', 0, 5);

        $this->actingAs($this->user)
            ->get('/dashboard')
            ->assertStatus(200)
            ->assertSee('Alertas de stock')
            ->assertSee('1 críticos');
    }

    public function test_compra_advierte_stock_bajo(): void
    {
        $mp = $this->materia('Carne', 0, 10);

        $this->actingAs($this->user)
            ->postJson('/inventario/compras', [
                'materia_prima_id' => $mp->id,
                'cantidad' => 2,
                'costo_unitario_usd' => 4.5,
            ])
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'advertencias');
    }

    public function test_merma_advierte_stock_bajo(): void
    {
        $mp = $this->materia('Queso', 5, 4);

        $this->actingAs($this->user)
            ->postJson('/inventario/mermas', [
                'materia_prima_id' => $mp->id,
                'cantidad' => 2,
                'motivo' => 'deterioro',
            ])
            ->assertStatus(200)
            ->assertJsonCount(1, 'advertencias');
    }

    public function test_cambiar_la_tasa_recalcula_y_registra_la_fecha(): void
    {
        $mp = $this->materia('Carne', 10, 5);
        $receta = Receta::create(['nombre' => 'Receta', 'descripcion' => 'Carne']);
        RecetaDetalle::create(['receta_id' => $receta->id, 'materia_prima_id' => $mp->id, 'cantidad_requerida' => 1]);
        $receta->recalcularCosto();

        $producto = Producto::create([
            'categoria_id' => Categoria::create(['nombre' => 'Comidas', 'activa' => true])->id,
            'receta_id' => $receta->id,
            'indexar_costo_receta' => true,
            'nombre' => 'Hamburguesa',
            'tipo_precio' => 'margen',
            'costo_usd' => 2,
            'margen_ganancia' => 50,
            'precio_usd' => 3,
            'es_combo' => false,
            'activo' => true,
        ]);

        $this->actingAs($this->user)->postJson('/sistema/configuracion', [
            'tasa_bcv' => 900,
            'nombre_negocio' => 'La Esquina del Sabor',
            'telefono_negocio' => '0412',
            'direccion_negocio' => 'Calle',
            'logo_path' => null,
            'impresora_activa' => '0',
            'impresora_nombre' => '',
            'regla_puntos' => 10,
            'puntos_valor_usd' => 0.1,
            'params_precios' => json_encode(['margen_default' => 30]),
        ])->assertStatus(200)->assertJsonPath('data.tasa_actualizada', true);

        $this->assertNotNull(Configuracion::obtener('tasa_bcv_actualizada_en'));
        $this->assertEqualsWithDelta(3.0, (float) $producto->fresh()->precio_usd, 0.001);
        $this->assertEqualsWithDelta(2.0, (float) $receta->fresh()->costo_total_usd, 0.001);
    }

    public function test_reporte_de_mermas_por_periodo(): void
    {
        $mp = $this->materia('Carne', 100, 10);

        MovimientoInventario::create([
            'materia_prima_id' => $mp->id,
            'fecha_movimiento' => now()->subDays(2),
            'costo_unitario' => 2,
            'cantidad_movimiento' => 3,
            'tipo_movimiento' => 'merma',
        ]);
        MovimientoInventario::create([
            'materia_prima_id' => $mp->id,
            'fecha_movimiento' => now(),
            'costo_unitario' => 2,
            'cantidad_movimiento' => 2,
            'tipo_movimiento' => 'merma',
        ]);

        $response = $this->actingAs($this->user)->getJson(
            '/reportes/mermas?desde='.now()->subDays(5)->toDateString().'&hasta='.now()->toDateString()
        );

        $response->assertStatus(200)
            ->assertJsonPath('data.total_cantidad', 5)
            ->assertJsonPath('data.total_costo', 10)
            ->assertJsonCount(2, 'data.dias')
            ->assertJsonPath('data.materias.0.nombre', 'Carne');
    }

    public function test_data_de_compras_filtra_por_fecha_y_devuelve_resumen(): void
    {
        $mp = $this->materia('Carne', 10, 5);

        Compra::create(['fecha_compra' => now()->subDays(10), 'total' => 20, 'referencia' => 'Vieja']);
        Compra::create(['fecha_compra' => now(), 'total' => 30, 'referencia' => 'Hoy']);

        $response = $this->actingAs($this->user)->getJson(
            '/inventario/compras/data?desde='.now()->toDateString().'&hasta='.now()->toDateString()
        );

        $response->assertStatus(200)
            ->assertJsonPath('recordsTotal', 1)
            ->assertJsonPath('resumen.compras', 1)
            ->assertJsonPath('resumen.total_usd', 30);
    }

    public function test_data_de_mermas_devuelve_resumen(): void
    {
        $mp = $this->materia('Carne', 100, 10);
        MovimientoInventario::create([
            'materia_prima_id' => $mp->id,
            'fecha_movimiento' => now(),
            'costo_unitario' => 2.5,
            'cantidad_movimiento' => 4,
            'tipo_movimiento' => 'merma',
        ]);

        $this->actingAs($this->user)
            ->getJson('/inventario/mermas/data')
            ->assertStatus(200)
            ->assertJsonPath('resumen.mermas', 1)
            ->assertJsonPath('resumen.total_costo', 10);
    }

    public function test_alertas_requiere_permiso(): void
    {
        $role = Role::create(['nombre' => 'Sin permisos', 'descripcion' => 'Nada']);
        $usuario = Usuario::create([
            'rol_id' => $role->id,
            'username' => 'nadie',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Nadie',
            'activo' => true,
        ]);

        $this->actingAs($usuario)->getJson('/inventario/alertas')->assertStatus(403);
    }
}
