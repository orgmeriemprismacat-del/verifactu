<?php
declare(strict_types=1);

/** Read-only presentation of the original case's edition; never its current enrollment. */
final class PendingRefundCourseLabels
{
    /** A real stored title takes precedence. Do not query arbitrary references. */
    public static function lookupCode(array $case):?string
    {
        if (($case['unallocated_receipt']??false)===true || ($case['usoc_entity_account']??false)===true
            || ($case['uc004_entity_account']??false)===true) return null;
        $code=$case['course_code']??null;
        $title=$case['course']??null;
        if(!is_string($code)||!preg_match('/^([1-9][0-9]{3})([A-Za-z0-9_-]{1,50})(0[1-9]|1[0-2])$/D',$code,$m)
            ||!is_string($title)||(trim($title)!==''&&strcasecmp(trim($title),$code)!==0))return null;
        $cancelled=$case['cancelled_edition']??'';
        if($cancelled!==''&&$cancelled!==$m[1].':'.$m[3].':'.$m[2])return null;
        return $code;
    }

    /** Unique exact rows only; a duplicate or empty title is not a match. */
    public static function titles(array $cases,callable $read):array
    {
        $codes=[];
        foreach($cases as $case)if(is_array($case)&&($code=self::lookupCode($case))!==null)$codes[$code]=$code;
        if(!$codes)return $cases;
        $matches=[];
        foreach(array_chunk(array_values($codes),100) as $chunk){
            $rows=$read($chunk,false);
            $by=[];
            foreach($rows as $row)if(is_array($row)&&is_string($row['ID_CURS']??null)&&in_array($row['ID_CURS'],$chunk,true))
                $by[$row['ID_CURS']][]=$row;
            $missing=array_values(array_filter($chunk,static fn(string $code):bool=>!isset($by[$code])));
            if($missing){
                $legacy=array_map(static fn(string $code):string=>$code.'A',$missing);
                foreach($read($legacy,true) as $row){
                    if(!is_array($row)||!is_string($row['ID_CURS']??null)||!in_array($row['ID_CURS'],$legacy,true))continue;
                    $by[substr($row['ID_CURS'],0,-1)][]=$row;
                }
            }
            foreach($by as $code=>$list){
                $name=$list[0]['NOM_CURS']??null;
                if(count($list)===1&&is_string($name)&&trim($name)!==''&&strlen($name)<=1000&&strcasecmp(trim($name),$code)!==0)
                    $matches[$code]=trim($name);
            }
        }
        foreach($cases as &$case)if(is_array($case)&&($code=self::lookupCode($case))!==null&&isset($matches[$code]))
            $case['course_display_name']=$matches[$code];
        unset($case);
        return $cases;
    }

    public static function enrich(array $cases):array
    {
        // The authorized FAC044 queue remains available if WEB edition metadata
        // is not available. No monetary row or historical snapshot is changed.
        foreach($cases as &$case)if(is_array($case))unset($case['course_display_name']);
        unset($case);
        if(!array_filter($cases,static fn($case):bool=>is_array($case)&&self::lookupCode($case)!==null))return $cases;
        $web=null;
        try{
            require_once __DIR__.'/ConnexioWeb.php';
            $web=new ConnexioWeb();$web->connectarBD();
            return self::titles($cases,static function(array $codes,bool $legacy)use($web):array{
                $sql=$legacy?'SELECT ID_CURS,`NOM CURS` AS NOM_CURS FROM cursos WHERE AULA=\'A\' AND ID_CURS IN (':
                    'SELECT ID_CURS,NOM_CURS FROM curs WHERE ID_CURS IN (';
                $stmt=$web->prepareIndependent($sql.implode(',',array_fill(0,count($codes),'?')).')');
                if(!$stmt instanceof mysqli_stmt)throw new RuntimeException('FAC044 course catalog unavailable');
                try{
                    if(!$stmt->bind_param(str_repeat('s',count($codes)),...$codes)||!$stmt->execute())
                        throw new RuntimeException('FAC044 course catalog unavailable');
                    $rows=$stmt->get_result();
                    if($rows===false)throw new RuntimeException('FAC044 course catalog unavailable');
                    try{return $rows->fetch_all(MYSQLI_ASSOC);}finally{$rows->free();}
                }finally{$stmt->close();}
            });
        }catch(Throwable $e){
            error_log('FAC044_COURSE_LABELS_UNAVAILABLE class='.get_class($e));
            return $cases;
        }finally{
            if($web!==null&&isset($web->connexio)&&$web->connexio instanceof mysqli){
                try{$web->desconectarBD();}catch(Throwable){}
            }
        }
    }
}
