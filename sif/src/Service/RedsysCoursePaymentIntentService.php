<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyCourseSnapshotRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

final class RedsysCoursePaymentIntentService
{
    public function __construct(
        private LegacyCourseSnapshotRepository $legacySnapshots,
        private RedsysPaymentIntentService $intents,
        private RedsysDsOrderGenerator $orders,
        private ?PrismaStudentCourseCheckoutService $prismaStudentCheckout = null,
        private ?LegacyPrismaStudentPriceSnapshotResolver $prismaStudentPrices = null,
        private ?RedsysPaymentIntentRepository $intentRecords = null,
        private int $intentTtlSeconds = 1800
    ) {
        $this->intentRecords ??= new RedsysPaymentIntentRepository();
    }

    public function create(\PDO $sifDb, \PDO $legacyDb, array $input): array
    {
        $idpag = $this->positiveInt($input['idpag'] ?? null, 'IDPAG');
        $terminal = trim((string) ($input['terminal'] ?? ''));
        if (!preg_match('/^[0-9]{1,3}$/D', $terminal)) {
            throw SifException::validation('Invalid Redsys course terminal');
        }

        $context = $this->legacySnapshots->loadCourseContextByIdpag($legacyDb, $idpag);
        $inscription = $context['inscription'];
        $sourceId = (string) $this->positiveInt($inscription['ID'] ?? null, 'inscription.ID');

        $totalCents = $this->cents($inscription['A_PAGAR'] ?? null, 'A_PAGAR');
        $paidCents = $this->cents($inscription['PAGAMENT'] ?? 0, 'PAGAMENT');
        $pendingCents = max(0, $totalCents - $paidCents);

        if ($pendingCents <= 0) {
            throw SifException::conflict('Course inscription is already fully paid');
        }

        $requestedCents = array_key_exists('requested_amount', $input)
            ? $this->cents($input['requested_amount'], 'requested amount')
            : $pendingCents;

        if ($requestedCents <= 0 || $requestedCents > $pendingCents) {
            throw SifException::validation('Requested course payment amount is outside the pending balance');
        }

        $total = $this->amount($totalCents);
        $paid = $this->amount($paidCents);
        $pending = $this->amount($pendingCents);
        $requested = $this->amount($requestedCents);

        $fractional = (int) ($inscription['FRACCIONAT'] ?? 0) === 1;
        if (!$fractional && $requestedCents !== $pendingCents) {
            throw SifException::conflict('Partial payment is not enabled for this course inscription');
        }

        $dsOrder = trim((string) ($input['ds_order'] ?? ''));
        if ($dsOrder === '') {
            $dsOrder = $this->orders->generate();
        }
        if (!preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $dsOrder)) {
            throw SifException::validation(
                'Redsys course DS_ORDER must be 4-12 alphanumeric characters and start with four digits'
            );
        }
        $newExpiresAt = $this->newIntentExpiry($input['expires_at'] ?? null);

        if ((int) ($inscription['TIPUS_DESC'] ?? 0) === 1) {
            if ($this->prismaStudentCheckout === null || $this->prismaStudentPrices === null) {
                throw SifException::conflict('Alumne PrisMa checkout staging is not configured.');
            }
            if ((int) ($inscription['VALID_DESC'] ?? 0) !== 1) {
                throw SifException::conflict('Alumne PrisMa discount is not in a payable state.');
            }
            if ($fractional || $paidCents > 0 || $requestedCents !== $pendingCents) {
                throw SifException::conflict(
                    'Alumne PrisMa fractional or resumed payment requires an explicit fiscal checkout model.'
                );
            }

            $trustedPrice = $this->prismaStudentPrices->resolve($legacyDb, $context);
            $canonicalPartyKey = 'legacy-dni-sha256:' . hash(
                'sha256',
                strtoupper((string) preg_replace('/[\s.\-]+/u', '', trim((string) $inscription['DNI'])))
            );

            return $this->withCourseSourceLock(
                $sifDb,
                $sourceId,
                function () use (
                    $sifDb,
                    $legacyDb,
                    $sourceId,
                    $dsOrder,
                    $newExpiresAt,
                    $inscription,
                    $canonicalPartyKey,
                    $trustedPrice,
                    $terminal,
                    $input,
                    $idpag,
                    $pending
                ): array {
                    $identity = $this->resolveCourseIntentIdentity(
                        $sifDb,
                        $sourceId,
                        $dsOrder,
                        $newExpiresAt
                    );

                    $staged = $this->prismaStudentCheckout->stageAndCreateIntent(
                        $sifDb,
                        $legacyDb,
                        (int) $inscription['ID'],
                        $canonicalPartyKey,
                        $trustedPrice,
                        [
                            'ds_order' => $identity['ds_order'],
                            'terminal' => $terminal,
                            'created_by' => trim((string) ($input['created_by'] ?? 'pay-prisma-cat')),
                            'expires_at' => $identity['expires_at'],
                        ]
                    );

                    return $staged + [
                        'idpag' => $idpag,
                        'source_id' => (int) $sourceId,
                        'amount' => $trustedPrice['net_amount'],
                        'pending_before' => $pending,
                        'currency' => 'EUR',
                        'terminal' => $terminal,
                    ];
                }
            );
        }

