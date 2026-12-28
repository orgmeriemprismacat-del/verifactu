<?php
declare(strict_types=1);
require_once __DIR__.'/ConnexioIntranet.php';

/** Read only after FULL scope, no attribution warning and the current editor ACL. */
final class IntranetCourseTermsHistory
{
    private const MAIL = [
        'NONE'=>'Sense correu', 'PENDING'=>'Correu en cua',
        'REVIEW'=>'Correu en revisió. No el tornis a enviar.',
        'SENT'=>'Correu acceptat pel transport',
    ];

    /** The selected WEB identity and IDPAG must agree before/after the INTRA read. */
    private static function anchor(LegacyConnexioWeb|ConnexioWeb $web,int $id,string $dni): array
    {
        $prepare=$web instanceof ConnexioWeb ? $web->prepareIndependent(...) : $web->prepare(...);
        $s=$prepare("SELECT i.IDPAG,i.DNI,c.NOM_CURS,i.ANY,i.MES,i.CURS
            FROM inscripcions i JOIN curs c ON c.ANY=i.ANY AND c.MES=i.MES AND c.CURS=i.CURS
            WHERE i.ID=? AND BINARY i.DNI=BINARY ? AND i.TIPUS_INSC='I' LIMIT 2");
        if (!$s instanceof mysqli_stmt) throw new RuntimeException();
        try {
            if (!$s->bind_param('is',$id,$dni)||!$s->execute()||!$s->store_result()||$s->num_rows!==1
                ||!$s->bind_result($idpag,$owner,$title,$year,$month,$course)||$s->fetch()!==true
                ||(int)$idpag<1||$owner!==$dni) throw new RuntimeException();
            return [(int)$idpag,$owner,$title,(string)$year,(string)$month,(string)$course];
        } finally {$s->close();}
    }
    /** The historical WEB source must be reconciled/archived before INTRA
     * history is advertised as the complete current journal. */
    private static function assertCutover(LegacyConnexioWeb|ConnexioWeb $web):void
    {
        $prepare=$web instanceof ConnexioWeb ? $web->prepareIndependent(...) : $web->prepare(...);
        $stmt=$prepare("SELECT COUNT(*) FROM information_schema.tables
            WHERE table_schema='web_dev' AND table_name='intra_course_terms'");
        if (!$stmt instanceof mysqli_stmt) throw new RuntimeException();
        try {
            if (!$stmt->execute()||!$stmt->bind_result($count)||$stmt->fetch()!==true||(int)$count!==0)
                throw new RuntimeException();
        } finally {$stmt->close();}
    }

    public static function read(LegacyConnexioWeb|ConnexioWeb $web,int $id,string $dni): string
    {
        try {
            $history=self::readItems($web,$id,$dni);
            $items=implode('',array_map(static fn(string $item):string=>'<li>'.
                htmlspecialchars($item,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</li>',$history['items']));
            return $items===''?'':'<details class="w-100 text-start mb-2"><summary>Historial de condicions de pagament i recordatoris</summary><ol>'
                .$items.'</ol>'.($history['limited']?'<p class="small">Consulta limitada als 50 registres més recents.</p>':'').'</details>';
        } catch(Throwable $e) {
            error_log('INTRA_TERMS_HISTORY '.get_class($e).($e instanceof mysqli_sql_exception?' mysql_errno='.(int)$e->getCode():''));
            // This history is optional; missing schema must not block payment data.
            return '<p class="small">Historial de gestions temporalment no disponible.</p>';
        }
    }

    /** Same owner, cutover and before/after anchor checks; typed data for UC071. */
    public static function readItems(LegacyConnexioWeb|ConnexioWeb $web,int $id,string $dni): array
    {
        $intra=null;
        try {
            if (getenv('SIF_ENV')==='development') self::assertCutover($web);
            $anchor=self::anchor($web,$id,$dni);
            [$idpag,$owner,$title,$year,$month,$course]=$anchor;
            $identity=hash('sha256',json_encode([$owner,$title,$year,$month,$course],JSON_THROW_ON_ERROR));
            $intra=new ConnexioIntranet();$intra->connectarBD();
            $stmt=$intra->prepareIndependent("SELECT created_at,command_json,result_json,mail_state,actor
                FROM intra_course_terms WHERE enrollment_id=? AND idpag=?
                ORDER BY created_at DESC,request_key DESC LIMIT 51");
            try {
                if (!$stmt->bind_param('ii',$id,$idpag)||!$stmt->execute()
                    ||!$stmt->bind_result($date,$command,$result,$mail,$actor)) throw new RuntimeException();
                $items=[];$rows=0;$limited=false;$unmatched=false;
                while (($next=$stmt->fetch())===true) {
                    if (++$rows>50) {$limited=true;continue;}
                    $item=self::itemText($date,json_decode($command,true,8,JSON_THROW_ON_ERROR),
                        json_decode($result,true,8,JSON_THROW_ON_ERROR),$mail,$identity,(string)$actor);
                    if ($item===null) $unmatched=true;
                    else $items[]=$item;
                }
                if ($next!==null || self::anchor($web,$id,$dni)!==$anchor) throw new RuntimeException();
                if (getenv('SIF_ENV')==='development') self::assertCutover($web);
                return ['items'=>$items,'limited'=>$limited,'unmatched'=>$unmatched];
            } finally {$stmt->close();}
        } finally {if ($intra!==null) $intra->desconectarBD();}
    }

    public static function item(string $date,array $cmd,array $result,string $mail,string $identity,string $actor=''): string
    {
        $item=self::itemText($date,$cmd,$result,$mail,$identity,$actor);
        return $item===null?'':'<li>'.htmlspecialchars($item,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</li>';
    }

    private static function itemText(string $date,array $cmd,array $result,string $mail,string $identity,string $actor): ?string
    {
        if (($result['identity']??null)!==$identity) return null;
        if (!isset(self::MAIL[$mail]) || !is_int($cmd['old_price']??null) || !is_int($result['price']??null)
            || $cmd['old_price']<0 || $result['price']<0
            || !is_bool($cmd['old_partial']??null) || !is_bool($result['partial']??null)
            || !is_string($cmd['reason']??null)) throw new UnexpectedValueException();
        $parts=[$date];
        $amount=static fn(int $n):string=>sprintf('%d,%02d €',intdiv($n,100),$n%100);
        if ($cmd['old_price']!==$result['price']) {
            $parts[]=$amount($cmd['old_price']).' → '.$amount($result['price']);
        }
        if ($cmd['old_partial']!==$result['partial']) {
            $parts[]=$result['partial']?'Canvi a fraccionat':'Canvi a pagament únic';
        }
        if (count($parts)>1) $parts[]='Motiu · '.trim($cmd['reason']);
        if (($cmd['reminder']??false)===true && ($cmd['send']??false)===true) $parts[]='Recordatori de pagament';
        elseif (($cmd['send']??false)===true) $parts[]='Enviament de correu';
        if (trim($actor)!=='') $parts[]='Gestor · '.$actor;
        $parts[]=self::MAIL[$mail];
        return implode(' · ',$parts);
    }
}

