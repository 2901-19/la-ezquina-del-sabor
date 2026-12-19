<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('comandas', function (Blueprint $table) {
            $table->boolean('es_delivery')->default(false)->after('telefono_delivery');
        });

        Schema::table('comanda_detalles', function (Blueprint $table) {
            $table->dropColumn('tipo_entrega');
        });
    }

    public function down(): void
    {
        Schema::table('comanda_detalles', function (Blueprint $table) {
            $table->enum('tipo_entrega', ['comer_aqui', 'llevar', 'delivery'])->default('comer_aqui');
        });

        Schema::table('comandas', function (Blueprint $table) {
            $table->dropColumn('es_delivery');
        });
    }
};
