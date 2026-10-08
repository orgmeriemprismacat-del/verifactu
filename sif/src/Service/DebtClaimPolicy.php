<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class DebtClaimPolicy
{
    public function __construct(
        private string $version = 'UC012-2026-10-V1',
        private int $defaulterRepeatDays = 30
    ) {
        $this->version = trim($this->version);
        if ($this->version === '' || strlen($this->version) > 40) {
            throw new \InvalidArgumentException('Invalid debt claim policy version');
        }
        $this->defaulterRepeatDays = max(1, min(365, $this->defaulterRepeatDays));
    }

    public function version(): string
    {
        return $this->version;
    }

    public function evaluate(
        string $stage,
        ?\DateTimeImmutable $lastNoticeAt,
        bool $extensionActive,
        \DateTimeImmutable $now
    ): array {
        $stage = strtoupper(trim($stage));
        if (!in_array(
            $stage,
            ['FIRST', 'COURSE_END', 'FINAL', 'DEFAULTER'],
            true
        )) {
            throw SifException::validation('Invalid debt claim stage');
        }

        $now = $now->setTimezone(new \DateTimeZone('Europe/Madrid'));
        if ($extensionActive) {
            return [
                'allowed' => false,
                'reason' => 'EXTENSION_ACTIVE',
                'policy_version' => $this->version,
                'next_action_at' => null,
            ];
        }

        if ($stage !== 'DEFAULTER') {
            return [
                'allowed' => true,
                'reason' => 'MANUAL_TRIGGER',
                'policy_version' => $this->version,
                'next_action_at' => null,
            ];
        }

        if ($lastNoticeAt === null) {
            return [
                'allowed' => true,
                'reason' => 'NO_PREVIOUS_NOTICE',
                'policy_version' => $this->version,
                'next_action_at' => null,
            ];
        }

        $lastNoticeAt = $lastNoticeAt->setTimezone(
            new \DateTimeZone('Europe/Madrid')
        );
        $next = $lastNoticeAt->modify(
            '+' . $this->defaulterRepeatDays . ' days'
        );

        return [
            'allowed' => $now >= $next,
            'reason' => $now >= $next
                ? 'REPEAT_WINDOW_REACHED'
                : 'REPEAT_WINDOW_NOT_REACHED',
            'policy_version' => $this->version,
            'next_action_at' => $next->format('Y-m-d H:i:s.u'),
        ];
    }
}
