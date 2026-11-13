<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Domain\StrictMoneyCents;
use Prisma\Sif\Repository\CreditBalanceRepository;
use Prisma\Sif\Repository\InvoiceBeforePaymentFiscalConfirmationRepository;

/**
 * UC-029 / UC-014: first REAL monetary settlement primitive for one
 * operator-approved course invoice issued before payment.
 *
 * IMPORTANT:
 *  - INTERNAL only. No browser endpoint. The caller must have authenticated
 *    and authorized the human actor through the existing UC004 HMAC gateway.
 *  - No browser-supplied "available balance" is accepted.
 *  - No new credit is created. The UUID must identify eligible SIF credit
 *    owned by the invoice recipient. CreditBalanceService locks/checks it.
 *  - The invoice's UC069 fiscal confirmation and the COMPENSATION payment,
 *    allocation and enrollment fund movement commit in ONE SIF transaction.
 *  - WEB synchronization is a separate, recoverable postcommit step.
 *  - Does NOT start Redsys. Returns the SIF-backed outstanding amount for
 *    the later approved PAY gateway.
 *
 * Until an authenticated WEB holder and a fiscal customer-consent contract
 * are integrated, this method must NOT be exposed to public WEB.
 */
final class Uc029AtomicCourseCreditInvoiceCommand
{
    public function __construct(
        private InvoiceBeforePaymentCommandService $invoices,
        private CreditBalanceService $credits,
        private CreditBalanceRepository $balances
    ) {
    }

