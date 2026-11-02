<?php

declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


require_once PrismaWebLayout::path('inc/Uc111JasomCommercialPriceSnapshot.php');

/** Read the original server quote. Never query today's course tariffs. */
final class Uc111JasomEnrollmentPriceSource
{
    /** @return array{quote:array<string,mixed>,source_ref:string,sha256:string} */
    public function resolve(mysqli $db,int $id,int $idpag,string $fingerprint): array
    {
        if ($id<1 || $idpag<1
            || !hash_equals(hash('sha256','uc111:stage-intent:v1|'.$id.'|'.$idpag),$fingerprint)) self::deny();
        try {
            $key='UC111|JASOM|INSCRIPCIO:'.$id;
            $stmt=$db->prepare(
                'SELECT o.SOURCE_ID,o.SNAPSHOT_SHA256,o.SOURCE_SNAPSHOT_JSON,' .
                'i.IDPAG,i.CURS,i.A_PAGAR,i.TIPUS_DESC,i.`ANY`,i.MES ' .
                'FROM web_sif_integration_outbox o JOIN inscripcions i ON i.ID=? ' .
                'WHERE o.IDEMPOTENCY_KEY=? AND o.SOURCE_KIND=\'INSCRIPCIO\' ' .
                'AND o.EVENT_KIND=\'NOVICE_JASOM_STAGE_REQUESTED\' ' .
                'AND (SELECT COUNT(*) FROM information_schema.TABLES t ' .
                'WHERE t.TABLE_SCHEMA=DATABASE() AND t.TABLE_NAME IN ' .
                "('inscripcions','web_sif_integration_outbox') AND UPPER(t.ENGINE)='INNODB')=2 LIMIT 2"
            );
            if ($stmt===false) self::deny();
            try {
                if (!$stmt->bind_param('is',$id,$key) || !$stmt->execute() || !$stmt->store_result()
                    || $stmt->num_rows!==1 || !$stmt->bind_result($sourceId,$digest,$json,
                        $payment,$course,$net,$discountType,$year,$edition)
                    || $stmt->fetch()!==true) self::deny();
                if ($sourceId!==(string)$id || $digest!==$fingerprint || !is_string($json)
                    || !in_array($payment,[$idpag,(string)$idpag],true) || $course!=='JASOM') self::deny();
                $quote=Uc111JasomCommercialPriceSnapshot::read($json,$id,$idpag);
                if ($net!==$quote['net_amount']
                    || !in_array($discountType,[$quote['discount_type'],(string)$quote['discount_type']],true)
                    || !in_array($year,[$quote['course_year'],(string)$quote['course_year']],true)
                    || $edition!==$quote['edition']) self::deny();
                return ['quote'=>$quote,'source_ref'=>Uc111JasomCommercialPriceSnapshot::sourceRef($json,$id,$idpag),
                    'sha256'=>hash('sha256',$json)];
            } finally { $stmt->close(); }
        } catch (Throwable $ignored) { self::deny(); }
    }
    private static function deny(): never
    {
        throw new RuntimeException('UC111_STAGE_PERSISTED_PRICE_UNAVAILABLE',503);
    }
}
