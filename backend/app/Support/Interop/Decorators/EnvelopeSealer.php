<?php

namespace App\Support\Interop\Decorators;

use App\Support\Interop\Contracts\ExchangeEnvelope;
use Illuminate\Validation\ValidationException;

/**
 * Arma la pila de decoradores sobre el sobre que entregó la fábrica.
 *
 * Es el único punto que conoce los sellos concretos. A partir de aquí todo
 * vuelve a ser `ExchangeEnvelope`, y el exportador no distingue un sobre pelado
 * de uno firmado, cifrado y comprimido.
 */
final class EnvelopeSealer
{
    /** @var list<string> */
    private const SEALS = ['sign', 'encrypt', 'compress'];

    /**
     * Envuelve el sobre en el orden recibido.
     *
     * El orden es del cliente a propósito: firmar y luego cifrar no es lo mismo
     * que cifrar y luego firmar, y esa decisión es del prestador que envía.
     *
     * @param  list<string>  $seals
     *
     * @throws ValidationException si algún sello no está soportado
     */
    public function seal(ExchangeEnvelope $envelope, array $seals): ExchangeEnvelope
    {
        foreach ($seals as $seal) {
            $envelope = match ($seal) {
                'sign' => new SignedEnvelope($envelope),
                'encrypt' => new EncryptedEnvelope($envelope),
                'compress' => new CompressedEnvelope($envelope),
                default => throw ValidationException::withMessages([
                    'seals' => "El sello «{$seal}» no está soportado.",
                ]),
            };
        }

        return $envelope;
    }

    /** @return list<string> */
    public static function supported(): array
    {
        return self::SEALS;
    }

    /**
     * Catálogo para la interfaz.
     *
     * @return list<array<string, mixed>>
     */
    public static function catalog(): array
    {
        return [
            [
                'seal' => 'sign',
                'label' => 'Firma digital',
                'purpose' => 'Integridad y no repudio del documento (Ley 2015 de 2020)',
                'note' => 'Esquema demostrativo HMAC-SHA256, sin certificado de entidad certificadora',
            ],
            [
                'seal' => 'encrypt',
                'label' => 'Cifrado',
                'purpose' => 'Confidencialidad de datos sensibles en tránsito (Ley 1581 de 2012, ISO 27799)',
                'note' => 'Cifrador de Laravel (AES-256-CBC con MAC)',
            ],
            [
                'seal' => 'compress',
                'label' => 'Compresión',
                'purpose' => 'Reduce el tamaño del expediente para el envío',
                'note' => 'gzip nivel 9, codificado en base64',
            ],
        ];
    }
}
