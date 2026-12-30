<?php
declare(strict_types=1);

/** CUR-010: the original upcoming-edition communication selector, not
 * a commercial change-of-course authorization or capacity check. */
final class CourseCancellationNextEditions
{
    /** Active params from the server in VALOR order. Conflicting rules for
     * the same selector are not a safe basis for communicating dates. */
    public static function settings(array $limits,array $windows,string $course,string $hours): array
    {
        $readPositive=static function(mixed $v):int {
            if ((!is_string($v) && !is_int($v)) || !preg_match('/^[0-9]{1,6}$/D',(string)$v)
                || (int)$v<1) throw new DomainException('CUR010_NEXT_EDITION_CONFIG_REVIEW');
            return (int)$v;
        };
        $limitValues=array_values(array_unique(array_map($readPositive,$limits)));
        if (count($limitValues)!==1 || !is_numeric($hours) || (float)$hours<=0) {
            throw new DomainException('CUR010_NEXT_EDITION_CONFIG_REVIEW');
        }
        // Original loop distinguishes numeric hours (intval>0) and course
        // codes, with the last matching active rule in VALOR order winning.
        $last=null; $matches=[];
        foreach ($windows as $raw) {
            if (!is_string($raw) || count($pieces=explode('|',$raw))!==2
                || $pieces[0]==='') throw new DomainException('CUR010_NEXT_EDITION_CONFIG_REVIEW');
            [$key,$days]=$pieces;
            $days=$readPositive($days);
            if (((int)$key>0 && is_numeric($key) && (float)$key===(float)$hours)
                || ((int)$key<=0 && $key===$course)) {
                if (isset($matches[$key]) && $matches[$key]!==$days) {
                    throw new DomainException('CUR010_NEXT_EDITION_CONFIG_REVIEW');
                }
                $matches[$key]=$days; $last=$days;
            }
        }
        if ($last===null) throw new DomainException('CUR010_NEXT_EDITION_CONFIG_REVIEW');
        return ['limit'=>$limitValues[0],'days'=>$last];
    }

    /** Preserve original joins and commercial filters, exclude the edition
     * being cancelled even before its status changes. Explicit interval
     * replaces legacy numeric date addition (month/year rollover). */
    public static function sql(): string
    {
        return "SELECT DISTINCT c.`ANY`,c.MES,c.DATAI,c.DATAF FROM curs c
            INNER JOIN aula a ON c.ID_AULA=a.ID_AULA
            INNER JOIN rel_cuho r ON r.ID_CUHO=a.ID_CUHO
            INNER JOIN honoraris h ON r.ID_HONO=h.ID
            WHERE c.CURS=? AND c.PUBLIC=1 AND c.CURS NOT LIKE '%0%' AND c.ESTAT<>'0'
              AND r.ACTIU=1 AND DATEDIFF(DATE_ADD(c.DATAI,INTERVAL ? DAY),CURRENT_DATE)>0
              AND c.CURS NOT LIKE '%JOR%'
              AND (a.ID_CUHO=17 OR a.ID_CUHO=13 OR (a.ID_CUHO<>17 AND h.DNI_TUTOR='GENERIC')
                OR (a.ID_CUHO<>17 AND h.DNI_TUTOR<>'GENERIC' AND a.AULA='A'
                  AND h.PERFIL='tutor' AND h.ORDRE_TUTOR IS NOT NULL))
              AND NOT (c.`ANY`=? AND c.MES=?)
            ORDER BY c.`ANY`,c.MES LIMIT ?";
    }

    /** DATE and legacy midnight DATETIME represent the same calendar day.
     * Never truncate a non-midnight time or accept an invalid calendar. */
    public static function calendarDay(mixed $v,string $reason='CUR010_ALTERNATIVE_DATE_REVIEW'):string
    {
        if (!is_string($v)||!preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})(?: 00:00:00)?$/D',$v,$p)
            ||!checkdate((int)$p[2],(int)$p[3],(int)$p[1])) throw new DomainException($reason);
        return substr($v,0,10);
    }

    /** Same date-range labels as original __mostrarDatesIniciFi, using
     * Date's established Catalan articles, with strict calendar validation. */
    public static function labels(array $rows):array
    {
        require_once __DIR__.'/Date.php';
        $out=[];
        foreach ($rows as $row) {
            $a=self::calendarDay($row['DATAI']??null);$b=self::calendarDay($row['DATAF']??null);
            if ($a>$b) throw new DomainException('CUR010_ALTERNATIVE_DATE_REVIEW');
            $i=new Date($a);$f=new Date($b);
            $start=$i->getAny()!==$f->getAny()?$i->getDataLlarga():
                (intval($i->getDia()).($i->getMes()!==$f->getMes()?' '.$i->getNomMesArticle():''));
            $out[]=trim($i->getPronomDel().$start.' '.$f->getPronomAl().$f->getDataLlarga());
        }
        return $out;
    }

    public static function read(PDO $web,int $year,string $month,string $course,string $hours):array
    {
        $params=static function(string $type)use($web):array {
            $s=$web->prepare("SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP
                AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP) ORDER BY VALOR");
            if (!$s || !$s->execute([$type])) throw new RuntimeException('CUR010_PARAMS_READ_FAILED');
            return $s->fetchAll(PDO::FETCH_COLUMN);
        };
        $settings=self::settings($params('limit-editions'),$params('dies-inscriu-cursos'),$course,$hours);
        $s=$web->prepare(self::sql());
        if (!$s) throw new RuntimeException('CUR010_NEXT_EDITION_READ_FAILED');
        foreach ([$course,$settings['days'],$year,$month,$settings['limit']] as $i=>$v) {
            if (!$s->bindValue($i+1,$v,is_int($v)?PDO::PARAM_INT:PDO::PARAM_STR)) {
                throw new RuntimeException('CUR010_NEXT_EDITION_READ_FAILED');
            }
        }
        if (!$s->execute()) throw new RuntimeException('CUR010_NEXT_EDITION_READ_FAILED');
        $rows=$s->fetchAll(PDO::FETCH_ASSOC);
        $seen=[];
        foreach ($rows as $row) {
            $key=(string)$row['ANY'].':'.(string)$row['MES'];
            if (isset($seen[$key])) throw new DomainException('CUR010_NEXT_EDITION_AMBIGUOUS');
            $seen[$key]=true;
        }
        return $rows;
    }
}
