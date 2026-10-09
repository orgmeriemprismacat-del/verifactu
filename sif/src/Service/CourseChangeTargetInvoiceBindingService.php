<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\OperationalEventRepository;

final class CourseChangeTargetInvoiceBindingService
{
    public function __construct(
        private \PDO $db,
        private OperationalEventRepository $operations
    ) {
    }

    public function bind(
        string $uuidEvent,
        int $targetEnrollmentId,
        string $uuidFactura,
        string $expectedTotal,
        string $expectedHolderNif,
        string $actorId,
        ?string $actorRole,
        string $correlationId
    ): array {
        $uuidEvent = strtolower(trim($uuidEvent));
        $uuidFactura = strtolower(trim($uuidFactura));
        $actorId = trim($actorId);
        $correlationId = trim($correlationId);
        if ($uuidEvent === ''
            || $uuidFactura === ''
            || $targetEnrollmentId <= 0
            || $actorId === ''
            || $correlationId === ''
        ) {
            throw SifException::validation(
                'Invalid course-change target invoice binding context'
            );
        }

        $invoice = $this->invoice($uuidFactura);
        if (strtoupper(trim((string) ($invoice['ESTAT_FACTURA'] ?? '')))
            !== 'ISSUED'
        ) {
            throw SifException::conflict(
                'Course-change target invoice must be an issued immutable invoice'
            );
        }
        if (!$this->sameMoney(
            $expectedTotal,
            (string) $invoice['TOTAL']
        )) {
            throw SifException::conflict(
                'Course-change target invoice total differs from confirmed target'
            );
        }

        $expectedHolderNif = $this->identifier($expectedHolderNif);
        $invoiceHolderNif = $this->identifier(
            (string) ($invoice['BILLING_NIF_CIF'] ?? '')
        );
        if ($expectedHolderNif !== ''
            && ($invoiceHolderNif === ''
                || !hash_equals($expectedHolderNif, $invoiceHolderNif))
        ) {
            throw SifException::conflict(
                'Course-change target invoice belongs to another fiscal holder'
            );
        }

        $existing = $this->relations(
            $uuidFactura,
            $targetEnrollmentId
        );
        if (count($existing) > 1) {
            throw SifException::conflict(
                'Course-change target invoice has ambiguous enrollment relations'
            );
        }
        if (count($existing) === 1) {
            $lineId = (int) ($existing[0]['ID_FACTURA_LINIA'] ?? 0);
            if ($lineId <= 0
                || !$this->sameMoney(
                    $expectedTotal,
                    (string) ($existing[0]['LINE_TOTAL'] ?? '')
                )
            ) {
                throw SifException::conflict(
                    'Course-change target relation does not match the confirmed target total'
                );
            }

            return [
                'ok' => true,
                'idempotency_reused' => true,
                'fact_rels_id' => (int) $existing[0]['ID'],
                'invoice_line_id' => $lineId,
                'uuid_factura' => $uuidFactura,
                'target_enrollment_id' => $targetEnrollmentId,
            ];
        }

        $direct = $this->directLines(
            $uuidFactura,
            $targetEnrollmentId
        );
        if (count($direct) > 1) {
            throw SifException::conflict(
                'Course-change target invoice has multiple direct enrollment lines'
            );
        }
        if (count($direct) === 1) {
            if (!$this->sameMoney(
                $expectedTotal,
                (string) ($direct[0]['TOTAL'] ?? '')
            )) {
                throw SifException::conflict(
                    'Direct target invoice line does not match the confirmed target total'
                );
            }

            return [
                'ok' => true,
                'idempotency_reused' => true,
                'fact_rels_id' => null,
                'invoice_line_id' => (int) $direct[0]['ID'],
                'uuid_factura' => $uuidFactura,
                'target_enrollment_id' => $targetEnrollmentId,
            ];
        }

        // This binding is a fiscal cross-document attribution. A caller's
        // assertion is not evidence: verify the immutable fiscal effect in DB.
        $this->assertVerifiedFiscalReplacement($uuidEvent, $uuidFactura);

        $lines = $this->invoiceLines($uuidFactura);
        if (count($lines) !== 1) {
            throw SifException::conflict(
                'Course-change target invoice cannot be bound automatically because its line attribution is ambiguous'
            );
        }
        $line = $lines[0];
        if (!$this->sameMoney(
            $expectedTotal,
            (string) ($line['TOTAL'] ?? '')
        )) {
            throw SifException::conflict(
                'Course-change target invoice line total differs from confirmed target'
            );
        }

        $stmt = $this->db->prepare(
            "INSERT INTO fact_rels (
                UUID_FACTURA, SOURCE_TYPE, SOURCE_ID,
                RELATION_TYPE, ID_FACTURA_LINIA, VISIBLE_ALUMNE
             ) VALUES (?, 'INSCRIPCIO', ?, 'COURSE_CHANGE_TARGET', ?, 1)"
        );
        $stmt->execute([
            $uuidFactura,
            $targetEnrollmentId,
            (int) $line['ID'],
        ]);
        $relationId = (int) $this->db->lastInsertId();

