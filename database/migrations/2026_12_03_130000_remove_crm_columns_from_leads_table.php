<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Los leads ya no se envían a HubSpot: se quita el estado de ese envío.
     */
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropIndex(['client', 'crm_status']);
            $table->dropColumn(['crm_status', 'crm_error', 'crm_sent_at']);
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->string('crm_status', 20)->default('pendiente');
            $table->text('crm_error')->nullable();
            $table->timestamp('crm_sent_at')->nullable();

            $table->index(['client', 'crm_status']);
        });
    }
};