    /**
     * @return array{credit_uuid:string,amount:string,movement_date:string,command_id:string,idempotency_key:string,target_enrollment_id:int,review_confirmed:bool}
     */
    public static function normalizeRequest(array $input, array $inscriptionIds): array
    {
        if (count($inscriptionIds) !== 1 || !is_int($inscriptionIds[0]) || $inscriptionIds[0] <= 0) {
            throw SifException::conflict('Course credit requires a single confirmed enrollment');
        }
        $idInsc = $inscriptionIds[0];
        $uuid = $input['uuid_credit'] ?? null;
        $command = $input['command_id'] ?? null;
        $amount = $input['amount'] ?? null;
        $date = $input['movement_date'] ?? null;
        $target = $input['target_enrollment_id'] ?? null;
        $idpag = $input['idpag'] ?? null;
        $reviewConfirmed = $input['review_confirmed'] ?? false;
        if (!is_string($uuid)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di', $uuid) !== 1
            || !is_string($command)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di', $command) !== 1
            || (!is_string($amount) && !is_int($amount))
            || !is_string($date)
            || preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) !== 1
            || (!is_int($target) && !is_string($target))
            || (string) $target !== (string) $idInsc
            || !(is_int($idpag) || (is_string($idpag) && preg_match('/^[1-9][0-9]*$/D', $idpag) === 1))
            || filter_var($idpag, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) === false
            || !is_bool($reviewConfirmed)
        ) {
            throw SifException::validation('Invalid trusted course credit settlement request');
        }
        $parsedDate = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$parsedDate instanceof \DateTimeImmutable || $parsedDate->format('Y-m-d') !== $date) {
            throw SifException::validation('Invalid course credit movement date');
        }
        $cents = StrictMoneyCents::parse((string) $amount);
        if ($cents <= 0 || $cents > 999999999999) {
            throw SifException::validation('Invalid course credit amount');
        }
        $amount = intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
        $key = 'UC029|COURSE|INSC:' . $idInsc . '|COMMAND:' . strtolower($command);
        if (strlen($key) > 160) {
            throw SifException::validation('Course credit operation key is too long');
        }
        return [
            'credit_uuid' => strtolower($uuid),
            'amount' => $amount,
            'movement_date' => $date,
            'command_id' => strtolower($command),
            'idempotency_key' => $key,
            'target_enrollment_id' => $idInsc,
            'idpag' => (int)$idpag,
            'review_confirmed' => $reviewConfirmed,
        ];
    }

    /** Only a signed, authorized INTERNAL INTRANET caller may use this pilot. */
    public function confirmAndApply(
        array $inscriptionIds,
        int $entityId,
        string $actorId,
        string $expectedFingerprint,
        array $context,
        array $creditRequest
    ): array {
        if (getenv('SIF_ENV') !== 'development'
            || getenv('SIF_UC029_REAL_CREDIT_DEV_ENABLED') !== '1') {
            throw SifException::forbidden('UC029 real credit settlement is not enabled');
        }
        $roles = array_values(array_filter(array_map(
            static fn (string $value): string => strtoupper(trim($value)),
            explode(',', (string) getenv('SIF_UC029_REAL_CREDIT_WRITE_ROLES'))
        )));
        $role = $context['actor_role'] ?? null;
        if (!is_string($role) || $roles === []
            || !in_array(strtoupper(trim($role)), $roles, true)
            || trim($actorId) === '') {
            throw SifException::forbidden('UC029 real credit requires authorized human fiscal actor');
        }
        $request = self::normalizeRequest($creditRequest, $inscriptionIds);
        // This service never accepts a browser-submitted credit UUID/amount:
        // the trusted caller resolves and reviews it on SIF, separately from
        // the public registration payload.
        $applied = null;
        $pending = null;
        $result = $this->invoices->confirm(
            $inscriptionIds,
            $entityId,
            $actorId,
            $expectedFingerprint,
            $context,
            function (\PDO $db, array $invoice) use ($request, &$applied, &$pending): void {
                // A configured DNS/ENV label cannot select or authorize the DB.
                // Assert the ACTUAL MySQL database inside the SIF transaction.
                if (!$db->inTransaction()) {
                    throw SifException::conflict('Credit application requires fiscal transaction');
                }
                $schema = $db->query('SELECT DATABASE()')->fetchColumn();
                if ($schema !== 'sif_dev') {
                    throw SifException::forbidden('Credit settlement is restricted to sif_dev');
                }
                $uuidFactura = $invoice['uuid_factura'] ?? null;
                if (!is_string($uuidFactura) || $uuidFactura === '') {
                    throw SifException::conflict('No committed invoice identity for credit settlement');
                }
                $this->assertSingleCourseCoverage(
                    $db, $uuidFactura, $request['target_enrollment_id'], $request['idpag']
                );
                $this->assertExplicitFiscalHolderMatch(
                    $db, $request['credit_uuid'], $uuidFactura
                );

                if (($invoice['idempotency_reused'] ?? false) === true) {
                    // Never attach a fresh credit to a previously issued
                    // invoice simply because someone reuses its invoice key.
                    $stmt = $db->prepare(
                        'SELECT UUID_PAYMENT FROM payment_transaction '
                        . 'WHERE IDEMPOTENCY_KEY = ? FOR UPDATE'
                    );
                    $stmt->execute([$request['idempotency_key']]);
                    if (!is_string($stmt->fetchColumn() ?: null)) {
                        throw SifException::conflict(
                            'Previously issued course invoice has no corresponding credit operation'
                        );
                    }
                }
                $applied = $this->credits->applyCreditByUuidInTransaction(
                    $db,
                    $request['credit_uuid'],
                    $uuidFactura,
                    [
                        'idempotency_key' => $request['idempotency_key'],
                        'amount' => $request['amount'],
                        'movement_date' => $request['movement_date'],
                        'target_enrollment_id' => $request['target_enrollment_id'],
                        'correlation_id' => 'UC029|COURSE|' . $request['command_id'],
                        'credit_review_confirmed' => $request['review_confirmed'],
                    ]
                );
                if (($applied['ok'] ?? null) !== true
                    || ($applied['payment_idempotency_key'] ?? null) !== $request['idempotency_key']
                    || ($applied['uuid_factura'] ?? null) !== $uuidFactura) {
                    throw SifException::conflict('Course credit did not settle onto the issued invoice');
                }
                $pending = $this->balances->invoiceOutstandingAmount($db, $uuidFactura);
                // Persist recovery identity BEFORE the same SIF fiscal commit.
                // No WEB update happens until this invoice+compensation commits.
                Uc029CourseCreditHandoff::record($db, [
                    'command_id' => $request['command_id'],
                    'id_insc' => $request['target_enrollment_id'],
                    'idpag' => $request['idpag'],
                    'uuid_factura' => $uuidFactura,
                    'uuid_credit' => $request['credit_uuid'],
                    'uuid_payment' => $applied['uuid_payment'],
                    'amount' => $request['amount'],
                    'pending' => $pending,
                ]);
            }
        );
        if (!is_array($applied) || !is_string($pending)) {
            // InvoiceService always runs beforeCommit in its transaction.
            // Never turn a missing callback into a claim of settlement.
            throw new \LogicException('Invoice issuance did not return credit settlement evidence');
        }
        return $result + [
            'credit_application' => [
                'uuid_credit' => $applied['uuid_credit'],
                'uuid_payment' => $applied['uuid_payment'],
                'amount' => $request['amount'],
                'import_disponible' => $applied['import_disponible'],
                'idempotency_reused' => $applied['idempotency_reused'],
            ],
            'pending_after_compensation' => $pending,
            'credit_command_id' => $request['command_id'],
            'web_projection_status' => 'PENDING_POSTCOMMIT',
            'redsys_intent_created' => false,
        ];
    }

    /** Never spend a historical name-only credit from a self-declared WEB form. */
    private function assertExplicitFiscalHolderMatch(
        \PDO $db,
        string $uuidCredit,
        string $uuidFactura
    ): void {
        $credit = $db->prepare(
            'SELECT HOLDER_NIF_CIF FROM credit_balance WHERE UUID_CREDIT = ? FOR UPDATE'
        );
        $credit->execute([$uuidCredit]);
        $holder = $credit->fetchColumn();
        $invoice = $db->prepare(
            'SELECT BILLING_NIF_CIF FROM factura WHERE UUID_FACTURA = ? FOR UPDATE'
        );
        $invoice->execute([$uuidFactura]);
        $recipient = $invoice->fetchColumn();
        if (!is_string($holder) || !is_string($recipient)) {
            throw SifException::conflict('Credit and invoice require explicit fiscal holder IDs');
        }
        $normalize = static fn (string $value): string =>
            preg_replace('/[^A-Z0-9]/', '', strtoupper(trim($value))) ?? '';
        $actual = $normalize($holder);
        $expected = $normalize($recipient);
        if ($actual === '' || $expected === '' || !hash_equals($actual, $expected)) {
            throw SifException::conflict('Verified credit holder does not match invoice fiscal recipient');
        }
    }

    private function assertSingleCourseCoverage(\PDO $db, string $uuidFactura, int $idInsc, int $idpag): void
    {
        $stmt = $db->prepare(
            "SELECT SOURCE_TYPE, SOURCE_ID, RELATION_TYPE, IDPAG FROM fact_rels "
            . "WHERE UUID_FACTURA = ? FOR UPDATE"
        );
        $stmt->execute([$uuidFactura]);
        $relations = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        $origins = array_values(array_filter($relations,
            static fn (array $row): bool => ($row['RELATION_TYPE'] ?? null) === 'ORIGIN'
        ));
        if (count($relations) !== 1 || count($origins) !== 1
            || ($origins[0]['SOURCE_TYPE'] ?? null) !== 'INSCRIPCIO'
            || (string) ($origins[0]['SOURCE_ID'] ?? '') !== (string) $idInsc
            || (string) ($origins[0]['IDPAG'] ?? '') !== (string) $idpag) {
            throw SifException::conflict('Invoice is not exclusive to the intended course enrollment');
        }
        $stmt = $db->prepare(
            'SELECT ESTAT_FACTURA, TIPUS_SERIE, TIPUS_FACTURA, EMESA_ABANS_COBRAMENT '
            . 'FROM factura WHERE UUID_FACTURA = ? FOR UPDATE'
        );
        $stmt->execute([$uuidFactura]);
        $invoice = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($invoice)
            || ($invoice['ESTAT_FACTURA'] ?? null) !== 'ISSUED'
            || ($invoice['TIPUS_SERIE'] ?? null) !== 'A'
            || ($invoice['TIPUS_FACTURA'] ?? null) !== 'F1'
            || (int) ($invoice['EMESA_ABANS_COBRAMENT'] ?? 0) !== 1) {
            throw SifException::conflict('Only an issued original before-payment F1 may use course credit');
        }
    }
}
