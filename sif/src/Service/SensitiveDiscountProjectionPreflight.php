<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

require_once __DIR__ . '/SensitiveDiscountEconomicEffectGuard.php';

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

/**
 * Read-only preparation of a UC-020b post-review price projection.
 *
 * Reads SIF and WEB independently, without any mutation, lock or false
 * guarantee of cross-database atomicity. The writer repeats
 * these checks under its authorized locks before a WEB CAS and fences
 * payment writers until durable SIF↔WEB reconciliation completes.
 * The projected output is a non-authorizing preview, never a payment token.
 */
final class SensitiveDiscountProjectionPreflight
{
    /** @var array<string,true> */
    private array $pendingStatuses = [];

    /**
     * @param list<string> $pendingStatuses Trusted pending SIF operation statuses.
     * @param \Closure(string,array,array,array):bool $authorizeCase Actor, case, operation, WEB row.
     * @param \Closure(\PDO,array,array,array):array<string,mixed> $resolveQuote Trusted server-side quote.
     * @param \Closure(\PDO,array,array):bool $noEconomicEffects Check ledger/intents in SIF, fail closed.
     */
    public function __construct(
        array $pendingStatuses,
        private \Closure $authorizeCase,
        private \Closure $resolveQuote,
        private \Closure $noEconomicEffects
    ) {
        if ($pendingStatuses === []) {
            throw SifException::unavailable('UC020b projection status policy not configured.');
        }
        foreach ($pendingStatuses as $status) {
            if (!is_string($status) || preg_match('/^[A-Z][A-Z0-9_]{1,39}$/D', $status) !== 1) {
                throw SifException::validation('Invalid UC020b operation status configuration.');
            }
            $this->pendingStatuses[$status] = true;
        }
    }

