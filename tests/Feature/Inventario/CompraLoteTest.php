<?php

namespace Tests\Feature\Inventario;

use App\Models\MateriaPrima;
use App\Models\Permiso;
use App\Models\Role;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompraLoteTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $user;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::create(['nombre' => 'Admin', 'descripcion' => 'Admin']);
        $permisos = collect(['ver_inventario', 'editar_inventario', 'comprar'])
            ->map(fn (string $codigo) => Permiso::create([
                'codigo' => $codigo,
                'descripcion' => $codigo,
                'modulo' => 'Inventario',
            ]));
        $role->permisos()->sync($permisos->pluck('id'));

        $this->user = Usuario::create([
            'rol_id' => $role->id,
            'username' => 'admin',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Admin',
            'activo' => true,
        ]);
    }

    private function materia(float $stock = 0, ?float $unidadesPorPaquete = 12): MateriaPrima
    {
        return MateriaPrima::create([
            'nombre' => 'Refresco',
            'unidad_medida' => 'ud',
            'stock_actual' => $stock,
            'stock_minimo' => 2,
            'costo_unitario_usd' => 1,
            'unidades_por_paquete' => $unidadesPorPaquete,
        ]);
    }

    public function test_compra_por_paquete_calcula_unidades_y_costo_unitario(): void
    {
        $mp = $this->materia(0, 12);

        $response = $this->actingAs($this->user)->postJson('/inventario/compras', [
            'materia_prima_id' => $mp->id,
            'modo_cantidad' => 'paquete',
            'cantidad_paquetes' => 2,
            'precio_paquete' => 24,
            'nota' => 'Caja x12',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.cantidad', 24)
            ->assertJsonPath('data.costo_unitario', 2)
            ->assertJsonPath('data.costo_total', 48);

        $this->assertDatabaseHas('materias_primas', [
            'id' => $mp->id,
            'stock_actual' => 24,
            'costo_unitario_usd' => 2,
        ]);

        $this->assertDatabaseHas('compra_detalles', [
            'materia_prima_id' => $mp->id,
            'modo_cantidad' => 'paquete',
            'cantidad' => 24,
            'cantidad_paquetes' => 2,
            'precio_paquete' => 24,
            'costo_unitario' => 2,
            'costo_total' => 48,
        ]);

        $this->assertDatabaseHas('movimientos_inventario', [
            'materia_prima_id' => $mp->id,
            'tipo_movimiento' => 'entrada',
            'cantidad_movimiento' => 24,
        ]);
    }

    public function test_compra_por_paquete_sin_equivalencia_falla(): void
    {
        $mp = $this->materia(0, null);

        $this->actingAs($this->user)->postJson('/inventario/compras', [
            'materia_prima_id' => $mp->id,
            'modo_cantidad' => 'paquete',
            'cantidad_paquetes' => 1,
            'precio_paquete' => 10,
        ])->assertStatus(422)->assertJsonValidationErrors('cantidad_paquetes');

        $this->assertEqualsWithDelta(0.0, (float) $mp->fresh()->stock_actual, 0.001);
    }

    public function test_compra_por_paquete_requiere_cantidad_y_precio(): void
    {
        $mp = $this->materia();

        $this->actingAs($this->user)->postJson('/inventario/compras', [
            'materia_prima_id' => $mp->id,
            'modo_cantidad' => 'paquete',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['cantidad_paquetes', 'precio_paquete']);
    }

    public function test_compra_por_unidad_sigue_funcionando(): void
    {
        $mp = $this->materia(5, 12);

        $this->actingAs($this->user)->postJson('/inventario/compras', [
            'materia_prima_id' => $mp->id,
            'cantidad' => 4,
            'costo_unitario_usd' => 1.5,
        ])->assertStatus(200);

        $this->assertDatabaseHas('materias_primas', ['id' => $mp->id, 'stock_actual' => 9]);
        $this->assertDatabaseHas('compra_detalles', [
            'materia_prima_id' => $mp->id,
            'modo_cantidad' => 'unidad',
            'cantidad' => 4,
        ]);
    }

    public function test_editar_materia_prima_guarda_las_unidades_por_paquete(): void
    {
        $mp = $this->materia(0, null);

        $this->actingAs($this->user)->putJson('/inventario/materias-primas/'.$mp->id, [
            'nombre' => 'Refresco',
            'unidad_medida' => 'ud',
            'stock_actual' => 0,
            'stock_minimo' => 2,
            'costo_unitario_usd' => 1,
            'unidades_por_paquete' => 24,
        ])->assertStatus(200);

        $this->assertEqualsWithDelta(24.0, (float) $mp->fresh()->unidades_por_paquete, 0.001);
    }

    public function test_data_muestra_el_equivalente_en_paquetes(): void
    {
        $this->materia(24, 12);

        $this->actingAs($this->user)
            ->getJson('/inventario/materias-primas/data')
            ->assertStatus(200)
            ->assertJsonPath('data.0.paquetes', '2.00');
    }
}
