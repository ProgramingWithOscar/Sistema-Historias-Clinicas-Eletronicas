<?php

use App\Http\Controllers\Api\AuditLogController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ClinicalCareController;
use App\Http\Controllers\Api\ClinicalEncounterController;
use App\Http\Controllers\Api\ClinicalExportController;
use App\Http\Controllers\Api\ClinicalRecordController;
use App\Http\Controllers\Api\ClinicalTemplateController;
use App\Http\Controllers\Api\DeviceReadingController;
use App\Http\Controllers\Api\InteractionCheckController;
use App\Http\Controllers\Api\PingController;
use App\Http\Controllers\Api\SessionController;
use App\Http\Controllers\Api\TreatmentProtocolController;
use App\Http\Controllers\Api\VocabularyController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/ping', [PingController::class, 'index']);

Route::post('/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    Route::get('/sessions', [SessionController::class, 'index']);
    Route::get('/audit-logs', [AuditLogController::class, 'index']);

    // Ingesta IoT: el patrón Factory Method resuelve el dispositivo en runtime.
    Route::get('/devices', [DeviceReadingController::class, 'devices']);
    Route::get('/device-readings', [DeviceReadingController::class, 'index']);
    Route::post('/device-readings', [DeviceReadingController::class, 'store']);

    // Exportación de la HCE: el patrón Abstract Factory elige, en runtime, la
    // familia completa de serializadores del estándar solicitado.
    Route::get('/exchange-standards', [ClinicalExportController::class, 'standards']);
    Route::post('/clinical-exports', [ClinicalExportController::class, 'store']);

    // Sellos del documento: el patrón Decorator los apila sobre el sobre sin
    // que las tres familias de exportación se enteren.
    Route::get('/exchange-seals', [ClinicalExportController::class, 'seals']);
    Route::post('/clinical-exports/open', [ClinicalExportController::class, 'open']);

    // Atención completa en una peticion: el patrón Facade coordina plantilla,
    // protocolo, nota, verificacion de la formula, exportacion y auditoria.
    Route::post('/clinical-care', [ClinicalCareController::class, 'store']);

    // Notas de atención: el patrón Builder las arma paso a paso y sólo entrega
    // la nota si cumple el contenido mínimo de la Res. 1995 de 1999.
    Route::get('/encounter-types', [ClinicalEncounterController::class, 'types']);
    Route::get('/clinical-encounters', [ClinicalEncounterController::class, 'index']);
    Route::post('/clinical-encounters', [ClinicalEncounterController::class, 'store']);

    // Plantillas de atención: el patrón Prototype entrega una copia profunda de
    // una nota ya configurada, en lugar de rehacerla paso a paso.
    Route::get('/encounter-templates', [ClinicalTemplateController::class, 'index']);
    Route::get('/encounter-templates/{key}/draft', [ClinicalTemplateController::class, 'draft']);
    Route::post('/encounter-templates', [ClinicalTemplateController::class, 'store']);

    // Interacciones medicamentosas: el patrón Adapter hace que fuentes con
    // interfaces incompatibles quepan por el mismo contrato.
    Route::get('/interaction-sources', [InteractionCheckController::class, 'sources']);
    Route::post('/interaction-checks', [InteractionCheckController::class, 'store']);

    // Protocolos de tratamiento: el patrón Composite arma el plan como un árbol
    // y responde las preguntas agregadas sobre cualquiera de sus nodos.
    Route::get('/treatment-protocols', [TreatmentProtocolController::class, 'index']);
    Route::get('/treatment-protocols/{key}', [TreatmentProtocolController::class, 'show']);
    Route::post('/treatment-protocols/{key}/safety-check', [TreatmentProtocolController::class, 'safetyCheck']);

    // Historia clínica de un paciente: el patrón Proxy controla qué parte del
    // expediente ve cada rol y audita también los accesos denegados.
    Route::get('/patients', [ClinicalRecordController::class, 'patients']);
    Route::get('/clinical-records/{patient}', [ClinicalRecordController::class, 'show']);
    Route::get('/clinical-records/{patient}/encounters', [ClinicalRecordController::class, 'encounters']);
    Route::post('/clinical-records/{patient}/export', [ClinicalRecordController::class, 'export']);

    // Vocabularios clínicos: el patrón Flyweight comparte una sola instancia
    // de cada código entre todas las consultas que lo referencien.
    Route::get('/vocabulary/cie10', [VocabularyController::class, 'cie10']);
    Route::get('/vocabulary/loinc', [VocabularyController::class, 'loinc']);
    Route::get('/vocabulary/stats', [VocabularyController::class, 'stats']);

    Route::get('/user', function (Request $request) {
        return $request->user();
    });
});
