<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Database\CommercialOperationPartyDocumentCapacityGuard;
use Prisma\Sif\Exception\SifException;

/**
 * Resolve a secretary review from the authoritative WEB enrollment.
 * Non-JASOM reviews get an administrative record, never a price, invoice,
 * payment right or promotional balance. JASOM keeps its trusted staging.
 */
final class NoviceSecretaryOperationResolver
{
    public function __construct(private UuidGenerator $uuids) {}

    public function resolve(\PDO $sif, \PDO $web, int $id, string $actor): array
    {
        if ($id < 1 || trim($actor) === '' || $sif->inTransaction() || $web->inTransaction()) {
            throw SifException::conflict('Novice review requires independent committed sources.');
        }
        $rows = $this->rows($web,
            'SELECT i.ID, i.IDPAG, i.CURS, i.DNI, i.NOM, i.COGNOMS, i.CORREU, i.ANY, i.MES, r.VALIDAT
             FROM inscripcions i JOIN recent_titulat r ON r.ID_INSC=i.ID WHERE i.ID=? LIMIT 2', [$id]);
        if (count($rows) !== 1) throw SifException::conflict('A unique novice enrollment is required.');
        $row = $rows[0];
        $course = NoviceSecretaryOperationPolicy::course($row['CURS'] ?? null);
        $state = NovicePromotionLegacyStatus::fromDatabase($row['VALIDAT'] ?? null);
        $identity = self::identity((string) ($row['DNI'] ?? ''));
        $name = trim((string) ($row['NOM'] ?? '') . ' ' . (string) ($row['COGNOMS'] ?? ''));
        CommercialOperationPartyDocumentCapacityGuard::assertRoleValue('PARTICIPANT', (string)$row['DNI']);
        if ($identity === '' || $name === '' || strlen($name) > 180) {
            throw SifException::conflict('Novice review participant is incomplete.');
        }
        if (!$sif->beginTransaction()) throw SifException::unavailable('Novice review preparation failed.');
        try {
            $operations = $this->rows($sif,
                "SELECT op.* FROM commercial_operation op
                 WHERE op.SOURCE_TYPE='CURS' AND op.SOURCE_ID=? AND op.PRODUCT_TYPE='CURS'
                   AND op.PRODUCT_CODE=? AND (op.IDEMPOTENCY_KEY=? OR op.IDEMPOTENCY_KEY=?
                     OR EXISTS (SELECT 1 FROM discount_validation v
                        WHERE v.UUID_OPERATION=op.UUID_OPERATION AND v.DISCOUNT_TYPE='NOVICE_TEACHER'))
                 FOR UPDATE",
                [(string) $id, $course, 'NOVICE|JASOM|INSCRIPCIO:' . $id, 'NOVICE|REVIEW|INSCRIPCIO:' . $id]);
            if (count($operations) > 1) throw SifException::conflict('Ambiguous novice review operations.');
            if ($operations !== []) {
                $op = $operations[0];
                NoviceSecretaryOperationPolicy::administrative($op);
                $people = $this->rows($sif,
                    "SELECT PARTY_KEY,NIF_CIF FROM commercial_operation_party
                     WHERE UUID_OPERATION=? AND PARTY_ROLE='PARTICIPANT' FOR UPDATE", [$op['UUID_OPERATION']]);
                if (count($people) !== 1 || self::identity((string) $people[0]['NIF_CIF']) !== $identity
                    || trim((string) $people[0]['PARTY_KEY']) === '') {
                    throw SifException::conflict('Novice review identity differs from enrollment.');
                }
                $this->commit($sif);
                return ['uuid_operation'=>(string) $op['UUID_OPERATION'], 'course_code'=>$course,
                    'legacy_status'=>$state, 'promotion_eligible'=>$course === 'JASOM'];
            }
            // The secretary cannot fabricate the original fiscal/price quote.
            if ($course === 'JASOM') {
                if(!$sif->rollBack())throw SifException::unavailable('UC111_JASOM_STAGE_RESOLUTION_UNCERTAIN');
                $prepared=(new NoviceSecretaryJasomPreparation($this->uuids))->prepare(
                    $sif,$web,$id,(int)($row['IDPAG']??0));
                return ['uuid_operation'=>$prepared['uuid_operation'],'course_code'=>'JASOM',
                    'legacy_status'=>$state,'promotion_eligible'=>true];
            }
            if ($state !== 0) throw SifException::conflict('A finalized legacy review has no durable coordinator.');
            DiscountValidationOperationCoexistence::assertCanStage(
                $sif, $id, $course, $identity, (int) ($row['IDPAG'] ?? 0), 'NOVICE');
            CommercialOperationPartyDocumentCapacityGuard::assertParticipantFits($sif, (string)$row['DNI']);
            $uuid = $this->uuids->generate();
            $party = 'legacy-dni-sha256:' . hash('sha256', $identity);
            $snapshot = json_encode([
                'schema'=>NoviceSecretaryOperationPolicy::REVIEW_SCHEMA,
                'enrollment_id'=>$id, 'course_code'=>$course, 'idpag'=>(int) ($row['IDPAG'] ?? 0),
                'promotion_eligible'=>false, 'payment_enabled'=>false, 'fiscal_authorized'=>false,
                'amounts_not_applicable'=>true,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
            $this->write($sif, 'INSERT INTO commercial_operation
                (UUID_OPERATION,IDEMPOTENCY_KEY,OPERATION_TYPE,SOURCE_CHANNEL,SOURCE_TYPE,SOURCE_ID,
                 PRODUCT_TYPE,PRODUCT_CODE,PRODUCT_EDITION,CLASSIFICATION,CLASSIFICATION_REASON,
                 STATUS,CURRENCY,GROSS_AMOUNT,DISCOUNT_AMOUNT,NET_AMOUNT,PRICE_SNAPSHOT_JSON,TAX_SNAPSHOT_JSON,CREATED_BY)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                [$uuid,'NOVICE|REVIEW|INSCRIPCIO:'.$id,'VALIDATION','INTRANET','CURS',(string)$id,
                 'CURS',$course,(string)$row['ANY'].'/'.(string)$row['MES'],'NON_BILLABLE','NOVICE_REVIEW_ONLY',
                 'PENDING_VALIDATION','EUR','0.00','0.00','0.00',$snapshot,
                 '{"schema":"UC111_NON_FINANCIAL_REVIEW_V1","fiscal_authorized":false}',$actor]);
            $this->write($sif,'INSERT INTO commercial_operation_party
                (UUID_OPERATION,PARTY_KEY,PARTY_ROLE,NIF_CIF,NOM_RAO,PRODUCT_CODE,PRODUCT_EDITION,LINE_AMOUNT,SNAPSHOT_JSON)
                VALUES (?,?,?,?,?,?,?,?,?)',
                [$uuid,$party,'PARTICIPANT',(string)$row['DNI'],$name,$course,
                 (string)$row['ANY'].'/'.(string)$row['MES'],null,
                 json_encode(['source'=>'legacy_inscription','source_id'=>$id,'novice_requested'=>true,
                    'administrative_review_only'=>true],JSON_THROW_ON_ERROR)]);
            $this->write($sif,'INSERT INTO discount_validation
                (UUID_VALIDATION,UUID_OPERATION,DISCOUNT_TYPE,SUBJECT_PARTY_KEY,STATUS,RULE_VERSION,
                 RULE_SNAPSHOT_JSON,REQUESTED_AT,IDEMPOTENCY_KEY) VALUES (?,?,?,?,?,?,?,UTC_TIMESTAMP(),?)',
                [$this->uuids->generate(),$uuid,'NOVICE_TEACHER',$party,'PENDING','UC111_MANUAL_REVIEW_V1',
                 json_encode(['source'=>'secretary_review','origin_program'=>$course,
                    'promotion_eligible'=>false,'secretary_manual_review_required'=>true],JSON_THROW_ON_ERROR),
                 'NOVICE|REQUEST|'.$uuid]);
            $this->commit($sif);
            return ['uuid_operation'=>$uuid,'course_code'=>$course,'legacy_status'=>0,'promotion_eligible'=>false];
        } catch (\Throwable $error) {
            if ($sif->inTransaction()) $sif->rollBack();
            throw $error;
        }
    }

    private static function identity(string $value): string
    { return strtoupper((string) preg_replace('/[\s.\-]+/u', '', trim($value))); }
    private function rows(\PDO $db,string $sql,array $args): array
    {
        $q=$db->prepare($sql);
        if ($q===false || !$q->execute($args)) throw SifException::unavailable('Novice review source read failed.');
        $rows=$q->fetchAll(\PDO::FETCH_ASSOC);
        if(!is_array($rows)||!in_array($q->errorCode(),['00000','02000'],true))
            throw SifException::unavailable('Novice review source result incomplete.');
        return $rows;
    }
    private function write(\PDO $db,string $sql,array $args): void
    {
        $q=$db->prepare($sql);
        if ($q===false || !$q->execute($args) || $q->rowCount()!==1) {
            throw SifException::unavailable('Novice review preparation write failed.');
        }
    }
    private function commit(\PDO $db): void
    { if (!$db->commit()) throw SifException::unavailable('Novice review preparation commit uncertain.'); }
}
