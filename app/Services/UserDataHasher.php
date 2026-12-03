<?php

namespace App\Services;

/**
 * Normaliza y cifra con SHA-256 los datos de contacto de un lead para las plataformas
 * de publicidad (ANA-02 y ANA-03). Google y Meta solo reciben el hash, nunca el dato
 * en claro, y cada una pide su propia normalización antes de cifrar.
 */
class UserDataHasher
{
    /**
     * Indicativo telefónico por país del catálogo y longitudes válidas del número
     * nacional, para completar los teléfonos que se escriben sin indicativo.
     */
    private const PHONE_CODES = [
        'CO' => ['57', [10]],
        'BR' => ['55', [10, 11]],
        'MX' => ['52', [10]],
        'AR' => ['54', [10, 11]],
        'CL' => ['56', [9]],
        'PE' => ['51', [9]],
        'EC' => ['593', [9]],
        'US' => ['1', [10]],
        'ES' => ['34', [9]],
        'PT' => ['351', [9]],
    ];

    /**
     * Datos para las conversiones mejoradas de Google Ads, con los nombres de campo
     * que acepta Google (user_data). Los campos sin dato no se incluyen.
     */
    public function forGoogle(?string $email, ?string $phone, string $country): array
    {
        $phone = $this->phoneE164($phone, $country);

        return array_filter([
            'sha256_email_address' => $email ? $this->hash($this->googleEmail($email)) : null,
            'sha256_phone_number' => $phone ? $this->hash($phone) : null,
        ]);
    }

    /**
     * Datos del usuario para la API de Conversiones de Meta (em, ph, fn, country).
     */
    public function forMeta(?string $email, ?string $phone, ?string $name, string $country): array
    {
        $phone = $this->phoneE164($phone, $country);
        $firstName = $name ? mb_strtolower(preg_split('/\s+/u', trim($name))[0] ?? '') : '';

        return array_filter([
            'em' => $email ? [$this->hash($this->email($email))] : null,
            // Meta pide el número con indicativo y sin el signo "+"
            'ph' => $phone ? [$this->hash(ltrim($phone, '+'))] : null,
            'fn' => $firstName !== '' ? [$this->hash($firstName)] : null,
            'country' => [$this->hash(strtolower($country))],
        ]);
    }

    public function email(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    /**
     * Google además quita los puntos de la parte local en las cuentas de Gmail.
     */
    public function googleEmail(string $email): string
    {
        $email = $this->email($email);
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        if (in_array($domain, ['gmail.com', 'googlemail.com'], true)) {
            $local = str_replace('.', '', $local);
        }

        return $domain === '' ? $local : "{$local}@{$domain}";
    }

    /**
     * Teléfono en formato E.164 (+573001234567). Si se escribió sin indicativo se
     * usa el del país del cliente; si no se puede determinar, devuelve null.
     */
    public function phoneE164(?string $phone, string $country): ?string
    {
        if (! $phone) {
            return null;
        }

        $phone = trim($phone);
        $digits = preg_replace('/\D/', '', $phone);

        if (str_starts_with($phone, '+')) {
            $full = $digits;
        } elseif (str_starts_with($digits, '00')) {
            $full = substr($digits, 2);
        } else {
            [$code, $lengths] = self::PHONE_CODES[strtoupper($country)] ?? [null, []];

            if (! $code) {
                return null;
            }

            // Número que ya trae el indicativo del país, aunque sin "+"
            $hasCode = str_starts_with($digits, $code) && in_array(strlen($digits) - strlen($code), $lengths, true);
            $full = $hasCode ? $digits : $code.$digits;
        }

        // E.164 admite hasta 15 dígitos; menos de 8 no es un número completo
        return strlen($full) >= 8 && strlen($full) <= 15 ? "+{$full}" : null;
    }

    public function hash(string $value): string
    {
        return hash('sha256', $value);
    }
}
