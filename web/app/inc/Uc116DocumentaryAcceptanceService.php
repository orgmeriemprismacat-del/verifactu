<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';

require_once PrismaWebLayout::path('inc/Uc107ConfirmationTokenV2.php');
require_once PrismaWebLayout::path('inc/CourseRegistrationPriceGuard.php');
require_once PrismaWebLayout::path('inc/Uc116ReissuedReceiptGate.php');
if (!class_exists('Cur010PdoEditionLease', false)) require_once __DIR__.'/Cur010PdoEditionLease.php';

/**
 * WEB owns the replacement price after an explicit, authenticated UC107
 * enrollment-capability replay. SIF approval must be acknowledged first.
 * A prior rejected documentary discount is never automatically payable.
 */
final class Uc116DocumentaryAcceptanceService
{
    /**
     * @param Closure(array):array $sifCheck HMAC backend checkpoint; never browser-supplied.
     * @return array{state:string,target_type:int,target_amount:string,idempotency_reused:bool}
     */
    public function process(PDO $web, string $action, string $receiptToken, string $requestToken,
        ?string $requestId, ?string $confirmedAmount, Closure $sifCheck): array
    {
        if (!in_array($action, ['preview','accept'], true)
            || !preg_match('/^uc107v2\.[A-Za-z0-9_-]{39,240}$/D', $receiptToken)
            || ($requestToken !== '' && !preg_match('/^[a-f0-9]{64}$/D', $requestToken))) {
            throw new RuntimeException('UC116_ACCEPTANCE_CAPABILITY_INVALID', 403);
        }
        $isReissued = $requestToken === '';
        if ($action === 'accept' && (!is_string($requestId)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $requestId) !== 1
            || !is_string($confirmedAmount))) {
            throw new RuntimeException('UC116_ACCEPTANCE_CONFIRMATION_REQUIRED', 422);
        }
        if ($web->inTransaction()) throw new LogicException('UC116 acceptance requires its own transaction.');
        // The acceptance journal, UC107 receipt and legacy enrollment must all
        // be rollback-capable. MyISAM makes a dual UPDATE+INSERT unsafe.
        $required=['inscripcions','uc107_enrollment_receipt',
            'discount_documentary_projection','discount_documentary_acceptance'];
        if ($isReissued) $required[]='uc107_confirmation_reissue_audit';
        $tableList="'".implode("','",$required)."'"; // Server-controlled names only.
        $engines=$this->rows($web,
            "SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() "
            ."AND TABLE_NAME IN ($tableList)",[]);
        $seen=[];
        foreach($engines as $engine){
            $table=(string)($engine['TABLE_NAME']??'');
            if(in_array($table,$required,true))$seen[$table]=strtoupper((string)($engine['ENGINE']??''));
        }
        if(count($seen)!==count($required)
            ||array_filter($seen,static fn(string $engine):bool=>$engine!=='INNODB')!==[]){
            throw new RuntimeException('UC116_INNODB_SCHEMA_REQUIRED',503);
        }
        $q=$web->prepare('SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP '
            .'AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP) LIMIT 2');
        $q->execute(['keyEncriptar']);
        $keys=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($keys)!==1 || !is_string($keys[0]['VALOR']??null) || $keys[0]['VALOR']==='') {
            throw new RuntimeException('UC116_CONFIRMATION_KEY_UNAVAILABLE',503);
        }
        $id=Uc107ConfirmationTokenV2::decode($receiptToken,$keys[0]['VALOR'],'COURSE');
        if ($id < 1) throw new RuntimeException('UC116_ACCEPTANCE_CAPABILITY_INVALID',403);
        $hash = $isReissued
            ? Uc116ReissuedReceiptGate::authorize($web,$id,$receiptToken)['capability_hash']
            : hash('sha256',$requestToken);
        // SIF-first ordering: never hold WEB row locks while awaiting an HMAC
        // preflight. The projector itself locks SIF before WEB and a reverse
        // order could deadlock the two independent servers.
        $preReceipts=[];
        if (!$isReissued) {
            $preReceipts=$this->rows($web,'SELECT ID_INSC,IDPAG,RETURN_TOKEN,CHANNEL,STATUS FROM uc107_enrollment_receipt '
                .'WHERE REQUEST_HASH=? AND ID_INSC=? LIMIT 2',[$hash,$id]);
            if (count($preReceipts)!==1 || ($preReceipts[0]['CHANNEL']??null)!=='CURS'
                || ($preReceipts[0]['STATUS']??null)!=='COMMITTED'
                || !is_string($preReceipts[0]['RETURN_TOKEN']??null)
                || !hash_equals($preReceipts[0]['RETURN_TOKEN'],$receiptToken)) {
                throw new RuntimeException('UC116_ACCEPTANCE_RECEIPT_UNMATCHED',403);
            }
        }
        $preEnrollment=$this->one($web,'SELECT ID,IDPAG,DNI,CURS,`ANY`,MES,`INSC CURS`,TIPUS_DESC,VALID_DESC,'
            .'PAGAMENT,A_PAGAR,GENERAT,FACTURA_RELACIONADA,USOC_PAYMENT_MODEL '
            .'FROM inscripcions WHERE ID=?',[$id]);
        $preProjection=$this->manyOne($web,'SELECT * FROM discount_documentary_projection WHERE ID_INSC=? LIMIT 2',[$id]);
        $preAccepted=$this->manyOne($web,'SELECT * FROM discount_documentary_acceptance WHERE ID_INSC=? LIMIT 2',[$id],false);
        if ($preEnrollment===null || $preProjection===null
            || (!$isReissued && (string)$preReceipts[0]['IDPAG']!==(string)$preEnrollment['IDPAG'])
            || (string)$preProjection['IDPAG']!==(string)$preEnrollment['IDPAG']) {
            throw new RuntimeException('UC116_ACCEPTANCE_ENROLLMENT_CHANGED',409);
        }
        $checkpoint=null;
        if ($preAccepted===null) {
            $this->assertPendingBinding($preEnrollment,$preProjection);
            $partyKey='legacy-dni-sha256:'.hash('sha256',strtoupper((string)preg_replace('/[\s.\-]+/u','',trim((string)$preEnrollment['DNI']))));
            $verified=$sifCheck([
                'action'=>'check_denied_offer','id_insc'=>$id,'idpag'=>(int)$preEnrollment['IDPAG'],
                'uuid_validation'=>(string)$preProjection['UUID_VALIDATION'],
                'review_request_id'=>(string)$preProjection['REQUEST_ID'],
                'subject_party_key'=>$partyKey,
            ]);
            if (($verified['eligible']??null)!==true || ($verified['decision']??null)!=='REJECTED'
                || ($verified['projection_status']??null)!=='AWAITING_RECONFIRMATION') {
                throw new RuntimeException('UC116_SIF_DENIAL_NOT_CONFIRMED',409);
            }
            $checkpoint=$this->checkpointKey($preEnrollment,$preProjection);
        }
        $editionLease=$action==='accept'?Cur010PdoEditionLease::forEnrollment($web,$id):null;
        try {
            $web->beginTransaction();
            $receipts=[];
            if ($isReissued) {
                $rechecked=Uc116ReissuedReceiptGate::authorize($web,$id,$receiptToken);
                if (!hash_equals($hash,$rechecked['capability_hash'])) {
                    throw new RuntimeException('UC116_RECOVERED_RECEIPT_CHANGED',403);
                }
            } else {
                $receipts=$this->rows($web,'SELECT ID_INSC,IDPAG,RETURN_TOKEN,CHANNEL,STATUS FROM uc107_enrollment_receipt '
                    .'WHERE REQUEST_HASH=? AND ID_INSC=? LIMIT 2 FOR UPDATE',[$hash,$id]);
                if(count($receipts)!==1 || (string)$receipts[0]['CHANNEL']!=='CURS'
                    || (string)$receipts[0]['STATUS']!=='COMMITTED'
                    || !is_string($receipts[0]['RETURN_TOKEN']??null)
                    || !hash_equals($receipts[0]['RETURN_TOKEN'],$receiptToken)) {
                    throw new RuntimeException('UC116_ACCEPTANCE_RECEIPT_UNMATCHED',403);
                }
            }
            $enrollment=$this->one($web,'SELECT ID,IDPAG,DNI,CURS,`ANY`,MES,`INSC CURS`,TIPUS_DESC,VALID_DESC,'
                .'PAGAMENT,A_PAGAR,GENERAT,FACTURA_RELACIONADA,USOC_PAYMENT_MODEL '
                .'FROM inscripcions WHERE ID=? FOR UPDATE',[$id]);
            $projection=$this->manyOne($web,'SELECT * FROM discount_documentary_projection WHERE ID_INSC=? LIMIT 2 FOR UPDATE',[$id]);
            $accepted=$this->manyOne($web,'SELECT * FROM discount_documentary_acceptance WHERE ID_INSC=? LIMIT 2 FOR UPDATE',[$id],false);
            if ($enrollment===null || $projection===null
                || (!$isReissued && (string)($receipts[0]['IDPAG']??'')!==(string)($enrollment['IDPAG']??''))
                || (string)$projection['IDPAG']!==(string)$enrollment['IDPAG']
                || ($enrollment['USOC_PAYMENT_MODEL']??null)!==null) {
                throw new RuntimeException('UC116_ACCEPTANCE_ENROLLMENT_CHANGED',409);
            }
            if ($accepted!==null) {
                if ($action==='accept' && $requestId===(string)$accepted['REQUEST_ID']
                    && (string)$accepted['RECEIPT_REQUEST_HASH']===$hash
                    && (string)($accepted['CAPABILITY_KIND']??'UC107_REQUEST')===($isReissued?'AUDITED_REISSUE':'UC107_REQUEST')
                    && (int)$accepted['IDPAG']===(int)$enrollment['IDPAG']
                    && (int)$accepted['TARGET_TYPE']===(int)$enrollment['TIPUS_DESC']
                    && CourseRegistrationPriceGuard::cents((string)$accepted['TARGET_AMOUNT'])
                         ===CourseRegistrationPriceGuard::cents((string)$enrollment['A_PAGAR'])
                    && CourseRegistrationPriceGuard::cents($confirmedAmount)
                         ===CourseRegistrationPriceGuard::cents((string)$accepted['TARGET_AMOUNT'])
                    && (string)$enrollment['VALID_DESC']==='1') {
                    $web->commit();
                    return ['state'=>'ACCEPTED','target_type'=>(int)$accepted['TARGET_TYPE'],
                        'target_amount'=>(string)$accepted['TARGET_AMOUNT'],'idempotency_reused'=>true];
                }
                if ($action==='preview' && (int)$accepted['IDPAG']===(int)$enrollment['IDPAG']
                    && (string)$enrollment['VALID_DESC']==='1') {
                    $web->commit();
                    return ['state'=>'ACCEPTED','target_type'=>(int)$accepted['TARGET_TYPE'],
                        'target_amount'=>(string)$accepted['TARGET_AMOUNT'],'idempotency_reused'=>true];
                }
                throw new RuntimeException('UC116_ACCEPTANCE_ALREADY_RECORDED',409);
            }
            $this->assertPendingBinding($enrollment,$projection);
            if ($checkpoint===null || !hash_equals($checkpoint,$this->checkpointKey($enrollment,$projection))) {
                throw new RuntimeException('UC116_ACCEPTANCE_CHANGED_SINCE_SIF_CHECK',409);
            }
            $quote=$this->currentQuote($web,$enrollment,$projection);
            if ($action==='preview') {
                $web->commit();
                return $quote+['state'=>'AWAITING_RECONFIRMATION','idempotency_reused'=>false];
            }
            if (CourseRegistrationPriceGuard::cents($confirmedAmount)
                    !== CourseRegistrationPriceGuard::cents($quote['target_amount'])) {
                throw new RuntimeException('UC116_OFFER_CHANGED_RECONFIRM',409);
            }
            $editionLease?->assertClear();
            $q=$web->prepare('INSERT INTO discount_documentary_acceptance '
                .'(ID_INSC,IDPAG,REQUEST_ID,REVIEW_REQUEST_ID,UUID_VALIDATION,RECEIPT_REQUEST_HASH,'
                .'ORIGINAL_TYPE,TARGET_TYPE,ORIGINAL_AMOUNT,TARGET_AMOUNT,CAPABILITY_KIND) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
            $q->execute([$id,(int)$enrollment['IDPAG'],$requestId,$projection['REQUEST_ID'],
                $projection['UUID_VALIDATION'],$hash,(int)$enrollment['TIPUS_DESC'],
                $quote['target_type'],$enrollment['A_PAGAR'],$quote['target_amount'],
                $isReissued?'AUDITED_REISSUE':'UC107_REQUEST']);
            $q=$web->prepare('UPDATE inscripcions SET TIPUS_DESC=?,VALID_DESC=1,A_PAGAR=? '
                .'WHERE ID=? AND IDPAG=? AND TIPUS_DESC=? AND VALID_DESC=0 AND PAGAMENT=0 '
                .'AND GENERAT=0 AND A_PAGAR=? AND (FACTURA_RELACIONADA IS NULL OR FACTURA_RELACIONADA=\'\') AND USOC_PAYMENT_MODEL IS NULL');
            $q->execute([$quote['target_type'],$quote['target_amount'],$id,(int)$enrollment['IDPAG'],
                (int)$enrollment['TIPUS_DESC'],$enrollment['A_PAGAR']]);
            if ($q->rowCount()!==1) throw new RuntimeException('UC116_ACCEPTANCE_CHANGED_UNDER_LOCK',409);
            $web->commit();
            return $quote+['state'=>'ACCEPTED','idempotency_reused'=>false];
        } catch(Throwable $error) {
            if ($web->inTransaction()) $web->rollBack();
            throw $error;
        } finally { $editionLease?->release(); }
    }

    private function checkpointKey(array $row,array $projection):string
    {
        // No identities appear in logs or response: this digest only compares
        // an unlocked read to the subsequent under-lock snapshot in memory.
        return hash('sha256',json_encode([
            $row['ID']??null,$row['IDPAG']??null,$row['DNI']??null,$row['CURS']??null,
            $row['ANY']??null,$row['MES']??null,$row['TIPUS_DESC']??null,$row['VALID_DESC']??null,
            $row['A_PAGAR']??null,$row['PAGAMENT']??null,$row['FACTURA_RELACIONADA']??null,
            $projection['ID_INSC']??null,$projection['IDPAG']??null,
            $projection['REQUEST_ID']??null,$projection['UUID_VALIDATION']??null,
            $projection['STATE']??null,$projection['DECISION']??null,
            $projection['ORIGINAL_TYPE']??null,$projection['ORIGINAL_AMOUNT']??null,
            $projection['TARGET_TYPE']??null,$projection['TARGET_AMOUNT']??null,$projection['BASE_AMOUNT']??null,
        ],JSON_THROW_ON_ERROR));
    }
    private function assertPendingBinding(array $row,array $project):void
    {
        if (!in_array((string)($row['TIPUS_DESC']??''),['5','6','7','8'],true)
            || (string)($row['VALID_DESC']??'')!=='0'
            || !in_array((string)($row['INSC CURS']??''),['0','1'],true)
            || (string)($row['GENERAT']??'')!=='0'
            || trim((string)($row['FACTURA_RELACIONADA']??''))!==''
            || (string)($project['DECISION']??'')!=='REJECTED'
            || (string)($project['STATE']??'')!=='AWAITING_RECONFIRMATION'
            || (string)($project['ORIGINAL_TYPE']??'')!==(string)$row['TIPUS_DESC']
            || (string)($project['ID_INSC']??'')!==(string)$row['ID']
            || !in_array((int)($project['TARGET_TYPE']??-1),[0,1],true)
            || !preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',(string)($project['UUID_VALIDATION']??''))
            || trim((string)($row['DNI']??''))===''
            || CourseRegistrationPriceGuard::cents($row['PAGAMENT']??null)!==0
            || CourseRegistrationPriceGuard::cents($row['A_PAGAR']??null)<=0
            || CourseRegistrationPriceGuard::cents($row['A_PAGAR'])
                !==CourseRegistrationPriceGuard::cents($project['ORIGINAL_AMOUNT']??null)) {
            throw new RuntimeException('UC116_ACCEPTANCE_SOURCE_NOT_PENDING',409);
        }
    }
    /** Never rely on the cached offer: recalculate AP eligibility and both tariffs now. */
    private function currentQuote(PDO $db,array $row,array $projection):array
    {
        $course=$this->manyOne($db,'SELECT ID_PREU,HORES FROM curs WHERE `ANY`=? AND MES=? AND CURS=? LIMIT 2',
            [$row['ANY'],$row['MES'],$row['CURS']]);
        if ($course===null || (int)($course['ID_PREU']??0)<1) throw new RuntimeException('UC116_COURSE_PRICE_MISSING',409);
        $idPrice=(int)$course['ID_PREU'];
        $base=$this->scalarMoney($db,'SELECT IMPORT AS AMOUNT FROM preu WHERE ID=? '
            .'AND DATAI<=CURRENT_TIMESTAMP AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP) LIMIT 2',[$idPrice]);
        $ap=$this->rows($db,"SELECT ID FROM inscripcions WHERE DNI=? AND ID<>? "
            ."AND ((A_PAGAR>0 AND PAGAMENT>0) OR (A_PAGAR=0 AND OBSERVACIONS LIKE '%CURS REGAL%') OR GENERAT=1) "
            ."AND UPPER(`INSC CURS`) NOT IN ('D','M') LIMIT 1",[$row['DNI'],(int)$row['ID']])!==[];
        $target=(int)$projection['TARGET_TYPE'];
        if (($target===1)!==$ap) throw new RuntimeException('UC116_AP_ELIGIBILITY_CHANGED',409);
        $amount=$base;
        if ($target===1) {
            $amount=$this->scalarMoney($db,"SELECT PREU AS AMOUNT FROM descomptes WHERE ID_PREU=? AND TIPUS=1 "
                ."AND DATAI<=CURRENT_TIMESTAMP AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP) "
                ."AND (CURS='TOTS' OR CURS=? OR CURS=?) AND (MES='TOTS' OR MES=?) LIMIT 2",
                [$idPrice,$row['CURS'],$course['HORES'],$row['MES']]);
        }
        $baseCents=CourseRegistrationPriceGuard::cents($base);
        $netCents=CourseRegistrationPriceGuard::cents($amount);
        if ($baseCents<=0 || $netCents<=0 || $netCents>$baseCents
            || ($target===1 && $netCents===$baseCents)
            || $baseCents!==CourseRegistrationPriceGuard::cents($projection['BASE_AMOUNT']??null)
            || $netCents!==CourseRegistrationPriceGuard::cents($projection['TARGET_AMOUNT']??null)) {
            throw new RuntimeException('UC116_OFFER_CHANGED_RECONFIRM',409);
        }
        return ['target_type'=>$target,'target_amount'=>CourseRegistrationPriceGuard::amount($netCents)];
    }
    private function scalarMoney(PDO $db,string $sql,array $args):string
    {
        $rows=$this->rows($db,$sql,$args);
        if (count($rows)!==1 || !isset($rows[0]['AMOUNT'])) throw new RuntimeException('UC116_TARIFF_AMBIGUOUS',409);
        $amount=CourseRegistrationPriceGuard::cents($rows[0]['AMOUNT']);
        return CourseRegistrationPriceGuard::amount($amount);
    }
    private function manyOne(PDO $db,string $sql,array $args,bool $mustExist=true):?array
    {
        $rows=$this->rows($db,$sql,$args);
        if (count($rows)>1 || ($mustExist && count($rows)!==1)) throw new RuntimeException('UC116_AMBIGUOUS_BUSINESS_BINDING',409);
        return $rows[0]??null;
    }
    private function one(PDO $db,string $sql,array $args):?array {return $this->manyOne($db,$sql,$args);}
    private function rows(PDO $db,string $sql,array $args):array
    {
        $q=$db->prepare($sql);$q->execute($args);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        return is_array($rows)?$rows:[];
    }
}
