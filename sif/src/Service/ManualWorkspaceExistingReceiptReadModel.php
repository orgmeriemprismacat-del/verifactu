<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\StrictMoneyCents;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\PaymentRepository;

/**
 * Read-only DEV manual invoice lookup. A fiscal recipient is NOT proof of
 * ownership of the funds. A receipt is never authorized for reuse here.
 */
final class ManualWorkspaceExistingReceiptReadModel
{
    public function lookup(PDO $sif, PDO $intranet, mixed $entityId, mixed $term): array
    {
        if (!is_int($entityId) || $entityId < 1 || $entityId > 2147483647
            || !is_string($term) || trim($term) === '' || strlen($term) > 120
            || preg_match('/[\x00-\x1f\x7f]/', $term) === 1) {
            throw SifException::validation('Invalid receipt search');
        }
        $term = trim($term);
        $unknown = ['position'=>'NOT_AVAILABLE','available'=>'0.00','eligible'=>false];
        // Restrict this first reader to a uniquely identified Spanish fiscal
        // recipient. Foreign identity / mixed-receiver scopes need an
        // authoritative resolver, not comparison by arbitrary document number.
        $q = $intranet->prepare('SELECT CIF FROM entitats WHERE ID=? LIMIT 2');
        $q->execute([$entityId]);
        $rows = $q->fetchAll(PDO::FETCH_ASSOC);
        $nif = strtoupper(trim((string)($rows[0]['CIF'] ?? '')));
        if (count($rows) !== 1 || preg_match('/^[A-Z0-9]{9}$/D', $nif) !== 1) {
            return $unknown;
        }
        $q = $intranet->prepare('SELECT ID FROM entitats WHERE UPPER(TRIM(CIF))=? LIMIT 2');
        $q->execute([$nif]);
        if (count($q->fetchAll(PDO::FETCH_ASSOC)) !== 1) {
            return $unknown;
        }
        $repo = new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator());
        $matches = [];
        try {
            // Search independent namespaces, so a collision never selects the
            // first match and never creates new receipt claims.
            foreach (['reference','ds_order','provider_ref'] as $key) {
                $row = $repo->findByExternalReceipt($sif, [$key=>$term]);
                if ($row !== null) {
                    $matches[(string)$row['UUID_PAYMENT']] = $row;
                }
            }
        } catch (SifException $e) {
            return $unknown;
        }
        if (preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/Di', $term) === 1) {
            $q = $sif->prepare('SELECT * FROM payment_transaction WHERE UUID_PAYMENT=? LIMIT 2');
            $q->execute([$term]);
            $rows = $q->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows) > 1) return $unknown;
            if ($rows !== []) $matches[(string)$rows[0]['UUID_PAYMENT']] = $rows[0];
        }
        if (count($matches) !== 1) return $unknown;
        $payment = reset($matches);
        if (($payment['ESTAT'] ?? '') !== 'CONFIRMED'
            || ($payment['TIPUS_MOVIMENT'] ?? '') !== 'CHARGE') return $unknown;

        $q = $sif->prepare('SELECT pa.UUID_FACTURA, pa.IMPORT_ASSIGNAT, f.NUM_VISIBLE,'
            .' f.BILLING_NIF_CIF, f.BILLING_PAIS FROM payment_allocation pa'
            .' LEFT JOIN factura f ON f.UUID_FACTURA=pa.UUID_FACTURA'
            .' WHERE pa.UUID_PAYMENT=? ORDER BY pa.UUID_FACTURA LIMIT 501');
        $q->execute([$payment['UUID_PAYMENT']]);
        $allocations = $q->fetchAll(PDO::FETCH_ASSOC);
        if ($allocations === [] || count($allocations)>500) return $unknown;
        $documents = [];
        $assigned = 0;
        try {
            $total = StrictMoneyCents::parse((string)$payment['IMPORT']);
            if ($total <= 0) return $unknown;
            foreach ($allocations as $row) {
                if (strtoupper(trim((string)$row['BILLING_NIF_CIF'])) !== $nif
                    || strtoupper(trim((string)$row['BILLING_PAIS'])) !== 'ES'
                    || !is_string($row['NUM_VISIBLE']) || $row['NUM_VISIBLE'] === '') {
                    return $unknown;
                }
                $amount = StrictMoneyCents::parse((string)$row['IMPORT_ASSIGNAT']);
                if ($amount <= 0 || $amount > $total - $assigned) return $unknown;
                $assigned += $amount;
                $documents[(string)$row['UUID_FACTURA']] = [
                    'uuid_factura'=>$row['UUID_FACTURA'], 'number'=>$row['NUM_VISIBLE'],
                ];
            }
        } catch (\InvalidArgumentException|SifException $e) {
            return $unknown;
        }

        $hint=$this->linkedTpvHint($sif,$payment,array_keys($documents));
        return [
            'position'=>$assigned === $total ? 'FULLY_ALLOCATED' : 'REVIEW_REQUIRED',
            'method'=>(string)$payment['METODE'],
            'date'=>(string)$payment['DATA_MOVIMENT'],
            'total'=>self::money($total),'assigned'=>self::money($assigned),
            'unreconciled'=>self::money($total-$assigned),
            'available'=>'0.00','eligible'=>false,
            'invoices'=>array_values($documents),
            'linked_tpv'=>$hint,
        ];
    }

    /** Navigation only, not ownership or settlement permission. Every
     * allocated invoice must independently identify the same academic IDPAG.
     * The linked workspace will rederive actual Redsys and fund evidence. */
    private function linkedTpvHint(PDO $sif,array $payment,array $invoices):?array
    {
        $order=$payment['DS_ORDER']??null;$idpag=(string)($payment['IDPAG']??'');
        if(($payment['METODE']??null)!=='REDSYS'||!is_string($order)||!preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D',$order)
            ||!preg_match('/^[1-9][0-9]{0,9}$/D',$idpag)||(int)$idpag>2147483647||!$invoices)return null;
        $marks=implode(',',array_fill(0,count($invoices),'?'));
        $q=$sif->prepare("SELECT UUID_FACTURA FROM fact_rels WHERE UUID_FACTURA IN ($marks)
            AND SOURCE_TYPE IN ('INSCRIPCIO','ENROLLMENT') GROUP BY UUID_FACTURA
            HAVING SUM(CASE WHEN IDPAG=? THEN 1 ELSE 0 END)>0
                AND SUM(CASE WHEN IDPAG IS NULL OR IDPAG<>? THEN 1 ELSE 0 END)=0");
        $q->execute([...$invoices,(int)$idpag,(int)$idpag]);
        $linked=$q->fetchAll(PDO::FETCH_COLUMN);
        if(count($linked)!==count($invoices)||array_diff($invoices,$linked))return null;
        return ['idpag'=>(int)$idpag,'order'=>$order];
    }

    private static function money(int $cents): string
    {
        return intdiv($cents, 100).'.'.str_pad((string)($cents % 100),2,'0',STR_PAD_LEFT);
    }
}
