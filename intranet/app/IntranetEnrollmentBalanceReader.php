<?php
declare(strict_types=1);

/** Informational per-enrollment amounts, never a fiscal debt or transfer order. */
final class IntranetEnrollmentBalanceReader
{
    public static function validIds(mixed $ids):bool
    {
        if (!is_array($ids)||!array_is_list($ids)||$ids===[]||count($ids)>40) return false;
        foreach ($ids as $id) if (!is_int($id)||$id<1||$id>2147483647) return false;
        return count(array_unique($ids))===count($ids);
    }

    /** Already-authorized WEB registration projection. Never infers a
     * historical receipt or releases funds when the PAY reader is down. */
    public static function webProjection(array $row):array
    {
        $id=(int)($row['ID']??0);
        $empty=['id'=>$id,'status'=>'REVIEW','total_cents'=>null,'paid_cents'=>null,'pending_cents'=>null];
        if (in_array($row['GIFT']??null,[1,'1'],true)) return array_replace($empty,['status'=>'NOT_APPLICABLE']);
        if (!in_array($row['INSC CURS']??null,['0','1','M',0,1],true)
            ||!in_array($row['TIPUS_INSC']??null,[null,'','I','P','G'],true)
            ||!in_array($row['GIFT']??null,[0,'0'],true)) return $empty;
        $amount=static function(mixed $v):?int {
            if ((!is_int($v)&&!is_string($v))||preg_match('/^(0|[1-9][0-9]{0,9})(?:\.([0-9]{1,2}))?$/D',(string)$v,$m)!==1) return null;
            return (int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
        };
        $total=$amount($row['A_PAGAR']??null);$paid=$amount($row['PAGAMENT']??null);
        if ($total===null||$paid===null) return $empty;
        return ['id'=>$id,'status'=>'WEB_ONLY','total_cents'=>$total,'paid_cents'=>$paid,'pending_cents'=>max(0,$total-$paid)];
    }

    private static function webRows(array $ids,string $dni):array
    {
        require_once __DIR__.'/ConnexioWeb.php';
        require_once __DIR__.'/IntranetStudentIdentityEditor.php';
        $web=new ConnexioWeb();
        $web->connectarBD();
        try {
            $rows=IntranetStudentIdentityEditor::rows($web->connexio,
                "SELECT i.ID,i.DNI,i.IDPAG,i.TIPUS_INSC,i.TIPUS_DESC,i.VALID_DESC,i.`INSC CURS`,i.A_PAGAR,i.PAGAMENT,
                 CASE WHEN i.TIPUS_INSC='R' OR EXISTS (
                    SELECT 1 FROM regal g JOIN inscripcions r ON r.ID=g.USAT WHERE r.ID=i.ID OR (i.IDPAG>0 AND r.IDPAG=i.IDPAG)
                 ) OR (i.TIPUS_INSC='I' AND i.OBSERVACIONS LIKE '%CURS REGAL%'
                    AND TRIM(COALESCE(i.pag_observacions,''))<>'') THEN 1 ELSE 0 END AS GIFT
                 FROM inscripcions i WHERE i.ID IN (".implode(',',array_fill(0,count($ids),'?')).") AND BINARY i.DNI=BINARY ? ORDER BY i.ID",
                str_repeat('i',count($ids)).'s',array_merge($ids,[$dni]));
            $actual=array_map('intval',array_column($rows,'ID'));
            sort($actual);sort($ids);
            if ($actual!==$ids) throw new RuntimeException('Ha canviat la matrícula o l’alumne.',409);
            return $rows;
        } finally { if ($web->connexio instanceof mysqli) $web->desconectarBD(); }
    }

    public static function webOnly(array $rows):array
    {
        return ['ok'=>true,'read_only'=>true,'coverage'=>'SELECTED_ENROLLMENT_BALANCES',
            'rows'=>array_map([self::class,'webProjection'],$rows)];
    }

    /** Do not turn explicit authorization/identity denial into a fallback. */
    public static function transportUnavailable(int $code):bool
    {
        return in_array($code,[0,500,502,503,504],true);
    }

    public static function row(array $row,int $id,array $statuses=['WEB_ONLY','RECEIPTS_MATCHED','REVIEW','NOT_APPLICABLE']):array
    {
        $status=$row['status']??null;
        if (($row['id']??null)!==$id||!in_array($status,$statuses,true))
            throw new UnexpectedValueException('Invalid enrollment balance scope');
        $out=['id'=>$id,'status'=>$status];
        foreach (['total_cents','paid_cents','pending_cents'] as $key) {
            if (!array_key_exists($key,$row)) throw new UnexpectedValueException('Incomplete enrollment balance');
            $value=$row[$key];
            if (in_array($status,['REVIEW','NOT_APPLICABLE'],true)?$value!==null:
                (!is_int($value)||$value<0||$value>999999999999))
                throw new UnexpectedValueException('Invalid enrollment balance amount');
            $out[$key]=$value;
        }
        if ($out['pending_cents']!==null&&$out['pending_cents']!==max(0,$out['total_cents']-$out['paid_cents']))
            throw new UnexpectedValueException('Inconsistent enrollment balance');
        return $out;
    }

    public static function project(array $response,array $ids):array
    {
        if (($response['ok']??null)!==true||($response['read_only']??null)!==true
            ||($response['coverage']??null)!=='SELECTED_ENROLLMENT_BALANCES'
            ||!is_array($response['rows']??null)||!array_is_list($response['rows'])
            ||count($response['rows'])!==count($ids)) throw new UnexpectedValueException('Invalid enrollment balances');
        $seen=[];$rows=[];
        foreach ($response['rows'] as $row) {
            $id=is_array($row)?($row['id']??null):null;
            if (!is_int($id)||!in_array($id,$ids,true)||isset($seen[$id])) throw new UnexpectedValueException('Invalid enrollment balances scope');
            $seen[$id]=true;$rows[]=self::row($row,$id);
        }
        return ['ok'=>true,'read_only'=>true,'coverage'=>'SELECTED_ENROLLMENT_BALANCES','rows'=>$rows];
    }

    /** The existing selected WEB anchor also establishes whether two
     * visible enrollments share an IDPAG. This is informational only and
     * never proves common ownership or eligibility. IDPAG=0 means no order;
     * it is not a family. No additional member or personal data is exposed. */
    public static function attachPaymentScopes(array $out,array $anchors):array
    {
        $scopes=[];
        foreach ($anchors as $anchor) {
            $id=(int)($anchor['ID']??0);
            $raw=$anchor['IDPAG']??null;
            $scope=(is_int($raw)||is_string($raw))&&preg_match('/^(0|[1-9][0-9]{0,9})$/D',(string)$raw)===1
                &&(int)$raw<=2147483647?(int)$raw:null;
            if ($id<1||array_key_exists($id,$scopes)) throw new UnexpectedValueException('Invalid payment scope anchors');
            $scopes[$id]=$scope;
        }
        foreach ($out['rows'] as &$row) {
            if (!array_key_exists($row['id'],$scopes)) throw new UnexpectedValueException('Missing payment scope anchor');
            $row['payment_scope_id']=$scopes[$row['id']];
        }
        unset($row);
        return $out;
    }

    public static function read(Usuari $user,array $ids,string $dni):array
    {
        if (getenv('SIF_ENV')!=='development'||getenv('SIF_UC042_ECONOMIC_UI_ENABLED')!=='1'
            ||getenv('SIF_STUDENT_ECONOMIC_READ_ENABLED')!=='1') throw new RuntimeException('Consulta econòmica no disponible.',503);
        if (!self::validIds($ids)||trim($dni)===''||strlen($dni)>150) throw new RuntimeException('Consulta invàlida.',422);
        require_once __DIR__.'/SifAuthenticatedActor.php';
        require_once __DIR__.'/SifInternalApiClient.php';
        $before=self::webRows($ids,$dni);
        $webOnly=self::webOnly($before);
        [$actor,$roles]=SifAuthenticatedActor::fromUser($user);
        try {
            $reply=SifInternalApiClient::forStudentConsultation()->viewEnrollmentBalances($actor,$roles,$ids,$dni);
        } catch (RuntimeException $error) {
            if (!self::transportUnavailable((int)$error->getCode())) throw $error;
            $reply=['_http_status'=>503];
        }
        $status=$reply['_http_status']??503;
        if ($status===200) {
            $out=self::project($reply,$ids);
            // SIF and INTRA must describe the same current WEB anchors.
            $expected=array_column($webOnly['rows'],null,'id');
            foreach ($out['rows'] as $row) {
                $base=$expected[$row['id']];
                if ($row['status']==='RECEIPTS_MATCHED') $row['status']='WEB_ONLY';
                if ($row!==$base) throw new RuntimeException('Han canviat els imports de la matrícula.',409);
            }
        } elseif (is_int($status)&&self::transportUnavailable($status)) {
            // Same permitted WEB values as the original payment tab, not
            // an alternative source of fiscal documents or availability.
            error_log('INTRA_STUDENT_BALANCE_READ_WEB_ONLY upstream='.$status);
            $out=$webOnly;
        } else {
            throw new RuntimeException('Consulta dels imports no disponible.',in_array($status,[401,403,409],true)?$status:503);
        }
        if (self::webRows($ids,$dni)!==$before) throw new RuntimeException('Ha canviat la matrícula o l’alumne.',409);
        return self::attachPaymentScopes($out,$before);
    }
}
