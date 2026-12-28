<?php
declare(strict_types=1);

/** Consume #2179 only when deployed. Never expose a raw HTML fragment or SIF response. */
final class IntranetCourseChangeTerms
{
    public static function evidence(Usuari $user,int $id): ?string
    {
        $reader=__DIR__.'/IntranetEnrollmentPaymentReader.php';
        if (!is_file($reader)) return null;
        try {
            require_once $reader;
            require_once __DIR__.'/SifInternalApiClient.php';
            [$actor,$roles]=SifAuthenticatedActor::fromUser($user);
            $client=SifInternalApiClient::forStudentConsultation();
            $e=IntranetEnrollmentPaymentReader::methodEvidence($id,
                static fn(string $method):array=>$client->searchEnrollmentPaymentMethods($actor,$roles,$method,0,[$id],true));
            if (($e['review']??null)!==[] || !is_array($e['matched']??null)) return 'REVIEW';
            return $e['matched']===[]?'NO_MATCH':'MATCH';
        } catch (Throwable $error) {
            // The shared client stores the last scoped method lookup only.
            $failure=isset($client)&&method_exists($client,'cancellationLookupFailure')
                ?$client->cancellationLookupFailure():null;
            $ref=$failure['reference']??'';
            error_log('INTRA_UC071_METHODS code='.(int)$error->getCode().' http='.(int)($failure['status']??0)
                .' ref='.(is_string($ref)&&preg_match('/^[a-f0-9]{16}$/D',$ref)?$ref:'-'));
            return 'UNAVAILABLE';
        }
    }

    public static function attach(Usuari $user,array &$source,string $dni): void
    {
        $id=$source['id'];
        $status=self::evidence($user,$id);
        if ($status===null) return;
        $source['payment_attribution']=$status;
        if ($status==='MATCH' && isset($source['charge_check'])) $source['charge_check']='ATTRIBUTED_PAYMENT';
        if (!in_array($status,['MATCH','NO_MATCH'],true) || $source['kind']!=='I'
            || getenv('INTRA_COURSE_TERMS_DEV')!=='1' || !is_file(__DIR__.'/IntranetCourseTermsHistory.php')) return;
        try {
            IntranetStudentConsultationAccess::requireEditPermission($user);
            require_once __DIR__.'/IntranetCourseTermsHistory.php';
            require_once __DIR__.'/ConnexioWeb.php';
            $web=new ConnexioWeb();
            $web->connectarBD();
            try {
                $source['terms_history']=self::items(IntranetCourseTermsHistory::read($web,$id,$dni));
            } finally { $web->desconectarBD(); }
        } catch (Throwable) { $source['terms_history']=null; }
    }

    public static function items(string $html): ?array
    {
        if ($html==='') return [];
        if (!preg_match_all('~<li>([^<>]+)</li>~u',$html,$matches) || count($matches[1])>5
            || count($matches[1])!==substr_count($html,'<li>')) return null;
        return array_map(static fn(string $item):string=>html_entity_decode($item,ENT_QUOTES|ENT_HTML5,'UTF-8'),$matches[1]);
    }
}
