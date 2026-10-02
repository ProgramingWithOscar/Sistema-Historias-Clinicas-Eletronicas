<?php

namespace App\Support\Interop\Decorators;

use Illuminate\Support\Carbon;

/**
 * DECORADOR CONCRETO: comprime el documento.
 *
 * Un expediente completo con años de lecturas de dispositivos IoT no viaja
 * crudo. Comprimir antes de enviarlo reduce el tamaño de forma apreciable, y es
 * una preocupación de transporte totalmente ajena a lo clínico — exactamente el
 * tipo de responsabilidad que conviene añadir desde fuera en lugar de meterla en
 * los tres sobres.
 */
final class CompressedEnvelope extends EnvelopeDecorator
{
    public function seal(): string
    {
        return 'compress';
    }

    public function assemble(array $patient, array $observations, Carbon $generatedAt): array
    {
        $payload = $this->inner->assemble($patient, $observations, $generatedAt);

        $json = (string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $comprimido = (string) gzencode($json, 9);

        return [
            'compressed' => true,
            'algorithm' => 'gzip',
            'original_bytes' => strlen($json),
            'compressed_bytes' => strlen($comprimido),
            // En base64 porque el documento viaja como JSON y gzip es binario.
            'data' => base64_encode($comprimido),
        ];
    }

    public function filename(Carbon $generatedAt): string
    {
        return $this->inner->filename($generatedAt).'.gz';
    }

    /**
     * @return array<string, mixed>
     */
    public static function decompress(string $data): array
    {
        return (array) json_decode(
            (string) gzdecode((string) base64_decode($data, true)),
            true,
        );
    }
}
