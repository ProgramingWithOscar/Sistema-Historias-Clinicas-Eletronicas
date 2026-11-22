<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Borradores de notas de atención y sus versiones (patrón Memento).
 *
 * `clinical_drafts` guarda el estado ACTUAL del borrador: lo que el médico
 * tiene en pantalla ahora mismo.
 *
 * `clinical_draft_versions` es el almacén del CUIDADOR: cada fila es un memento
 * y su contenido va sellado en `sealed_state`. Lo único legible de una versión
 * es su metadato —número, etiqueta, campos cambiados, estado—, que es todo lo
 * que el cuidador necesita para gestionarla.
 *
 * Ninguna versión se borra. Deshacer la marca como `undone`; si después hay una
 * edición nueva, las deshechas pasan a `discarded`. Las tres siguen ahí: la
 * Res. 1995 de 1999 no permite que lo escrito desaparezca sin rastro.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clinical_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('author_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('patient_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('encounter_type', 40);
            $table->json('content');
            $table->foreignId('encounter_id')->nullable()->constrained('clinical_encounters')->nullOnDelete();
            $table->timestamp('finalized_at')->nullable();
            $table->timestamps();

            $table->index(['author_id', 'finalized_at']);
        });

        Schema::create('clinical_draft_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinical_draft_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('label', 200);
            $table->text('sealed_state');
            $table->json('changed_fields');
            $table->string('status', 20)->default('active');   // active | undone | discarded
            $table->timestamps();

            $table->unique(['clinical_draft_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clinical_draft_versions');
        Schema::dropIfExists('clinical_drafts');
    }
};
