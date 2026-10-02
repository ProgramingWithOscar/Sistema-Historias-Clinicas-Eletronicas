<?php

namespace App\Support\Interop\Decorators;

/**
 * Abre un documento sellado, quitando las capas en orden inverso al que se
 * pusieron.
 *
 * Es lo que haría el prestador que recibe la historia clínica, y es también lo
 * que permite demostrar que los decoradores no destruyen información: el
 * documento que sale de aquí tiene que ser idéntico al que produjo el sobre
 * original.
 *
 * Cada capa se reconoce por su marca (`compressed`, `encrypted`, `signature`),
 * así que el lector no necesita que le digan qué pila se aplicó ni en qué orden.
 */
final class SealedDocumentReader
{
    /**
     * Resultado de abrir el documento.
     *
     * @param  array<string, mixed>  $document
     * @return array{document: array<string, mixed>, seals: list<string>, signature_valid: bool|null}
     */
    public function open(array $document): array
    {
        $capas = [];
        $firmaValida = null;

        while (true) {
            if (($document['compressed'] ?? false) === true) {
                $capas[] = 'compress';
                $document = CompressedEnvelope::decompress((string) $document['data']);

                continue;
            }

            if (($document['encrypted'] ?? false) === true) {
                $capas[] = 'encrypt';
                $document = EncryptedEnvelope::decrypt((string) $document['ciphertext']);

                continue;
            }

            if (isset($document['signature'], $document['payload'])) {
                $capas[] = 'sign';
                $payload = (array) $document['payload'];

                // Si alguien alteró el contenido en tránsito, la firma deja de
                // cuadrar y esto sale en `false`.
                $firmaValida = SignedEnvelope::verify(
                    $payload,
                    (string) ($document['signature']['value'] ?? ''),
                );

                $document = $payload;

                continue;
            }

            break;
        }

        return [
            'document' => $document,
            // En el orden en que se aplicaron, no en el que se retiraron.
            'seals' => array_reverse($capas),
            'signature_valid' => $firmaValida,
        ];
    }
}
