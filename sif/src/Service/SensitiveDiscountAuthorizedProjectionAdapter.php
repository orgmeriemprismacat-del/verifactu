<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-020b internal backend-only action boundary. Never a public controller.
 * Authentication, current per-case grants and the approved business policy
 * must be supplied as a strict-true callback by the owning SIF HTTP adapter.
 * This class does not activate a flag, issue invoices, pay or send mail.
 */
final class SensitiveDiscountAuthorizedProjectionAdapter
{
    /** @param \Closure(string,string,string):bool $authorizeAction */
    public function __construct(
        private SensitiveDiscountProjectionCoordinator $coordinator,
        private \Closure $authorizeAction
    ) {}

    /**
     * @return array<string,mixed> Safe coordinator response only.
     * $requestId is a stable *business* id, not the HMAC transport nonce.
     */
    public function dispatch(
        \PDO $sif, \PDO $web, string $actor, string $requestId,
        string $action, array $args = []
    ): array {
        if ($sif->inTransaction() || $web->inTransaction()) {
            throw SifException::conflict('UC020b action requires independent committed sessions.');
        }
        if (!preg_match('/^[A-Za-z0-9@._:-]{1,100}$/D', $actor)
            || preg_match('/^[A-Za-z0-9._:-]{8,120}$/D', $requestId) !== 1
            || !in_array($action, ['prepare','acknowledge','complete','reconcile','reconcile-notification'], true)) {
            throw SifException::validation('UC020b action identity or operation invalid.');
        }

        // The callback must independently validate current authenticated
        // actor, case-specific rights and request ownership. Never trust POST
        // actor/roles, quote, decision or evidence as authorization.
        if (($this->authorizeAction)($actor, $requestId, $action) !== true) {
            throw SifException::forbidden('UC020b action is not authorized for this case.');
        }

        if ($action === 'reconcile' || $action === 'reconcile-notification') {
            if ($args !== []) {
                throw SifException::validation('UC020b recovery does not accept a price payload.');
            }
            return $action === 'reconcile'
                ? $this->coordinator->reconcile($sif, $web, $actor, $requestId)
                : $this->coordinator->reconcileNotification($sif, $web, $actor, $requestId);
        }
        if ($action === 'prepare' || $action === 'complete') {
            if (array_keys($args) !== ['proposal'] || !is_array($args['proposal'])) {
                throw SifException::validation('UC020b price proposal contract invalid.');
            }
            return $action === 'prepare'
                ? $this->coordinator->prepare($sif, $actor, $requestId, $args['proposal'])
                : $this->coordinator->complete($sif, $web, $actor, $requestId, $args['proposal']);
        }
        if (array_keys($args) !== ['proposal','proof','now']
            || !is_array($args['proposal'])
            || !is_string($args['proof'])
            || !$args['now'] instanceof \DateTimeImmutable) {
            throw SifException::validation('UC020b reconfirmation contract invalid.');
        }
        return $this->coordinator->acknowledge(
            $sif, $actor, $requestId, $args['proposal'], $args['proof'], $args['now']
        );
    }
}
