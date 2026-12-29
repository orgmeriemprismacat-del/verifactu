<?php
declare(strict_types=1);

/** Consume #2179 only when deployed. Never expose a raw HTML fragment or SIF response. */
final class IntranetCourseChangeTerms
{
    /** Partial positive observations are displayable; absence needs all four selectors. */
    public static function status(array $methods): string
    {
        if (array_keys($methods)!==['TPV','Transferència','Manual','Compensació']
            || array_diff($methods,['MATCH','NO_MATCH','REVIEW','UNAVAILABLE'])) return 'UNAVAILABLE';
        if (in_array('REVIEW',$methods,true)) return 'REVIEW';
        if (in_array('UNAVAILABLE',$methods,true)) return 'UNAVAILABLE';
        return in_array('MATCH',$methods,true)?'MATCH':'NO_MATCH';
    }

    public static function evidence(Usuari $user,int $id,?array &$methods=null): string
    {
        $methods=null;
        try {
            require_once __DIR__.'/SifInternalApiClient.php';
            [$actor,$roles]=SifAuthenticatedActor::fromUser($user);
            $methods=SifInternalApiClient::forStudentConsultation('STUDENT_READ',30)
                ->readCourseChangePaymentMethods($actor,$roles,$id);
            return self::status($methods);
        } catch (Throwable $error) {
            error_log('INTRA_UC071_METHODS code='.(int)$error->getCode());
            return 'UNAVAILABLE';
        }
    }

    public static function attach(Usuari $user,array &$source,string $dni): void
    {
        $id=$source['id'];
        $methods=null;
        $status=self::evidence($user,$id,$methods);
        $source['payment_attribution']=$status;
        if ($methods!==null) $source['payment_methods']=$methods;
        // A proven positive observed method remains positive even if another
        // selector is unavailable. Never certify zero money from a partial response.
        if (isset($source['charge_check'])&&($status==='MATCH'||in_array('MATCH',$methods??[],true)))
            $source['charge_check']='ATTRIBUTED_PAYMENT';
        if ($source['kind']!=='I') return;
        // A guarded or unavailable history is not an empty history. Preserve
        // the original FULL attribution, edit ACL and cutover prerequisites.
        $source['terms_history']=null;
        if (!in_array($status,['MATCH','NO_MATCH'],true)
            || getenv('INTRA_COURSE_TERMS_DEV')!=='1' || !is_file(__DIR__.'/IntranetCourseTermsHistory.php')) return;
        try {
            IntranetStudentConsultationAccess::requireEditPermission($user);
            require_once __DIR__.'/IntranetCourseTermsHistory.php';
            require_once __DIR__.'/ConnexioWeb.php';
            $web=new ConnexioWeb();
            $web->connectarBD();
            try {
                $history=IntranetCourseTermsHistory::readItems($web,$id,$dni);
                $source['terms_history']=$history['items'];
                $source['terms_history_limited']=$history['limited'];
                $source['terms_history_review']=$history['unmatched'];
            } finally { $web->desconectarBD(); }
        } catch (Throwable $e) {
            error_log('INTRA_UC071_TERMS '.get_class($e).($e instanceof mysqli_sql_exception?' mysql_errno='.(int)$e->getCode():''));
            $source['terms_history']=null;
        }
    }

    public static function items(string $html): ?array
    {
        if ($html==='') return [];
        if (!preg_match_all('~<li>([^<>]+)</li>~u',$html,$matches) || count($matches[1])>50
            || count($matches[1])!==substr_count($html,'<li>')) return null;
        return array_map(static fn(string $item):string=>html_entity_decode($item,ENT_QUOTES|ENT_HTML5,'UTF-8'),$matches[1]);
    }
}
