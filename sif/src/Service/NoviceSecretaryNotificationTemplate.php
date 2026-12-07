<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/** Original enrollment message, composed only from a verified private context. */
final class NoviceSecretaryNotificationTemplate
{
    public static function render(string $templateCode, string $role, array $enrollment, array $event): array
    {
        if (!preg_match('/^NOVICE_DECISION_(VALIDATED|REJECTED)_(ALUMNE|SECRETARIA)$/D', $templateCode, $match)
            || $match[2] !== $role) {
            throw new \InvalidArgumentException('Unexpected UC-111 notification template.');
        }

        $expected = $match[1] === 'VALIDATED' ? 1 : 2;
        if (($enrollment['novice_status'] ?? null) !== $expected) {
            throw new \InvalidArgumentException('The live enrollment no longer matches the novice notice.');
        }
        $event['channel'] = 'NOVICE';
        $event['decision'] = $match[1];
        $event['recipient_type'] = $role;
        return DiscountValidationEnrollmentMailComposer::compose($enrollment, $event);
    }
}
