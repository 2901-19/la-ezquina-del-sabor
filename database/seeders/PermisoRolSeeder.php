<?php

namespace Database\Seeders;

use App\Models\Permiso;
use App\Models\Role;
use Illuminate\Database\Seeder;

class PermisoRolSeeder extends Seeder
{
    public function run(): void
    {
        $admin = Role::where('nombre', 'Administrador')->first();
        $recepcion = Role::where('nombre', 'Recepcionista')->first();
        $cocina = Role::where('nombre', 'Cocinero')->first();

        // Administrador: todos los permisos
        $admin->permisos()->sync(Permiso::pluck('id')->toArray());

        // Recepcionista: comandas, clientes, créditos y jornada
        $recepcion->permisos()->sync($this->ids([
            'crear_comanda',
            'editar_comanda',
            'anular_comanda',
            'imprimir_comanda',
            'marcar_entrega',
            'cobrar',
            'ver_catalogo',
            'ver_clientes',
            'crear_clientes',
            'editar_clientes',
            'ver_canjes', 'emitir_tarjetas',
            'gestionar_creditos',
            'abrir_jornada',
            'cierre_jornada',
        ]));

        // Cocinero: cocina, catálogo y recetas
        $cocina->permisos()->sync($this->ids([
            'ver_catalogo',
            'editar_catalogo',
            'editar_recetas',
            'ver_inventario',
            'editar_inventario',
            'marcar_entrega',
            'imprimir_comanda',
            'ver_clientes',
        ]));
    }

    /**
     * @param  array<int, string>  $codigos
     * @return array<int, int>
     */
    private function ids(array $codigos): array
    {
        return Permiso::whereIn('codigo', $codigos)->pluck('id')->toArray();
    }
}
