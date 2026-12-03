<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // Deuda perdonada en una inscripción a un vacacional: el saldo baja sin que entre dinero
        // (no es un pago ni suma a los ingresos). Queda quién, cuánto y por qué; se puede deshacer.
        Schema::create('vacacional_condonaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inscripcion_id')->references('id')->on('vacacional_inscripciones')->cascadeOnDelete();
            $table->decimal('valor', 12, 2);
            $table->string('motivo', 255);
            $table->unsignedBigInteger('usuario_creacion_id')->nullable();
            $table->string('usuario_creacion_nombre')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vacacional_condonaciones');
    }
};
