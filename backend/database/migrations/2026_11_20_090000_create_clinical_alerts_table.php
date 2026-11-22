<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Alertas clínicas y marca de revisión del expediente (patrón Mediator).
 *
 * Una alerta va dirigida a un ROL, no a una persona: la lee cualquier
 * enfermero o cualquier médico de turno. Cuando el mediador escala un evento,
 * crea una alerta por rol, y cada una se atiende por separado.
 *
 * La marca de revisión vive en el paciente porque es un estado del
 * expediente: «aquí pasó algo que nadie ha mirado todavía». La pone y la quita
 * el mediador, nunca el módulo que detectó el problema.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clinical_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained('users')->cascadeOnDelete();
            $table->string('source', 40);            // vital_signs | medications
            $table->string('target_role', 20)->index();
            $table->string('priority', 20);          // urgente | alta
            $table->string('title', 200);
            $table->json('detail')->nullable();
            $table->foreignId('acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('acknowledged_at')->nullable()->index();
            $table->timestamps();

            $table->index(['patient_id', 'acknowledged_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('review_required_at')->nullable()->after('allergies');
            $table->string('review_reason', 250)->nullable()->after('review_required_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['review_required_at', 'review_reason']);
        });

        Schema::dropIfExists('clinical_alerts');
    }
};
