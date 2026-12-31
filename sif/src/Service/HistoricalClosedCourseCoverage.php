<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/**
 * Transitional DEV only. Read an already migrated, fully settled single-CURS F1.
 * Never infer a receipt from WEB.PAGAMENT, fabricate an ALTA, allocate new money
 * to a historical document, or put it in the native fiscal-order chain.
 * All amounts and identities are independently checked in the SIF ledger.
 */
final class HistoricalClosedCourseCoverage
{
    public static function enabled(): bool
    {
        return getenv('SIF_ENV') === 'development' && ManualLinkedRuntime::fenceEnabled();
    }

    /**
     * Historic imports may have retained the original fiscal lot and the
     * historical document claim, but no fact_rels INSCRIPCIO origin row.
     * Discover only immutable existing direct lots. read() proves the
     * alternative exact import identity before returning any covered cents.
     * Never write an origin, receipt or historical invoice.
     * @return array<string,array{total:int,billing:array,receipts:array<string,int>}>
     */
    public static function readDetachedForEnrollment(PDO $db, int $idInsc, int $idpag): array
    {
        if (!self::enabled()) return [];
        if ($idInsc < 1 || $idpag < 1 || $db->query('SELECT DATABASE()')->fetchColumn() !== 'sif_dev') self::reject();
        $suffix = $db->inTransaction() ? ' FOR UPDATE' : '';
        $rows = self::rows($db, "SELECT m.UUID_FACTURA FROM enrollment_fund_movement m
            JOIN factura f ON f.UUID_FACTURA=m.UUID_FACTURA
            WHERE m.ID_INSC_DESTI=? AND m.MOVEMENT_TYPE='EXTERNAL_ALLOCATION'
              AND f.ESTAT_FACTURA='HISTORICAL'
              AND NOT EXISTS (SELECT 1 FROM fact_rels r WHERE r.UUID_FACTURA=f.UUID_FACTURA
                AND r.SOURCE_TYPE='INSCRIPCIO' AND r.RELATION_TYPE='ORIGIN' AND r.SOURCE_ID=?)
            ORDER BY m.UUID_FACTURA LIMIT 201".$suffix, [$idInsc,(string)$idInsc], 200);
        $proofs = [];
        foreach ($rows as $row) {
            $uuid = (string)($row['UUID_FACTURA'] ?? '');
            if (isset($proofs[$uuid])) self::reject(); // observed detached form has exactly one original lot
            $proofs[$uuid] = self::read($db,$uuid,$idInsc,$idpag);
        }
        return $proofs;
    }

    /** @return array{total:int,billing:array,receipts:array<string,int>} */
    public static function read(PDO $db, string $uuid, int $idInsc, int $idpag): array
    {
        return self::readInternal($db,$uuid,$idInsc,$idpag,null,null);
    }

    /**
     * Private maintenance preview. The ordinary checkout reader never uses
     * this path and still rejects a missing receipt claim. Only a single,
     * already fully attributed Redsys receipt with the exact original
     * GESTIO document can become a candidate for an index-only repair.
     * This method performs SELECTs only, even when called under locks.
     */
    public static function previewMissingRedsysClaim(
        PDO $db, PDO $history, string $uuid, int $idInsc, int $idpag, ?callable $trace=null
    ): ?array {
        self::mark($trace,'HISTORY_SCHEMA');
        if ($history->query('SELECT DATABASE()')->fetchColumn() !== 'gestio_dev') self::reject();
        $candidate = null;
        $proof = self::readInternal($db,$uuid,$idInsc,$idpag,
            static function(array $f,array $p,array $lots,array $relations,array $legacyClaim,int $legacy,bool $detached,string $suffix) use (
                $db,$history,$uuid,$idInsc,$idpag,&$candidate,$trace
            ): void {
                self::mark($trace,'REPAIR_CANONICAL_ORIGIN');
                if ($candidate !== null || $detached || count($lots)!==1 || count($relations)!==2
                    || ($p['METODE']??null)!=='REDSYS'
                    || ($p['SOURCE_TYPE']??null)!==null || ($p['SOURCE_ID']??null)!==null) self::reject();
                self::mark($trace,'REPAIR_ORIGINAL_DOCUMENT_KEY',[
                    'invoice_key_exact'=>($f['IDEMPOTENCY_KEY']??null)==='HISTORIC|LEGACY:ASSO:'.$legacy,
                    'legacy_claim_key_matches'=>($legacyClaim['IDEMPOTENCY_KEY']??null)===($f['IDEMPOTENCY_KEY']??null)
                ]);
                if (($f['IDEMPOTENCY_KEY']??null)!=='HISTORIC|LEGACY:ASSO:'.$legacy
                    || ($legacyClaim['IDEMPOTENCY_KEY']??null)!==($f['IDEMPOTENCY_KEY']??null)) self::reject();
                self::assertOriginalImport($db,$p,$lots[0],$legacy,$idInsc,$suffix,$trace,true);
                // The canonical path has explicit original enrollment and line
                // identity. Bind the actual lot to the preview so a change
                // between preview and locked repair cannot pass unnoticed.
                $lot=$lots[0];
                self::mark($trace,'CANONICAL_LOT_UNIQUE');
                $roots=self::rows($db,"SELECT UUID_MOVEMENT, UUID_PAYMENT, IDEMPOTENCY_KEY FROM enrollment_fund_movement WHERE ID_FACTURA_LINIA=? AND MOVEMENT_TYPE='EXTERNAL_ALLOCATION' LIMIT 2".$suffix,[$lot['ID_FACTURA_LINIA']],2);
                if (count($roots)!==1 || ($roots[0]['UUID_MOVEMENT']??null)!==$lot['UUID_MOVEMENT']
                    || ($roots[0]['UUID_PAYMENT']??null)!==$p['UUID_PAYMENT']
                    || ($roots[0]['IDEMPOTENCY_KEY']??null)!==$lot['IDEMPOTENCY_KEY']) self::reject();
                self::mark($trace,'CANONICAL_LOT_NOT_REVERSED');
                if (self::rows($db,"SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE REVERSES_UUID_MOVEMENT=? LIMIT 1".$suffix,[$lot['UUID_MOVEMENT']],1)!==[]) self::reject();
                self::mark($trace,'REPAIR_LEGACY_LINK_UNIQUE');
                $links=self::rows($db,"SELECT UUID_FACTURA FROM fact_rels WHERE SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND SOURCE_ID=?".$suffix,[(string)$legacy],2);
                if (count($links)!==1 || ($links[0]['UUID_FACTURA']??null)!==$uuid) self::reject();
                $payment=(string)$p['UUID_PAYMENT']; $order=(string)$p['DS_ORDER'];
                $normalized=ltrim($order,'0');
                self::mark($trace,'GESTIO_SOURCE_QUERY');
                $source=HistoricalTpvRecoveryPlan::sourceRows($history,[$legacy]);
                self::mark($trace,'GESTIO_SOURCE_UNIQUE',['source_count'=>count($source)]);
                if (count($source)!==1 || (string)$source[0]['legacy_id']!==(string)$legacy) self::reject();
                self::mark($trace,'GESTIO_ORDER_MATCH');
                if ((string)$source[0]['ds_order']!==$normalized) self::reject();
                self::mark($trace,'GESTIO_AMOUNT_MATCH');
                if (self::cents($source[0]['amount'])!==self::cents($p['IMPORT'])) self::reject();
                self::mark($trace,'GESTIO_DATE_MATCH',[
                    'source_date_valid'=>self::dateOnly($source[0]['movement_date'])!==null,
                    'payment_date_valid'=>self::dateOnly($p['DATA_MOVIMENT']??null)!==null
                ]);
                if (self::dateOnly($source[0]['movement_date'])===null
                    || self::dateOnly($source[0]['movement_date'])!==self::dateOnly($p['DATA_MOVIMENT']??null)) self::reject();
                // Numeric aliases must also be unique: a leading-zero variant
                // cannot be used to claim a conflicting or denied order.
                $numeric = " REGEXP '^[0-9]+$' AND CAST(TRIM(LEADING '0' FROM ";
                $orderMatch = "DS_ORDER".$numeric."DS_ORDER) AS BINARY)=CAST(? AS BINARY)";
                self::mark($trace,'NORMALIZED_ORDER_UNIQUE');
                $orders=self::rows($db,"SELECT UUID_PAYMENT FROM payment_transaction WHERE ".$orderMatch.$suffix,[$normalized],2);
                if (count($orders)!==1 || ($orders[0]['UUID_PAYMENT']??null)!==$payment) self::reject();
                self::mark($trace,'NORMALIZED_CLAIM_ABSENT');
                $claims=self::rows($db,"SELECT UUID_PAYMENT FROM payment_external_receipt_claim WHERE UUID_PAYMENT=? OR (RECEIPT_TYPE='DS_ORDER' AND RECEIPT_VALUE".$numeric."RECEIPT_VALUE) AS BINARY)=CAST(? AS BINARY))".$suffix,[$payment,$normalized],2);
                if ($claims!==[]) self::reject();
                foreach (['redsys_payment_intent','redsys_notifications','redsys_signed_callback_evidence'] as $table) {
                    self::mark($trace,match($table){
                        'redsys_payment_intent'=>'NORMALIZED_INTENT_ABSENT',
                        'redsys_notifications'=>'NORMALIZED_NOTIFICATION_ABSENT',
                        default=>'NORMALIZED_CALLBACK_ABSENT'
                    });
                    if (self::rows($db,"SELECT DS_ORDER FROM ".$table." WHERE ".$orderMatch." LIMIT 1".$suffix,[$normalized],1)!==[]) self::reject();
                }
                $candidate=['legacy_id'=>$legacy,'uuid_factura'=>$uuid,'id_insc'=>$idInsc,'idpag'=>$idpag,
                    'uuid_payment'=>$payment,'payment_key'=>$p['IDEMPOTENCY_KEY'],'payment_hash'=>$p['PAYLOAD_HASH'],
                    'ds_order'=>$order,'amount_cents'=>self::cents($p['IMPORT']),'source'=>$source[0],
                    'lot_binding_sha256'=>hash('sha256',json_encode($lot,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES))];
            },$trace);
        if ($candidate===null) {self::mark($trace,'EXISTING_CLAIM_VERIFIED');return null;}
        self::mark($trace,'REPAIR_FINAL_TOTAL');
        if ($proof['receipts']!==[$candidate['uuid_payment']=>$candidate['amount_cents']]
            || $proof['total']!==$candidate['amount_cents']) self::reject();
        $candidate['sha256']=hash('sha256',json_encode($candidate,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));
        self::mark($trace,'REPAIR_PROOF_VERIFIED');
        return $candidate;
    }

    /** A private diagnostic receives fixed labels and non-sensitive facts only;
     * the live checkout exception remains generic and its gates are unchanged. */
    private static function mark(?callable $trace,string $stage,array $facts=[]):void
    {
        if($trace!==null) $trace($stage,$facts);
    }

    private static function readInternal(PDO $db, string $uuid, int $idInsc, int $idpag, ?callable $onMissingClaim,?callable $trace): array
    {
        self::mark($trace,'RUNTIME_FENCE',[
            'development'=>getenv('SIF_ENV')==='development',
            'projection_fence_requested'=>getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV')==='1',
            'course_cutover_enabled'=>getenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED')==='1',
            'legacy_drain_confirmed'=>getenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED')==='1',
            'transitional_fiscal_pause'=>TransitionalCronEnvironment::runtimeTransitional()
        ]);
        if (!self::enabled()) self::reject();
        self::mark($trace,'SIF_SCOPE');
        if ($idInsc < 1 || $idpag < 1
            || !preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $uuid)) self::reject();
        if ($db->query('SELECT DATABASE()')->fetchColumn() !== 'sif_dev') self::reject();
        $suffix = $db->inTransaction() ? ' FOR UPDATE' : '';
        self::mark($trace,'HISTORICAL_INVOICE');
        $one = self::rows($db, "SELECT * FROM factura WHERE UUID_FACTURA=?" . $suffix, [$uuid], 1);
        $f = $one[0] ?? [];
        if (($f['ESTAT_FACTURA'] ?? null) !== 'HISTORICAL'
            || ($f['ESTAT_AEAT'] ?? null) !== 'NO_VERIFACTU'
            || ($f['SOURCE_CHANNEL'] ?? null) !== 'MIGRACIO'
            || ($f['TIPUS_SERIE'] ?? null) !== 'A' || ($f['TIPUS_FACTURA'] ?? null) !== 'F1'
            || ($f['ESTAT_COBRAMENT'] ?? null) !== 'PAID'
            || (int)($f['EMESA_ABANS_COBRAMENT'] ?? -1) !== 0
            || !preg_match('/^[a-f0-9]{64}$/D', (string)($f['IDEMPOTENCY_PAYLOAD_HASH'] ?? ''))) self::reject();
        self::mark($trace,'INVOICE_NO_FISCAL_OR_RECTIFICATION');
        $total = self::cents($f['TOTAL'] ?? null);
        if ($total < 1
            || self::rows($db, 'SELECT ID FROM factura_registres WHERE UUID_FACTURA=? LIMIT 1' . $suffix, [$uuid], 1) !== []
            || self::rows($db, 'SELECT ID FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? OR UUID_FACTURA_RECTIFICATIVA=? LIMIT 1' . $suffix, [$uuid,$uuid], 1) !== []) self::reject();

        self::mark($trace,'FISCAL_ORIGIN_RELATIONS');
        $relations = self::rows($db, 'SELECT SOURCE_TYPE,SOURCE_ID,RELATION_TYPE,IDPAG FROM fact_rels WHERE UUID_FACTURA=?' . $suffix, [$uuid], 2);
        $legacy = null; $origin = false;
        foreach ($relations as $r) {
            if ($r['SOURCE_TYPE'] === 'INSCRIPCIO' && $r['RELATION_TYPE'] === 'ORIGIN'
                && (string)$r['SOURCE_ID'] === (string)$idInsc && (string)$r['IDPAG'] === (string)$idpag && !$origin) {
                $origin = true;
            } elseif ($r['SOURCE_TYPE'] === 'HISTORIC_WEB_FACTURES' && $r['RELATION_TYPE'] === 'HISTORIC_LINK'
                && ctype_digit((string)$r['SOURCE_ID']) && (int)$r['SOURCE_ID'] > 0 && $legacy === null
                && ($r['IDPAG'] === null || (string)$r['IDPAG'] === (string)$idpag)) {
                $legacy = (int)$r['SOURCE_ID'];
            } else self::reject();
        }
        $detached = !$origin && count($relations) === 1;
        if ($legacy === null || (!$detached && (!$origin || count($relations) !== 2))) self::reject();
        self::mark($trace,'LEGACY_INVOICE_CLAIM');
        $claims = self::rows($db, "SELECT SOURCE_TYPE,SOURCE_ID,UUID_FACTURA,IDEMPOTENCY_KEY FROM historical_invoice_legacy_coverage WHERE UUID_FACTURA=? OR (SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND SOURCE_ID=?)" . $suffix, [$uuid,$legacy], 1);
        if (count($claims) !== 1 || $claims[0]['SOURCE_TYPE'] !== 'HISTORIC_WEB_FACTURES'
            || (string)$claims[0]['SOURCE_ID'] !== (string)$legacy || $claims[0]['UUID_FACTURA'] !== $uuid) self::reject();
        $legacyClaim=$claims[0];

        // Only the two concretely observed detached import formats are
        // eligible. The invoice and its unique original-document claim must
        // carry the identical original idempotency key.
        if ($detached) {
            self::mark($trace,'DETACHED_INVOICE_KEY');
            $key = 'HISTORIC|LEGACY:ASSO:'.$legacy;
            if (($f['IDEMPOTENCY_KEY'] ?? null) !== $key || ($claims[0]['IDEMPOTENCY_KEY'] ?? null) !== $key) self::reject();
            $links = self::rows($db,"SELECT UUID_FACTURA FROM fact_rels WHERE SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND SOURCE_ID=?".$suffix, [(string)$legacy], 2);
            if (count($links)!==1 || ($links[0]['UUID_FACTURA']??null)!==$uuid) self::reject();
        }

        // V3 migration retains each explicit original line. More than one
        // positive line can still belong to ONE commercial enrollment. Require
        // exact source, amounts, and complete funding of every line; discounts,
        // rectified or shared invoices remain REVIEW.
        self::mark($trace,'HISTORICAL_INVOICE_LINES');
        $lines = self::rows($db, 'SELECT ID,SOURCE_TYPE,SOURCE_ID,TOTAL FROM factura_linia WHERE UUID_FACTURA=?' . $suffix, [$uuid], 50);
        $lineTotals = []; $linePaid = [];
        foreach ($lines as $line) {
            $lineId = (string)($line['ID'] ?? '');
            $amount = self::cents($line['TOTAL'] ?? null);
            if (!ctype_digit($lineId) || (int)$lineId < 1 || isset($lineTotals[$lineId]) || $amount <= 0
                || ($line['SOURCE_TYPE'] ?? null) !== 'HISTORIC_WEB_FACTURES'
                || (string)($line['SOURCE_ID'] ?? '') !== (string)$legacy) self::reject();
            $lineTotals[$lineId] = $amount;
            $linePaid[$lineId] = 0;
        }
        if (array_sum($lineTotals) !== $total || ($detached && count($lines)!==1)) self::reject();

        // A confirmed receipt may have several append-only allocation rows.
        // Lock each physical payment only once, then reconcile ALL of its
        // allocations below. A JOIN per allocation would repeat the cash
        // amount and incorrectly reject an otherwise fully funded invoice.
        self::mark($trace,'HISTORICAL_PAYMENTS');
        $payments = self::rows($db, 'SELECT p.* FROM payment_transaction p WHERE EXISTS (SELECT 1 FROM payment_allocation pa WHERE pa.UUID_FACTURA=? AND pa.UUID_PAYMENT=p.UUID_PAYMENT)' . $suffix, [$uuid], 200);
        if ($detached && count($payments)!==1) self::reject();
        $paid = 0; $receipts = [];
        foreach ($payments as $p) {
            self::mark($trace,'RECEIPT_STATUS_SCOPE');
            $payment = (string)($p['UUID_PAYMENT'] ?? '');
            $amount = self::cents($p['IMPORT'] ?? null);
            if ($payment === '' || isset($receipts[$payment]) || $amount <= 0
                || $p['TIPUS_MOVIMENT'] !== 'CHARGE' || $p['ESTAT'] !== 'CONFIRMED'
                || !self::isMigratedReceiptChannel($p['SOURCE_CHANNEL'] ?? null) || (string)$p['IDPAG'] !== (string)$idpag
                || !in_array($p['METODE'], ['REDSYS','TRANSFERENCIA'], true)) self::reject();
            self::mark($trace,'PAYMENT_ALLOCATIONS');
            $alloc = self::rows($db, 'SELECT ID,UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=?' . $suffix, [$payment], 200);
            $assigned = 0; $seenAllocations = [];
            foreach ($alloc as $assignment) {
                $allocationId = (string)($assignment['ID'] ?? '');
                $portion = self::cents($assignment['IMPORT_ASSIGNAT'] ?? null);
                if (!ctype_digit($allocationId) || (int)$allocationId < 1 || isset($seenAllocations[$allocationId])
                    || ($assignment['UUID_FACTURA'] ?? null) !== $uuid || $portion <= 0
                    || !in_array($assignment['TIPUS_ASSIGNACIO'] ?? null, ['INVOICE_PAYMENT','INSTALLMENT_PAYMENT'], true)) self::reject();
                $seenAllocations[$allocationId] = true;
                $assigned += $portion;
                if ($assigned > $amount) self::reject();
            }
            if ($assigned !== $amount || ($detached && count($alloc)!==1)) self::reject();
            self::mark($trace,'ENROLLMENT_LOTS');
            $lots = self::rows($db, 'SELECT UUID_MOVEMENT,UUID_FACTURA,ID_FACTURA_LINIA,ID_INSC_ORIGEN,ID_INSC_DESTI,MOVEMENT_TYPE,IMPORT,CURRENCY,IDEMPOTENCY_KEY FROM enrollment_fund_movement WHERE UUID_PAYMENT=?' . $suffix, [$payment], 200);
            $lotTotal = 0; $seenLots = [];
            foreach ($lots as $lot) {
                $lineId = (string)($lot['ID_FACTURA_LINIA'] ?? '');
                $move = (string)($lot['UUID_MOVEMENT'] ?? '');
                $lotAmount = self::cents($lot['IMPORT'] ?? null);
                if ($move === '' || isset($seenLots[$move]) || $lotAmount <= 0
                    || ($lot['UUID_FACTURA'] ?? null) !== $uuid || !isset($lineTotals[$lineId])
                    || ($lot['ID_INSC_ORIGEN'] ?? null) !== null || (string)($lot['ID_INSC_DESTI'] ?? '') !== (string)$idInsc
                    || ($lot['MOVEMENT_TYPE'] ?? null) !== 'EXTERNAL_ALLOCATION'
                    || ($lot['CURRENCY'] ?? null) !== 'EUR') self::reject();
                $seenLots[$move] = true;
                $linePaid[$lineId] += $lotAmount;
                if ($linePaid[$lineId] > $lineTotals[$lineId]) self::reject();
                $lotTotal += $lotAmount;
            }
            if ($lotTotal !== $amount || ($detached && count($lots)!==1)) self::reject();
            self::mark($trace,'RECEIPT_CLAIM');
            $ref = (string)($p['METODE'] === 'REDSYS' ? $p['DS_ORDER'] : $p['REFERENCIA_BANCARIA']);
            $keys = $p['METODE'] === 'REDSYS' ? ['DS_ORDER|'.$ref,'DS_ORDER|'.$ref] : ['BANK_REFERENCE|'.$ref,'BANK_REF|'.$ref];
            $claims = self::rows($db, 'SELECT UUID_PAYMENT FROM payment_external_receipt_claim WHERE RECEIPT_KEY IN (?,?)' . $suffix, $keys, 2);
            if ($ref === '') self::reject();
            if ($claims === []) {
                self::mark($trace,'REPAIR_SINGLE_PAYMENT_LINE_ALLOCATION',[
                    'payment_count'=>count($payments),'line_count'=>count($lines),'allocation_count'=>count($alloc)
                ]);
                if ($onMissingClaim === null || count($payments)!==1 || count($lines)!==1 || count($alloc)!==1) self::reject();
                $onMissingClaim($f,$p,$lots,$relations,$legacyClaim,$legacy,$detached,$suffix);
            }
            foreach ($claims as $claim) if ($claim['UUID_PAYMENT'] !== $payment) self::reject();
            self::mark($trace,'EXACT_INTENT_ABSENT');
            if ($p['METODE'] === 'REDSYS' && self::rows($db, 'SELECT UUID_INTENT FROM redsys_payment_intent WHERE DS_ORDER=? LIMIT 1' . $suffix, [$ref], 1) !== []) self::reject();
            if ($detached) self::assertOriginalImport($db,$p,$lots[0],$legacy,$idInsc,$suffix,$trace);
            $paid += $amount;
            $receipts[$payment] = $amount;
            if ($paid > $total) self::reject();
        }
        self::mark($trace,'FINAL_HISTORICAL_TOTAL');
        if ($paid !== $total || $linePaid !== $lineTotals) self::reject();
        $billing = ['name'=>$f['BILLING_NOM_RAO'],'nif'=>$f['BILLING_NIF_CIF'],'address'=>$f['BILLING_ADRECA'],
            'cp'=>$f['BILLING_CP'],'city'=>$f['BILLING_POBLACIO'],'province'=>$f['BILLING_PROVINCIA'],'country'=>$f['BILLING_PAIS']];
        // This document is fully collected and never receives a new allocation.
        // Preserve the original historic billing snapshot as read (not a fiscal
        // checkout validator); new receipts validate only their own recipient.
        return ['total'=>$total,'billing'=>$billing,'receipts'=>$receipts];
    }

