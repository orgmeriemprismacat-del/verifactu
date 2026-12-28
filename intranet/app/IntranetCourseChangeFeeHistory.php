<?php
declare(strict_types=1);

/** UC071 commercial history only. No funds, invoices, or reservations are
 * created or consumed here. Follow the exact completed enrollment chain,
 * never all enrollments of the same DNI or current tariffs for old fees. */
final class IntranetCourseChangeFeeHistory
{
    public const MAX_CENTS=9999999999;
    private static function check(bool $valid):void
    {
        if (!$valid) throw new RuntimeException('Cal verificar les despeses de gestió anteriors.',409);
    }

    private static function cents(mixed $value):int
    {
        self::check((is_string($value)||is_int($value))
            &&preg_match('/^([0-9]{1,8})(?:\.([0-9]{1,2})0*)?$/D',(string)$value,$m)===1);
        return (int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
    }

    private static function amount(mixed $value):bool
    {
        return is_int($value)&&$value>=0&&$value<=self::MAX_CENTS;
    }

    /** Legacy notes identify the type, not the actual amount charged. */
    public static function hasLegacyFee(?string $notes):bool
    {
        return preg_match('/despeses\s+(?:de\s+)?gesti[oó]/iu',$notes??'')!==0;
    }

    /** Current fee is an increment, not a replacement of prior fees. */
    public static function breakdown(int $prior,int $increment):array
    {
        self::check(self::amount($prior)&&self::amount($increment)&&$prior+$increment<=self::MAX_CENTS);
        return ['fee_prior'=>$prior,'fee_increment'=>$increment,'fee'=>$prior+$increment];
    }

    /**
     * $previous returns every journal row whose target is the requested ID.
     * Rows include independently read old/new IDPAG, DNI, enrollment prices
     * and the immutable operator request. No matching by free text or tariff.
     * A completed old zero-fee request predating this breakdown is supported;
     * a nonzero fee without a breakdown cannot be guessed.
     */
    public static function chain(int $id,int $idpag,int $total,?string $notes,callable $previous):array
    {
        self::check($id>0&&$idpag>0&&self::amount($total));
        $visited=[];$steps=[];
        while (true) {
            self::check(!isset($visited[$id])&&count($visited)<=100);
            $visited[$id]=true;
            $rows=$previous($id);
            self::check(is_array($rows)&&count($rows)<=1);
            if (!$rows) {
                self::check(!self::hasLegacyFee($notes));
                break;
            }
            $r=$rows[0];$origin=(int)($r['source_id']??0);
            $old=(int)($r['old_idpag']??0);
            self::check($origin>0&&$origin!==$id&&$old>0&&$old!==$idpag
                &&(int)($r['target_id']??0)===$id&&(int)($r['new_idpag']??0)===$idpag
                &&(int)($r['source_ok']??0)===1&&(int)($r['target_ok']??0)===1
                &&($r['phase']??null)==='COMPLETE'&&($r['source_state']??null)==='C'
                &&(int)($r['source_idpag']??0)===$old
                &&is_string($r['actor']??null)&&$r['actor']!==''&&$r['actor']===($r['request_actor']??null)
                &&is_string($r['input_hash']??null)&&preg_match('/^[a-f0-9]{64}$/D',$r['input_hash'])===1
                &&self::cents($r['target_price']??null)===$total);
            $input=json_decode((string)($r['reviewed_input']??''),true,16,JSON_THROW_ON_ERROR);
            $a=json_decode((string)($r['reviewed_amounts']??''),true,16,JSON_THROW_ON_ERROR);
            self::check(is_array($input)&&is_array($input['target']??null)&&is_array($input['draft']??null)&&is_array($a));
            $draft=$input['draft'];ksort($draft,SORT_STRING);
            $target=$input['target'];
            self::check(($target['year']??null)===(int)($r['target_year']??0)
                &&($target['month']??null)===($r['target_month']??null)
                &&($target['course']??null)===($r['target_course']??null));
            $canonical=['target'=>['year'=>$target['year'],'month'=>$target['month'],'course'=>$target['course']],'draft'=>$draft];
            $hash=hash('sha256',json_encode(['UC071_REQUEST_V1',$r['actor'],$origin,$old,$canonical],
                JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
            self::check(hash_equals($r['input_hash'],$hash)
                &&self::amount($a['price']??null)&&self::amount($a['fee']??null)
                &&$a['price']===($draft['price']??null)&&$a['fee']===($draft['fee']??null)
                &&$a['price']+$a['fee']===$total);
            $sourceTotal=self::cents($r['source_price']??null);
            self::check(is_array($draft['expected']??null)&&($draft['expected'][2]??null)===$sourceTotal);
            $hasBreakdown=array_key_exists('fee_prior',$a)||array_key_exists('fee_increment',$a);
            if ($hasBreakdown) {
                self::check(self::amount($a['fee_prior']??null)&&self::amount($a['fee_increment']??null)
                    &&$a['fee_prior']+$a['fee_increment']===$a['fee']
                    &&$a['fee_prior']<=$sourceTotal
                    &&self::amount($draft['expected'][1]??null)&&$draft['expected'][1]>=$a['fee_prior']);
                $part=self::breakdown($a['fee_prior'],$a['fee_increment']);
            } else {
                self::check($a['fee']===0);
                $part=self::breakdown(0,0);
            }
            $steps[]=['origin'=>$origin,'destination'=>$id,'input_hash'=>$hash]+$part;
            $notes=$r['origin_notes']??null;
            self::check($notes===null||is_string($notes));
            $id=$origin;$idpag=$old;$total=$sourceTotal;
        }
        // Verify every cumulative subtotal once, from oldest to newest.
        $sum=0;
        foreach (array_reverse($steps) as $step) {
            self::check($step['fee_prior']===$sum);
            $sum=$step['fee'];
        }
        return ['cents'=>$sum,'digest'=>hash('sha256',json_encode(array_reverse($steps),JSON_THROW_ON_ERROR))];
    }

    /** Return only IDs from a fully validated chain. Null means missing
     * journals. Never infer a completed change from a matching DNI alone. */
    public static function predecessors(mysqli $db,int $id,string $dni,mixed $price):?array
    {
        $ids=null;
        self::read($db,$id,$dni,self::cents($price),false,$ids);
        return $ids;
    }

    /** Read the precise WEB DEV journal; missing ledger is not evidence that
     * a legacy marked fee was zero. In other environments never query DEV. */
    public static function read(mysqli $db,int $id,string $dni,int $expectedTotal,bool $lock=false,?array &$predecessors=null):array
    {
        $suffix=$lock?' FOR UPDATE':'';
        $rows=$db->execute_query('SELECT IDPAG,A_PAGAR,OBSERVACIONS FROM inscripcions
            WHERE ID=? AND BINARY DNI=BINARY ? LIMIT 2'.$suffix,[$id,$dni])->fetch_all(MYSQLI_ASSOC);
        self::check(count($rows)===1&&self::cents($rows[0]['A_PAGAR'])===$expectedTotal);
        $source=$rows[0];$idpag=(int)$source['IDPAG'];
        // A non-DEV or not-yet-migrated installation can still quote a fresh
        // enrollment, but cannot infer amounts from old type markers.
        $tables=$db->query("SELECT COUNT(*) FROM information_schema.tables
            WHERE table_schema=DATABASE() AND DATABASE()='web_dev' AND ENGINE='InnoDB'
            AND table_name IN ('intra_course_change_2007','intra_course_change_request_2007')")->fetch_row();
        self::check($tables!==null&&in_array((int)$tables[0],[0,2],true));
        if ((int)$tables[0]===0) {
            self::check(!$lock&&!self::hasLegacyFee($source['OBSERVACIONS']));
            return ['cents'=>0,'digest'=>hash('sha256','[]')];
        }
        $ids=[];
        $result=self::chain($id,$idpag,$expectedTotal,$source['OBSERVACIONS'],
            static function(int $target)use($db,$dni,$suffix,&$ids):array {
                $rows=$db->execute_query('SELECT j.source_id,j.target_id,j.old_idpag,j.new_idpag,j.phase,j.actor,
                    r.actor AS request_actor,r.source_idpag,r.input_hash,r.reviewed_input,r.reviewed_amounts,
                    BINARY s.DNI=BINARY ? AND s.IDPAG=j.old_idpag AS source_ok,
                    BINARY t.DNI=BINARY ? AND t.IDPAG=j.new_idpag AS target_ok,
                    s.`INSC CURS` AS source_state,s.A_PAGAR AS source_price,s.OBSERVACIONS AS origin_notes,
                    t.A_PAGAR AS target_price,t.ANY AS target_year,t.MES AS target_month,t.CURS AS target_course
                    FROM intra_course_change_2007 j
                    LEFT JOIN intra_course_change_request_2007 r ON r.source_id=j.source_id
                    LEFT JOIN inscripcions s ON s.ID=j.source_id
                    LEFT JOIN inscripcions t ON t.ID=j.target_id
                    WHERE j.target_id=? LIMIT 2'.$suffix,[$dni,$dni,$target])->fetch_all(MYSQLI_ASSOC);
                if (count($rows)===1) $ids[]=(int)$rows[0]['source_id'];
                return $rows;
            });
        $predecessors=$ids;
        return $result;
    }
}
