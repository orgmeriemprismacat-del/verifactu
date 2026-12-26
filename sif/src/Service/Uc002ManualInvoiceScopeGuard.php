<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/**
 * Authoritative fiscal-source gate for the generic UC002 INTRANET receipt API.
 * Only ordinary invoice/enrollment families may use this writer. Shared, gift,
 * USOC, company and debt-claim payments must use their governed endpoints.
 *
 * Read-only SELECT ... FOR UPDATE inside the existing SIF payment transaction;
 * this guard never records a receipt, changes an invoice or invents a payer.
 */
final class Uc002ManualInvoiceScopeGuard
{
    private const ORDINARY_SOURCE_TYPES = ['INSCRIPCIO', 'CURS', 'COURSE'];

    public function assertOrdinary(PDO $db, array $payload): string
    {
        if (!$db->inTransaction()) {
            throw new \LogicException('UC002 manual fiscal source guard requires SIF transaction');
        }

        if (($payload['source_channel'] ?? null) !== 'INTRANET'
            || !in_array($payload['method'] ?? null, ['MANUAL', 'TRANSFERENCIA'], true)) {
            return 'OTHER_CHANNEL'; // Other channels are governed independently.
        }

        $variant = $payload['flow_variant'] ?? 'CURS';
        if (!is_string($variant) || strtoupper(trim($variant)) !== 'CURS') {
            throw SifException::conflict('Manual receipt requires its dedicated fiscal-family route');
        }

        $allocations = $payload['allocations'] ?? null;
        if (!is_array($allocations) || !array_is_list($allocations)
            || count($allocations) !== 1 || !is_array($allocations[0])) {
            throw SifException::validation('UC002 manual receipt requires one exact invoice');
        }
        $allocation = $allocations[0];
        if (!in_array($allocation['allocation_type'] ?? null, [
            'INVOICE_PAYMENT', 'INSTALLMENT_PAYMENT',
        ], true)) {
            throw SifException::conflict('Special payment allocation requires dedicated flow');
        }
        $invoice = $allocation['uuid_factura'] ?? null;
        if (!is_string($invoice)
            || preg_match(
                '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di',
                $invoice
            ) !== 1) {
            throw SifException::validation('UC002 requires a valid fiscal invoice UUID');
        }
        $invoice = strtolower($invoice);

        // A related fiscal source is not proof that its invoice is issued.
        // Lock and revalidate the invoice on the SIF writer transaction, not
        // against the possibly stale INTRANET preview.
        $invoiceStmt = $db->prepare(
            'SELECT ESTAT_FACTURA, TIPUS_FACTURA, TIPUS_SERIE,'
            . ' SOURCE_CHANNEL, IDEMPOTENCY_KEY, EMESA_ABANS_COBRAMENT,'
            . ' TOTAL, DATA_OPERACIO'
            . ' FROM factura WHERE UUID_FACTURA = ? FOR UPDATE'
        );
        if ($invoiceStmt === false || !$invoiceStmt->execute([$invoice])) {
            throw SifException::conflict('Cannot verify existing fiscal invoice state');
        }
        $fiscal = $invoiceStmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($fiscal)
            || (!in_array($fiscal['ESTAT_FACTURA']??null,['ISSUED','RECTIFIED'],true))
            || strtoupper(trim((string) ($fiscal['TIPUS_FACTURA'] ?? ''))) !== 'F1'
            || strtoupper(trim((string) ($fiscal['TIPUS_SERIE'] ?? ''))) !== 'A'
        ) {
            throw SifException::conflict(
                'Manual ordinary CHARGE requires an already issued F1/A invoice'
            );
        }

        if($fiscal['ESTAT_FACTURA']==='RECTIFIED'&&!GroupedUc004Coverage::isShared($db,$invoice,true))
            throw SifException::conflict('Rectified invoice requires fiscal family collection');
        // A genuinely independent prior F1 has deliberately no enrollment
        // graph. It is admitted only through the audited manual-specific
        // policy, with a separate DEV flag. All original UC002 rules remain.
        if (ManualIndependentPendingPaymentScope::isCandidate($fiscal)) {
            (new ManualIndependentPendingPaymentScope())->assertEligible(
                $db, $payload, $fiscal, $invoice
            );
            return 'MANUAL_INDEPENDENT';
        }

        // A separate discount line has no enrollment source. Only admit the
        // new UC004 workspace family through the signed linked command, and
        // only after its immutable acceptance confirms EXACTLY one product.
        if (ManualUc004NetCoverage::isWorkspace($fiscal['IDEMPOTENCY_KEY'] ?? null)) {
            $scope=$payload['manual_linked_scope']??null;
            if (($payload['manual_linked_confirmed']??null)!==true
                || !is_array($scope)||!is_int($scope['id_insc']??null)) {
                throw SifException::conflict('Workspace UC004 requires its linked collection command');
            }
            $capacity=ManualUc004NetCoverage::read($db,$invoice,$scope['id_insc'],true);
            if($capacity===null||$capacity['TOTAL']!==($scope['net']??null))
                throw SifException::conflict('Workspace UC004 fiscal net differs from command');
            return 'ORDINARY';
        }

        if(GroupedUc004Coverage::isCandidateKey($fiscal['IDEMPOTENCY_KEY']??null)&&GroupedUc004Coverage::isShared($db,$invoice,true)){
            $members=GroupedUc004Coverage::readAll($db,$invoice,true);
            if(isset($payload['manual_linked_scope'])){
                $scope=$payload['manual_linked_scope'];
                if(($payload['manual_linked_confirmed']??null)!==true||!is_array($scope)||!is_int($scope['id_insc']??null))
                    throw SifException::conflict('Grouped member collection requires confirmed command');
                GroupedUc004Coverage::assertMemberCollection($db,$invoice,$scope['id_insc'],(int)($payload['idpag']??0),
                    ManualLinkedSettlementPolicy::cents($scope['net']??null),ManualLinkedSettlementPolicy::cents($scope['paid']??null),true);
            }
            return 'ORDINARY';
        }
        $any = false;
        foreach ([
            'SELECT SOURCE_TYPE FROM fact_rels WHERE UUID_FACTURA = ? ORDER BY ID LIMIT 201 FOR UPDATE',
            'SELECT SOURCE_TYPE FROM factura_linia WHERE UUID_FACTURA = ? ORDER BY ID LIMIT 201 FOR UPDATE',
        ] as $sql) {
            $statement = $db->prepare($sql);
            if ($statement === false || !$statement->execute([$invoice])) {
                throw SifException::conflict('Cannot prove authoritative fiscal invoice origin');
            }
            $rows = $statement->fetchAll(PDO::FETCH_COLUMN);
            if (!is_array($rows) || count($rows) > 200) {
                throw SifException::conflict('Fiscal origin is incomplete or ambiguous');
            }
            foreach ($rows as $type) {
                if (!is_string($type)
                    || !in_array(strtoupper(trim($type)), self::ORDINARY_SOURCE_TYPES, true)) {
                    throw SifException::conflict(
                        'Non-ordinary fiscal invoice requires dedicated receipt flow'
                    );
                }
                $any = true;
            }
        }
        if (!$any) {
            throw SifException::conflict('Manual receipt has no proven fiscal source');
        }
        return 'ORDINARY';
    }
}

