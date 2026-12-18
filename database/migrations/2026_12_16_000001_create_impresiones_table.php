<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('impresiones', function (Blueprint $table) {
            $table->id();
            $table->enum('tipo', ['comanda', 'adicional', 'venta', 'prueba']);
            $table->foreignId('comanda_id')->nullable()->constrained('comandas')->onDelete('set null');
            $table->foreignId('usuario_id')->nullable()->constrained('usuarios')->onDelete('set null');

            // Snapshot del DocumentoTicket: se reimprime lo que se imprimió,
            // no el estado actual de la comanda.
            $table->json('documento');
            $table->enum('destino', ['cocina', 'caja'])->default('caja');
            $table->enum('transporte', ['compartida', 'red', 'serie', 'webserial', 'webbluetooth', 'manual', 'nulo'])->nullable();
            $table->enum('estado', ['pendiente', 'impresa', 'error', 'cancelada', 'rezagado'])->default('pendiente');
            $table->unsignedSmallInteger('intentos')->default(0);
            $table->text('ultimo_error')->nullable();
            $table->boolean('duplicado')->default(false);
            $table->timestamp('impresa_at')->nullable();
            $table->timestamps();

            $table->index(['estado', 'created_at']);
            $table->index(['comanda_id', 'tipo']);
            $table->index(['destino', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('impresiones');
    }
};