    /**
     * @return array{uuid_validation:string,uuid_operation:string,id_insc:int,decision:string,
     *     expected_valid_desc:int,new_discount_type:int,proposed_net:string,quote_revision:string,
     *     proposal_fingerprint:string,needs_reconfirmation:false,price_applied:false,payment_enabled:false}
     */
    public function inspect(\PDO $sifDb, \PDO $webDb, string $actorId, string $uuidValidation): array
    {
        if ($sifDb->inTransaction() || $webDb->inTransaction()) {
            throw SifException::conflict('UC020b read-only preflight cannot run inside writer transactions.');
        }
        if ($actorId === '' || strlen($actorId) > 100 || !self::uuid($uuidValidation)) {
            throw SifException::validation('UC020b invalid preflight actor or case identity.');
        }
        $case = $this->one($sifDb,
            'SELECT * FROM discount_validation WHERE UUID_VALIDATION=?', [$uuidValidation]);
        if ($case === null || ($case['UUID_VALIDATION'] ?? null) !== $uuidValidation
            || !in_array($case['STATUS'] ?? null, ['APPROVED', 'REJECTED'], true)
            || !in_array((string) ($case['DISCOUNT_TYPE'] ?? ''), ['5','6','7','8'], true)
            || trim((string) ($case['VALIDATED_BY'] ?? '')) === ''
            || trim((string) ($case['VALIDATED_AT'] ?? '')) === '') {
            throw SifException::conflict('UC020b has no manually resolved documentary case.');
        }
        // A row manually marked APPROVED/REJECTED without its original
        // non-public pending-rule snapshot is not a commercial authorization.
        try {
            $rule = json_decode((string) ($case['RULE_SNAPSHOT_JSON'] ?? ''), true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) { $rule = null; }
        if (!is_array($rule)
            || ($rule['kind'] ?? null) !== 'SENSITIVE_DOCUMENTARY_PENDING'
            || ($rule['discount_type'] ?? null) !== (string)$case['DISCOUNT_TYPE']
            || ($rule['rule_version'] ?? null) !== (string)($case['RULE_VERSION'] ?? '')
            || ($rule['public_text'] ?? null) !== 'Descompte aplicat'
            || ($rule['price_applied'] ?? null) !== 'NO'
            || !preg_match('/^[a-f0-9]{64}$/D', (string)($rule['request_actor_sha256'] ?? ''))) {
            throw SifException::conflict('UC020b pending documentary rule snapshot is not trusted.');
        }
        $operationId = (string) ($case['UUID_OPERATION'] ?? '');
        if (!self::uuid($operationId)) {
            throw SifException::conflict('UC020b case has no bound operation.');
        }
        $operation = $this->one($sifDb,
            'SELECT * FROM commercial_operation WHERE UUID_OPERATION=?', [$operationId]);
        if ($operation === null || ($operation['UUID_OPERATION'] ?? null) !== $operationId
            || ($operation['SOURCE_TYPE'] ?? null) !== 'INSCRIPCIO'
            || ($operation['CURRENCY'] ?? null) !== 'EUR'
            || !isset($this->pendingStatuses[(string)($operation['STATUS'] ?? '')])
            || !self::emptyValue($operation['UUID_FACTURA'] ?? null)
            || !self::emptyValue($operation['UUID_PAYMENT'] ?? null)
            || !self::emptyValue($operation['UUID_INTENT'] ?? null)
            || !preg_match('/^[1-9][0-9]*$/D', (string) ($operation['SOURCE_ID'] ?? ''))) {
            throw SifException::conflict('UC020b operation is not an unfiscalized pending enrollment.');
        }
        $idInsc = (int) $operation['SOURCE_ID'];
        if ($idInsc <= 0 || $idInsc > 2147483647) {
            throw SifException::conflict('UC020b enrollment id is out of range.');
        }
        $webRows = $this->rows($webDb,
            'SELECT ID, TIPUS_DESC, VALID_DESC, A_PAGAR, CURS, MES, IDPAG, PAGAMENT '
            . 'FROM inscripcions WHERE ID=? LIMIT 2', [$idInsc]);
        if (count($webRows) !== 1 || !is_array($webRows[0])) {
            throw SifException::conflict('UC020b WEB enrollment missing or ambiguous.');
        }
        $web = $webRows[0];
        $webPayerId=SensitiveDiscountEconomicEffectGuard::assertUnpaidWebRow($web);
        if ((int) ($web['ID'] ?? 0) !== $idInsc
            || (string) ($web['TIPUS_DESC'] ?? '') !== (string) $case['DISCOUNT_TYPE']
            || (int) ($web['VALID_DESC'] ?? -1) !== 0
            || trim((string) ($operation['PRODUCT_CODE'] ?? '')) === ''
            || (string) ($web['CURS'] ?? '') !== (string) $operation['PRODUCT_CODE']
            || trim((string) ($operation['PRODUCT_EDITION'] ?? '')) === ''
            || (string) ($web['MES'] ?? '') !== (string) $operation['PRODUCT_EDITION']) {
            throw SifException::conflict('UC020b enrollment state/identity changed; reconcile first.');
        }
        if (($this->authorizeCase)($actorId, $case, $operation, $web) !== true) {
            throw SifException::forbidden('UC020b case-specific projection access denied.');
        }
        // This closure MUST recheck payment_transaction/intent and other active
        // writers. No preflight may assume UUID_PAYMENT null proves no charge.
        SensitiveDiscountEconomicEffectGuard::assertNoSifEffects($sifDb,$operation,$webPayerId);
        if (($this->noEconomicEffects)($sifDb, $case, $operation) !== true) {
            throw SifException::conflict('UC020b payment/intent ledger has not been certified empty.');
        }

        $work = $this->rows($sifDb,
            "SELECT WORK_KIND, UUID_VALIDATION, UUID_EVIDENCE, STATUS, PAYLOAD_HASH, PAYLOAD_JSON "
            . "FROM discount_evidence_work WHERE UUID_VALIDATION=? AND WORK_KIND='REVIEW' LIMIT 2",
            [$uuidValidation]);
        if (count($work) !== 1 || !is_array($work[0])
            || ($work[0]['STATUS'] ?? null) !== 'PENDING_PROJECTION'
            || ($work[0]['UUID_VALIDATION'] ?? null) !== $uuidValidation) {
            throw SifException::conflict('UC020b requires one pending UC116 projection journal.');
        }
        try { $payload = json_decode((string) ($work[0]['PAYLOAD_JSON'] ?? ''), true, 32, JSON_THROW_ON_ERROR); }
        catch (\JsonException $e) { $payload = null; }
        if (!is_array($payload)
            || ($payload['validation'] ?? null) !== $uuidValidation
            || ($payload['operation'] ?? null) !== $operationId
            || ($payload['subject'] ?? null) !== (string) ($case['SUBJECT_PARTY_KEY'] ?? '')
            || ($payload['actor'] ?? null) !== (string) $case['VALIDATED_BY']
            || ($payload['decision'] ?? null) !== (string) $case['STATUS']
            || !preg_match('/^[a-f0-9]{64}$/D', (string) ($payload['content_hash'] ?? ''))
            || !preg_match('/^[a-f0-9]{64}$/D', (string) ($work[0]['PAYLOAD_HASH'] ?? ''))) {
            throw SifException::conflict('UC020b review journal is inconsistent or altered.');
        }
        // JSON columns can normalize key order; reconstruct the exact ordered
        // UC-116 payload contract before verifying the stored payload hash.
        $reviewCanonical = json_encode([
            'actor' => $payload['actor'],
            'validation' => $uuidValidation,
            'operation' => $operationId,
            'subject' => $case['SUBJECT_PARTY_KEY'],
            'decision' => $case['STATUS'],
            'content_hash' => $payload['content_hash'],
        ], JSON_THROW_ON_ERROR);
        if (!hash_equals((string) $work[0]['PAYLOAD_HASH'], hash('sha256', $reviewCanonical))) {
            throw SifException::conflict('UC020b UC116 review payload hash does not match.');
        }
        $evidence = $this->rows($sifDb,
            'SELECT * FROM discount_evidence WHERE UUID_VALIDATION=? LIMIT 2', [$uuidValidation]);
        if (count($evidence) !== 1 || !is_array($evidence[0])
            || ($evidence[0]['UUID_EVIDENCE'] ?? null) !== (string)$work[0]['UUID_EVIDENCE']) {
            throw SifException::conflict('UC020b reviewed evidence is missing or ambiguous.');
        }
        DiscountEvidenceReviewedCustody::assertReviewed($sifDb, $case, $evidence[0], $payload['content_hash'], false);

        $quote = ($this->resolveQuote)($sifDb, $case, $operation, $web);
        if (!is_array($quote)) {
            throw SifException::unavailable('UC020b commercial quote is not configured.');
        }
        $keys = array_keys($quote); sort($keys);
        if ($keys !== ['confirmed','discount','gross','net','offer_type','outcome','revision','rule_version']
            || ($quote['confirmed'] ?? null) !== true
            || !is_string($quote['revision'])
            || preg_match('/^[A-Za-z0-9_.:-]{2,80}$/D', $quote['revision']) !== 1
            || ($quote['rule_version'] ?? null) !== (string)($case['RULE_VERSION'] ?? '')) {
            throw SifException::unavailable('UC020b quote lacks a trusted policy/version.');
        }
        if (!is_string($quote['gross']) || !is_string($quote['discount'])
            || !is_string($quote['net'])) {
            throw SifException::conflict('UC020b quote must contain exact decimal strings.');
        }
        $decision = (string) $case['STATUS'];
        if ($quote['outcome'] !== $decision) {
            throw SifException::conflict('UC020b quote does not match reviewed outcome.');
        }
        try {
            $gross = DecimalAmount::cents($quote['gross']);
            $discount = DecimalAmount::cents($quote['discount']);
            $net = DecimalAmount::cents($quote['net']);
            $frozenGross = DecimalAmount::cents($operation['GROSS_AMOUNT']);
            $frozenDiscount = DecimalAmount::cents($operation['DISCOUNT_AMOUNT']);
            $frozenNet = DecimalAmount::cents($operation['NET_AMOUNT']);
            $webNet = DecimalAmount::cents($web['A_PAGAR']);
        } catch (\InvalidArgumentException $error) {
            throw SifException::conflict('UC020b quote or enrollment has invalid exact monetary values.');
        }
        if ($gross <= 0 || $net <= 0 || $discount < 0 || $gross !== $discount + $net
            || $frozenGross !== $frozenDiscount + $frozenNet || $gross !== $frozenGross
            || $webNet !== $frozenNet) {
            throw SifException::conflict('UC020b quote and frozen enrollment are inconsistent.');
        }
        if ($decision === 'APPROVED') {
            if ($quote['offer_type'] !== 'SENSITIVE') {
                throw SifException::conflict('UC020b approved case has an incompatible price type.');
            }
            try { $approved = DecimalAmount::cents($case['RESULT_DISCOUNT_AMOUNT'] ?? null); }
            catch (\InvalidArgumentException $error) { $approved = -1; }
            if ($discount <= 0 || $approved !== $discount || $discount !== $frozenDiscount
                || $net !== $frozenNet) {
                throw SifException::conflict('UC020b approved amount was not durably bound.');
            }
        } else {
            if (!in_array($quote['offer_type'], ['AP', 'ORDINARY'], true)
                || ($quote['offer_type'] === 'ORDINARY' && ($discount !== 0 || $net !== $gross))
                || ($quote['offer_type'] === 'AP' && ($discount <= 0 || $net >= $gross))) {
                throw SifException::conflict('UC020b denied offer lacks confirmed AP/ordinary classification.');
            }
            if (($case['RESULT_DISCOUNT_AMOUNT'] ?? null) !== null) {
                throw SifException::conflict('UC020b rejected case unexpectedly contains an approved amount.');
            }
            // Denial applies the corresponding server tariff after manual review.
            // No student reacceptance is required by decision -03.
        }
        return self::proposalFromQuote($case,$operation,$work[0],$quote);
    }

    /** Shared deterministic proposal contract; callers first validate authoritative sources. */
    public static function proposalFromQuote(array $case,array $operation,array $review,array $quote):array
    {
        $net=DecimalAmount::cents($quote['net']);
        $fingerprint = hash('sha256', implode('|', [
            $case['UUID_VALIDATION'], $operation['UUID_OPERATION'], (int)$operation['SOURCE_ID'], $case['STATUS'],
            $quote['revision'], $quote['offer_type'], DecimalAmount::format($net),
            (string)$review['PAYLOAD_HASH'],
        ]));
        return [
            'uuid_validation' => $case['UUID_VALIDATION'],
            'uuid_operation' => $operation['UUID_OPERATION'],
            'id_insc' => (int)$operation['SOURCE_ID'],
            'decision' => $case['STATUS'],
            'expected_valid_desc' => $case['STATUS'] === 'APPROVED' ? 1 : 2,
            'new_discount_type' => $case['STATUS'] === 'APPROVED' ? (int)$case['DISCOUNT_TYPE']
                : ($quote['offer_type'] === 'AP' ? 1 : 0),
            'proposed_net' => DecimalAmount::format($net),
            'quote_revision' => $quote['revision'],
            'proposal_fingerprint' => $fingerprint,
            'needs_reconfirmation' => false,
            'price_applied' => false,
            'payment_enabled' => false,
        ];
    }

    private static function uuid(string $uuid): bool
    {
        return preg_match('/^[0-9a-fA-F]{8}(?:-[0-9a-fA-F]{4}){3}-[0-9a-fA-F]{12}$/D', $uuid) === 1;
    }

    private static function emptyValue(mixed $value): bool
    {
        return $value === null || $value === '';
    }

    private function one(\PDO $db, string $sql, array $params): ?array
    {
        $statement = $db->prepare($sql);
        if ($statement === false) throw SifException::unavailable('UC020b SIF query not prepared.');
        if ($statement->execute($params) !== true) {
            throw SifException::unavailable('UC020b SIF preflight SELECT execution failed.');
        }
        try { $row = $statement->fetch(\PDO::FETCH_ASSOC); }
        catch (\PDOException $error) { throw SifException::unavailable('UC020b SIF preflight row fetch failed.'); }
        if ($row !== false && !is_array($row)) {
            throw SifException::unavailable('UC020b SIF preflight row fetch failed.');
        }
        return $row === false ? null : $row;
    }

    private function rows(\PDO $db, string $sql, array $params): array
    {
        $statement = $db->prepare($sql);
        if ($statement === false) throw SifException::unavailable('UC020b projection query not prepared.');
        if ($statement->execute($params) !== true) {
            throw SifException::unavailable('UC020b SIF preflight SELECT execution failed.');
        }
        try { $rows = $statement->fetchAll(\PDO::FETCH_ASSOC); }
        catch (\PDOException $error) { throw SifException::unavailable('UC020b SIF preflight rows fetch failed.'); }
        if (!is_array($rows)) {
            throw SifException::unavailable('UC020b SIF preflight rows fetch failed.');
        }
        return $rows;
    }
}
