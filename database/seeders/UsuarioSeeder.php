<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\Usuario;
use Illuminate\Database\Seeder;

class UsuarioSeeder extends Seeder
{
    public function run(): void
    {
        $adminRole = Role::where('nombre', 'Administrador')->first();
        $recepcionistaRole = Role::where('nombre', 'Recepcionista')->first();
        $cocineroRole = Role::where('nombre', 'Cocinero')->first();

        Usuario::firstOrCreate(['username' => 'admin'], [
            'rol_id' => $adminRole->id,
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Carlos Mendoza',
            'activo' => true,
        ]);

        Usuario::firstOrCreate(['username' => 'recepcion'], [
            'rol_id' => $recepcionistaRole->id,
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'María López',
            'activo' => true,
        ]);

        Usuario::firstOrCreate(['username' => 'cocina'], [
            'rol_id' => $cocineroRole->id,
            'password_hash' => bcrypt('1234'),
            'nombre_completo' => 'Pedro Sánchez',
            'activo' => true,
        ]);
    }
}
