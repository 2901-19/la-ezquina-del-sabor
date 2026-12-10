<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('movimientos_inventario', function (Blueprint $table) {
            $table->foreignId('comanda_detalle_id')
                ->nullable()
                ->after('comanda_id')
                ->constrained('comanda_detalles')
                ->onDelete('set null');

            $table->index('comanda_detalle_id');
        });
    }

    public function down(): void
    {
        Schema::table('movimientos_inventario', function (Blueprint $table) {
            $table->dropConstrainedForeignId('comanda_detalle_id');
        });
    }
};
