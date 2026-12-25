<?php
declare(strict_types=1);
/** Read-only lookup of GESTIO.factures. Candidates never authorize issuance. */
final class IntranetTpvLegacyReader
{
    public function __construct(private readonly ConnexioGestio $history) {}
    public function find(array $row): array { return $this->findMany([$row])[0]; }
    public function findMany(array $rows): array
    {
        $results=[]; $groups=[];
        foreach (array_values($rows) as $i=>$row) {
            $results[$i]=['record'=>$row['record']??null,'legacy_status'=>'NOT_CHECKED','invoice_issuance_allowed'=>false];
            if (($row['status']??null)!=='PARSED') continue;
            $order=$row['order']??''; $date=$row['date']??''; $amount=$row['eur_cents']??null;
            $type=match($row['type']??null){'AUTHORIZATION'=>'A','REFUND'=>'R',default=>null};
            if (!is_string($order)||!preg_match('/^[A-Za-z0-9]{1,32}$/D',$order)||preg_match('/^0+$/D',$order)||!is_string($date)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date)||!is_int($amount)||$amount<=0||$type===null) continue;
            $d=DateTimeImmutable::createFromFormat('!Y-m-d',$date);
            if (!$d||$d->format('Y-m-d')!==$date||$date==='1970-01-01') continue;
            $numeric = ctype_digit($order) ? ltrim($order,'0') : '';
            if ($numeric==='' || strlen($numeric)>10 || (strlen($numeric)===10 && strcmp($numeric,'2147483647')>0)) continue;
            $groups[$date.'|'.$type][$i]=['day'=>$date.' 00:00:00','end'=>$d->modify('+1 day')->format('Y-m-d').' 00:00:00','type'=>$type,'order'=>$numeric,'decimal'=>($type==='R'?'-':'').intdiv($amount,100).'.'.str_pad((string)($amount%100),2,'0',STR_PAD_LEFT),'holder'=>is_string($row['holder']??null)?$row['holder']:''];
        }
        foreach ($groups as $group) foreach (array_chunk($group,100,true) as $chunk) {
            $matches=$this->query($chunk,false); $fallback=[];
            foreach ($chunk as $i=>$r) {
                $m=$matches[$i]??[];
                if (count($m)>1) $results[$i]['legacy_status']='AMBIGUOUS';
                elseif (count($m)===1 && (substr((string)$m[0]['data_pagament'],0,10)!==substr($r['day'],0,10))) $results[$i]['legacy_status']='AMBIGUOUS';
                elseif (count($m)===1) $results[$i]['legacy_status']=self::normalize((string)$m[0]['import'])===self::normalize($r['decimal'])?'ORDER_CANDIDATE':'AMOUNT_CONFLICT';
                elseif (trim($r['holder'])!=='') $fallback[$i]=$r;
                else $results[$i]['legacy_status']='NOT_FOUND';
            }
            foreach ($fallback as $i=>$r) $results[$i]['legacy_status']='NOT_FOUND';
            foreach ($this->query($fallback,true) as $i=>$m) $results[$i]['legacy_status']=count($m)>1?'AMBIGUOUS':'HOLDER_CANDIDATE';
        }
        return array_values($results);
    }
    private static function normalize(string $v): ?string
    {
        if (!preg_match('/^(-?)(\d+)(?:\.(\d{1,2})0*)?$/D',$v,$m)) return null;
        return $m[1].(ltrim($m[2],'0')?:'0').'.'.str_pad($m[3]??'',2,'0');
    }
    private function query(array $chunk,bool $fallback): array
    {
        if (!$chunk) return [];
        $parts=[]; $params=[];
        foreach ($chunk as $i=>$r) {
            // Integer index generated locally; all source values bound.
            $where=$fallback?"(num_comanda IS NULL OR num_comanda = 0) AND import = ? AND cif = ?":"num_comanda = ?";
            $parts[]="SELECT * FROM (SELECT ".(int)$i." AS row_index, id, import, data_pagament FROM factures WHERE tipus = ? AND $where".($fallback?" AND data_pagament >= ? AND data_pagament < ?":"")." LIMIT 2) AS q".(int)$i;
            array_push($params,$r['type'],...($fallback?[$r['decimal'],$r['holder'],$r['day'],$r['end']]:[$r['order']]));
        }
        $stmt=$this->history->prepare(implode(' UNION ALL ',$parts));
        try {
            $stmt->bind_param(str_repeat('s',count($params)),...$params);
            if (!$stmt->execute()) throw new RuntimeException('Consulta històrica no disponible',503);
            $result=$stmt->get_result(); if ($result===false) throw new RuntimeException('Consulta històrica no disponible',503);
            $out=[]; while ($r=$result->fetch_assoc()) $out[(int)$r['row_index']][]=$r;
            return $out;
        } finally { $this->history->closeStmt(); }
    }
}
