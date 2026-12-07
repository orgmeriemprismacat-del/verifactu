<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;

/**
 * Original contractual source: a separately captured family when enabled,
 * otherwise the unchanged isolated-F1 source. No after-price or money authority.
 */
final class LateDiscountPostpaymentOriginalInvoiceQuoteReader
{
    public function inspect(\PDO $db, array $intake): array
    {
        if (!$db->inTransaction()) {
            throw new \LogicException('UC090 original invoice quote requires a SIF transaction.');
        }
        $id = $intake['id_insc'] ?? null;
        $scope = $intake['snapshot'] ?? null;
        $sourceHash = $intake['source_fingerprint'] ?? null;
        if (($intake['status'] ?? null) !== 'PENDING_COMMERCIAL_REVIEW'
            || !is_int($id) || $id <= 0
            || !is_string($sourceHash) || preg_match('/^[a-f0-9]{64}$/D',$sourceHash)!==1
            || !is_array($scope) || !is_array($scope['funds'] ?? null)
            || $scope['funds'] === [] || count($scope['funds']) > 200) {
            throw new \DomainException('UC090 price source requires a verified frozen intake.');
        }
        // A source is never synthesized from a partial receipt. It must have
        // been reviewed/captured under the separate family command first.
        if (in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            && getenv('SIF_UC090_FAMILY_SCOPE_DEV_ENABLED') === '1') {
            $family = (new LateDiscountFamilyContractScopeJournal())->findCurrentQuote($db, $intake);
            if ($family !== null) return $family;
        }
        $invoice = null;
        $lineId = null;
        foreach ($scope['funds'] as $lot) {
            if (!is_array($lot) || !is_string($lot['uuid_factura'] ?? null)
                || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di',$lot['uuid_factura'])!==1
                || !is_int($lot['invoice_line_id'] ?? null) || $lot['invoice_line_id'] < 1) {
                throw new \DomainException('UC090 frozen invoice/line references malformed.');
            }
            if ($invoice !== null && ($invoice !== strtolower($lot['uuid_factura'])
                || $lineId !== $lot['invoice_line_id'])) {
                throw new \DomainException('UC090 multi-invoice/line price requires full fiscal review.');
            }
            $invoice = strtolower($lot['uuid_factura']);
            $lineId = $lot['invoice_line_id'];
        }
        $invoices=$this->rows($db,
            'SELECT UUID_FACTURA,TOTAL,TIPUS_FACTURA,TIPUS_SERIE,ESTAT_FACTURA '
            . 'FROM factura WHERE UUID_FACTURA=? LIMIT 2 FOR UPDATE',[$invoice]);
        if (count($invoices)!==1 || strtolower((string)($invoices[0]['UUID_FACTURA']??''))!==$invoice
            || ($invoices[0]['TIPUS_FACTURA']??null)!=='F1'
            || ($invoices[0]['TIPUS_SERIE']??null)!=='A'
            || ($invoices[0]['ESTAT_FACTURA']??null)!=='ISSUED') {
            throw new \DomainException('UC090 original invoice is not immutable issued F1.');
        }
        $invoiceTotal=self::cents($invoices[0]['TOTAL']??null);
        if ($invoiceTotal <= 0) {
            throw new \DomainException('UC090 frozen fiscal price is not positive.');
        }
        $lines=$this->rows($db,
            'SELECT ID,UUID_FACTURA,SOURCE_TYPE,SOURCE_ID,TOTAL FROM factura_linia '
            . 'WHERE UUID_FACTURA=? ORDER BY ID LIMIT 3 FOR UPDATE',[$invoice]);
        if (count($lines)!==1 || (string)($lines[0]['ID']??'')!==(string)$lineId
            || strtolower((string)($lines[0]['UUID_FACTURA']??''))!==$invoice
            || ($lines[0]['SOURCE_TYPE']??null)!=='INSCRIPCIO'
            || (string)($lines[0]['SOURCE_ID']??'')!==(string)$id
            || self::cents($lines[0]['TOTAL']??null)!==$invoiceTotal) {
            throw new \DomainException('UC090 original F1 has shared/discounted/unknown fiscal lines.');
        }
        $relations=$this->rows($db,
            'SELECT SOURCE_TYPE,SOURCE_ID,RELATION_TYPE FROM fact_rels '
            . 'WHERE UUID_FACTURA=? ORDER BY ID LIMIT 3 FOR UPDATE',[$invoice]);
        if (count($relations)!==1 || ($relations[0]['SOURCE_TYPE']??null)!=='INSCRIPCIO'
            || ($relations[0]['RELATION_TYPE']??null)!=='ORIGIN'
            || (string)($relations[0]['SOURCE_ID']??'')!==(string)$id) {
            throw new \DomainException('UC090 invoice has missing or shared commercial origin.');
        }
        $corrections=$this->rows($db,
            'SELECT ID FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICATIVA=? '
            . 'OR UUID_FACTURA_RECTIFICADA=? ORDER BY ID LIMIT 2 FOR UPDATE',[$invoice,$invoice]);
        if ($corrections!==[]) {
            throw new \DomainException('UC090 already rectified invoice must be classified separately.');
        }
        $payload=['scope'=>'UC090_ORIGINAL_F1_SINGLE_LINE_V1',
            'intake_source_hash'=>$sourceHash,'id_insc'=>$id,
            'uuid_factura'=>$invoice,'invoice_line_id'=>$lineId,
            'original_net_cents'=>$invoiceTotal];
        return [
            'status'=>'ORIGINAL_PRICE_FROZEN_ONLY',
            'id_insc'=>$id,'invoice_uuid'=>$invoice,
            'invoice_line_id'=>$lineId,'line_ref'=>'UC090.LINIA.'.$lineId,
            'before_net_cents'=>$invoiceTotal,
            'original_quote_hash'=>hash('sha256',json_encode($payload,
                JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)),
            'intake_source_hash'=>$sourceHash,
            'after_net_cents'=>null,
            'eligible_discount_verified'=>false,
            'fiscal_effect_authorized'=>false,
            'financial_effect_authorized'=>false,
        ];
    }

    private function rows(\PDO $db, string $sql, array $args): array
    {
        $stmt=$db->prepare($sql);
        if (!$stmt instanceof \PDOStatement || !$stmt->execute($args)) {
            throw new \RuntimeException('UC090 original invoice scope unavailable.');
        }
        $rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows)>3) {
            throw new \DomainException('UC090 original invoice source ambiguous.');
        }
        return $rows;
    }

    private static function cents(mixed $amount): int
    {
        if (!is_string($amount) || preg_match('/^(0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D',$amount)!==1) {
            throw new \DomainException('UC090 original invoice amount not exact decimal.');
        }
        return DecimalAmount::cents($amount);
    }
}
