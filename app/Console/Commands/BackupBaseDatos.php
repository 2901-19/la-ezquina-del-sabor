<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

class BackupBaseDatos extends Command
{
    protected $signature = 'backup:crear';

    protected $description = 'Genera un respaldo SQL de la base de datos en storage/app/backups';

    public function handle(): int
    {
        $conexion = config('database.connections.pgsql');
        $directorio = storage_path('app/backups');

        if (! is_dir($directorio)) {
            mkdir($directorio, 0755, true);
        }

        $archivo = $directorio.'/backup-'.now()->format('Ymd-His').'.sql';

        $proceso = new Process([
            'pg_dump',
            '--host='.$conexion['host'],
            '--port='.$conexion['port'],
            '--username='.$conexion['username'],
            '--no-password',
            '--format=plain',
            '--file='.$archivo,
            $conexion['database'],
        ]);

        $proceso->setEnv(['PGPASSWORD' => (string) $conexion['password']]);
        $proceso->setTimeout(300);
        $proceso->run();

        if (! $proceso->isSuccessful()) {
            $this->error('No se pudo generar el respaldo: '.$proceso->getErrorOutput());

            return self::FAILURE;
        }

        $this->podar($directorio);
        $this->info('Respaldo generado: '.$archivo);

        return self::SUCCESS;
    }

    /**
     * Conserva los respaldos de los últimos 30 días.
     */
    private function podar(string $directorio): void
    {
        $limite = now()->subDays(30)->getTimestamp();

        foreach (glob($directorio.'/*.sql') ?: [] as $archivo) {
            if (filemtime($archivo) < $limite) {
                @unlink($archivo);
            }
        }
    }
}
