<?php

namespace Tests\Feature\Catalogo;

use App\Models\ComboDetalle;
use App\Models\MateriaPrima;
use App\Models\Permiso;
use App\Models\Producto;
use App\Models\Receta;
use App\Models\RecetaDetalle;
use App\Models\Role;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ComboCrudTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $user;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::create(['nombre' => 'Admin', 'descripcion' => 'Admin']);

        $codigos = ['ver_catalogo', 'crear_catalogo', 'editar_catalogo', 'eliminar_catalogo', 'editar_recetas'];
        $permisos = collect($codigos)->map(fn (string $codigo) => Permiso::create([
            'codigo' => $codigo,
            'descripcion' => $codigo,
            'modulo' => 'Catálogo',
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

    private function producto(string $nombre, float $precio, bool $combo = false): Producto
    {
        return Producto::create([
            'nombre' => $nombre,
            'tipo_precio' => 'definido',
            'precio_usd' => $precio,
            'es_combo' => $combo,
            'activo' => true,
        ]);
    }

    public function test_listar_combos(): void
    {
        $this->actingAs($this->user)->get('/catalogo/combos')->assertStatus(200);
    }

    public function test_data_combos_incluye_componentes_y_descuento(): void
    {
        $producto = $this->producto('Hamburguesa', 5.00);
        $combo = $this->producto('Combo Data', 5.00, true);
        $combo->update(['tipo_descuento' => 'porcentaje', 'valor_descuento' => 15]);
        ComboDetalle::create(['combo_producto_id' => $combo->id, 'componente_producto_id' => $producto->id, 'cantidad' => 1]);

        $response = $this->actingAs($this->user)->getJson('/catalogo/combos/data');

        $response->assertStatus(200)
            ->assertJsonPath('data.0.nombre', 'Combo Data')
            ->assertJsonPath('data.0.combo_detalles_count', 1)
            ->assertJsonPath('data.0.descuento', '15,00 %');
    }

    public function test_crear_combo_calcula_precio_sobre_suma_con_descuento(): void
    {
        $hamburguesa = $this->producto('Hamburguesa', 5.50);
        $refresco = $this->producto('Refresco', 1.25);

        $response = $this->actingAs($this->user)->postJson('/catalogo/combos', [
            'nombre' => 'Combo Esquina',
            'tipo_descuento' => 'porcentaje',
            'valor_descuento' => 10,
            'componentes' => [
                ['producto_id' => $hamburguesa->id, 'cantidad' => 1],
                ['producto_id' => $refresco->id, 'cantidad' => 2],
            ],
        ]);

        $response->assertStatus(200)->assertJson(['success' => true]);

        $combo = Producto::where('nombre', 'Combo Esquina')->firstOrFail();

        // (5.50 * 1 + 1.25 * 2) = 8.00; 10% descuento => 7.20
        $this->assertTrue($combo->es_combo);
        $this->assertEqualsWithDelta(7.2, (float) $combo->precio_usd, 0.001);
        $this->assertSame('porcentaje', $combo->tipo_descuento);
        $this->assertEqualsWithDelta(10.0, (float) $combo->valor_descuento, 0.001);
        $this->assertSame(2, ComboDetalle::where('combo_producto_id', $combo->id)->count());
    }

    public function test_crear_combo_con_descuento_de_monto_fijo(): void
    {
        $hamburguesa = $this->producto('Hamburguesa', 5.50);
        $refresco = $this->producto('Refresco', 1.25);

        $this->actingAs($this->user)->postJson('/catalogo/combos', [
            'nombre' => 'Combo Monto',
            'tipo_descuento' => 'monto',
            'valor_descuento' => 2,
            'componentes' => [
                ['producto_id' => $hamburguesa->id, 'cantidad' => 1],
                ['producto_id' => $refresco->id, 'cantidad' => 2],
            ],
        ])->assertStatus(200);

        $combo = Producto::where('nombre', 'Combo Monto')->firstOrFail();

        // (5.50 + 2.50) = 8.00; monto fijo 2.00 => 6.00
        $this->assertSame('monto', $combo->tipo_descuento);
        $this->assertEqualsWithDelta(6.0, (float) $combo->precio_usd, 0.001);
    }

    public function test_descuento_de_monto_no_puede_superar_la_suma(): void
    {
        $producto = $this->producto('Hamburguesa', 5.00);

        $this->actingAs($this->user)->postJson('/catalogo/combos', [
            'nombre' => 'Combo Imposible',
            'tipo_descuento' => 'monto',
            'valor_descuento' => 8,
            'componentes' => [
                ['producto_id' => $producto->id, 'cantidad' => 1],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors('valor_descuento');
    }

    public function test_crear_combo_sin_componentes_falla(): void
    {
        $this->actingAs($this->user)->postJson('/catalogo/combos', [
            'nombre' => 'Combo Vacío',
            'tipo_descuento' => 'porcentaje',
            'valor_descuento' => 5,
            'componentes' => [],
        ])->assertStatus(422)->assertJsonValidationErrors('componentes');
    }

    public function test_crear_combo_con_descuento_invalido_falla(): void
    {
        $producto = $this->producto('Hamburguesa', 5.00);

        $this->actingAs($this->user)->postJson('/catalogo/combos', [
            'nombre' => 'Combo 150',
            'tipo_descuento' => 'porcentaje',
            'valor_descuento' => 150,
            'componentes' => [
                ['producto_id' => $producto->id, 'cantidad' => 1],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors('valor_descuento');
    }

    public function test_crear_combo_no_permite_componentes_duplicados(): void
    {
        $producto = $this->producto('Hamburguesa', 5.00);

        $this->actingAs($this->user)->postJson('/catalogo/combos', [
            'nombre' => 'Combo Duplicado',
            'tipo_descuento' => 'porcentaje',
            'valor_descuento' => 5,
            'componentes' => [
                ['producto_id' => $producto->id, 'cantidad' => 1],
                ['producto_id' => $producto->id, 'cantidad' => 2],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors('componentes.0.producto_id');
    }

    public function test_crear_combo_no_permite_usar_otro_combo_como_componente(): void
    {
        $otroCombo = $this->producto('Combo Base', 4.00, true);

        $this->actingAs($this->user)->postJson('/catalogo/combos', [
            'nombre' => 'Combo Anidado',
            'tipo_descuento' => 'porcentaje',
            'valor_descuento' => 5,
            'componentes' => [
                ['producto_id' => $otroCombo->id, 'cantidad' => 1],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors('componentes.0.producto_id');
    }

    public function test_show_combo_devuelve_componentes_descuento_y_suma(): void
    {
        $hamburguesa = $this->producto('Hamburguesa', 5.50);
        $refresco = $this->producto('Refresco', 1.25);

        $combo = $this->producto('Combo Mostrar', 6.75, true);
        ComboDetalle::create(['combo_producto_id' => $combo->id, 'componente_producto_id' => $hamburguesa->id, 'cantidad' => 1]);
        ComboDetalle::create(['combo_producto_id' => $combo->id, 'componente_producto_id' => $refresco->id, 'cantidad' => 1]);

        $this->actingAs($this->user)
            ->getJson("/catalogo/combos/{$combo->id}")
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.suma_componentes', 6.75)
            ->assertJsonCount(2, 'data.componentes')
            ->assertJsonPath('data.componentes.0.nombre', 'Hamburguesa');
    }

    public function test_show_devuelve_404_si_el_producto_no_es_combo(): void
    {
        $producto = $this->producto('Hamburguesa', 5.50);

        $this->actingAs($this->user)
            ->getJson("/catalogo/combos/{$producto->id}")
            ->assertStatus(404);
    }

    public function test_editar_combo_reemplaza_componentes_y_recalcula(): void
    {
        $hamburguesa = $this->producto('Hamburguesa', 5.50);
        $refresco = $this->producto('Refresco', 1.25);
        $papas = $this->producto('Papas', 2.00);

        $combo = $this->producto('Combo Editable', 5.50, true);
        ComboDetalle::create(['combo_producto_id' => $combo->id, 'componente_producto_id' => $hamburguesa->id, 'cantidad' => 1]);

        $this->actingAs($this->user)->putJson("/catalogo/combos/{$combo->id}", [
            'nombre' => 'Combo Editable',
            'tipo_descuento' => 'porcentaje',
            'valor_descuento' => 20,
            'componentes' => [
                ['producto_id' => $hamburguesa->id, 'cantidad' => 1],
                ['producto_id' => $papas->id, 'cantidad' => 1],
            ],
        ])->assertStatus(200)->assertJson(['success' => true]);

        // (5.50 + 2.00) = 7.50; 20% => 6.00
        $this->assertSame('6.00', $combo->fresh()->precio_usd);
        $this->assertSame(2, $combo->comboDetalles()->count());
        $this->assertFalse($combo->comboDetalles()->where('componente_producto_id', $refresco->id)->exists());
    }

    public function test_combo_no_puede_incluirse_a_si_mismo(): void
    {
        $producto = $this->producto('Hamburguesa', 5.50);
        $combo = $this->producto('Combo Ego', 5.50, true);
        ComboDetalle::create(['combo_producto_id' => $combo->id, 'componente_producto_id' => $producto->id, 'cantidad' => 1]);

        $this->actingAs($this->user)->putJson("/catalogo/combos/{$combo->id}", [
            'nombre' => 'Combo Ego',
            'tipo_descuento' => 'porcentaje',
            'valor_descuento' => 0,
            'componentes' => [
                ['producto_id' => $combo->id, 'cantidad' => 1],
            ],
        ])->assertStatus(422);
    }

    public function test_eliminar_combo(): void
    {
        $combo = $this->producto('Combo Borrar', 5.00, true);

        $this->actingAs($this->user)
            ->deleteJson("/catalogo/combos/{$combo->id}")
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertSoftDeleted('productos', ['id' => $combo->id]);
    }

    public function test_crear_combo_requiere_permiso(): void
    {
        $role = Role::create(['nombre' => 'Solo Ver', 'descripcion' => 'Solo lectura']);

        $usuario = Usuario::create([
            'rol_id' => $role->id,
            'username' => 'lector',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Lector',
            'activo' => true,
        ]);

        $producto = $this->producto('Hamburguesa', 5.00);

        $this->actingAs($usuario)->postJson('/catalogo/combos', [
            'nombre' => 'Combo Prohibido',
            'tipo_descuento' => 'porcentaje',
            'valor_descuento' => 0,
            'componentes' => [
                ['producto_id' => $producto->id, 'cantidad' => 1],
            ],
        ])->assertStatus(403);
    }

    public function test_cambiar_precio_de_un_componente_recalcula_el_combo(): void
    {
        $hamburguesa = $this->producto('Hamburguesa', 5.00);
        $combo = $this->producto('Combo Dinámico', 5.00, true);
        $combo->update(['tipo_descuento' => 'porcentaje', 'valor_descuento' => 10]);
        ComboDetalle::create(['combo_producto_id' => $combo->id, 'componente_producto_id' => $hamburguesa->id, 'cantidad' => 1]);

        $this->actingAs($this->user)->putJson("/catalogo/productos/{$hamburguesa->id}", [
            'nombre' => 'Hamburguesa',
            'tipo_precio' => 'definido',
            'precio_usd' => 10.00,
            'activo' => true,
        ])->assertStatus(200);

        // 10.00 con 10% => 9.00
        $this->assertSame('9.00', $combo->fresh()->precio_usd);
    }

    public function test_cambiar_costo_de_materia_prima_recalcula_el_combo(): void
    {
        $materia = MateriaPrima::create([
            'nombre' => 'Carne molida',
            'unidad_medida' => 'kg',
            'stock_actual' => 10,
            'stock_minimo' => 2,
            'costo_unitario_usd' => 4.00,
        ]);

        $receta = Receta::create(['nombre' => 'Receta Hamburguesa', 'descripcion' => 'Carne']);
        RecetaDetalle::create(['receta_id' => $receta->id, 'materia_prima_id' => $materia->id, 'cantidad_requerida' => 0.5]);
        $receta->recalcularCosto();

        $hamburguesa = Producto::create([
            'receta_id' => $receta->id,
            'indexar_costo_receta' => true,
            'nombre' => 'Hamburguesa',
            'tipo_precio' => 'margen',
            'costo_usd' => $receta->costo_total_usd,
            'margen_ganancia' => 0,
            'precio_usd' => $receta->costo_total_usd,
            'es_combo' => false,
            'activo' => true,
        ]);

        $combo = $this->producto('Combo Receta', 2.00, true);
        ComboDetalle::create(['combo_producto_id' => $combo->id, 'componente_producto_id' => $hamburguesa->id, 'cantidad' => 1]);

        // Sube el costo de la materia prima: 4.00 -> 6.00 => hamburguesa 3.00
        $materia->update(['costo_unitario_usd' => 6.00]);

        $this->assertSame('3.00', $hamburguesa->fresh()->precio_usd);
        $this->assertSame('3.00', $combo->fresh()->precio_usd);
    }
}
