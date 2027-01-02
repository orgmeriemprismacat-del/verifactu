<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\NotificationOutboxRepository;

/** Private, neutral communication: no participant or other payer amounts,
 * refund promise, operator notes, or fiscal declaration in the outbox. */
final class IndividualSpecialistCancellationNotices
{
    private static function need(bool $ok):void
    {if(!$ok)throw new \DomainException('Specialist cancellation notice requires review');}

    public static function messages(array $a,string $hash):array
    {
        $id=$a['binding']['enrollment_id']??null;$request=$a['request']??null;
        $skip=$a['intent']['skip']??null;$tutor=$a['notice']['notices']['tutor_hash']??null;
        self::need(is_int($id)&&$id>0&&is_string($request)&&preg_match('/^SPECIALIST-[a-f0-9]{32}$/D',$request)===1
            &&is_bool($skip)&&CourseReceiptOwnershipJournal::sha($hash)
            &&hash_equals($hash,hash('sha256',json_encode($a,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)))
            &&array_key_exists('tutor_hash',$a['notice']['notices'])
            &&($tutor===null||CourseReceiptOwnershipJournal::sha($tutor)));
        $archive=hash('sha256','resguard.secretaria@formacio.prisma.cat');
        $targets=['RESGUARD'=>['SECRETARIA',$archive,false],
            'INSCRIPCIONS'=>['SECRETARIA',hash('sha256','inscripcions@formacio.prisma.cat'),false]];
        if(!$skip){
            $email=strtolower(trim($a['identity']['CORREU']??''));
            self::need(filter_var($email,FILTER_VALIDATE_EMAIL)!==false);
            $targets['ALUMNE']=['ALUMNE',hash('sha256',$email),false];
        }
        if($tutor!==null){
            $targets['TUTOR']=['TUTOR',$tutor,true];
            $targets['RESGUARD_TUTOR']=['SECRETARIA',$archive,true];
        }
        $out=[];
        foreach($targets as $target=>[$type,$recipient,$tutorTemplate]){
            $out[$target]=['idempotency_key'=>'NOTIFY|ENROLLMENT_CANCELLATION|'.$request.'|'.$target,
                'template_code'=>$tutorTemplate?'INTRA_SPECIALIST_BAIXA_TUTOR':'INTRA_SPECIALIST_BAIXA_ALUMNE',
                'template_version'=>'v1','recipient_type'=>$type,'recipient_hash'=>$recipient,
                'correlation_id'=>'CANCELLATION|'.$request,
                'payload'=>['enrollment_id'=>$id,'request_id'=>$request,'destination'=>$target,'approval_hash'=>$hash]
                    + (getenv('SIF_ENV')==='preproduction' ? ['environment'=>'preproduction'] : [])];
        }
        return $out;
    }

    public static function enqueue(PDO $db,array $a,string $hash,array $academic):void
    {
        self::need($db->inTransaction()&&TransitionalBusinessRuntime::individualCancellation()
            &&getenv('INTRA_CANCELLATION_2008_PAID')==='1'
            &&in_array($academic['legacy_status']??null,['CANCELLED','ALREADY_CANCELLED'],true)
            &&in_array($academic['moodle_status']??null,['REVOKED','NOT_ENROLLED','NOT_APPLICABLE'],true));
        $messages=self::messages($a,$hash);
        if(isset($messages['ALUMNE']))self::need($messages['ALUMNE']['recipient_hash']===($academic['recipient_hash']??null));
        $outbox=new NotificationOutboxRepository(new UuidGenerator());
        foreach($messages as $m)$outbox->enqueue($db,$m);
    }
}
