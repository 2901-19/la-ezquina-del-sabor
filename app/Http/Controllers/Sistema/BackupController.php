<?php

namespace App\Http\Controllers\Sistema;

use App\Http\Controllers\Controller;
use App\Jobs\GenerarRespaldo;

class BackupController extends Controller
{
    public function descargar()
    {
        // El dump corre en cola: la petición no se queda esperando a pg_dump.
        GenerarRespaldo::dispatch();

        $archivos = glob(storage_path('app/backups/*.sql')) ?: [];
        sort($archivos);
        $ultimo = end($archivos);

        if (! $ultimo) {
            return response()->json([
                'success' => true,
                'message' => 'El respaldo se está generando. Vuelve a intentarlo en unos segundos.',
            ], 202);
        }

        return response()->download($ultimo, basename($ultimo), ['Content-Type' => 'application/sql']);
    }
}