    public static function assertMigratedRedsys(PDO $db, array $payment, int $idInsc, int $idpag): void
    {
        if (($payment['METODE'] ?? null) !== 'REDSYS') self::reject();
        self::assertMigratedPayment($db, $payment, $idInsc, $idpag);
    }

    private static function assertMigratedPayment(PDO $db, array $payment, int $idInsc, int $idpag): void
    {
        if (!self::enabled() || !self::isMigratedReceiptChannel($payment['SOURCE_CHANNEL'] ?? null)
            || !in_array($payment['METODE'] ?? null, ['REDSYS','TRANSFERENCIA'], true)
            || ($payment['SOURCE_TYPE'] ?? null) !== null || ($payment['SOURCE_ID'] ?? null) !== null) self::reject();
        $uuid = (string)($payment['UUID_PAYMENT'] ?? '');
        $suffix = $db->inTransaction() ? ' FOR UPDATE' : '';
        $rows = self::rows($db, 'SELECT UUID_FACTURA FROM payment_allocation WHERE UUID_PAYMENT=?' . $suffix, [$uuid], 200);
        $invoice = (string)($rows[0]['UUID_FACTURA'] ?? '');
        // Multiple rows may fund this same immutable F1, but a second
        // invoice is a different fiscal reconciliation and is not inferred.
        foreach ($rows as $row) if (($row['UUID_FACTURA'] ?? null) !== $invoice) self::reject();
        $proof = self::read($db, $invoice, $idInsc, $idpag);
        if (($proof['receipts'][$uuid] ?? null) !== self::cents($payment['IMPORT'] ?? null)) self::reject();
    }

