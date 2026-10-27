<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/** Immutable, PII-free v1 templates for journal-confirmed secretary decisions. */
final class NoviceSecretaryNotificationTemplate
{
    public static function render(string $templateCode, string $role): array
    {
        if (!preg_match('/^NOVICE_DECISION_(VALIDATED|REJECTED)_(ALUMNE|SECRETARIA)$/D', $templateCode, $match)
            || $match[2] !== $role) {
            throw new \InvalidArgumentException('Unexpected UC-111 notification template.');
        }

        $approved = $match[1] === 'VALIDATED';
        $subject = $approved
            ? 'Docent novell JASOM · validació aprovada'
            : 'Docent novell JASOM · validació denegada';
        $intro = $role === 'ALUMNE'
            ? 'La secretaria ha revisat la teva sol·licitud de docent novell del curs JASOM.'
            : 'La secretaria ha registrat la revisió d’una sol·licitud de docent novell JASOM.';
        $decision = $approved
            ? 'La condició de docent novell ha estat aprovada.'
            : 'La condició de docent novell no ha estat aprovada.';
        $condition = $approved
            ? 'Aquesta aprovació no genera saldo utilitzable fins que JASOM estigui íntegrament cobrat i conciliat.'
            : 'Aquesta denegació no concedeix cap saldo promocional de docent novell.';
        $paragraphs = [$intro, $decision, $condition, 'Secretaria PrisMa'];
        $html = implode('', array_map(
            static fn (string $line): string => '<p>' . htmlspecialchars($line, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>',
            $paragraphs
        ));
        return [
            'subject' => $subject,
            'html' => $html,
            'text' => implode("\n\n", $paragraphs),
        ];
    }
}
