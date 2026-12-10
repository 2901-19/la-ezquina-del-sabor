<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

class GenerarRespaldo implements ShouldQueue
{
    use Queueable;

    public int $timeout = 300;

    public function handle(): void
    {
        // Evita dos pg_dump simultáneos si se pulsa el botón varias veces.
        $lock = Cache::lock('respaldo:generar', 600);

        if (! $lock->get()) {
            return;
        }

        try {
            Artisan::call('backup:crear');
        } finally {
            $lock->release();
        }
    }
}