    /**
     * An initial intent may have frozen an opening before the historical
     * receipt was imported. Do not count it twice after reconciliation.
     * Only the original ALL-legacy opening, exactly matched to fully proved
     * receipts dated before the initial intent's day, is eligible. No snapshot
     * is rewritten. Any ambiguity (same day/time zones, mixed opening, missing
     * proof) retains the ordinary conflict.
     */
    public static function provesFrozenOpening(
        PDO $db, int $idInsc, int $idpag, int $opening, int $legacyPaid, int $ledgerPaid,
        array $firstSnapshot, mixed $createdAt, array $payments
    ): bool {
        if (!self::enabled() || !$db->inTransaction() || $opening <= 0 || $legacyPaid !== $ledgerPaid
            || !array_key_exists('opening_legacy_paid', $firstSnapshot)
            || !array_key_exists('sif_confirmed_before', $firstSnapshot)
            || self::cents($firstSnapshot['opening_legacy_paid']) !== $opening
            || self::cents($firstSnapshot['paid_before'] ?? null) !== $opening
            || self::cents($firstSnapshot['sif_confirmed_before']) !== 0) return false;
        $firstDay = self::dateOnly($createdAt);
        if ($firstDay === null) return false;
        $proved = 0; $seen = [];
        foreach ($payments as $payment) {
            if (!self::isMigratedReceiptChannel($payment['SOURCE_CHANNEL'] ?? null)) continue;
            $day = self::dateOnly($payment['DATA_MOVIMENT'] ?? null);
            if ($day === null) return false;
            if ($day >= $firstDay) continue;
            $uuid = (string)($payment['UUID_PAYMENT'] ?? '');
            if ($uuid === '' || isset($seen[$uuid])) return false;
            self::assertMigratedPayment($db, $payment, $idInsc, $idpag);
            $seen[$uuid] = true;
            $proved += self::cents($payment['IMPORT'] ?? null);
            if ($proved > $opening) return false;
        }
        return $proved === $opening;
    }

