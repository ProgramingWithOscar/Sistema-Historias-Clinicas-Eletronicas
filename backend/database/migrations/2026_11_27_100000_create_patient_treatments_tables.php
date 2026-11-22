<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tratamientos asignados a pacientes (patrón State).
 *
 * `state` guarda el NOMBRE del estado actual; el comportamiento no está en la
 * base de datos sino en una clase por estado. `patient_treatment_events` es la
 * bitácora de transiciones: de qué estado a cuál, por qué acción, quién y con
 * qué motivo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_treatments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained('users')->cascadeOnDelete();
            $table->string('protocol_key', 60);
            $table->foreignId('prescribed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('state', 20)->index();      // scheduled | active | suspended | completed | cancelled
            $table->unsignedSmallInteger('current_phase')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('phase_started_at')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->string('suspension_reason', 250)->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
        });

        Schema::create('patient_treatment_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_treatment_id')->constrained()->cascadeOnDelete();
            $table->string('action', 20);
            $table->string('from_state', 20)->nullable();
            $table->string('to_state', 20);
            $table->unsignedSmallInteger('phase')->default(0);
            $table->string('reason', 250)->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_treatment_events');
        Schema::dropIfExists('patient_treatments');
    }
};
