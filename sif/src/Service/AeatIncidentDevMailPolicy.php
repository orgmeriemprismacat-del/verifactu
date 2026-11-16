<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Explicit AEAT incident DEV SMTP redirect policy.
 *
 * Authentication comes separately from WEB_DEV.params/autentificacioSecretaria.
 * The WEB runtime supplies only the QA delivery destination. This policy is
 * specific to the AEAT incident worker: it must not relax the global SIF mail
 * loader or enable unrelated SIF notification workers.
 */
final class AeatIncidentDevMailPolicy
{
    public static function testRecipient(mixed $mode, mixed $recipient): string
    {
        if (!is_string($mode)
            || strtolower(trim($mode)) !== 'redirect'
            || !is_string($recipient)
            || $recipient === ''
            || strlen($recipient) > 254
            || preg_match('/[\x00-\x1f\x7f]/', $recipient) !== 0) {
            throw new \RuntimeException('AEAT incident DEV WEB SMTP redirect configuration unavailable');
        }

        $qa = trim($recipient);
        if ($qa === '' || filter_var($qa, FILTER_VALIDATE_EMAIL) === false) {
            throw new \RuntimeException('AEAT incident DEV WEB SMTP redirect configuration unavailable');
        }

        return $qa;
    }
}
