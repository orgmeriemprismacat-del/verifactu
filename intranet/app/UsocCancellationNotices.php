<?php
declare(strict_types=1);

require_once __DIR__.'/PendingCourseDelivery.php';
require_once __DIR__.'/MailConfig.php';
require_once __DIR__.'/IntranetCancellationCommand.php';

/** Private hosting storage, outside public/. SIF and WEB receipts remain authoritative. */
final class UsocCancellationNotices
{
    private static function path(string $actor,string $key):string
    {
        $base=dirname(__DIR__).'/private';
        $env=getenv('SIF_ENV');
        $root=realpath($_SERVER['DOCUMENT_ROOT']??'');
        if (!in_array($env,['development','preproduction','test'],true) || $actor===''
            || $root===false || str_starts_with($base.'/',rtrim($root,'/').'/'))
            throw new RuntimeException('Invalid cancellation storage',503);
        $dir=$base.'/uc013-'.$env;
        foreach ([$base,$dir] as $path) {
            if (!is_dir($path) && !@mkdir($path,0700) && !is_dir($path)) throw new RuntimeException('Cancellation storage unavailable',503);
            clearstatcache(true,$path);
            if (realpath($path)!==$path) throw new RuntimeException('Invalid storage path',503);
        }
        return $dir.'/'.hash('sha256',$actor."\0".$key);
    }

    private static function save(string $path,array $data):void
    {
        $tmp=$path.'.'.bin2hex(random_bytes(12));
        $raw=json_encode($data,JSON_THROW_ON_ERROR);
        try {
            if (file_put_contents($tmp,$raw)!==strlen($raw) || !chmod($tmp,0600) || !rename($tmp,$path))
                throw new RuntimeException('Cannot persist cancellation',503);
        } finally { if (is_file($tmp)) unlink($tmp); }
    }

    public static function remember(string $actor,int $id,int $pay,string $request):void
    {
        self::save(self::path($actor,"source/$id/$pay"),['request'=>$request]);
    }

    public static function reference(string $actor,int $id,int $pay):string
    {
        $file=self::path($actor,"source/$id/$pay");
        return is_file($file)?UsocInput::requestId(json_decode(file_get_contents($file),true,8,JSON_THROW_ON_ERROR)['request']):'';
    }

    public static function read(string $actor,string $request):?array
    {
        $file=self::path($actor,'plan/'.$request);
        return is_file($file)?json_decode(file_get_contents($file),true,16,JSON_THROW_ON_ERROR):null;
    }

    public static function targets(string $student,?string $tutor,bool $skip):array
    {
        $archive='resguard.secretaria@formacio.prisma.cat';
        $out=['RESGUARD'=>$archive,'INSCRIPCIONS'=>'inscripcions@formacio.prisma.cat'];
        if (!$skip) $out['ALUMNE']=$student;
        if ($tutor!==null) $out+=['TUTOR'=>$tutor,'RESGUARD_TUTOR'=>$archive];
        foreach ($out as $email) if (!filter_var($email,FILTER_VALIDATE_EMAIL))
            throw new RuntimeException('Cal verificar els destinataris de la baixa.',409);
        return $out;
    }

    /** Called under the WEB enrollment lock, before the first campus write. */
    public static function freeze(PDO $web,array $source,Usuari $user,string $actor,string $request,string $reason,bool $skip):void
    {
        $saved=self::read($actor,$request);
        if ($saved!==null) {
            if ($saved['id']!==(int)$source['ID'] || $saved['pay']!==(int)$source['IDPAG']
                || $saved['reason']!==$reason || $saved['skip']!==$skip)
                throw new RuntimeException('Recupera el motiu i els avisos originals.',409);
            return;
        }
        $q=$web->prepare('SELECT NOM,COGNOMS,CORREU FROM inscripcions WHERE ID=? AND IDPAG=?');
        $q->execute([$source['ID'],$source['IDPAG']]);
        $person=$q->fetch(PDO::FETCH_ASSOC);
        if (!$person) throw new RuntimeException('Cal verificar la matrícula.',409);
        $source+=$person+['state'=>$source['INSC CURS']];
        $context=IntranetCancellationCommand::specialistNoticeContext($web,$source,$user);
        $mail=$context['mail']+$person+['Grup'=>$source['Grup']];
        $tutor=IntranetCancellationCommand::tutorAddress($web,$source,$context['notices']['tutor_hash']);
        $targets=self::targets(trim($person['CORREU']),$tutor,$skip);
        foreach (array_keys($targets) as $target) IntranetCancellationModal::specialistMessage($mail,str_ends_with($target,'TUTOR'));
        self::save(self::path($actor,'plan/'.$request),['id'=>(int)$source['ID'],'pay'=>(int)$source['IDPAG'],
            'reason'=>$reason,'skip'=>$skip,'mail'=>$mail,'targets'=>$targets]);
    }

    /** Only after fresh SIF ownership and WEB COMPLETE verification. */
    public static function deliver(string $actor,string $request,int $id,int $pay):array
    {
        $plan=self::read($actor,$request);
        if (!$plan || $plan['id']!==$id || $plan['pay']!==$pay) throw new RuntimeException('Cal revisar els avisos.',409);
        $result=[];
        foreach ($plan['targets'] as $target=>$email) {
            $file=self::path($actor,'delivery/'.$request.'/'.$target);
            $result[$target]=PendingCourseDelivery::once($file,static function()use($plan,$email,$target){
                $channel=PendingCourseDelivery::channel();
                if ($channel==='') return 'blocked';
                $qa=$channel==='qa'?MailConfig::tpvIncidentQaRecipient():null;
                if ($channel==='qa'&&!$qa) return 'blocked';
                $message=IntranetCancellationModal::specialistMessage($plan['mail'],str_ends_with($target,'TUTOR'));
                return MailConfig::sendUsocCancellation($message,$email,$qa);
            });
        }
        return $result;
    }
}