    /**
     * A direct immutable lot is explicit attribution, not an inference from
     * WEB.PAGAMENT. Require the exact persisted importer keys, not a prefix,
     * identical amount/date-independent document and receipt identity,
     * and a unique receipt order. Other detached histories remain REVIEW.
     * With a separately verified canonical ORIGIN, the private repair may
     * additionally recognise the exact deterministic keys of the three
     * central writers and the observed original HIST_FUND_ROOT format.
     * No prefix, wildcard, or arbitrary lot key can establish identity.
     */
    private static function assertOriginalImport(PDO $db, array $payment, array $lot, int $legacy, int $idInsc, string $suffix, ?callable $trace=null, bool $canonicalRepair=false): void
    {
        self::mark($trace,'IMPORT_RECEIPT_IDENTITY');
        $uuid = (string)($payment['UUID_PAYMENT'] ?? '');
        $order = (string)($payment['DS_ORDER'] ?? '');
        if (($payment['METODE'] ?? null) !== 'REDSYS'
            || !preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$uuid)
            || !preg_match('/^[0-9]{1,40}$/D',$order) || trim($order,'0')===''
            || !preg_match('/^[a-f0-9]{64}$/D',(string)($payment['PAYLOAD_HASH']??''))) self::reject();
        $facts=[
            'old_channel'=>($payment['SOURCE_CHANNEL']??null)==='MIGRACIO',
            'old_receipt_key_exact'=>($payment['IDEMPOTENCY_KEY']??null)==='HISTORIC_TPV|DS_ORDER:'.$order,
            'old_lot_key_exact'=>($lot['IDEMPOTENCY_KEY']??null)==='FUND|HISTORIC|PAY:'.$uuid.'|LINE:'.$lot['ID_FACTURA_LINIA'].'|INSC:'.$idInsc,
            'c51_channel'=>($payment['SOURCE_CHANNEL']??null)==='MIGRATION',
            'c51_receipt_key_exact'=>($payment['IDEMPOTENCY_KEY']??null)==='C51|HIST_BOOK|GESTIO:'.$legacy.'|ORDER:'.$order,
            'c51_lot_key_exact'=>($lot['IDEMPOTENCY_KEY']??null)==='C51|HIST_BOOK_FUND|GESTIO:'.$legacy.'|ORDER:'.$order
        ];
        $centralLot=false;
        $historicRootLot=false;
        if ($canonicalRepair) {
            // These key formats are written by PaymentEnrollmentFundAllocationService,
            // CourseEnrollmentFundAllocationService and InstallmentEnrollmentFundAllocationService.
            // Their equivalence is only admitted for the fully attributed canonical
            // single-line receipt, never when recovering a missing ORIGIN.
            $facts['central_payment_lot_exact']=($lot['IDEMPOTENCY_KEY']??null)==='FUND|PAYMENT:'.$uuid.'|INV:'.$lot['UUID_FACTURA'].'|INSC:'.$idInsc;
            $facts['central_course_lot_exact']=($lot['IDEMPOTENCY_KEY']??null)==='FUND|CURS|ORDER:'.$order.'|INSC:'.$idInsc;
            $facts['central_installment_lot_exact']=($lot['IDEMPOTENCY_KEY']??null)==='FUND|INSTALLMENT|PAYMENT:'.$uuid.'|INSC:'.$idInsc;
            $centralLot=$facts['central_payment_lot_exact']||$facts['central_course_lot_exact']||$facts['central_installment_lot_exact'];
            // DEV inspection of the original MIGRACIO / HISTORIC_TPV receipt
            // confirmed this root key is exactly the original payment UUID.
            // Unlike the detached formats, it does not encode a line/member:
            // accept only with the independently proven canonical line/member
            // and enforce the single unreversed physical root below.
            $facts['canonical_historic_root_lot_exact']=($lot['IDEMPOTENCY_KEY']??null)==='HIST_FUND_ROOT|'.$uuid;
            $historicRootLot=$facts['canonical_historic_root_lot_exact'];
        }
        self::mark($trace,'IMPORT_EXACT_KEYS',$facts);
        $old=$facts['old_channel'] && $facts['old_receipt_key_exact'] && ($facts['old_lot_key_exact']||$centralLot||$historicRootLot);
        $c51=$facts['c51_channel'] && $facts['c51_receipt_key_exact'] && ($facts['c51_lot_key_exact']||$centralLot);
        if (!$old && !$c51) self::reject();
        self::mark($trace,'IMPORT_EXACT_ORDER_UNIQUE');
        $orders = self::rows($db,'SELECT UUID_PAYMENT FROM payment_transaction WHERE DS_ORDER=?'.$suffix,[$order],2);
        if (count($orders)!==1 || ($orders[0]['UUID_PAYMENT']??null)!==$uuid) self::reject();
    }

    private static function isMigratedReceiptChannel(mixed $channel): bool
    {
        // Both literal channels exist in the DEV historical imports. Neither
        // is sufficient by itself: read() still proves the original F1,
        // canonical enrollment, original claim, allocations and fund lots.
        return in_array($channel, ['MIGRATION', 'MIGRACIO'], true);
    }

    private static function dateOnly(mixed $value): ?string
    {
        if (!is_string($value) || !preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})[ T](?:[01][0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9](?:[.][0-9]{1,6})?$/D', $value, $m)
            || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) return null;
        return substr($value, 0, 10);
    }

    private static function rows(PDO $db, string $sql, array $args, int $limit): array
    {
        $q = $db->prepare($sql);
        if (!$q || !$q->execute($args)) throw SifException::unavailable('Historical course collection evidence unavailable');
        $rows = $q->fetchAll(PDO::FETCH_ASSOC);
        $state = $q->errorCode();
        $q->closeCursor();
        if (!is_array($rows) || !in_array($state, ['00000','02000'], true))
            throw SifException::unavailable('Historical course collection evidence unavailable');
        if (count($rows) > $limit) self::reject();
        return $rows;
    }

    private static function cents(mixed $raw): int
    {
        if ((!is_string($raw) && !is_int($raw)) || !preg_match('/^[0-9]{1,10}(?:\.[0-9]{1,2})?$/D', (string)$raw)) self::reject();
        [$euros,$fraction] = array_pad(explode('.', (string)$raw, 2), 2, '');
        return (int)$euros*100+(int)str_pad($fraction,2,'0');
    }

    private static function reject(): never
    {
        throw SifException::conflict('Historical course receipts require verified single-enrollment fiscal reconciliation');
    }
}

