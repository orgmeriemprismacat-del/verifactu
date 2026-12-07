<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/** Fixed, non-fiscal, non-PII customer notices; never promise bank completion. */
final class LateDiscountNotificationMessage
{
    public static function compose(string $event, string $email): array
    {
        if (!in_array($event, ['CHOICE_REQUESTED', 'CHOICE_RECORDED', 'SETTLEMENT_VERIFIED'], true)) {
            throw new \InvalidArgumentException('UC090 unsupported notification type.');
        }
        if (!is_string($email) || $email !== LateDiscountPayerAuthority::email($email)) {
            throw new \DomainException('UC090 notification address must be verified.');
        }
        [$subject, $body] = match ($event) {
            'CHOICE_REQUESTED' => [
                'PrisMa · Tens una elecció pendent sobre un import a favor',
                'Tens una elecció pendent sobre un import a favor després de la revisió d’un descompte. Accedeix al teu espai personal de PrisMa per consultar les opcions. No responguis amb dades bancàries a aquest correu.',
            ],
            'CHOICE_RECORDED' => [
                'PrisMa · Hem registrat la teva elecció',
                'Hem registrat la teva elecció. Això no significa que el retorn bancari o la creació del saldo ja s’hagi executat. Pots consultar-ne l’estat amb Secretaria.',
            ],
            'SETTLEMENT_VERIFIED' => [
                'PrisMa · Actualització de l’import a favor',
                'Ja s’ha verificat el registre de la liquidació corresponent a la teva elecció. Consulta el teu espai personal o contacta amb Secretaria per als detalls i comprovants.',
            ],
        };
        return [
            'to' => $email,
            'subject' => $subject,
            'html' => '<p>' . htmlspecialchars($body, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>',
            'text' => $body,
            'attachments' => [],
        ];
    }
}
