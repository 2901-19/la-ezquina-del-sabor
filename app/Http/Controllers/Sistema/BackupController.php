<?php

namespace App\Http\Controllers\Sistema;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Artisan;

class BackupController extends Controller
{
    public function descargar()
    {
        $codigo = Artisan::call('backup:crear');

        if ($codigo !== 0) {
            return response()->json([
                'success' => false,
                'message' => 'No se pudo generar el respaldo. Revisa los logs del servidor.',
            ], 500);
        }

        $archivos = glob(storage_path('app/backups/*.sql')) ?: [];
        sort($archivos);
        $ultimo = end($archivos);

        if (! $ultimo) {
            return response()->json(['success' => false, 'message' => 'No se encontró el respaldo generado.'], 500);
        }

        return response()->download($ultimo, basename($ultimo), ['Content-Type' => 'application/sql']);
    }
}
