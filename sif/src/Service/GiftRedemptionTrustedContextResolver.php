<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialEntitlementRepository;

/**
 * Resolves every authoritative UC-018 value inside the SIF boundary.
 *
 * The signed web caller is allowed to identify only the committed enrollment
 * and prove possession of the gift code. It cannot declare the canonical
 * participant nor any price/tax amount.
 */
final class GiftRedemptionTrustedContextResolver
{
    public const PRICE_RULE_VERSION = 'GIFT_REDEMPTION_EXACT_V1';

    public function __construct(private CommercialEntitlementRepository $entitlements)
    {
    }

    public function resolve(
        \PDO $sifDb,
        \PDO $legacyDb,
        int $enrollmentId,
        string $giftCode
    ): array {
        return $this->resolveContext($sifDb, $legacyDb, $enrollmentId, $giftCode, true);
    }

    private function resolveContext(
        \PDO $sifDb,
        \PDO $legacyDb,
        int $enrollmentId,
        string $giftCode,
        bool $allowConcurrentReplay
    ): array {
        $giftCode = trim($giftCode);
        if ($enrollmentId <= 0 || $giftCode === '' || strlen($giftCode) > 200) {
            throw SifException::validation('Invalid gift redemption lookup');
        }

        $enrollment = $this->one(
            $legacyDb,
            'SELECT ID, ANY, MES, CURS, DNI, TIPUS_DOCUMENT, PAIS_EMISSOR_DOCUMENT, A_PAGAR, FACTURA_RELACIONADA,
                    pag_observacions, OBSERVACIONS, TIPUS_INSC
             FROM inscripcions WHERE ID = ?',
            [$enrollmentId]
        );
        if ($enrollment === null) {
            throw SifException::conflict('Committed gift enrollment was not found');
        }

        $giftStatement = $legacyDb->prepare(
            'SELECT ID, CODI, IMPORT, FACT_REL, USAT, CCURS
             FROM regal WHERE CODI = ? LIMIT 2'
        );
        $giftStatement->execute([$giftCode]);
        $giftRows = $giftStatement->fetchAll(\PDO::FETCH_ASSOC);
        if (count($giftRows) !== 1 || (string) $giftRows[0]['CODI'] !== $giftCode) {
            throw SifException::conflict('Gift is missing or ambiguous');
        }
        $gift = $giftRows[0];

        $this->assertLegacyContract($enrollment, $gift, $enrollmentId, $giftCode);

        $identity = GiftRedemptionDocumentIdentity::fromRow($enrollment);

        $codeHash = hash('sha256', $giftCode);
        $entitlement = $this->entitlements->findByCodeHash($sifDb, $codeHash, false);
        if ($entitlement === null
            || strtoupper((string) ($entitlement['ENTITLEMENT_TYPE'] ?? '')) !== 'GIFT'
        ) {
            throw SifException::conflict('Active SIF gift entitlement was not found');
        }

        $status = strtoupper((string) ($entitlement['STATUS'] ?? ''));
        if (!in_array($status, ['ISSUED', 'ACTIVE', 'RESERVED', 'CONSUMED'], true)) {
            throw SifException::conflict('Gift entitlement cannot be redeemed');
        }

        $holder = trim((string) ($entitlement['HOLDER_PARTY_KEY'] ?? ''));
        $unclaimed = CommercialEntitlementRepository::unclaimedGiftHolderKey($codeHash);
        $partyKey = GiftRedemptionDocumentIdentity::resolvePartyKey($sifDb, $identity, $entitlement, $codeHash, $enrollmentId);

        $giftAmount = $this->money($gift['IMPORT'] ?? null, 'legacy gift amount');
        $faceValue = $this->money(
            $entitlement['FACE_VALUE'] ?? null,
            'gift entitlement face value'
        );
        if ($giftAmount !== $faceValue) {
            throw SifException::conflict(
                'Legacy gift amount does not match SIF entitlement value'
            );
        }

        $productCode = strtoupper(trim((string) ($enrollment['CURS'] ?? '')));
        $giftProduct = $this->purchasedGiftTarget($entitlement, $gift);
        if ($productCode === '') {
            throw SifException::conflict('Committed gift product is incomplete');
        }

        $this->assertGiftTarget($legacyDb, $enrollment, $giftProduct, $productCode);

        $year = trim((string) ($enrollment['ANY'] ?? ''));
        $month = trim((string) ($enrollment['MES'] ?? ''));
        if ($year === '' || $month === '') {
            throw SifException::conflict('Committed gift edition is incomplete');
        }

        // A WEB commit alone does not freeze admission eligibility. If no
        // reservation has committed in SIF, recheck the same destination now.
        // Do not reopen an expired edition by replaying a historical POST.
        if (in_array($status, ['ISSUED', 'ACTIVE'], true)) {
            try {
                // A provisional enrollment is not equivalent to a consumed gift.
                // Never choose between multiple candidates for an unused legacy gift.
                // A reserved or consumed replay is governed by its SIF operation.
                if ((int) ($gift['USAT'] ?? 0) === 0) {
                    $candidates = $legacyDb->prepare(
                        'SELECT ID FROM inscripcions WHERE pag_observacions = ?
                         ORDER BY ID LIMIT 2'
                    );
                    $candidates->execute([$giftCode]);
                    $ids = $candidates->fetchAll(\PDO::FETCH_COLUMN);
                    if (count($ids) !== 1 || (int) $ids[0] !== $enrollmentId) {
                        throw SifException::conflict(
                            'Provisional gift enrollment is ambiguous'
                        );
                    }
                }

                $this->assertNewDestination(
                    $sifDb, $legacyDb, (int) $gift['ID'], $giftCode,
                    $productCode, (int) $year, $month
                );
            } catch (SifException $exception) {
                // A concurrent request for this same enrollment may have reserved
                // or consumed the right while this read-only check was running.
                // Re-read exactly once; the resolver and locked stager still
                // require the original holder, destination and operation.
                if ($allowConcurrentReplay && (int) $exception->getCode() === 409) {
                    $current = $this->entitlements->findByCodeHash($sifDb, $codeHash, false);
                    if (in_array(strtoupper((string) ($current['STATUS'] ?? '')), ['RESERVED', 'CONSUMED'], true)) {
                        return $this->resolveContext($sifDb, $legacyDb, $enrollmentId, $giftCode, false);
                    }
                }
                throw $exception;
            }
        } elseif ($status === 'RESERVED') {
            // RESERVED may resume only its own already-staged operation.
            $operation = $this->one(
                $sifDb,
                "SELECT SOURCE_TYPE, SOURCE_ID FROM commercial_operation
                 WHERE IDEMPOTENCY_KEY = ?",
                [sprintf('GIFT|REDEEM|ENTITLEMENT:%s|INSC:%d',
                    (string) $entitlement['UUID_ENTITLEMENT'], $enrollmentId)]
            );
            if ($operation === null || $operation['SOURCE_TYPE'] !== 'INSCRIPCIO'
                || (string) $operation['SOURCE_ID'] !== (string) $enrollmentId) {
                throw SifException::conflict('Reserved gift has no matching staged enrollment');
            }
        }

        $currency = strtoupper(trim((string) ($entitlement['CURRENCY'] ?? '')));
        if (!preg_match('/^[A-Z]{3}$/D', $currency)) {
            throw SifException::conflict('Gift entitlement currency is invalid');
        }

        return [
            'holder_party_key' => $partyKey,
            'trusted_price_snapshot' => [
                // Exact documentary evidence is internal, not part of pricing or a party alias.
                'document_verification_key' => GiftRedemptionDocumentIdentity::verificationKey($identity),
                'product_code' => $productCode,
                'product_edition' => $year . '/' . $month,
                'gross_amount' => \Prisma\Sif\Domain\DecimalAmount::format(RedsysGiftPrincipalAccount::redeemableCents($sifDb,$entitlement)),
                'currency' => $currency,
                'price_rule_version' => self::PRICE_RULE_VERSION,
                'tax_snapshot' => [
                    'regime' => 'NON_BILLABLE',
                    'taxable_base' => '0.00',
                    'tax' => '0.00',
                    'reason' => 'GIFT_REDEMPTION_NON_BILLABLE',
                ],
            ],
            'entitlement' => [
                'uuid_entitlement' => (string) $entitlement['UUID_ENTITLEMENT'],
                'status' => $status,
                'holder_state' => $holder === $unclaimed ? 'UNCLAIMED' : 'CLAIMED',
            ],
        ];
    }

