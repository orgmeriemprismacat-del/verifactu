<?php

declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


// Exact promoted copies of the SIF UC087 boundary and its two dependencies.
// PAY is deployed separately; it must not read another application's filesystem.
// Keep the three fixed promotion dependencies literal for the release audit.
// The same class_exists guards preserve the original autoload/require behavior.
if (!class_exists('Prisma\\Sif\\Exception\\SifException')) {
    require_once PrismaWebLayout::path('inc/uc087/SifException.php');
}
if (!class_exists('Prisma\\Sif\\Aeat\\AeatRecipientCountryCatalog')) {
    require_once PrismaWebLayout::path('inc/uc087/AeatRecipientCountryCatalog.php');
}
if (!class_exists('Prisma\\Sif\\Service\\FiscalRecipientIdentificationBoundary')) {
    require_once PrismaWebLayout::path('inc/uc087/FiscalRecipientIdentificationBoundary.php');
}

final class FiscalRecipientIdentification
{
    private const LABELS = [
        'NIF' => 'NIF espanyol', '02' => 'NIF-IVA estranger', '03' => 'Passaport',
        '04' => "Document d'identitat del país", '05' => 'Certificat de residència',
        '06' => 'Altre document acreditatiu',
    ];

    public static function normalize(array $billing): array
    {
        try {
            return \Prisma\Sif\Service\FiscalRecipientIdentificationBoundary::normalizeForCheckout($billing);
        } catch (\Prisma\Sif\Exception\SifException $error) {
            throw new RuntimeException($error->getCode() === 409
                ? 'BILLING_IDENTIFICATION_REVIEW_REQUIRED' : 'BILLING_IDENTIFICATION_INVALID',
                $error->getCode(), $error);
        }
    }

    public static function fieldsHtml(array $billing): string
    {
        $html = '<fieldset><legend>Identificació fiscal del destinatari</legend>'
            . '<p>Si el domicili és fora d’Espanya, indica el tipus de document. '
            . 'El país emissor del document pot ser diferent del país del domicili.</p>'
            . '<label for="bill-id-type">Tipus de document</label>'
            . '<select id="bill-id-type" name="billing_id_type">'
            . '<option value="">Selecciona quan correspongui</option>';
        foreach (self::LABELS as $code => $label) {
            $html .= '<option value="' . self::e($code) . '"'
                . (($billing['id_type'] ?? '') === $code ? ' selected' : '') . '>'
                . self::e($label) . '</option>';
        }
        return $html . '</select><label for="bill-id-country">País emissor del document '
            . '(dues lletres; només per a documents estrangers)</label>'
            . '<input id="bill-id-country" name="billing_id_country" maxlength="2" value="'
            . self::e($billing['id_country'] ?? '') . '"></fieldset>';
    }

    public static function summaryHtml(array $billing): string
    {
        if (!isset($billing['id_type'])) return '';
        return '<p>Document: ' . self::e(self::LABELS[$billing['id_type']] ?? '')
            . (isset($billing['id_country']) ? ' · País emissor: ' . self::e($billing['id_country']) : '')
            . '</p>';
    }

    private static function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
