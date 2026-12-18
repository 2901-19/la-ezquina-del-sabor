<?php

namespace App\Http\Controllers\Sistema;

use App\Http\Controllers\Controller;
use App\Http\Requests\Sistema\StoreUsuarioRequest;
use App\Http\Requests\Sistema\UpdateUsuarioRequest;
use App\Models\Usuario;
use Illuminate\Http\Request;

class UsuarioController extends Controller
{
    public function index(Request $request)
    {
        return view('sistema.usuarios');
    }

    public function data(Request $request)
    {
        return datatables()->eloquent(Usuario::with('rol'))
            ->filterColumn('rol_id', function ($query, $keyword) {
                $query->whereHas('rol', function ($q) use ($keyword) {
                    $q->where('nombre', 'ilike', "%{$keyword}%");
                });
            })
            ->filterColumn('activo', function ($query, $keyword) {
                $query->where('activo', $keyword === '1');
            })
            ->addColumn('acciones', function ($usuario) {
                $esActivo = (bool) $usuario->activo;
                $etiqueta = $esActivo ? 'Desactivar' : 'Activar';
                $icono = $esActivo ? 'bi-toggle-on' : 'bi-toggle-off';

                return '
                    <div class="row-actions">
                        <button class="icon-btn" data-act="editar" data-id="'.$usuario->id.'" title="Editar">
                            <i class="bi bi-pencil"></i>
                        </button>
                        <button class="icon-btn" data-act="estado" data-id="'.$usuario->id.'" data-activo="'.($esActivo ? '1' : '0').'" data-url="'.route('sistema.usuarios.estado', $usuario).'" title="'.$etiqueta.'">
                            <i class="bi '.$icono.'"></i>
                        </button>
                    </div>
                ';
            })
            ->rawColumns(['acciones'])
            ->make(true);
    }

    public function store(StoreUsuarioRequest $request)
    {
        Usuario::create([
            'rol_id' => $request->rol_id,
            'username' => $request->username,
            'password_hash' => bcrypt($request->password),
            'nombre_completo' => $request->nombre_completo,
            'activo' => true,
        ]);

        return response()->json(['success' => true, 'message' => 'Usuario creado exitosamente.']);
    }

    public function show(Usuario $usuario)
    {
        $usuario->load('rol');

        return response()->json([
            'success' => true,
            'data' => $usuario->only(['id', 'rol_id', 'username', 'nombre_completo', 'activo', 'created_at']),
        ]);
    }

    public function update(UpdateUsuarioRequest $request, Usuario $usuario)
    {
        $data = $request->validated();
        if (! empty($data['password'])) {
            $data['password_hash'] = bcrypt($data['password']);
            unset($data['password']);
        } else {
            unset($data['password']);
        }
        $usuario->update($data);

        return response()->json(['success' => true, 'message' => 'Usuario actualizado exitosamente.']);
    }

    public function cambiarEstado(Usuario $usuario)
    {
        if ((int) $usuario->id === (int) auth()->id() && $usuario->activo) {
            return response()->json([
                'success' => false,
                'message' => 'No puedes desactivar tu propio usuario. Pídeselo a otro administrador.',
            ], 409);
        }

        $usuario->update(['activo' => ! $usuario->activo]);

        return response()->json([
            'success' => true,
            'message' => $usuario->activo ? 'Usuario activado.' : 'Usuario desactivado.',
            'data' => ['activo' => (bool) $usuario->activo],
        ]);
    }
}
