<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\StrictMoneyCents;
use Prisma\Sif\Exception\SifException;

/**
 * UC029: durable SIF->WEB projection handoff after an atomic F1+COMPENSATION.
 *
 * record() MUST run in the SAME SIF transaction as invoice/compensation;
 * project() MUST run strictly AFTER the fiscal commit. Cross-database
 * atomicity is never assumed. Retry always uses the original command UUID.
 */
final class Uc029CourseCreditHandoff
{
    /** @return array{command_id:string,id_insc:int,idpag:int,uuid_factura:string,uuid_credit:string,uuid_payment:string,amount:string,pending:string} */
    public static function normalize(array $raw): array
    {
        $uuid = static function (mixed $value, string $name): string {
            if (!is_string($value)
                || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di', $value) !== 1) {
                throw SifException::validation('Invalid UC029 ' . $name);
            }
            return strtolower($value);
        };
        $id = static function (mixed $value, string $name): int {
            if (!(is_int($value) || (is_string($value) && preg_match('/^[1-9][0-9]*$/D', $value) === 1))
                || ($parsed = filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]])) === false) {
                throw SifException::validation('Invalid UC029 ' . $name);
            }
            return (int) $parsed;
        };
        $money = static function (mixed $value, bool $positive, string $name): string {
            if (!is_string($value) && !is_int($value)) {
                throw SifException::validation('Invalid UC029 ' . $name);
            }
            $rawAmount = (string) $value;
            if (!preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $rawAmount)) {
                throw SifException::validation('Invalid UC029 ' . $name);
            }
            $cents = StrictMoneyCents::parse($rawAmount);
            if ($cents < 0 || ($positive && $cents === 0)) {
                throw SifException::validation('Invalid UC029 ' . $name);
            }
            return intdiv($cents, 100) . '.' . str_pad((string)($cents % 100), 2, '0', STR_PAD_LEFT);
        };
        return [
            'command_id' => $uuid($raw['command_id'] ?? null, 'command ID'),
            'id_insc' => $id($raw['id_insc'] ?? null, 'enrollment'),
            'idpag' => $id($raw['idpag'] ?? null, 'IDPAG'),
            'uuid_factura' => $uuid($raw['uuid_factura'] ?? null, 'invoice'),
            'uuid_credit' => $uuid($raw['uuid_credit'] ?? null, 'credit'),
            'uuid_payment' => $uuid($raw['uuid_payment'] ?? null, 'compensation'),
            'amount' => $money($raw['amount'] ?? null, true, 'amount'),
            'pending' => $money($raw['pending'] ?? null, false, 'pending'),
        ];
    }

    public static function record(PDO $db, array $input): void
    {
        if (!$db->inTransaction() || $db->query('SELECT DATABASE()')->fetchColumn() !== 'sif_dev') {
            throw SifException::forbidden('UC029 handoff requires a sif_dev owning transaction');
        }
        $data = self::normalize($input);
        $stmt = $db->prepare(
            "INSERT INTO uc029_course_credit_handoff
              (UUID_COMMAND,UUID_FACTURA,UUID_CREDIT,UUID_PAYMENT,ID_INSC,IDPAG,
               AMOUNT,PENDING_AT_CREATION,STATUS)
             VALUES (?,?,?,?,?,?,?,?,'PENDING_WEB')
             ON DUPLICATE KEY UPDATE UUID_COMMAND=UUID_COMMAND"
        );
        $stmt->execute([
            $data['command_id'], $data['uuid_factura'], $data['uuid_credit'],
            $data['uuid_payment'], $data['id_insc'], $data['idpag'],
            $data['amount'], $data['pending'],
        ]);
        $existing = self::load($db, $data['command_id'], true);
        foreach ([
            'UUID_FACTURA'=>'uuid_factura', 'UUID_CREDIT'=>'uuid_credit',
            'UUID_PAYMENT'=>'uuid_payment', 'ID_INSC'=>'id_insc',
            'IDPAG'=>'idpag', 'AMOUNT'=>'amount',
        ] as $column=>$key) {
            $actual = (string)($existing[$column] ?? '');
            $expected = (string)$data[$key];
            if ($actual !== $expected) {
                throw SifException::conflict('UC029 handoff replay changed the fiscal operation');
            }
        }
        // Pending may legitimately change after later payments, but the
        // original credited amount is immutable and must never be rewritten.
        if ((string)($existing['PENDING_AT_CREATION'] ?? '') !== $data['pending']
            && ($existing['STATUS'] ?? '') === 'PENDING_WEB') {
            // In a retry after a later payment the current pending may differ;
            // the fiscal proof above remains the idempotency authority.
            return;
        }
    }

    /** @return array<string,mixed> */
    public static function load(PDO $db, string $commandId, bool $forUpdate = false): array
    {
        self::assertUuid($commandId);
        $stmt = $db->prepare(
            'SELECT UUID_COMMAND,UUID_FACTURA,UUID_CREDIT,UUID_PAYMENT,ID_INSC,IDPAG,'
            . 'AMOUNT,PENDING_AT_CREATION,STATUS,ATTEMPTS '
            . 'FROM uc029_course_credit_handoff WHERE UUID_COMMAND=?'
            . ($forUpdate ? ' FOR UPDATE' : '')
        );
        $stmt->execute([$commandId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw SifException::conflict('UC029 recovery record is missing');
        }
        return $row;
    }

    /**
     * A recoverable, idempotent postcommit projection.
     * Returns status and the current SIF-backed pending (not browser amounts).
     */
    public static function project(PDO $sif, PDO $web, string $commandId): array
    {
        self::assertUuid($commandId);
        if ($sif === $web || $sif->inTransaction() || $web->inTransaction()
            || $sif->query('SELECT DATABASE()')->fetchColumn() !== 'sif_dev'
            || $web->query('SELECT DATABASE()')->fetchColumn() !== 'web_dev') {
            throw SifException::forbidden('UC029 recovery requires separate DEV connections');
        }
        $row = self::load($sif, $commandId);
        if (($row['STATUS'] ?? null) === 'REVIEW') {
            throw SifException::conflict('UC029 handoff requires manual review');
        }
        if (!in_array(($row['STATUS'] ?? null), ['PENDING_WEB','SYNCED'], true)) {
            throw SifException::conflict('UC029 handoff has invalid recovery status');
        }
        $idInsc = self::positiveId($row['ID_INSC'] ?? null);
        $idpag = self::positiveId($row['IDPAG'] ?? null);
        $invoiceUuid = (string)($row['UUID_FACTURA'] ?? '');
        self::assertUuid($invoiceUuid);

        $stmt = $sif->prepare(
            "SELECT f.UUID_FACTURA, f.ESTAT_FACTURA, f.TIPUS_FACTURA, f.TIPUS_SERIE,
                    f.EMESA_ABANS_COBRAMENT
             FROM factura f WHERE f.UUID_FACTURA=?"
        );
        $stmt->execute([$invoiceUuid]);
        $invoice = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($invoice) || $invoice['ESTAT_FACTURA'] !== 'ISSUED'
            || $invoice['TIPUS_FACTURA'] !== 'F1'
            || $invoice['TIPUS_SERIE'] !== 'A'
            || (int)$invoice['EMESA_ABANS_COBRAMENT'] !== 1) {
            throw SifException::conflict('UC029 invoice requires fiscal review');
        }

        $stmt = $sif->prepare(
            "SELECT COUNT(*) FROM fact_rels WHERE UUID_FACTURA=?
             AND SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=? AND RELATION_TYPE='ORIGIN'
             AND IDPAG=?"
        );
        $stmt->execute([$invoiceUuid, $idInsc, $idpag]);
        if ((int)$stmt->fetchColumn() !== 1) {
            throw SifException::conflict('UC029 invoice IDPAG source changed');
        }
        $stmt = $sif->prepare(
            "SELECT COUNT(*) FROM payment_allocation pa
             JOIN payment_transaction pt ON pt.UUID_PAYMENT=pa.UUID_PAYMENT
             WHERE pa.UUID_FACTURA=? AND pa.UUID_PAYMENT=?
               AND pt.ESTAT='CONFIRMED' AND pt.TIPUS_MOVIMENT='COMPENSATION'
               AND pa.IMPORT_ASSIGNAT=?"
        );
        $stmt->execute([$invoiceUuid, (string)$row['UUID_PAYMENT'], (string)$row['AMOUNT']]);
        if ((int)$stmt->fetchColumn() !== 1) {
            throw SifException::conflict('UC029 compensation is not confirmed on fiscal invoice');
        }
        // Already implemented and idempotent: uses WEB locks, a fresh SIF
        // snapshot *after* those locks, complete payment/fund attribution and
        // a verified update of web_dev.inscripcions.PAGAMENT.
        (new OrdinaryEnrollmentPaymentProjection())->sync(
            $sif, $web, $invoiceUuid, [$idInsc => $idpag]
        );

        $update = $sif->prepare(
            "UPDATE uc029_course_credit_handoff
             SET STATUS='SYNCED', LAST_ERROR_CODE=NULL, ATTEMPTS=ATTEMPTS+1,
                 SYNCED_AT=COALESCE(SYNCED_AT,CURRENT_TIMESTAMP)
             WHERE UUID_COMMAND=? AND STATUS IN ('PENDING_WEB','SYNCED')"
        );
        $update->execute([$commandId]);
        if ($update->rowCount() !== 1) {
            // Never mark WEB confirmed if the handoff was moved into REVIEW
            // or changed while the projection was in progress.
            throw SifException::conflict('UC029 recovery update not confirmed');
        }
        $due = (new \Prisma\Sif\Repository\CreditBalanceRepository(
            new \Prisma\Sif\Domain\UuidGenerator()
        ))->invoiceOutstandingAmount($sif, $invoiceUuid);
        return [
            'ok'=>true, 'web_projection_status'=>'SYNCED',
            'pending_after_compensation'=>$due,
            'redsys_intent_created'=>false,
        ];
    }

    /** Call only after a *committed* SIF operation, never in its transaction. */
    public static function markRetryableFailure(PDO $sif, string $commandId): void
    {
        self::assertUuid($commandId);
        if ($sif->inTransaction() || $sif->query('SELECT DATABASE()')->fetchColumn() !== 'sif_dev') {
            throw SifException::forbidden('UC029 projection error logger requires SIF-DEV');
        }
        $stmt = $sif->prepare(
            "UPDATE uc029_course_credit_handoff
             SET ATTEMPTS=ATTEMPTS+1, LAST_ERROR_CODE='WEB_PROJECTION_PENDING'
             WHERE UUID_COMMAND=? AND STATUS='PENDING_WEB'"
        );
        $stmt->execute([$commandId]);
    }

    private static function assertUuid(string $uuid): void
    {
        if (preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di', $uuid) !== 1) {
            throw SifException::validation('Invalid UC029 recovery ID');
        }
    }

    private static function positiveId(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value))
            || preg_match('/^[1-9][0-9]*$/D', (string)$value) !== 1
            || filter_var($value, FILTER_VALIDATE_INT) === false) {
            throw SifException::conflict('Invalid UC029 enrollment/payment identity');
        }
        return (int)$value;
    }
}
