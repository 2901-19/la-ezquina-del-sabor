<?php

namespace Tests\Feature\Clientes;

use App\Models\Cliente;
use App\Models\Permiso;
use App\Models\Role;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ClienteListadoTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_listado_no_dispara_consultas_por_fila(): void
    {
        $rol = Role::create(['nombre' => 'Recepcion', 'descripcion' => 'Recepción']);
        $permiso = Permiso::create(['codigo' => 'ver_clientes', 'descripcion' => 'Ver clientes']);
        $rol->permisos()->sync([$permiso->id]);

        $usuario = Usuario::create([
            'rol_id' => $rol->id,
            'username' => 'recepcion',
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Recepción',
            'activo' => true,
        ]);

        foreach (range(1, 8) as $i) {
            Cliente::create(['nombre' => 'Cliente '.$i, 'telefono' => '0412-000000'.$i]);
        }

        DB::enableQueryLog();

        $this->actingAs($usuario)
            ->getJson('/clientes/data')
            ->assertStatus(200)
            ->assertJsonPath('recordsTotal', 8);

        $consultas = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(
            2,
            $consultas->filter(fn (string $sql) => str_contains($sql, 'from "comandas"'))->count(),
            'El conteo de comandas debe resolverse con un subselect, no por fila.'
        );

        $this->assertLessThanOrEqual(
            2,
            $consultas->filter(fn (string $sql) => str_contains($sql, 'from "creditos"'))->count(),
            'El saldo debe resolverse con un subselect, no por fila.'
        );
    }
}
