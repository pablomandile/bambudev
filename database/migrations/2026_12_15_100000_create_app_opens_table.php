<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Una fila por cada vez que alguien abre una app: es el historial del que
     * salen las estadísticas de Admin. app_user_recents solo guarda la última.
     */
    public function up(): void
    {
        Schema::create('app_opens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('micro_app_id')->constrained()->cascadeOnDelete();
            // Null: la abrió un invitado, o la cuenta se borró después.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('opened_at')->index();

            $table->index(['micro_app_id', 'opened_at']);
            $table->index(['user_id', 'opened_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_opens');
    }
};
