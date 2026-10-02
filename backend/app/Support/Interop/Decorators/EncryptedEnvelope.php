<?php

namespace App\Support\Interop\Decorators;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;

/**
 * DECORADOR CONCRETO: cifra el documento.
 *
 * Deja el contenido clínico ilegible para cualquiera que intercepte el envío,
 * que es el tratamiento reforzado que la Ley 1581 de 2012 y la ISO 27799 exigen
 * para datos de salud.
 *
 * La cabecera se mantiene en claro a propósito: el receptor necesita saber qué
 * le llegó y con qué se cifró antes de poder abrirlo.
 *
 * EL ORDEN IMPORTA, y es la demostración más clara de por qué este patrón no es
 * decorativo:
 *
 * - **Firmar y luego cifrar**: la firma cubre el contenido clínico y viaja
 *   protegida. El receptor descifra y verifica quién redactó la historia.
 * - **Cifrar y luego firmar**: la firma cubre sólo el bloque cifrado. Prueba
 *   quién envió el paquete, pero no ata a nadie al contenido que hay dentro.
 *
 * Con herencia ese orden quedaría congelado en el nombre de una clase; aquí se
 * decide al componer la pila.
 */
final class EncryptedEnvelope extends EnvelopeDecorator
{
    public function seal(): string
    {
        return 'encrypt';
    }

    public function assemble(array $patient, array $observations, Carbon $generatedAt): array
    {
        $payload = $this->inner->assemble($patient, $observations, $generatedAt);

        return [
            'encrypted' => true,
            'cipher' => config('app.cipher', 'AES-256-CBC'),
            'encrypted_at' => $generatedAt->toIso8601String(),
            'ciphertext' => Crypt::encryptString(
                (string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            ),
        ];
    }

    /** Ya no es un documento FHIR legible, sino un objeto cifrado. */
    public function mediaType(): string
    {
        return 'application/jose+json';
    }

    public function filename(Carbon $generatedAt): string
    {
        return $this->suffixFilename($generatedAt, 'cifrado');
    }

    /**
     * Descifra el bloque. La usa el lector del documento sellado.
     *
     * @return array<string, mixed>
     */
    public static function decrypt(string $ciphertext): array
    {
        return (array) json_decode(Crypt::decryptString($ciphertext), true);
    }
}
