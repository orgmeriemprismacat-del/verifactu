<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

/** Read-only launch adapter for intents already created by the canonical owner. */
final class Uc130CheckoutLaunch
{
    public function __construct(private readonly string $secret, private readonly string $payBaseUrl)
    {
        if (strlen($secret)<32 || !in_array($payBaseUrl,
            ['https://pay-dev.prisma.cat','https://pay-test.prisma.cat'],true)) {
            throw new \InvalidArgumentException('UC130 checkout launch requires a private key and exact DEV/TEST PAY origin');
        }
    }

    /** @return list<array{uuid_intent:string,launch_url:string,expires_at:string}> */
    public function mint(\PDO $sif, \PDO $commercial, array $signedOwnerGrant): array
    {
        $rows=$this->authorizedIntents($sif,$commercial,$signedOwnerGrant);
        $result=[];
        foreach($rows as $row) {
            $expiry=min($signedOwnerGrant['expires_at'],$row['expires_epoch'],$row['consent_expires_epoch'],time()+300);
            if($expiry<=time()) throw SifException::conflict('UC130 checkout launch expired');
            $token=$this->seal(['contract'=>'UC130-CHECKOUT-LAUNCH-V1','grant'=>$signedOwnerGrant,
                'uuid_intent'=>$row['intent']['UUID_INTENT'],'expires_at'=>$expiry,
                'owner_proof_hash'=>$this->ownerProofHash($row)]);
            $result[]=['uuid_intent'=>$row['intent']['UUID_INTENT'],
                'launch_url'=>$this->payBaseUrl.'/uc130-checkout.php?access='.rawurlencode($token),
                'expires_at'=>gmdate('Y-m-d\TH:i:s\Z',$expiry)];
        }
        return $result;
    }

    /** Re-read on GET and again on explicit POST; no payment lifecycle writes. */
    public function resolve(\PDO $sif, \PDO $commercial, string $token): array
    {
        $claims=$this->open($token);
        foreach($this->authorizedIntents($sif,$commercial,$claims['grant']) as $row) {
            if($row['intent']['UUID_INTENT']===$claims['uuid_intent']) {
                if(!hash_equals($claims['owner_proof_hash'],$this->ownerProofHash($row))) {
                    throw SifException::conflict('UC130 checkout launch frozen owner bank proof changed');
                }
                if($claims['expires_at']<=time() || $claims['expires_at']>min($row['expires_epoch'],$row['consent_expires_epoch'])) {
                    throw SifException::conflict('UC130 checkout launch exceeds its immutable source expiry');
                }
                return $row+['launch_expires_at'=>$claims['expires_at']];
            }
        }
        throw SifException::conflict('UC130 checkout launch no longer identifies a payable intent');
    }

    /** The same Redsys SDK and field contract as canonical CURS PAY. No HTTP. */
    public function bankForm(array $resolved, string $privateWebRoot, string $returnView): array
    {
        $root=realpath($privateWebRoot);
        if($root===false || !preg_match('/^[a-f0-9]{32}$/D',$returnView)) {
            throw SifException::unavailable('UC130 native PAY runtime or return context is unavailable');
        }
        foreach(['inc/apiRedsys.php','inc/CourseRedsysGatewayGuard.php','inc/PrismaPayUrls.php'] as $file) {
            $path=realpath($root.'/'.$file);
            if($path===false || !str_starts_with($path,$root.DIRECTORY_SEPARATOR)) {
                throw SifException::unavailable('UC130 canonical PAY dependency is unavailable');
            }
            require_once $path;
        }
        if(\PrismaPayUrls::base()!==$this->payBaseUrl || (string)getenv('SIF_ENV')!=='development') {
            throw SifException::unavailable('UC130 PAY origin does not match its environment');
        }
        $gateway=\CourseRedsysGatewayGuard::fromEnvironment();
        $callback=trim((string)getenv('SIF_REDSYS_CALLBACK_URL'));
        \PrismaPayUrls::assertPayUrl($callback);
        if($callback!==$this->payBaseUrl.'/api/redsys/callback.php'
            || (string)getenv('SIF_REDSYS_EXPECTED_PAY_HOST')!==parse_url($this->payBaseUrl,PHP_URL_HOST)) {
            throw SifException::unavailable('UC130 native callback or expected PAY host is not configured');
        }
        $intent=$resolved['intent']; $snapshot=$resolved['snapshot'];
        $merchant=trim((string)getenv('REDSYS_MERCHANT_CODE'));
        $key=trim((string)getenv('REDSYS_MERCHANT_KEY'));
        $terminal=trim((string)getenv('REDSYS_TERMINAL'));
        if(!preg_match('/^[0-9]{9}$/D',$merchant) || $key==='' || $terminal!==$intent['TERMINAL']) {
            throw SifException::unavailable('UC130 canonical merchant credentials or terminal are unavailable');
        }
        [$cents,$fraction]=$this->frozenPaymentTerms($intent,$snapshot);
        $line=$snapshot['uc130_commercial_snapshot']['lines'][0];
        $api=new \RedsysAPI();
        $fields=[
            'DS_MERCHANT_AMOUNT'=>$cents,'DS_MERCHANT_ORDER'=>$intent['DS_ORDER'],
            'DS_MERCHANT_MERCHANTDATA'=>'UC014I'.$intent['IDPAG'].'A'.$cents.'F'.($fraction?'1':'0'),
            'DS_MERCHANT_MERCHANTCODE'=>$merchant,'DS_MERCHANT_CURRENCY'=>'978',
            'DS_MERCHANT_PRODUCTDESCRIPTION'=>'Curs '.(string)($snapshot['course']['CURS']??$line['course_edition']),
            'DS_MERCHANT_TITULAR'=>$snapshot['declared_payer']['name'],
            'DS_MERCHANT_TRANSACTIONTYPE'=>'0','DS_MERCHANT_TERMINAL'=>$terminal,
            'DS_MERCHANT_MERCHANTURL'=>$callback,
            'DS_MERCHANT_URLOK'=>$this->payBaseUrl.'/respostaOkPagamentAutomatic.php?view='.$returnView,
            'DS_MERCHANT_URLKO'=>$this->payBaseUrl.'/respostaKoPagamentAutomatic.php?view='.$returnView,
        ];
        foreach($fields as $keyName=>$value) $api->setParameter($keyName,$value);
        return ['action'=>$gateway,'fields'=>['Ds_SignatureVersion'=>'HMAC_SHA512_V2',
            'Ds_MerchantParameters'=>$api->createMerchantParametersV2(),
            'Ds_Signature'=>$api->createMerchantSignatureV2($key)]];
    }

