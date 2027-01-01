<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Reconstructs the Alumne PrisMa commercial price that was valid when the
 * legacy enrollment was created. It fails closed if the historical tariff is
 * missing, ambiguous or no longer matches the enrollment's persisted A_PAGAR.
 */
final class LegacyPrismaStudentPriceSnapshotResolver
{
    public function resolve(\PDO $legacyDb, array $courseContext, bool $respectApprovedNet = false): array
    {
        $inscription = $courseContext['inscription'] ?? null;
        $course = $courseContext['course'] ?? null;
        if (!is_array($inscription) || !is_array($course)) {
            throw SifException::validation('Legacy course context is incomplete.');
        }

        $documentary=$courseContext['documentary_price_projection']??null;
        foreach (is_array($documentary)?['ID','IDPAG','CURS','MES','A_PAGAR']:['DATA_INSC', 'CURS', 'MES', 'A_PAGAR'] as $field) {
            if (!array_key_exists($field, $inscription) || $inscription[$field] === '' || $inscription[$field] === null) {
                throw SifException::validation('Missing legacy inscription commercial field ' . $field);
            }
        }
        foreach (['ID_PREU', 'HORES', 'NOM_CURS'] as $field) {
            if (!array_key_exists($field, $course) || $course[$field] === '' || $course[$field] === null) {
                throw SifException::validation('Missing legacy course commercial field ' . $field);
            }
        }

        // Validate the identifier in *both* branches before a PDO query.
        // Casting an oversized decimal saturates to PHP_INT_MAX, potentially
        // selecting a different historical tariff or matching a stale offer.
        $idPreu = $this->positiveInt($course['ID_PREU'], 'course.ID_PREU');

        if(is_array($documentary)){
            $uc020b=($documentary['provenance']??null)==='UC020B_VERIFIED';
            $uc116=($documentary['provenance']??null)==='UC116_VERIFIED';
            $pricingDigest=$uc020b?($documentary['receipt_sha256']??null):($documentary['projection_sha256']??null);
            if((!$uc020b&&!$uc116)
                ||($documentary['enrollment_id']??null)!==(int)$inscription['ID']
                ||($documentary['idpag']??null)!==(int)$inscription['IDPAG']
                ||($documentary['decision']??null)!=='REJECTED'
                ||preg_match('/^[a-f0-9]{64}$/D',(string)$pricingDigest)!==1){
                throw SifException::conflict('AP checkout lacks verified documentary lineage.');
            }
            $gross=$this->moneyToCents($documentary['gross_amount']??null,'documentary gross');
            $net=$this->moneyToCents($documentary['payable_amount']??null,'documentary net');
            $discount=$this->moneyToCents($documentary['discount_amount']??null,'documentary discount');
            if($gross!==$net+$discount||$discount<=0||$net!==$this->moneyToCents($inscription['A_PAGAR'],'WEB net')){
                throw SifException::conflict('Verified documentary AP price and WEB differ.');
            }
            return ['gross_amount'=>$this->centsToMoney($gross),'discount_amount'=>$this->centsToMoney($discount),
                'net_amount'=>$this->centsToMoney($net),'course_title'=>trim((string)$course['NOM_CURS']),
                'price_rule_version'=>$uc020b?'UC020B_DOCUMENTARY_REVIEW_V2':'UC116_DOCUMENTARY_REVIEW_V2',
                'price_source'=>['id_preu'=>$idPreu,($uc020b?'receipt_sha256':'projection_sha256')=>$pricingDigest,
                    'quote_revision'=>$documentary['quote_revision']??null],
                'tax_snapshot'=>['regime'=>'EXEMPT','iva_pct'=>'0.00','iva_import'=>'0.00']];
        }

        // A denied USOC inscription has a new offer at the decision date, not
        // its original USOC DATA_INSC. Never reconstruct this from today's AP
        // catalogue or relabel the denial as approval.
        if ((int) ($inscription['TIPUS_DESC'] ?? -1) === 1
            && (int) ($inscription['VALID_DESC'] ?? -1) === 2) {
            try {
                $stmt = $legacyDb->prepare('SELECT ID, IDPAG, `ANY`, MES, CURS, A_PAGAR, TIPUS_DESC, VALID_DESC, USOC_PAYMENT_MODEL, ENTITAT FROM inscripcions WHERE ID = ? LIMIT 2');
                if ($stmt === false) {
                    throw SifException::unavailable('Denied USOC Alumne PrisMa source query could not be prepared.');
                }
                if ($stmt->execute([$inscription['ID']]) !== true) {
                    throw SifException::unavailable('Denied USOC Alumne PrisMa source query could not be executed.');
                }
                $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
                if (!is_array($rows)) {
                    throw SifException::unavailable('Denied USOC Alumne PrisMa source query could not be read.');
                }
            } catch (\PDOException $exception) {
                throw SifException::unavailable('Denied USOC Alumne PrisMa source query is unavailable.');
            }
            if (count($rows) !== 1) throw SifException::conflict('Denied USOC AP source missing or ambiguous');
            foreach (['ID', 'IDPAG', 'ANY', 'MES', 'CURS', 'A_PAGAR', 'TIPUS_DESC', 'VALID_DESC'] as $field) {
                if ((string) ($rows[0][$field] ?? '') !== (string) ($inscription[$field] ?? '')) {
                    throw SifException::conflict('Denied USOC AP context changed');
                }
            }
            $offer = (new UsocSecretaryDenialOffer())->validate($legacyDb, $rows[0]);
            if ($idPreu !== $offer['id_preu']) throw SifException::conflict('Denied USOC AP course tariff changed');
            return [
                'gross_amount' => $offer['base_amount'], 'discount_amount' => $offer['discount_amount'],
                'net_amount' => $offer['net_amount'], 'course_title' => trim((string) $course['NOM_CURS']),
                'price_rule_version' => 'UC019_DENIED_AP_FROZEN_V1',
                'price_source' => ['id_preu' => $offer['id_preu'], 'request_id' => $offer['request_id']],
                'tax_snapshot' => ['regime' => 'EXEMPT', 'iva_pct' => '0.00', 'iva_import' => '0.00'],
            ];
        }

        $evaluationAt = (string) $inscription['DATA_INSC'];

        $baseRows = $this->many(
            $legacyDb,
            'SELECT IMPORT
             FROM preu
             WHERE ID = ?
               AND DATAI <= ?
               AND (DATAF IS NULL OR DATAF >= ?)',
            [$idPreu, $evaluationAt, $evaluationAt]
        );
        if (count($baseRows) !== 1) {
            throw SifException::conflict('Historical base tariff for Alumne PrisMa is missing or ambiguous.');
        }

        $discountRows = $this->many(
            $legacyDb,
            "SELECT PREU
             FROM descomptes
             WHERE ID_PREU = ?
               AND TIPUS = 1
               AND DATAI <= ?
               AND (DATAF IS NULL OR DATAF >= ?)
               AND (CURS = 'TOTS' OR CURS = ? OR CURS = ?)
               AND (MES = 'TOTS' OR MES = ?)",
            [
                $idPreu,
                $evaluationAt,
                $evaluationAt,
                (string) $inscription['CURS'],
                (string) $course['HORES'],
                (string) $inscription['MES'],
            ]
        );
        // Only the canonical online checkout opts in, after reading the
        // actual WEB enrollment and checking specialist/documentary lineage.
        // Manual pricing and new price calculations keep strict tariff proof.
        $approved = $respectApprovedNet
            && in_array($inscription['TIPUS_DESC'] ?? null, [1, '1'], true)
            && in_array($inscription['VALID_DESC'] ?? null, [1, '1'], true)
            && !isset($courseContext['discount']);
        if (!$approved && count($discountRows) !== 1) {
            throw SifException::conflict('Historical Alumne PrisMa tariff is missing or ambiguous.');
        }

        $gross = $this->moneyToCents($baseRows[0]['IMPORT'] ?? null, 'historical base tariff');
        $persistedNet = $this->moneyToCents($inscription['A_PAGAR'], 'legacy A_PAGAR');
        $catalogueNet = count($discountRows) === 1
            ? $this->moneyToCents($discountRows[0]['PREU'] ?? null, 'historical Alumne PrisMa tariff')
            : null;
        $net = $approved ? $persistedNet : $catalogueNet;
        // The unique historical base still supplies the original price;
        // the approved contractual net (not a current tariff) determines the
        // actual discount. Never fabricate a base or stack a promotion.
        $retainedNet = $approved && $catalogueNet !== $persistedNet;

        if ($gross <= 0 || $net <= 0 || $gross <= $net || $net !== $persistedNet) {
            throw SifException::conflict(
                'Historical Alumne PrisMa tariff does not reproduce the persisted enrollment price.'
            );
        }

        return [
            'gross_amount' => $this->centsToMoney($gross),
            'discount_amount' => $this->centsToMoney($gross - $net),
            'net_amount' => $this->centsToMoney($net),
            'course_title' => trim((string) $course['NOM_CURS']),
            'price_rule_version' => $retainedNet ? 'LEGACY_AP_APPROVED_NET_V1' : 'LEGACY_AP_TARIFF_AT_ENROLLMENT_V1',
            'price_source' => [
                'id_preu' => $idPreu,
                'evaluated_at' => $evaluationAt,
            ],
            'tax_snapshot' => [
                'regime' => 'EXEMPT',
                'iva_pct' => '0.00',
                'iva_import' => '0.00',
            ],
        ];
    }