    /**
     * Read-only preflight for a NEW enrollment. It cannot claim a gift or
     * authorize money movement. The committed enrollment is resolved again
     * by resolve() during the actual redemption.
     */
    public function assertNewDestination(
        \PDO $sifDb,
        \PDO $legacyDb,
        int $giftId,
        string $giftCode,
        string $course,
        int $year,
        string $month
    ): void {
        $course = strtoupper(trim($course));
        $month = trim($month);
        if ($giftId <= 0 || $course === '' || $year <= 0 || $month === '') {
            throw SifException::validation('Invalid gift destination');
        }
        $gift = $this->one(
            $legacyDb,
            'SELECT ID, CODI, IMPORT, FACT_REL, USAT, CCURS FROM regal WHERE ID = ?',
            [$giftId]
        );
        if ($gift === null || trim((string) $gift['CODI']) !== $giftCode
            || (int) ($gift['USAT'] ?? 0) !== 0
        ) {
            throw SifException::conflict('Gift is not available for a new enrollment');
        }
        $entitlement = $this->entitlements->findByCodeHash($sifDb, hash('sha256', $giftCode), false);
        if ($entitlement === null
            || strtoupper((string) ($entitlement['ENTITLEMENT_TYPE'] ?? '')) !== 'GIFT'
            || $this->money($gift['IMPORT'] ?? null, 'legacy gift amount')
                !== $this->money($entitlement['FACE_VALUE'] ?? null, 'gift entitlement face value')
            || !preg_match('/^[A-Z]{3}$/D', strtoupper(trim((string) ($entitlement['CURRENCY'] ?? ''))))
        ) {
            throw SifException::conflict('Gift purchase contract does not match');
        }
        RedsysGiftPrincipalAccount::redeemableCents($sifDb,$entitlement);
        $enrollment = ['CURS' => $course, 'ANY' => $year, 'MES' => $month];
        $hours = $this->legacyCourseHours($legacyDb, $enrollment);
        $this->assertGiftTarget(
            $legacyDb, $enrollment, $this->purchasedGiftTarget($entitlement, $gift), $course
        );

        // Exact course override, then exact hour category; never match a
        // substring of another rule. Same current-time window as selection.
        $rule = $this->one(
            $legacyDb,
            "SELECT VALOR FROM params WHERE TIPUS = 'dies-inscriu-cursos'
                AND DATAI <= CURRENT_TIMESTAMP AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP)
                AND SUBSTRING_INDEX(VALOR, '|', 1) IN (?, ?)
                ORDER BY CASE WHEN SUBSTRING_INDEX(VALOR, '|', 1) = ? THEN 0 ELSE 1 END,
                    DATAI DESC, VALOR ASC LIMIT 1",
            [$course, (string) $hours, $course]
        );
        $parts = explode('|', (string) ($rule['VALOR'] ?? ''));
        if (count($parts) !== 2 || !preg_match('/^-?[0-9]+$/D', $parts[1])) {
            throw SifException::conflict('Gift destination enrollment deadline is unavailable');
        }
        $eligible = $this->one(
            $legacyDb,
            "SELECT 1 FROM curs AS c INNER JOIN aula AS a ON c.ID_AULA = a.ID_AULA
             INNER JOIN rel_cuho AS r ON r.ID_CUHO = a.ID_CUHO
             INNER JOIN honoraris AS h ON r.ID_HONO = h.ID
             WHERE c.CURS = ? AND c.ANY = ? AND c.MES = ? AND c.HORES = ?
               AND c.PUBLIC = 1 AND c.CURS != 'PROVA' AND c.CURS NOT LIKE '%0%'
               AND c.CURS NOT LIKE '%JOR%' AND c.ESTAT NOT IN ('0', 'T') AND r.ACTIU = 1
               AND EXISTS (SELECT 1 FROM informacio i WHERE i.CODI_CURS = c.CURS AND i.ESTAT = 1)
               AND DATE_ADD(c.DATAI, INTERVAL ? DAY) > CURRENT_DATE
               AND (a.ID_CUHO = 17 OR a.ID_CUHO = 13
                 OR (a.ID_CUHO != 17 AND h.DNI_TUTOR = 'GENERIC')
                 OR (a.ID_CUHO != 17 AND h.DNI_TUTOR != 'GENERIC' AND AULA = 'A'
                    AND perfil = 'tutor' AND ORDRE_TUTOR IS NOT NULL))
             LIMIT 1",
            [$course, $year, $month, $hours, (int) $parts[1]]
        );
        if ($eligible === null) {
            throw SifException::conflict('Gift destination edition is not open for enrollment');
        }
    }

    /** A transfer does not redeem twice: verify the staged contract against
     * the same immutable purchased course/hours, without changing USAT. */
    public function assertTransferDestination(\PDO $web,array $target,array $gift,array $entitlement):void
    {
        $id=(int)($target['ID']??0);
        if($id<1)throw SifException::conflict('Invalid gift transfer destination');
        $this->assertLegacyContract($target,array_replace($gift,['USAT'=>$id]),$id,(string)$gift['CODI']);
        if($this->money($gift['IMPORT']??null,'legacy gift amount')!==$this->money($entitlement['FACE_VALUE']??null,'gift face value'))
            throw SifException::conflict('Gift value differs');
        $course=strtoupper(trim((string)($target['CURS']??'')));
        if($course==='')throw SifException::conflict('Gift destination course unavailable');
        $this->assertGiftTarget($web,$target,$this->purchasedGiftTarget($entitlement,$gift),$course);
    }

    /** Validate the actual requested edition before a destination exists. */
    public function assertTransferEdition(\PDO $web,array $edition,array $gift,array $entitlement):void
    {
        $course=strtoupper(trim((string)($edition['CURS']??'')));
        if($course==='')throw SifException::conflict('Gift destination course unavailable');
        $this->assertGiftTarget($web,$edition,$this->purchasedGiftTarget($entitlement,$gift),$course);
    }

    private function assertGiftTarget(
        \PDO $legacyDb,
        array $enrollment,
        string $giftProduct,
        string $productCode
    ): void {
        if ($giftProduct !== '') {
            if (preg_match('/^\\d+$/D', $giftProduct) === 1) {
                $giftHours = (int) $giftProduct;
                $courseHours = $this->legacyCourseHours($legacyDb, $enrollment);
                if ($giftHours <= 0 || $courseHours !== $giftHours) {
                    throw SifException::conflict(
                        'Committed gift course hours do not match the purchased gift category'
                    );
                }
            } elseif ($giftProduct !== $productCode) {
                // Legacy UC-018 explicitly allows exchanging a concrete gifted
                // course for another course with the same number of hours.
                // Resolve the original target fail-closed: only a stable,
                // unambiguous historical hour value may authorize the swap.
                $giftHours = $this->stableLegacyCourseHours($legacyDb, $giftProduct);
                $courseHours = $this->legacyCourseHours($legacyDb, $enrollment);
                if ($courseHours !== $giftHours) {
                    throw SifException::conflict(
                        'Committed gift course hours do not match the purchased concrete gift'
                    );
                }
            }
        }

    }

    /**
     * The entitlement snapshot is the immutable purchase contract. Legacy regal
     * remains useful for reconciliation but cannot redefine course/hour scope.
     */
    private function purchasedGiftTarget(array $entitlement, array $gift): string
    {
        $ruleSnapshot = json_decode(
            (string) ($entitlement['RULE_SNAPSHOT_JSON'] ?? ''),
            true
        );
        $snapshotGiftId = is_array($ruleSnapshot)
            ? (int) ($ruleSnapshot['legacy_gift_id'] ?? 0)
            : 0;
        $snapshotTarget = is_array($ruleSnapshot)
            ? strtoupper(trim((string) ($ruleSnapshot['legacy_course_code'] ?? '')))
            : '';
        $legacyGiftId = (int) ($gift['ID'] ?? 0);
        $legacyTarget = strtoupper(trim((string) ($gift['CCURS'] ?? '')));

        if (strtoupper((string) ($entitlement['RULE_VERSION'] ?? ''))
                !== GiftEntitlementIssuerService::RULE_VERSION
            || $snapshotGiftId <= 0
            || $snapshotGiftId !== $legacyGiftId
            || $snapshotTarget === ''
            || $legacyTarget !== $snapshotTarget
        ) {
            throw SifException::conflict(
                'Legacy gift target does not match the immutable SIF purchase snapshot'
            );
        }

        return $snapshotTarget;
    }

    /** Resolve purchased course hours only when the historical duration is unambiguous. */
    private function stableLegacyCourseHours(\PDO $legacyDb, string $course): int
    {
        $course = strtoupper(trim($course));
        if ($course === '') {
            throw SifException::conflict('Purchased gift course is incomplete');
        }

        $statement = $legacyDb->prepare(
            'SELECT DISTINCT HORES FROM curs WHERE CURS = ?'
        );
        $statement->execute([$course]);
        $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);

        if (count($rows) !== 1 || (int) ($rows[0]['HORES'] ?? 0) <= 0) {
            throw SifException::conflict(
                'Purchased gift course hours cannot be resolved unambiguously'
            );
        }

        return (int) $rows[0]['HORES'];
    }


    /**
     * Legacy stores a generic gift as the number of course hours in regal.CCURS.
     * For that mode the selected course is authoritative only when its committed
     * edition has exactly the purchased number of hours.
     */
    private function legacyCourseHours(\PDO $legacyDb, array $enrollment): int
    {
        $course = trim((string) ($enrollment['CURS'] ?? ''));
        $year = trim((string) ($enrollment['ANY'] ?? ''));
        $month = trim((string) ($enrollment['MES'] ?? ''));

        if ($course === '' || $year === '' || $month === '') {
            throw SifException::conflict('Committed gift edition is incomplete');
        }

        $statement = $legacyDb->prepare(
            'SELECT DISTINCT HORES FROM curs WHERE CURS = ? AND ANY = ? AND MES = ?'
        );
        $statement->execute([$course, $year, $month]);
        $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);

        if (count($rows) !== 1 || (int) ($rows[0]['HORES'] ?? 0) <= 0) {
            throw SifException::conflict(
                'Committed gift course hours cannot be resolved authoritatively'
            );
        }

        return (int) $rows[0]['HORES'];
    }

    private function assertLegacyContract(
        array $enrollment,
        array $gift,
        int $enrollmentId,
        string $giftCode
    ): void {
        if ((int) ($enrollment['ID'] ?? 0) !== $enrollmentId
            || trim((string) ($gift['CODI'] ?? '')) !== $giftCode
            || $this->moneyAllowZero($enrollment['A_PAGAR'] ?? null, 'A_PAGAR') !== '0.00'
            || trim((string) ($enrollment['pag_observacions'] ?? '')) !== $giftCode
            || (string) ($enrollment['FACTURA_RELACIONADA'] ?? '')
                !== (string) ($gift['FACT_REL'] ?? '')
            || ((string) ($enrollment['TIPUS_INSC'] ?? '') !== 'R'
                && stripos((string) ($enrollment['OBSERVACIONS'] ?? ''), 'CURS REGAL') === false)
        ) {
            throw SifException::conflict(
                'Committed enrollment does not satisfy the gift redemption contract'
            );
        }

        $usedBy = $gift['USAT'] ?? null;
        if ($usedBy !== null
            && $usedBy !== ''
            && (int) $usedBy !== 0
            && (int) $usedBy !== $enrollmentId
        ) {
            throw SifException::conflict('Gift is already linked to another enrollment');
        }
    }

    private function money(mixed $value, string $field): string
    {
        $money = $this->moneyAllowZero($value, $field);
        if ((float) $money <= 0.0) {
            throw SifException::validation('Invalid ' . $field);
        }

        return $money;
    }

    private function moneyAllowZero(mixed $value, string $field): string
    {
        if (!is_numeric($value)) {
            throw SifException::validation('Invalid ' . $field);
        }

        $amount = number_format((float) $value, 2, '.', '');
        if ((float) $amount < 0.0) {
            throw SifException::validation('Invalid ' . $field);
        }

        return $amount;
    }

    private function one(\PDO $db, string $sql, array $params): ?array
    {
        $statement = $db->prepare($sql);
        $statement->execute($params);
        $row = $statement->fetch(\PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }
}

