<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Petición que escribe el cliente en el formulario. Llega como mensaje del ticket del
     * Helpdesk y queda guardada con el lead por si el ticket no se pudo crear.
     */
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->text('message')->nullable()->after('phone');
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropColumn('message');
        });
    }
};