    private function positiveInt(mixed $value, string $label): int
    {
        $raw = trim((string) $value);
        if ($raw === '' || !ctype_digit($raw)) {
            throw SifException::validation('Invalid ' . $label);
        }

        // Decimal strings larger than PHP_INT_MAX are saturated by PHP's
        // integer cast; compare the canonical digits before casting.
        $digits = ltrim($raw, '0');
        $max = (string) PHP_INT_MAX;
        if ($digits === ''
            || strlen($digits) > strlen($max)
            || (strlen($digits) === strlen($max) && strcmp($digits, $max) > 0)) {
            throw SifException::validation('Invalid ' . $label);
        }

        return (int) $digits;
    }

    private function moneyToCents(mixed $value, string $label): int
    {
        $raw = trim((string) $value);
        if (!preg_match('/^(\d{1,10})(?:\.(\d{1,2}))?$/D', $raw, $matches)) {
            throw SifException::validation('Invalid ' . $label);
        }

        return (int) $matches[1] * 100 + (int) str_pad($matches[2] ?? '', 2, '0');
    }

    private function centsToMoney(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function many(\PDO $db, string $sql, array $parameters): array
    {
        try {
            $statement = $db->prepare($sql);
            if ($statement === false) {
                throw SifException::unavailable('Historical Alumne PrisMa tariff query could not be prepared.');
            }
            if ($statement->execute($parameters) !== true) {
                throw SifException::unavailable('Historical Alumne PrisMa tariff query could not be executed.');
            }

            $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
            if (!is_array($rows)) {
                throw SifException::unavailable('Historical Alumne PrisMa tariff query could not be read.');
            }
        } catch (\PDOException $exception) {
            throw SifException::unavailable('Historical Alumne PrisMa tariff query is unavailable.');
        }
        return $rows;
    }
}
