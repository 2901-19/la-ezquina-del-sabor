<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Cliente;
use App\Models\Permiso;
use App\Models\Producto;
use App\Models\Role;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * El modal de edición genérico (resources/js/app.js) precarga los datos
 * haciendo GET al endpoint show de cada módulo. Sin ese endpoint la UI
 * muestra "Error al cargar datos".
 */
class EdicionModalTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $user;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::create(['nombre' => 'Admin', 'descripcion' => 'Admin']);

        $codigos = ['ver_catalogo', 'ver_clientes', 'ver_usuarios'];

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

    public function test_show_categoria_para_edicion(): void
    {
        $categoria = Categoria::create(['nombre' => 'Bebidas', 'activa' => true]);

        $this->actingAs($this->user)
            ->getJson("/catalogo/categorias/{$categoria->id}")
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.nombre', 'Bebidas');
    }

    public function test_show_combo_para_edicion(): void
    {
        $categoria = Categoria::create(['nombre' => 'Combos', 'activa' => true]);
        $combo = Producto::create([
            'categoria_id' => $categoria->id,
            'nombre' => 'Combo Esquina',
            'tipo_precio' => 'definido',
            'precio_usd' => 8.00,
            'es_combo' => true,
            'activo' => true,
        ]);

        $this->actingAs($this->user)
            ->getJson("/catalogo/combos/{$combo->id}")
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.nombre', 'Combo Esquina');
    }

    public function test_show_cliente_para_edicion(): void
    {
        $cliente = Cliente::create(['nombre' => 'Ana Ríos', 'telefono' => '0424-5551234']);

        $this->actingAs($this->user)
            ->getJson("/clientes/{$cliente->id}")
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.nombre', 'Ana Ríos');
    }

    public function test_show_usuario_para_edicion_no_expone_password(): void
    {
        $response = $this->actingAs($this->user)->getJson("/sistema/usuarios/{$this->user->id}");

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.username', 'admin')
            ->assertJsonPath('data.activo', true);

        $this->assertArrayNotHasKey('password_hash', $response->json('data'));
    }
}
