<?php
declare(strict_types=1);

require_once __DIR__.'/IntranetPaymentLinkAuthorization.php';
require_once __DIR__.'/IntranetPaymentLinkCsrf.php';
require_once __DIR__.'/SifInternalApiClient.php';

/** UC-006/FAC-021. Invitation lifecycle only; no payer or money mutation. */
final class GroupedPaymentInvitationAdmin
{
    public function __construct(private ?SifInternalApiClient $client=null) {}

    private static function decimal(mixed $value,bool $allowZero=false): int
    {
        // IDs stay canonical decimal strings in the browser, including values
        // above JS's safe integer boundary. Only PHP/SIF converts to integers.
        if (!is_string($value)||!preg_match('/^(0|[1-9][0-9]{0,18})$/D',$value)
            || (string)(int)$value!==$value || (!$allowZero && (int)$value<1))
            throw new RuntimeException('Identificador o versió no vàlids',422);
        return (int)$value;
    }

    /** Parse ONLY the grouped command shape at the existing CSRF boundary. */
    public static function request(array $data): array
    {
        $action=$data['command']??null;
        $source=$data['source']??null;
        if (($data['action']??null)!=='grouped_invitation'
            || !in_array($source,['PACK','GRUP'],true)
            || !in_array($action,['READ','ROTATE','REVOKE'],true)
            || array_diff(array_keys($data),['action','command','source','idpag','expected_version','confirmed',
                IntranetPaymentLinkCsrf::BODY_KEY])!==[])
            throw new RuntimeException('Acció d’enllaç no vàlida',422);
        $request=['source'=>$source,'idpag'=>self::decimal($data['idpag']??null),'action'=>$action];
        if ($action==='READ') {
            if (array_key_exists('expected_version',$data) || array_key_exists('confirmed',$data))
                throw new RuntimeException('La consulta no admet cap modificació',422);
        } else {
            if (($data['confirmed']??null)!==true) throw new RuntimeException('Cal confirmar l’operació',422);
            $request['expected_version']=self::decimal($data['expected_version']??null,true);
        }
        return $request;
    }

    /** Validate the exact SIF response before returning a capability to the operator. */
    public static function response(array $request,array $response): array
    {
        $http=$response['_http_status']??null;
        if ($http===409) throw new RuntimeException('La invitació ha canviat o l’IDPAG no és vàlid. Torna a consultar l’estat.',409);
        if ($http===401||$http===403) throw new RuntimeException('Operació d’enllaç no autoritzada',403);
        if ($http!==200||($response['ok']??null)!==true||!is_array($response['result']??null))
            throw new RuntimeException('Resultat d’enllaç no confirmat. Consulta l’estat abans de repetir.',503);
        $r=$response['result']; $status=$r['status']??null;
        if (($r['source']??null)!==$request['source'] || ($r['idpag']??null)!==$request['idpag']
            || !is_int($r['version']??null)||$r['version']<0
            || !in_array($status,['INITIAL','ROTATED','REVOKED','STALE_CONTACT','EXPIRED','UNAVAILABLE'],true)
            || !is_bool($r['can_rotate']??null)||!is_bool($r['can_revoke']??null)
            || ($status==='INITIAL'&&$r['version']!==0) || ($status==='ROTATED'&&$r['version']<1)
            || ($request['action']==='REVOKE'&&($status!=='REVOKED'||$r['version']<$request['expected_version']))
            || ($request['action']==='ROTATE'&&$r['version']<=$request['expected_version']))
            throw new RuntimeException('Identitat de la invitació no confirmada',503);
        $url=$r['url']??null; $expires=$r['expires_at']??null;
        if ($status==='ROTATED') {
            $permanent=is_string($url)&&str_starts_with($url,'https://pay-dev.prisma.cat/pagaments/gp5.');
            $prefix='https://pay-dev.prisma.cat/pagaments/'.($permanent?'gp5.':'gp4.').$request['source'].'.'.$r['version'].'.';
            if (!is_string($url)||strlen($url)>2048||!str_starts_with($url,$prefix)
                || !preg_match('/^[A-Za-z0-9_-]+$/D',substr($url,strlen($prefix)))
                || ($permanent ? $expires!==null : (!is_string($expires)||($time=strtotime($expires))===false||$time<=time())))
                throw new RuntimeException('Enllaç o caducitat no confirmats',503);
        } elseif ($url!==null||$expires!==null) {
            throw new RuntimeException('Resposta d’enllaç inconsistent',503);
        }
        // Never forward unknown fields (contact, token proof, fiscal data).
        return ['source'=>$r['source'],'idpag'=>(string)$r['idpag'],'version'=>(string)$r['version'],
            'status'=>$status,'url'=>$url,'expires_at'=>$expires,
            'can_rotate'=>$r['can_rotate'],'can_revoke'=>$r['can_revoke']];
    }

    public function execute(object $user,array $request): array
    {
        [$actor]=SifAuthenticatedActor::fromUser($user);
        $roles=IntranetPaymentLinkAuthorization::signedRolesFor($user);
        return self::response($request,($this->client??new SifInternalApiClient())
            ->manageGroupedPaymentInvitation($actor,$roles,$request));
    }
}
