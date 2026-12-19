<?php
declare(strict_types=1);

/** Read only after FULL scope, no attribution warning and the current editor ACL. */
final class IntranetCourseTermsHistory
{
    private const MAIL = [
        'NONE'=>'Sense correu', 'PENDING'=>'Correu en cua',
        'REVIEW'=>'Correu en revisió. No el tornis a enviar.',
        'SENT'=>'Correu acceptat pel transport',
    ];

    public static function read(LegacyConnexioWeb $web,int $id,string $dni): string
    {
        try {
            $stmt=$web->prepare("SELECT t.created_at,t.command_json,t.result_json,t.mail_state,
                i.DNI,c.NOM_CURS,i.ANY,i.MES,i.CURS
                FROM inscripcions i JOIN intra_course_terms t ON t.enrollment_id=i.ID AND t.idpag=i.IDPAG
                JOIN curs c ON c.ANY=i.ANY AND c.MES=i.MES AND c.CURS=i.CURS
                WHERE i.ID=? AND BINARY i.DNI=BINARY ? AND i.TIPUS_INSC='I'
                ORDER BY t.created_at DESC,t.request_key DESC LIMIT 5");
            if (!$stmt instanceof mysqli_stmt) throw new RuntimeException();
            try {
                if (!$stmt->bind_param('is',$id,$dni) || !$stmt->execute()
                    || !$stmt->bind_result($date,$command,$result,$mail,$owner,$title,$year,$month,$course)) {
                    throw new RuntimeException();
                }
                $items='';
                while (($next=$stmt->fetch())===true) {
                    $identity=hash('sha256',json_encode([$owner,$title,(string)$year,(string)$month,(string)$course],JSON_THROW_ON_ERROR));
                    $items.=self::item($date,json_decode($command,true,8,JSON_THROW_ON_ERROR),
                        json_decode($result,true,8,JSON_THROW_ON_ERROR),$mail,$identity);
                }
                if ($next!==null) throw new RuntimeException();
                return $items===''?'':'<details class="w-100 text-start mb-2"><summary>Últimes gestions de pagament</summary><ol>'
                    .$items.'</ol></details>';
            } finally { $stmt->close(); }
        } catch (Throwable $e) {
            error_log('INTRA_TERMS_HISTORY '.get_class($e));
            return '<p class="small">Historial de gestions temporalment no disponible.</p>';
        }
    }

    public static function item(string $date,array $cmd,array $result,string $mail,string $identity): string
    {
        if (($result['identity']??null)!==$identity) return '';
        if (!isset(self::MAIL[$mail]) || !is_int($cmd['old_price']??null) || !is_int($result['price']??null)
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
        $parts[]=self::MAIL[$mail];
        return '<li>'.htmlspecialchars(implode(' · ',$parts),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</li>';
    }
}
