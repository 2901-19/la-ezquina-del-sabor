<?php

namespace Tests\Feature\Sistema;

use App\Models\Permiso;
use App\Models\Role;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UsuarioCrudTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $user;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::create(['nombre' => 'Admin', 'descripcion' => 'Admin']);
        $permisoVer = Permiso::create(['codigo' => 'ver_usuarios', 'descripcion' => 'Ver usuarios']);
        $permisoEditar = Permiso::create(['codigo' => 'gestionar_usuarios', 'descripcion' => 'Gestionar usuarios']);
        $role->permisos()->sync([$permisoVer->id, $permisoEditar->id]);

        $this->user = Usuario::create([
            'rol_id' => $role->id,
            'username' => 'admin',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Admin',
            'activo' => true,
        ]);
    }

    public function test_data_filtra_por_rol(): void
    {
        $admin = Role::create(['nombre' => 'Administrador', 'descripcion' => 'Administración']);
        $cocinero = Role::create(['nombre' => 'Cocinero', 'descripcion' => 'Cocina']);

        Usuario::create(['rol_id' => $admin->id, 'username' => 'jefe', 'password_hash' => bcrypt('1234'), 'nombre_completo' => 'Jefe', 'activo' => true]);
        Usuario::create(['rol_id' => $cocinero->id, 'username' => 'chef', 'password_hash' => bcrypt('1234'), 'nombre_completo' => 'Chef', 'activo' => true]);

        $response = $this->actingAs($this->user)->getJson('/sistema/usuarios/data?columns[1][data]=rol.nombre&columns[1][name]=rol_id&columns[1][search][value]=Cocinero');

        $response->assertStatus(200)
            ->assertJsonFragment(['nombre_completo' => 'Chef'])
            ->assertJsonMissing(['nombre_completo' => 'Jefe']);
    }

    public function test_data_filtra_por_estado(): void
    {
        Usuario::create(['rol_id' => $this->user->rol_id, 'username' => 'activo1', 'password_hash' => bcrypt('1234'), 'nombre_completo' => 'Activo Uno', 'activo' => true]);
        Usuario::create(['rol_id' => $this->user->rol_id, 'username' => 'inactivo1', 'password_hash' => bcrypt('1234'), 'nombre_completo' => 'Inactivo Uno', 'activo' => false]);

        $response = $this->actingAs($this->user)->getJson('/sistema/usuarios/data?columns[2][data]=activo&columns[2][name]=activo&columns[2][search][value]=0');

        $response->assertStatus(200)
            ->assertJsonFragment(['nombre_completo' => 'Inactivo Uno'])
            ->assertJsonMissing(['nombre_completo' => 'Activo Uno']);
    }

    public function test_desactivar_conserva_el_usuario_y_no_lo_borra(): void
    {
        $usuario = Usuario::create([
            'rol_id' => $this->user->rol_id,
            'username' => 'cajero',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Cajero',
            'activo' => true,
        ]);

        $response = $this->actingAs($this->user)
            ->patchJson('/sistema/usuarios/'.$usuario->id.'/estado');

        $response->assertStatus(200)->assertJson(['success' => true]);

        $this->assertDatabaseHas('usuarios', ['id' => $usuario->id, 'activo' => false]);
    }

    public function test_activar_usuario_desactivado(): void
    {
        $usuario = Usuario::create([
            'rol_id' => $this->user->rol_id,
            'username' => 'cajero',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Cajero',
            'activo' => false,
        ]);

        $response = $this->actingAs($this->user)
            ->patchJson('/sistema/usuarios/'.$usuario->id.'/estado');

        $response->assertStatus(200)->assertJson(['success' => true]);
        $this->assertTrue($usuario->fresh()->activo);
    }

    public function test_no_puede_desactivar_su_propio_usuario(): void
    {
        $response = $this->actingAs($this->user)
            ->patchJson('/sistema/usuarios/'.$this->user->id.'/estado');

        $response->assertStatus(409);
        $this->assertTrue($this->user->fresh()->activo);
    }

    public function test_cambiar_estado_requiere_permiso(): void
    {
        $rolSinPermiso = Role::create(['nombre' => 'Consulta', 'descripcion' => 'Solo lectura']);
        $consulta = Usuario::create([
            'rol_id' => $rolSinPermiso->id,
            'username' => 'consulta',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Consulta',
            'activo' => true,
        ]);

        $response = $this->actingAs($consulta)
            ->patchJson('/sistema/usuarios/'.$this->user->id.'/estado');

        $response->assertStatus(403);
    }
}
