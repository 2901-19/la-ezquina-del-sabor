<?php

namespace Tests\Feature\Sistema;

use App\Models\Cliente;
use App\Models\Comanda;
use App\Models\Credito;
use App\Models\Jornada;
use App\Models\MateriaPrima;
use App\Models\Permiso;
use App\Models\Producto;
use App\Models\Receta;
use App\Models\RecetaDetalle;
use App\Models\Role;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PapeleraTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $user;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::create(['nombre' => 'Admin', 'descripcion' => 'Admin']);
        $codigos = [
            'ver_papelera', 'restaurar_registro', 'purgar_registro',
            'ver_catalogo', 'eliminar_catalogo', 'editar_recetas', 'eliminar_clientes', 'editar_inventario',
        ];
        $permisos = collect($codigos)->map(fn (string $codigo) => Permiso::create([
            'codigo' => $codigo,
            'descripcion' => $codigo,
            'modulo' => 'Sistema',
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

    public function test_eliminar_producto_es_borrado_logico(): void
    {
        $producto = Producto::create([
            'nombre' => 'Jugo Natural',
            'tipo_precio' => 'definido',
            'precio_usd' => 1.75,
            'es_combo' => false,
            'activo' => true,
        ]);

        $this->actingAs($this->user)
            ->deleteJson('/catalogo/productos/'.$producto->id)
            ->assertStatus(200);

        $this->assertSoftDeleted('productos', ['id' => $producto->id]);
        $this->actingAs($this->user)
            ->getJson('/catalogo/productos/data')
            ->assertStatus(200)
            ->assertJsonPath('recordsTotal', 0);
    }

    public function test_receta_con_producto_no_se_puede_eliminar(): void
    {
        $receta = Receta::create(['nombre' => 'Masa', 'costo_total_usd' => 1]);
        Producto::create([
            'receta_id' => $receta->id,
            'nombre' => 'Hamburguesa',
            'tipo_precio' => 'definido',
            'precio_usd' => 5,
            'es_combo' => false,
            'activo' => true,
        ]);

        $this->actingAs($this->user)
            ->deleteJson('/catalogo/recetas/'.$receta->id)
            ->assertStatus(409)
            ->assertJsonPath('success', false);

        $this->assertDatabaseHas('recetas', ['id' => $receta->id, 'deleted_at' => null]);
    }

    public function test_materia_prima_en_receta_no_se_puede_eliminar(): void
    {
        $mp = MateriaPrima::create([
            'nombre' => 'Carne',
            'unidad_medida' => 'kg',
            'stock_actual' => 10,
            'stock_minimo' => 2,
            'costo_unitario_usd' => 3,
        ]);
        $receta = Receta::create(['nombre' => 'Masa', 'costo_total_usd' => 1]);
        RecetaDetalle::create(['receta_id' => $receta->id, 'materia_prima_id' => $mp->id, 'cantidad_requerida' => 1]);

        $this->actingAs($this->user)
            ->deleteJson('/inventario/materias-primas/'.$mp->id)
            ->assertStatus(409);

        $this->assertDatabaseHas('materias_primas', ['id' => $mp->id, 'deleted_at' => null]);
    }

    public function test_cliente_con_credito_pendiente_no_se_puede_eliminar(): void
    {
        $jornada = Jornada::create([
            'usuario_apertura_id' => $this->user->id,
            'fecha_apertura' => now(),
            'tasa_bcv_apertura' => 100,
            'monto_inicial' => 0,
            'estado' => 'abierta',
        ]);
        $cliente = Cliente::create(['nombre' => 'Ana', 'telefono' => '0412']);
        $comanda = Comanda::create([
            'jornada_id' => $jornada->id,
            'usuario_id' => $this->user->id,
            'cliente_id' => $cliente->id,
            'numero_correlativo_diario' => 1,
            'estado_comanda' => 'cobrar',
            'tasa_bcv_aplicada' => 100,
            'subtotal_usd' => 10,
            'total_usd' => 10,
            'fecha_creacion' => now(),
        ]);
        Credito::create([
            'comanda_id' => $comanda->id,
            'cliente_id' => $cliente->id,
            'monto_total_usd' => 10,
            'saldo_pendiente_usd' => 10,
            'estado' => 'pendiente',
            'fecha_emision' => now(),
        ]);

        $this->actingAs($this->user)
            ->deleteJson('/clientes/'.$cliente->id)
            ->assertStatus(409);

        $this->assertDatabaseHas('clientes', ['id' => $cliente->id, 'deleted_at' => null]);
    }

    public function test_cliente_sin_credito_se_borra_logicamente(): void
    {
        $cliente = Cliente::create(['nombre' => 'Luis', 'telefono' => '0414']);

        $this->actingAs($this->user)
            ->deleteJson('/clientes/'.$cliente->id)
            ->assertStatus(200);

        $this->assertSoftDeleted('clientes', ['id' => $cliente->id]);
    }

    public function test_papelera_lista_restaura_y_purga(): void
    {
        $producto = Producto::create([
            'nombre' => 'Jugo Natural',
            'tipo_precio' => 'definido',
            'precio_usd' => 1.75,
            'es_combo' => false,
            'activo' => true,
        ]);
        $producto->delete();

        $this->actingAs($this->user)
            ->getJson('/sistema/papelera/productos')
            ->assertStatus(200)
            ->assertJsonPath('data.0.titulo', 'Jugo Natural');

        $this->actingAs($this->user)
            ->postJson("/sistema/papelera/productos/{$producto->id}/restaurar")
            ->assertStatus(200);

        $this->assertDatabaseHas('productos', ['id' => $producto->id, 'deleted_at' => null]);

        $producto->fresh()->delete();

        $this->actingAs($this->user)
            ->deleteJson("/sistema/papelera/productos/{$producto->id}")
            ->assertStatus(200);

        $this->assertDatabaseMissing('productos', ['id' => $producto->id]);
    }

    public function test_papelera_tipo_invalido_devuelve_404(): void
    {
        $this->actingAs($this->user)
            ->getJson('/sistema/papelera/usuarios')
            ->assertStatus(404);
    }

    public function test_papelera_requiere_permiso(): void
    {
        $role = Role::create(['nombre' => 'Sin permisos', 'descripcion' => 'Nada']);
        $usuario = Usuario::create([
            'rol_id' => $role->id,
            'username' => 'nadie',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Nadie',
            'activo' => true,
        ]);

        $this->actingAs($usuario)->get('/sistema/papelera')->assertStatus(403);
        $this->actingAs($usuario)->getJson('/sistema/papelera/productos')->assertStatus(403);
    }

    private function crearComandaDe(Producto $producto, Cliente $cliente, float $total = 10): Comanda
    {
        $jornada = Jornada::create([
            'usuario_apertura_id' => $this->user->id,
            'fecha_apertura' => now(),
            'tasa_bcv_apertura' => 100,
            'monto_inicial' => 0,
            'estado' => 'abierta',
        ]);

        return Comanda::create([
            'jornada_id' => $jornada->id,
            'usuario_id' => $this->user->id,
            'cliente_id' => $cliente->id,
            'numero_correlativo_diario' => 1,
            'estado_comanda' => 'cerrada',
            'tasa_bcv_aplicada' => 100,
            'total_usd' => $total,
            'fecha_creacion' => now(),
        ]);
    }

    public function test_purgar_producto_con_ventas_se_bloquea(): void
    {
        $producto = Producto::create([
            'nombre' => 'Jugo Natural',
            'tipo_precio' => 'definido',
            'precio_usd' => 1.75,
            'es_combo' => false,
            'activo' => true,
        ]);
        $cliente = Cliente::create(['nombre' => 'Ana', 'telefono' => '0412']);
        $comanda = $this->crearComandaDe($producto, $cliente);
        $comanda->comandaDetalles()->create([
            'producto_id' => $producto->id,
            'cantidad' => 1,
            'precio_unitario_usd' => 1.75,
            'tipo_entrega' => 'llevar',
        ]);

        $producto->delete();

        $this->actingAs($this->user)
            ->deleteJson('/sistema/papelera/productos/'.$producto->id)
            ->assertStatus(409)
            ->assertJsonPath('success', false);

        $this->assertSoftDeleted('productos', ['id' => $producto->id]);
    }

    public function test_purgar_producto_componente_de_combo_se_bloquea(): void
    {
        $componente = Producto::create([
            'nombre' => 'Carne',
            'tipo_precio' => 'definido',
            'precio_usd' => 4,
            'es_combo' => false,
            'activo' => true,
        ]);
        $combo = Producto::create([
            'nombre' => 'Combo Carne',
            'tipo_precio' => 'definido',
            'precio_usd' => 5,
            'es_combo' => true,
            'activo' => true,
        ]);
        $combo->comboDetalles()->create(['componente_producto_id' => $componente->id, 'cantidad' => 1]);

        $componente->delete();

        $this->actingAs($this->user)
            ->deleteJson('/sistema/papelera/productos/'.$componente->id)
            ->assertStatus(409);

        $this->assertSoftDeleted('productos', ['id' => $componente->id]);
    }

    public function test_purgar_cliente_con_creditos_se_bloquea(): void
    {
        $producto = Producto::create([
            'nombre' => 'Hamburguesa',
            'tipo_precio' => 'definido',
            'precio_usd' => 10,
            'es_combo' => false,
            'activo' => true,
        ]);
        $cliente = Cliente::create(['nombre' => 'Ana', 'telefono' => '0412']);
        $comanda = $this->crearComandaDe($producto, $cliente);
        Credito::create([
            'comanda_id' => $comanda->id,
            'cliente_id' => $cliente->id,
            'monto_total_usd' => 10,
            'saldo_pendiente_usd' => 10,
            'estado' => 'pendiente',
            'fecha_emision' => now(),
        ]);

        $cliente->delete();

        $this->actingAs($this->user)
            ->deleteJson('/sistema/papelera/clientes/'.$cliente->id)
            ->assertStatus(409);

        $this->assertSoftDeleted('clientes', ['id' => $cliente->id]);
    }

    public function test_purgar_materia_prima_con_movimientos_se_bloquea(): void
    {
        $mp = MateriaPrima::create([
            'nombre' => 'Carne',
            'unidad_medida' => 'kg',
            'stock_actual' => 10,
            'stock_minimo' => 2,
            'costo_unitario_usd' => 3,
        ]);
        $mp->movimientosInventario()->create([
            'fecha_movimiento' => now(),
            'costo_unitario' => 3,
            'cantidad_movimiento' => 1,
            'tipo_movimiento' => 'merma',
        ]);

        $mp->delete();

        $this->actingAs($this->user)
            ->deleteJson('/sistema/papelera/materias-primas/'.$mp->id)
            ->assertStatus(409);

        $this->assertSoftDeleted('materias_primas', ['id' => $mp->id]);
    }

    public function test_purgar_receta_referenciada_se_bloquea(): void
    {
        $receta = Receta::create(['nombre' => 'Masa', 'costo_total_usd' => 1]);
        Producto::create([
            'receta_id' => $receta->id,
            'nombre' => 'Hamburguesa',
            'tipo_precio' => 'definido',
            'precio_usd' => 5,
            'es_combo' => false,
            'activo' => true,
        ]);

        $receta->delete();

        $this->actingAs($this->user)
            ->deleteJson('/sistema/papelera/recetas/'.$receta->id)
            ->assertStatus(409);

        $this->assertSoftDeleted('recetas', ['id' => $receta->id]);
    }

    public function test_purgar_producto_sin_uso_lo_elimina_definitivamente(): void
    {
        $producto = Producto::create([
            'nombre' => 'Jugo Natural',
            'tipo_precio' => 'definido',
            'precio_usd' => 1.75,
            'es_combo' => false,
            'activo' => true,
        ]);
        $producto->delete();

        $this->actingAs($this->user)
            ->deleteJson('/sistema/papelera/productos/'.$producto->id)
            ->assertStatus(200);

        $this->assertDatabaseMissing('productos', ['id' => $producto->id]);
    }

    public function test_compras_y_mermas_ya_no_estan_en_la_papelera(): void
    {
        $this->actingAs($this->user)
            ->getJson('/sistema/papelera/compras')
            ->assertStatus(404);

        $this->actingAs($this->user)
            ->getJson('/sistema/papelera/mermas')
            ->assertStatus(404);
    }

    public function test_papelera_pagina_los_registros(): void
    {
        for ($i = 1; $i <= 30; $i++) {
            $producto = Producto::create([
                'nombre' => 'Producto '.$i,
                'tipo_precio' => 'definido',
                'precio_usd' => 1,
                'es_combo' => false,
                'activo' => true,
            ]);
            $producto->delete();
        }

        $this->actingAs($this->user)
            ->getJson('/sistema/papelera/productos?page=1')
            ->assertStatus(200)
            ->assertJsonCount(25, 'data')
            ->assertJsonPath('meta.total', 30)
            ->assertJsonPath('meta.last_page', 2);

        $this->actingAs($this->user)
            ->getJson('/sistema/papelera/productos?page=2')
            ->assertStatus(200)
            ->assertJsonCount(5, 'data');
    }
}
