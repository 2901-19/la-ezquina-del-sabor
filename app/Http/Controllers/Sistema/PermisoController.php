<?php

namespace App\Http\Controllers\Sistema;

use App\Http\Controllers\Controller;
use App\Models\Permiso;
use App\Models\Role;
use Illuminate\Http\Request;

class PermisoController extends Controller
{
    public function index()
    {
        $roles = Role::with('permisos')->orderBy('nombre')->get();
        $permisos = Permiso::orderBy('modulo')->orderBy('descripcion')->get()->groupBy('modulo');

        return view('sistema.permisos', compact('roles', 'permisos'));
    }

    public function update(Request $request, Role $rol)
    {
        $validated = $request->validate([
            'permisos' => 'nullable|array',
            'permisos.*' => 'integer|exists:permisos,id',
        ]);

        $permisos = collect($validated['permisos'] ?? [])->map(fn ($id) => (int) $id);

        // Salvaguarda: el Administrador no puede perder la gestión de permisos.
        if ($rol->nombre === 'Administrador') {
            $gestion = Permiso::where('codigo', 'gestionar_permisos')->value('id');

            if ($gestion) {
                $permisos->push((int) $gestion);
            }
        }

        $rol->permisos()->sync($permisos->unique()->values()->all());

        return response()->json([
            'success' => true,
            'message' => 'Permisos de '.$rol->nombre.' actualizados exitosamente.',
        ]);
    }
}