        $operationalEventUuid = $this->operations->append(
            $this->db,
            [
                'operation_type' =>
                    'COURSE_CHANGE_TARGET_INVOICE_BINDING',
                'source_type' => 'INSCRIPCIO',
                'source_id' => (string) $targetEnrollmentId,
                'uuid_factura' => $uuidFactura,
                'fiscal_impact' => 'NONE',
                'economic_impact' => 'TARGET_INVOICE_BINDING',
                'status' => 'COMMITTED',
                'reason_code' => 'UC071_TARGET_INVOICE_BINDING',
                'before_snapshot' => [
                    'uuid_event' => $uuidEvent,
                    'target_enrollment_id' => $targetEnrollmentId,
                    'existing_relations' => [],
                    'invoice_line_id' => (int) $line['ID'],
                ],
                'after_snapshot' => [
                    'fact_rels_id' => $relationId,
                    'uuid_factura' => $uuidFactura,
                    'invoice_line_id' => (int) $line['ID'],
                    'source_type' => 'INSCRIPCIO',
                    'source_id' => $targetEnrollmentId,
                    'relation_type' => 'COURSE_CHANGE_TARGET',
                ],
                'actor_type' => 'INTERNAL_USER',
                'actor_id' => $actorId,
                'actor_role' => $actorRole,
                'source_channel' => 'INTRANET',
                'correlation_id' => $correlationId,
                'occurred_at' => $this->now(),
            ]
        );

        $this->db->prepare(
            'INSERT INTO fact_rels_context (
                FACT_RELS_ID, UUID_OPERATIONAL_EVENT,
                RELATION_REASON, VISIBILITY_REASON,
                CREATED_BY, CORRELATION_ID
             ) VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([
            $relationId,
            $operationalEventUuid,
            'COURSE_CHANGE_TARGET',
            'Operational link created after fiscal reissue; emitted invoice content remains unchanged',
            $actorId,
            $correlationId,
        ]);

        return [
            'ok' => true,
            'idempotency_reused' => false,
            'fact_rels_id' => $relationId,
            'invoice_line_id' => (int) $line['ID'],
            'uuid_factura' => $uuidFactura,
            'target_enrollment_id' => $targetEnrollmentId,
            'uuid_operational_event' => $operationalEventUuid,
        ];
    }

    private function assertVerifiedFiscalReplacement(
        string $uuidEvent,
        string $uuidFactura
    ): void {
        $stmt = $this->db->prepare(
            'SELECT UUID_FACTURA_REEMESA, STATUS
             FROM course_change_fiscal_effect
             WHERE UUID_EVENT = ? LIMIT 1 FOR UPDATE'
        );
        $stmt->execute([$uuidEvent]);
        $effect = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!is_array($effect)
            || strtoupper(trim((string) ($effect['STATUS'] ?? ''))) !== 'VERIFIED'
            || !hash_equals(
                strtolower(trim((string) ($effect['UUID_FACTURA_REEMESA'] ?? ''))),
                $uuidFactura
            )
        ) {
            throw SifException::conflict(
                'Course-change invoice target binding requires a verified fiscal replacement for this event'
            );
        }
    }

    private function invoice(string $uuidFactura): array
    {
        $stmt = $this->db->prepare(
            'SELECT UUID_FACTURA, BILLING_NIF_CIF, TOTAL, ESTAT_FACTURA
             FROM factura WHERE UUID_FACTURA = ? LIMIT 1 FOR UPDATE'
        );
        $stmt->execute([$uuidFactura]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw SifException::notFound(
                'Course-change target SIF invoice not found'
            );
        }

        return $row;
    }

    private function relations(
        string $uuidFactura,
        int $targetEnrollmentId
    ): array {
        $stmt = $this->db->prepare(
            "SELECT fr.ID, fr.ID_FACTURA_LINIA, fr.RELATION_TYPE,
                    fl.TOTAL AS LINE_TOTAL
             FROM fact_rels fr
             JOIN factura_linia fl
               ON fl.ID = fr.ID_FACTURA_LINIA
              AND fl.UUID_FACTURA = fr.UUID_FACTURA
             WHERE fr.UUID_FACTURA = ?
               AND fr.SOURCE_TYPE = 'INSCRIPCIO'
               AND fr.SOURCE_ID = ?
             ORDER BY fr.ID
             FOR UPDATE"
        );
        $stmt->execute([$uuidFactura, $targetEnrollmentId]);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
    }

    private function directLines(
        string $uuidFactura,
        int $targetEnrollmentId
    ): array {
        $stmt = $this->db->prepare(
            "SELECT ID, ORDRE, TOTAL
             FROM factura_linia
             WHERE UUID_FACTURA = ?
               AND SOURCE_TYPE = 'INSCRIPCIO'
               AND SOURCE_ID = ?
             ORDER BY ID
             FOR UPDATE"
        );
        $stmt->execute([$uuidFactura, $targetEnrollmentId]);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
    }

    private function invoiceLines(string $uuidFactura): array
    {
        $stmt = $this->db->prepare(
            'SELECT ID, ORDRE, TOTAL, SOURCE_TYPE, SOURCE_ID
             FROM factura_linia
             WHERE UUID_FACTURA = ?
             ORDER BY ID
             FOR UPDATE'
        );
        $stmt->execute([$uuidFactura]);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
    }

    private function identifier(string $value): string
    {
        return preg_replace(
            '/[^A-Z0-9]/',
            '',
            strtoupper(trim($value))
        ) ?? '';
    }

    private function sameMoney(string $left, string $right): bool
    {
        return $this->cents($left) === $this->cents($right);
    }

    private function cents(string $value): int
    {
        $value = str_replace(',', '.', trim($value));
        if (preg_match('/^\d+(?:\.\d{1,2})?$/D', $value) !== 1) {
            throw SifException::conflict(
                'Invalid course-change target invoice monetary value'
            );
        }
        [$whole, $decimals] = array_pad(
            explode('.', $value, 2),
            2,
            ''
        );
        $decimals = str_pad($decimals, 2, '0');

        return ((int) $whole * 100)
            + (int) substr($decimals, 0, 2);
    }

    private function now(): string
    {
        return (new \DateTimeImmutable(
            'now',
            new \DateTimeZone(
                getenv('SIF_BUSINESS_TIMEZONE') ?: 'Europe/Madrid'
            )
        ))->format('Y-m-d H:i:s');
    }
}
