<?php

namespace App\Support\Interop\Decorators;

use Illuminate\Support\Carbon;

/**
 * DECORADOR CONCRETO: firma el documento.
 *
 * Envuelve lo que produzca el sobre interior en una capa con su firma, de modo
 * que el prestador receptor pueda comprobar que la historia no fue alterada en
 * tránsito — la integridad y el no repudio que exige la Ley 2015 de 2020.
 *
 * ALCANCE: esto es un esquema demostrativo con HMAC-SHA256 y clave compartida.
 * NO es una firma digital con certificado emitido por una entidad de
 * certificación, que es lo que exigiría un despliegue real contra el nodo
 * nacional. Sirve para demostrar el patrón y la cadena de custodia, no para
 * acreditar validez jurídica.
 */
final class SignedEnvelope extends EnvelopeDecorator
{
    private const ALGORITHM = 'sha256';

    public function seal(): string
    {
        return 'sign';
    }

    public function assemble(array $patient, array $observations, Carbon $generatedAt): array
    {
        // Primero se deja trabajar al sobre interior: el decorador nunca
        // reimplementa lo que envuelve, sólo lo completa.
        $payload = $this->inner->assemble($patient, $observations, $generatedAt);

        return [
            'payload' => $payload,
            'signature' => [
                'algorithm' => 'HMAC-SHA256',
                'value' => $this->sign($payload),
                'signed_at' => $generatedAt->toIso8601String(),
                'signer' => config('app.name'),
                'scheme' => 'demostrativo: clave compartida, sin certificado',
            ],
        ];
    }

    public function filename(Carbon $generatedAt): string
    {
        return $this->suffixFilename($generatedAt, 'firmado');
    }

    /**
     * La firma se calcula sobre el JSON canónico: sin escapes de barras ni de
     * unicode, para que emisor y receptor obtengan exactamente los mismos bytes.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function sign(array $payload): string
    {
        return hash_hmac(
            self::ALGORITHM,
            self::canonical($payload),
            (string) config('interop.seals.signing_key'),
        );
    }

    /**
     * Comprueba una firma recibida.
     *
     * Usa comparación en tiempo constante: comparar con `===` filtraría
     * información por el tiempo de respuesta.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function verify(array $payload, string $signature): bool
    {
        return hash_equals(self::sign($payload), $signature);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function canonical(array $payload): string
    {
        return (string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
