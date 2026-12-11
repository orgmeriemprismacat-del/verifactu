<?php

declare(strict_types=1);

/** UC-015 #2170: plain-text provenance, preserving the existing stored labels. */
final class PackEnrollmentConegut
{
    private const OPTIONS = [
        "Me l'han recomanat",
        "L'he trobat en un cercador (Google, Bing...)",
        "L'he vist a les xarxes socials (Facebook, Instagram, Twitter...)",
        "L'he vist al web de PrisMa",
        "He rebut el butlletí electronic (Newsletter)",
        "He rebut el butlletí electrònic (Newsletter)",
    ];

    public static function validate($value): string
    {
        if (!is_string($value)) {
            throw new InvalidArgumentException('PACK_CONEGUT_INVALID', 422);
        }

        $value = trim($value);
        if (in_array($value, self::OPTIONS, true)) {
            return $value;
        }

        if (strpos($value, 'Altres: ') === 0) {
            $other = trim(substr($value, strlen('Altres: ')));
            if ($other !== '' && strpbrk($other, '<>') === false) {
                return 'Altres: ' . $other;
            }
        }

        throw new InvalidArgumentException('PACK_CONEGUT_INVALID', 422);
    }
}
