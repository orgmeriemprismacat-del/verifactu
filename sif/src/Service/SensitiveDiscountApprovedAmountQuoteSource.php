<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Domain\DecimalAmount;

/** Adapts the approved private quote to the existing amount binder; never prices from POST. */
final class SensitiveDiscountApprovedAmountQuoteSource
{
    public function __construct(
        private \PDO $web,
        private \Closure $resolveQuote,
        private \Closure $noEconomicEffects
    ) {}

    public function resolve(\PDO $sif, array $case, array $operation): array
    {
        if (!$sif->inTransaction() || $this->web->inTransaction()) {
            throw SifException::conflict('UC020b amount binding requires its independent SIF transaction.');
        }
        $id=filter_var($operation['SOURCE_ID'] ?? null,FILTER_VALIDATE_INT);
        if (!is_int($id) || $id<1 || $id>2147483647
            || ($case['STATUS'] ?? null)!=='APPROVED') {
            throw SifException::conflict('UC020b approved quote origin invalid.');
        }
        try {
            $q=$this->web->prepare(
                'SELECT ID, TIPUS_DESC, VALID_DESC, A_PAGAR, CURS, MES, IDPAG, PAGAMENT '
                . 'FROM inscripcions WHERE ID=? LIMIT 2'
            );
            if ($q===false || $q->execute([$id])!==true) {
                throw SifException::unavailable('UC020b amount quote WEB lookup unavailable.');
            }
            $rows=$q->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\PDOException $error) {
            throw SifException::unavailable('UC020b amount quote WEB lookup unavailable.');
        }
        if (!is_array($rows) || count($rows)!==1 || !is_array($rows[0])) {
            throw SifException::conflict('UC020b amount quote WEB enrollment missing or ambiguous.');
        }
        $web=$rows[0];
        $payer=SensitiveDiscountEconomicEffectGuard::assertUnpaidWebRow($web);
        try {
            $webNet=DecimalAmount::cents($web['A_PAGAR'] ?? null);
            $frozenNet=DecimalAmount::cents($operation['NET_AMOUNT'] ?? null);
        } catch (\InvalidArgumentException $error) {
            throw SifException::conflict('UC020b amount quote WEB price malformed.');
        }
        if ((string)($web['ID'] ?? '')!==(string)$id
            || (string)($web['TIPUS_DESC'] ?? '')!==(string)($case['DISCOUNT_TYPE'] ?? '')
            || (string)($web['VALID_DESC'] ?? '')!=='0'
            || (string)($web['CURS'] ?? '')!==(string)($operation['PRODUCT_CODE'] ?? '')
            || (string)($web['MES'] ?? '')!==(string)($operation['PRODUCT_EDITION'] ?? '')
            || $webNet!==$frozenNet) {
            throw SifException::conflict('UC020b amount quote enrollment changed.');
        }
        SensitiveDiscountEconomicEffectGuard::assertNoSifEffects($sif,$operation,$payer);
        if (($this->noEconomicEffects)($sif,$case,$operation)!==true) {
            throw SifException::conflict('UC020b amount quote economic effects unverified.');
        }
        $quote=($this->resolveQuote)($sif,$case,$operation,$web);
        $keys=is_array($quote)?array_keys($quote):[];sort($keys);
        if ($keys!==['confirmed','discount','gross','net','offer_type','outcome','revision','rule_version']
            || ($quote['confirmed'] ?? null)!==true
            || ($quote['outcome'] ?? null)!=='APPROVED'
            || ($quote['offer_type'] ?? null)!=='SENSITIVE'
            || !is_string($quote['gross'] ?? null)
            || !is_string($quote['discount'] ?? null)
            || !is_string($quote['net'] ?? null)
            || ($quote['rule_version'] ?? null)!==($case['RULE_VERSION'] ?? null)
            || !is_string($quote['revision'] ?? null)
            || preg_match('/^[A-Za-z0-9._:-]{2,80}$/D',$quote['revision'])!==1) {
            throw SifException::unavailable('UC020b approved amount quote not confirmed.');
        }
        // The binder independently verifies rule, exact amounts, REVIEW and
        // private evidence under locks before persisting the result in SIF.
        return array_intersect_key($quote,array_flip(['confirmed','discount','gross','net','rule_version']));
    }
}
