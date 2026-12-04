<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Repuestos del carrito de cotización que acompañan al lead: referencia, nombre,
     * marca y cantidad de cada uno. Vacío cuando el lead viene del formulario de contacto.
     */
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->json('items')->nullable()->after('page_name');
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropColumn('items');
        });
    }
};
