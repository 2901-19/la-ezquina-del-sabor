<?php

namespace Tests\Feature\Sistema;

use App\Models\Categoria;
use App\Models\Permiso;
use App\Models\Role;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PermisoGrillaTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $admin;

    private Role $rolAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rolAdmin = Role::create(['nombre' => 'Administrador', 'descripcion' => 'Acceso completo']);

        $gestion = Permiso::create(['codigo' => 'gestionar_permisos', 'descripcion' => 'Configurar permisos', 'modulo' => 'Sistema']);
        $verUsuarios = Permiso::create(['codigo' => 'ver_usuarios', 'descripcion' => 'Ver usuarios', 'modulo' => 'Sistema']);
        Permiso::create(['codigo' => 'ver_clientes', 'descripcion' => 'Ver clientes', 'modulo' => 'Clientes']);
        Permiso::create(['codigo' => 'crear_comanda', 'descripcion' => 'Crear comanda', 'modulo' => 'Comandas']);

        $this->rolAdmin->permisos()->sync([$gestion->id, $verUsuarios->id]);

        $this->admin = Usuario::create([
            'rol_id' => $this->rolAdmin->id,
            'username' => 'admin',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Admin',
            'activo' => true,
        ]);
    }

    public function test_index_muestra_roles_y_permisos_por_modulo(): void
    {
        $response = $this->actingAs($this->admin)->get('/sistema/permisos');

        $response->assertStatus(200)
            ->assertSee('Permisos por rol')
            ->assertSee('Administrador')
            ->assertSee('Comandas')
            ->assertSee('Clientes');
    }

    public function test_index_requiere_permiso_gestionar_permisos(): void
    {
        $rol = Role::create(['nombre' => 'Recepcionista', 'descripcion' => 'Recepción']);
        $usuario = Usuario::create([
            'rol_id' => $rol->id,
            'username' => 'recepcion',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Recepción',
            'activo' => true,
        ]);

        $this->actingAs($usuario)->get('/sistema/permisos')->assertStatus(403);
    }

    public function test_actualizar_permisos_de_un_rol(): void
    {
        $rol = Role::create(['nombre' => 'Recepcionista', 'descripcion' => 'Recepción']);

        $verClientes = Permiso::where('codigo', 'ver_clientes')->firstOrFail();
        $crearComanda = Permiso::where('codigo', 'crear_comanda')->firstOrFail();

        $response = $this->actingAs($this->admin)->putJson("/sistema/permisos/{$rol->id}", [
            'permisos' => [$verClientes->id, $crearComanda->id],
        ]);

        $response->assertStatus(200)->assertJson(['success' => true]);

        $this->assertEqualsCanonicalizing(
            ['ver_clientes', 'crear_comanda'],
            $rol->fresh()->permisos->pluck('codigo')->all()
        );
    }

    public function test_actualizar_permisos_reemplaza_los_anteriores(): void
    {
        $rol = Role::create(['nombre' => 'Cocinero', 'descripcion' => 'Cocina']);
        $verClientes = Permiso::where('codigo', 'ver_clientes')->firstOrFail();
        $crearComanda = Permiso::where('codigo', 'crear_comanda')->firstOrFail();
        $rol->permisos()->sync([$verClientes->id]);

        $this->actingAs($this->admin)->putJson("/sistema/permisos/{$rol->id}", [
            'permisos' => [$crearComanda->id],
        ])->assertStatus(200);

        $this->assertSame(['crear_comanda'], $rol->fresh()->permisos->pluck('codigo')->all());
    }

    public function test_administrador_conserva_gestion_de_permisos(): void
    {
        $verClientes = Permiso::where('codigo', 'ver_clientes')->firstOrFail();

        $this->actingAs($this->admin)->putJson("/sistema/permisos/{$this->rolAdmin->id}", [
            'permisos' => [$verClientes->id],
        ])->assertStatus(200);

        $codigos = $this->rolAdmin->fresh()->permisos->pluck('codigo')->all();

        $this->assertContains('gestionar_permisos', $codigos);
        $this->assertContains('ver_clientes', $codigos);
        $this->assertNotContains('crear_comanda', $codigos);
    }

    public function test_sin_permisos_no_puede_editar_la_grilla(): void
    {
        $rol = Role::create(['nombre' => 'Recepcionista', 'descripcion' => 'Recepción']);
        $usuario = Usuario::create([
            'rol_id' => $rol->id,
            'username' => 'recepcion',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Recepción',
            'activo' => true,
        ]);

        $verClientes = Permiso::where('codigo', 'ver_clientes')->firstOrFail();

        $this->actingAs($usuario)->putJson("/sistema/permisos/{$rol->id}", [
            'permisos' => [$verClientes->id],
        ])->assertStatus(403);
    }

    public function test_permiso_granular_de_crear_catalogo(): void
    {
        $rol = Role::create(['nombre' => 'Solo Edita', 'descripcion' => 'Sin crear']);

        $editarCatalogo = Permiso::create(['codigo' => 'editar_catalogo', 'descripcion' => 'Editar catálogo', 'modulo' => 'Catálogo']);
        $rol->permisos()->sync([$editarCatalogo->id]);

        $usuario = Usuario::create([
            'rol_id' => $rol->id,
            'username' => 'editor',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Editor',
            'activo' => true,
        ]);

        $categoria = Categoria::create(['nombre' => 'Bebidas', 'activa' => true]);

        $this->actingAs($usuario)->postJson('/catalogo/productos', [
            'categoria_id' => $categoria->id,
            'nombre' => 'Jugo',
            'tipo_precio' => 'definido',
            'precio_usd' => 1.5,
            'activo' => true,
        ])->assertStatus(403);
    }
}