    private function authorizedIntents(\PDO $sif,\PDO $commercial,array $grant): array
    {
        Uc130CourseCheckoutContext::assertGrant($grant,$this->secret);
        if($sif->inTransaction()||$commercial->inTransaction()) {
            throw new \LogicException('UC130 launch admission must precede source transactions');
        }
        $database=$sif->query('SELECT DATABASE()')->fetchColumn();
        if(!is_string($database)||$database==='') throw SifException::unavailable('UC130 launch requires an explicit SIF database');
        $admission='uc130:admission:'.substr(hash('sha256',$database),0,32);
        if((int)$this->query($sif,'SELECT GET_LOCK(?,8)',[$admission])->fetchColumn()!==1) {
            throw SifException::unavailable('UC130 economic admission is busy');
        }
        $owned=[];
        try {
            foreach([$sif,$commercial] as $db) if(!$db->inTransaction()) { $db->beginTransaction(); $owned[]=$db; }
            $consent=(new Uc130BillingConsentService($this->secret))->load($sif,$commercial,$grant);
            $handoff=$this->query($commercial,'SELECT * FROM uc130_payment_handoff WHERE handoff_id=? FOR SHARE',[$grant['handoff_id']])->fetch(\PDO::FETCH_ASSOC);
            if(!is_array($handoff) || !in_array($handoff['state'],['QUEUED','ACKNOWLEDGED'],true)
                || $handoff['group_id']!==$grant['group_id'] || (int)$handoff['commercial_version']!==$grant['commercial_version']
                || !hash_equals($handoff['payload_hash'],$grant['payload_hash'])) {
                throw SifException::conflict('UC130 launch handoff is no longer current');
            }
            $parent=$this->decode($handoff['snapshot_json']);
            if(!hash_equals(Uc130CourseCheckoutContext::hash($parent),$grant['payload_hash'])
                || ($parent['contract_version']??null)!=='UC130-PAYMENT-SNAPSHOT-V1'
                || ($parent['group_id']??null)!==$grant['group_id']
                || ($parent['commercial_version']??null)!==$grant['commercial_version']
                || ($parent['enrollment_ids']??null)!==$grant['enrollment_ids']
                || ($parent['company_reference']??null)!==$grant['company_reference']
                || Uc130CourseCheckoutContext::hash($parent['recipient']??null)!==Uc130CourseCheckoutContext::hash($consent['recipient'])) {
                throw SifException::conflict('UC130 launch does not match its frozen group or fiscal recipient');
            }
            // Tokens issued before an incident are not reusable while *any*
            // overlapping commercial handoff is awaiting reconciliation.
            Uc130CourseCheckoutContext::assertNoReviewedOverlap(
                $commercial,$grant['group_id'],$grant['enrollment_ids'],true);
            $status=new RedsysCoursePaymentStatusService(new RedsysPaymentIntentRepository(),
                new RedsysNotificationRepository(),new RedsysCallbackQueueRepository(new UuidGenerator()));
            $results=[];
            foreach($grant['enrollment_ids'] as $i=>$id) {
                $line=$parent['lines'][$i]??null;
                if(!is_array($line) || ($line['id_insc']??null)!==$id) throw SifException::conflict('UC130 launch line set is incomplete');
                $slice=$parent; $slice['enrollment_ids']=[$id]; $slice['lines']=[$line]; $slice['total_cents']=$line['commercial_cents'];
                $rows=$this->query($sif,"SELECT * FROM redsys_payment_intent WHERE SOURCE_TYPE='CURS' AND SOURCE_ID=?
                    AND STATUS IN ('PENDING','CONFIRMED') ORDER BY CREATED_AT DESC,UUID_INTENT DESC LIMIT 201 FOR UPDATE",[(string)$id])->fetchAll(\PDO::FETCH_ASSOC);
                if(count($rows)>200) throw SifException::conflict('UC130 launch intent history requires reconciliation');
                $pending=[]; $confirmed=false;
                foreach($rows as $intent) {
                    $snapshot=$this->decode($intent['SNAPSHOT_JSON']);
                    if(($snapshot['uc130_handoff']['handoff_id']??null)!==$grant['handoff_id']) continue;
                    if(($snapshot['uc130_checkout']['request_id']??null)!==$grant['checkout_request_id']) continue;
                    if(($snapshot['uc130_handoff']['payload_hash']??null)!==$grant['payload_hash']
                        || ($snapshot['uc130_handoff']['enrollment_ids']??null)!==$grant['enrollment_ids']
                        || Uc130CourseCheckoutContext::hash($snapshot['uc130_commercial_snapshot']??null)!==Uc130CourseCheckoutContext::hash($slice)
                        || (int)($snapshot['inscription']['ID']??0)!==$id
                        || (string)$intent['IDPAG']!==$line['origin_idpag_reference']
                        || (string)($snapshot['inscription']['IDPAG']??'')!==$line['origin_idpag_reference']) {
                        throw SifException::conflict('UC130 launch intent no longer matches its immutable owner proof');
                    }
                    CourseBillingConfirmationPolicy::assertSameFrozen($snapshot,$consent['confirmation']);
                    $this->frozenPaymentTerms($intent,$snapshot);
                    if($intent['STATUS']==='CONFIRMED') { $confirmed=true; continue; }
                    if($intent['CURRENCY']!=='EUR' || $intent['TERMINAL']!==$grant['terminal']
                        || $this->cents($intent['EXPECTED_AMOUNT'])<1 || $this->cents($intent['EXPECTED_AMOUNT'])>$line['commercial_cents']
                        || !preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D',$intent['DS_ORDER'])) {
                        throw SifException::conflict('UC130 launch bank terms changed');
                    }
                    (new PaymentLinkSourceBlockGuard())->assertCourseLinkUsable($sif,$id,(int)$intent['IDPAG']);
                    if(($status->status($sif,$intent['DS_ORDER'],(int)$intent['IDPAG'])['status']??null)!=='PENDING') {
                        throw SifException::conflict('UC130 launch intent already has receipt evidence or is unavailable');
                    }
                    $paid=$snapshot['payment']['paid_before']??null;
                    $balance=(new RedsysCourseSifBalanceGuard())->reconcile($sif,$id,(int)$intent['IDPAG'],
                        $this->cents($paid),(int)$line['commercial_cents'],$snapshot,false);
                    if($this->cents($intent['EXPECTED_AMOUNT'])>$balance['pending_cents']) {
                        throw SifException::conflict('UC130 launch amount exceeds the current frozen SIF balance');
                    }
                    $expiry=$this->utcEpoch($intent['EXPIRES_AT']);
                    if($expiry<=time()) throw SifException::conflict('UC130 launch intent expired');
                    $pending[]=['intent'=>$intent,'snapshot'=>$snapshot,'expires_epoch'=>$expiry,
                        'consent_expires_epoch'=>strtotime($consent['expires_at'])];
                }
                if(count($pending)>1 || (!$pending&&!$confirmed)) throw SifException::conflict('UC130 launch requires one exact existing owner intent');
                if($pending) $results[]=$pending[0];
            }
            Uc130CourseCheckoutContext::assertGrant($grant,$this->secret);
            foreach($owned as $db) $db->commit();
            return $results;
        } catch(\Throwable $error) {
            foreach(array_reverse($owned) as $db) if($db->inTransaction()) $db->rollBack();
            throw $error;
        } finally {
            if((int)$this->query($sif,'SELECT RELEASE_LOCK(?)',[$admission])->fetchColumn()!==1) {
                throw SifException::unavailable('UC130 economic admission release is uncertain');
            }
        }
    }

    private function seal(array $claims): string
    {
        $iv=random_bytes(12); $tag='';
        $cipher=openssl_encrypt(json_encode($claims,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES),
            'aes-256-gcm',hash('sha256','UC130-CHECKOUT-LAUNCH-V1\0'.$this->secret,true),OPENSSL_RAW_DATA,
            $iv,$tag,$this->payBaseUrl,16);
        if($cipher===false) throw SifException::unavailable('UC130 checkout capability encryption unavailable');
        return rtrim(strtr(base64_encode($iv.$tag.$cipher),'+/','-_'),'=');
    }
    private function open(string $token): array
    {
        if(strlen($token)>16000 || !preg_match('/^[A-Za-z0-9_-]{64,16000}$/D',$token)) throw SifException::unauthorized('UC130 checkout capability is invalid');
        $bytes=base64_decode(strtr($token,'-_','+/'),true);
        if($bytes===false || strlen($bytes)<29) throw SifException::unauthorized('UC130 checkout capability is invalid');
        $plain=openssl_decrypt(substr($bytes,28),'aes-256-gcm',hash('sha256','UC130-CHECKOUT-LAUNCH-V1\0'.$this->secret,true),
            OPENSSL_RAW_DATA,substr($bytes,0,12),substr($bytes,12,16),$this->payBaseUrl);
        if($plain===false) throw SifException::unauthorized('UC130 checkout capability is invalid');
        $claims=$this->decode($plain);
        if(($claims['contract']??null)!=='UC130-CHECKOUT-LAUNCH-V1' || !is_array($claims['grant']??null)
            || !is_int($claims['expires_at']??null) || $claims['expires_at']<=time() || $claims['expires_at']>time()+300
            || !is_string($claims['uuid_intent']??null) || !preg_match('/^[a-f0-9-]{36}$/D',$claims['uuid_intent'])
            || !is_string($claims['owner_proof_hash']??null) || !preg_match('/^[a-f0-9]{64}$/D',$claims['owner_proof_hash'])
            || $claims['expires_at']>($claims['grant']['expires_at']??0)) {
            throw SifException::conflict('UC130 checkout capability expired or has invalid scope');
        }
        return $claims;
    }
    /** Snapshot and literal bank identity are sealed together; lifecycle status is not. */
    private function ownerProofHash(array $row): string
    {
        $intent=$row['intent']; $terms=[];
        foreach(['UUID_INTENT','DS_ORDER','IDPAG','SOURCE_TYPE','SOURCE_ID','EXPECTED_AMOUNT','CURRENCY','TERMINAL','EXPIRES_AT'] as $key) {
            if(!array_key_exists($key,$intent)||(!is_string($intent[$key])&&!is_int($intent[$key]))) {
                throw SifException::conflict('UC130 checkout owner bank proof is incomplete');
            }
            $terms[$key]=(string)$intent[$key];
        }
        return Uc130CourseCheckoutContext::hash(['snapshot'=>$row['snapshot'],'bank_terms'=>$terms]);
    }
    /** Reuse the owner's frozen fractional flag, including a final full-balance fraction. */
    private function frozenPaymentTerms(array $intent,array $snapshot): array
    {
        $cents=$this->cents($intent['EXPECTED_AMOUNT']??null);
        $payment=$snapshot['payment']??null; $checkout=$snapshot['uc130_checkout']??null;
        if(!is_array($payment)||!is_array($checkout)||$cents<1
            || !is_int($checkout['requested_cents']??null)||$checkout['requested_cents']!==$cents
            || $this->cents($payment['amount']??null)!==$cents
            || !is_bool($payment['fractional']??null)
            || (string)($payment['idpag']??'')!==(string)($intent['IDPAG']??'')) {
            throw SifException::conflict('UC130 checkout amount or fraction does not match its frozen owner payment');
        }
        return [$cents,$payment['fractional']];
    }
    private function cents(mixed $amount): int
    {
        if(!is_string($amount) || !preg_match('/^([0-9]{1,10})\.([0-9]{2})$/D',$amount,$m)) throw SifException::conflict('UC130 owner amount is not exact cents');
        return (int)$m[1]*100+(int)$m[2];
    }
    private function utcEpoch(string $date): int
    {
        $parsed=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$date,new \DateTimeZone('UTC'));
        if(!$parsed || $parsed->format('Y-m-d H:i:s')!==$date) throw SifException::conflict('UC130 owner expiry is invalid');
        return $parsed->getTimestamp();
    }
    private function decode(string $json): array
    {
        try {$value=json_decode($json,true,64,JSON_THROW_ON_ERROR);} catch(\JsonException) {throw SifException::conflict('UC130 immutable owner metadata is corrupt');}
        if(!is_array($value)) throw SifException::conflict('UC130 immutable owner metadata is invalid');
        return $value;
    }
    private function query(\PDO $db,string $sql,array $args): \PDOStatement { $q=$db->prepare($sql); $q->execute($args); return $q; }
}