        $snapshot = $context;
        $snapshot['payment'] = [
            'idpag' => $idpag,
            'amount' => $requested,
            'pending_before' => $pending,
            'paid_before' => $paid,
            'contract_total' => $total,
            'fractional' => $fractional,
        ];

        return $this->withCourseSourceLock(
            $sifDb,
            $sourceId,
            function () use (
                $sifDb,
                $sourceId,
                $dsOrder,
                $idpag,
                $requested,
                $terminal,
                $snapshot,
                $input,
                $pending,
                $newExpiresAt
            ): array {
                $identity = $this->resolveCourseIntentIdentity(
                    $sifDb,
                    $sourceId,
                    $dsOrder,
                    $newExpiresAt
                );

                $result = $this->intents->create($sifDb, [
                    'ds_order' => $identity['ds_order'],
                    'idpag' => $idpag,
                    'source_type' => 'CURS',
                    'source_id' => $sourceId,
                    'expected_amount' => $requested,
                    'currency' => 'EUR',
                    'terminal' => $terminal,
                    'snapshot' => $snapshot,
                    'created_by' => trim((string) ($input['created_by'] ?? 'pay-prisma-cat')),
                    'expires_at' => $identity['expires_at'],
                ]);

                return $result + [
                    'idpag' => $idpag,
                    'source_id' => (int) $sourceId,
                    'amount' => $requested,
                    'pending_before' => $pending,
                    'currency' => 'EUR',
                    'terminal' => $terminal,
                ];
            }
        );
    }

    /**
     * @return array{ds_order:string,expires_at:string}
     */
    private function resolveCourseIntentIdentity(
        \PDO $db,
        string $sourceId,
        string $candidateOrder,
        string $candidateExpiresAt
    ): array {
        if ($this->intentRecords->hasReviewIntentForSource($db, 'CURS', $sourceId)
            || $this->intentRecords->hasReviewNotificationForSource($db, 'CURS', $sourceId)
        ) {
            throw SifException::conflict(
                'A Redsys course payment requires manual review before another checkout'
            );
        }

        if ($this->intentRecords->hasValidatedUnprocessedNotificationForSource($db, 'CURS', $sourceId)) {
            throw SifException::conflict(
                'A validated Redsys course payment is still being processed'
            );
        }

        $unnotified = $this->intentRecords->findUnnotifiedBySource($db, 'CURS', $sourceId);
        if (count($unnotified) > 1) {
            throw SifException::conflict(
                'Multiple unresolved Redsys course intents require manual review'
            );
        }

        if ($unnotified === []) {
            return [
                'ds_order' => $candidateOrder,
                'expires_at' => $candidateExpiresAt,
            ];
        }

        $existingExpiresAt = trim((string) ($unnotified[0]['EXPIRES_AT'] ?? ''));
        if ($existingExpiresAt === '') {
            throw SifException::conflict(
                'Active Redsys course intent has no expiry and requires manual review'
            );
        }

        return [
            'ds_order' => (string) $unnotified[0]['DS_ORDER'],
            'expires_at' => $existingExpiresAt,
        ];
    }

    private function newIntentExpiry(mixed $explicit): string
    {
        $utc = new \DateTimeZone('UTC');
        $now = new \DateTimeImmutable('now', $utc);
        $raw = trim((string) $explicit);

        if ($raw !== '') {
            try {
                $expiresAt = new \DateTimeImmutable($raw, $utc);
            } catch (\Throwable) {
                throw SifException::validation('Invalid Redsys course intent expiry');
            }
            $expiresAt = $expiresAt->setTimezone($utc);
            if ($expiresAt <= $now || $expiresAt > $now->modify('+86400 seconds')) {
                throw SifException::validation(
                    'Redsys course intent expiry must be within the next 86400 seconds'
                );
            }

            return $expiresAt->format('Y-m-d H:i:s');
        }

        if ($this->intentTtlSeconds < 300 || $this->intentTtlSeconds > 86400) {
            throw SifException::validation('Invalid Redsys course intent TTL configuration');
        }

        return $now->modify('+' . $this->intentTtlSeconds . ' seconds')->format('Y-m-d H:i:s');
    }

    private function withCourseSourceLock(\PDO $db, string $sourceId, callable $callback): array
    {
        if ($db->inTransaction()) {
            throw new \LogicException('Course intent source lock requires an outer transaction-free connection.');
        }

        $lockName = 'sif:redsys:course:' . $sourceId;
        $lock = $db->prepare('SELECT GET_LOCK(?, 5)');
        $lock->execute([$lockName]);
        if ((int) $lock->fetchColumn() !== 1) {
            throw SifException::conflict('Could not serialize Redsys course intent creation');
        }

        try {
            return $callback();
        } finally {
            $release = $db->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([$lockName]);
        }
    }

    private function positiveInt(mixed $value, string $label): int
    {
        $raw = trim((string) $value);
        if ($raw === '' || !ctype_digit($raw) || (int) $raw < 1) {
            throw SifException::validation("Invalid {$label}");
        }

        return (int) $raw;
    }

    private function cents(mixed $value, string $label): int
    {
        $raw = trim(str_replace(',', '.', (string) $value));
        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw)) {
            throw SifException::validation("Invalid {$label}");
        }

        [$euros, $decimals] = array_pad(explode('.', $raw, 2), 2, '');

        return (int) $euros * 100 + (int) str_pad($decimals, 2, '0');
    }

    private function amount(int $cents): string
    {
        return intdiv($cents, 100)
            . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
