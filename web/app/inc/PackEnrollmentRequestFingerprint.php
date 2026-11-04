<?php

declare(strict_types=1);

/**
 * UC-015 / UC-107 — canonical request fingerprint for idempotent PACK signup.
 *
 * Shape validation precedes database locks, IDPAG allocation and SMTP. The
 * canonical JSON is byte-identical for every previously accepted scalar POST
 * request; arrays/objects must not be cast to the ambiguous string "Array".
 */
final class PackEnrollmentRequestFingerprint
{
    private const FIELDS = [
        'nom', 'cog', 'dni', 'telf', 'email', 'adreca', 'codiPostal', 'poblacio',
        'perfil', 'perfilAltres', 'titulacio', 'titulacioAltres', 'titulacioSecundaria',
        'titulacioEstudiant', 'tbTitulacio', 'conegut', 'comentaris', 'mailing', 'idPack',
    ];

    /** @return array<string,string> */
    public static function canonicalPayload(array $request): array
    {
        $payload = [];
        foreach (self::FIELDS as $field) {
            $value = $request[$field] ?? '';
            if (!is_scalar($value)) {
                throw new InvalidArgumentException('PACK_REQUEST_FIELD_INVALID', 422);
            }
            $normalized = trim((string) $value);
            $payload[$field] = str_replace(["\r\n", "\r"], "\n", $normalized);
        }
        ksort($payload);
        return $payload;
    }

    public static function hash(array $request): string
    {
        $json = json_encode(
            self::canonicalPayload($request),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION
        );
        if (!is_string($json)) {
            throw new InvalidArgumentException('PACK_REQUEST_ENCODING_INVALID', 422);
        }
        return hash('sha256', $json);
    }
}
