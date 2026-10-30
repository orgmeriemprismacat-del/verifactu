<?php

declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


require_once PrismaWebLayout::path('inc/Uc087StudentDocument.php');

/**
 * DEC-UC111-IDENTITAT-DOCUMENT-COMPLET-2026-10-26-01: the complete persisted
 * enrollment DNI/NIE identifies the same person, independently of USUARI/email.
 * Supplies ONLY person provenance for the approved context factory.
 * No directory, manual Moodle binding, price/tax approval or balance grant.
 */
final class Uc111JasomEnrollmentPersonSource
{
    public const AUTHORITY = 'PERSISTED_WEB_ENROLLMENT_DOCUMENT';

    /** @return array{party_key:string,authority:string,person_ref:string,verification_sha256:string} */
    public function resolve(mysqli $db, int $id, int $idpag, string $fingerprint): array
    {
        self::assertIntent($id, $idpag, $fingerprint);
        try {
            $stmt = $db->prepare(
                'SELECT i.ID,i.IDPAG,i.DNI,i.CURS,i.`INSC CURS`,r.VALIDAT,' .
                'receipt.CHANNEL,receipt.STATUS,receipt.IDPAG,i.TIPUS_DOCUMENT,i.PAIS_EMISSOR_DOCUMENT ' .
                'FROM inscripcions i JOIN recent_titulat r ON r.ID_INSC=i.ID ' .
                'JOIN uc107_enrollment_receipt receipt ON receipt.ID_INSC=i.ID ' .
                'WHERE i.ID=? AND i.IDPAG=? ' .
                'AND (SELECT COUNT(*) FROM information_schema.TABLES t ' .
                'WHERE t.TABLE_SCHEMA=DATABASE() AND t.TABLE_NAME IN ' .
                "('inscripcions','recent_titulat','uc107_enrollment_receipt') " .
                "AND UPPER(t.ENGINE)='INNODB')=3 LIMIT 2"
            );
            if ($stmt === false) self::deny();
            try {
                if (!$stmt->bind_param('ii', $id, $idpag) || !$stmt->execute()
                    || !$stmt->store_result() || $stmt->num_rows !== 1
                    || !$stmt->bind_result($enrollment, $payment, $document, $course,
                        $state, $novice, $channel, $receiptState, $receiptPayment, $documentType, $issuer)
                    || $stmt->fetch() !== true) self::deny();
                return self::fromPersistedRow([
                    'id'=>$enrollment,'idpag'=>$payment,'document'=>$document,
                    'course'=>$course,'state'=>$state,'novice'=>$novice,
                    'receipt_channel'=>$channel,'receipt_status'=>$receiptState,
                    'receipt_idpag'=>$receiptPayment,
                    'document_type'=>$documentType,'document_country'=>$issuer,
                ], $id, $idpag, $fingerprint);
            } finally {
                $stmt->close();
            }
        } catch (Throwable $ignored) {
            self::deny(); // Never log/return the document, driver text or PII.
        }
    }

    /** Pure policy over an exact persisted SQL row, not a browser request. */
    public static function fromPersistedRow(array $row, int $id, int $idpag, string $fingerprint): array
    {
        self::assertIntent($id, $idpag, $fingerprint);
        $keys=array_keys($row);sort($keys,SORT_STRING);
        $expected=['course','document','document_type','document_country','id','idpag','novice','receipt_channel',
            'receipt_idpag','receipt_status','state'];sort($expected,SORT_STRING);
        if ($keys!==$expected || !in_array($row['id'],[$id,(string)$id],true)
            || !in_array($row['idpag'],[$idpag,(string)$idpag],true)
            || !in_array($row['receipt_idpag'],[$idpag,(string)$idpag],true)
            || $row['course']!=='JASOM' || !in_array($row['state'],[0,1,'0','1'],true)
            || !in_array($row['novice'],[0,'0'],true)
            || $row['receipt_channel']!=='CURS' || $row['receipt_status']!=='COMMITTED'
            || !is_string($row['document']) || strlen($row['document'])>64
            || preg_match('/[\x00-\x1f\x7f]/',$row['document'])===1
            || !in_array($row['document_type'],[Uc087StudentDocument::DNI,Uc087StudentDocument::NIE],true)
            || $row['document_country']!=='ES') self::deny();
        // The UC087 persisted type/issuer is now available on main. A passport
        // may resemble a DNI: never reclassify it or an untyped historical row.
        // Reuse its syntax/check-letter validator; this proves no authenticity.
        try {
            $typed=Uc087StudentDocument::fromRequest([
                'tipus_document'=>$row['document_type'],
                'pais_emissor_document'=>$row['document_country'],'dni'=>$row['document'],
            ]);
        } catch (Throwable $ignored) { self::deny(); }
        // Same complete-number normalization/namespace as the SIF participant.
        $document=$typed['number'];
        $partyKey='legacy-dni-sha256:'.hash('sha256',$document);
        return [
            'party_key'=>$partyKey,'authority'=>self::AUTHORITY,
            'person_ref'=>'WEB:INSCRIPCIO:'.$id,
            // This is provenance/continuity, not identity-document authentication.
            'verification_sha256'=>hash('sha256',implode('|',[
                'uc111:persisted-document-person:v2',(string)$id,(string)$idpag,
                $fingerprint,$partyKey,$typed['type'],$typed['country'],'CURS','COMMITTED',
            ])),
        ];
    }

    private static function assertIntent(int $id,int $idpag,string $fingerprint): void
    {
        if ($id<1 || $idpag<1
            || !hash_equals(hash('sha256','uc111:stage-intent:v1|'.$id.'|'.$idpag),$fingerprint)) self::deny();
    }

    private static function deny(): never
    {
        throw new RuntimeException('UC111_STAGE_PERSON_SOURCE_UNAVAILABLE',503);
    }
}
