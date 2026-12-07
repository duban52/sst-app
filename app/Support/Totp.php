<?php

namespace App\Support;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/** Códigos de un solo uso de apps autenticadoras (RFC 6238: SHA-1, 6 dígitos, 30 segundos). */
class Totp
{
    private const B32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function secreto(): string
    {
        $bits = '';
        foreach (str_split(random_bytes(20)) as $c) {
            $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(fn ($g) => self::B32[bindec($g)], str_split($bits, 5)));
    }

    public static function codigo(string $secreto, int $paso): string
    {
        $bits = implode('', array_map(fn ($c) => str_pad(decbin(strpos(self::B32, $c)), 5, '0', STR_PAD_LEFT), str_split(strtoupper($secreto))));
        $clave = implode('', array_map(fn ($b) => chr(bindec($b)), str_split(substr($bits, 0, intdiv(strlen($bits), 8) * 8), 8)));
        $h = hash_hmac('sha1', pack('J', $paso), $clave, true);
        $o = ord($h[19]) & 0xF;
        $n = ((ord($h[$o]) & 0x7F) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]);

        return str_pad((string) ($n % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /** Paso de tiempo del código válido (acepta ±30 s de desfase del reloj del celular) o null. */
    public static function verificar(string $secreto, string $codigo, ?int $ultimoPaso = null): ?int
    {
        $ahora = intdiv(now()->timestamp, 30);
        foreach ([$ahora, $ahora - 1, $ahora + 1] as $paso) {
            // Un código ya usado no se acepta otra vez.
            if ($paso > (int) $ultimoPaso && hash_equals(self::codigo($secreto, $paso), $codigo)) {
                return $paso;
            }
        }

        return null;
    }

    public static function uri(string $secreto, string $cuenta): string
    {
        $emisor = rawurlencode(config('app.name'));

        return "otpauth://totp/{$emisor}:".rawurlencode($cuenta)."?secret={$secreto}&issuer={$emisor}";
    }

    public static function qr(string $uri): string
    {
        return (new Writer(new ImageRenderer(new RendererStyle(220, 1), new SvgImageBackEnd)))->writeString($uri);
    }
}
