<?php
declare(strict_types=1);

/** FAC-027. WEB is a candidate projection, never the authoritative debt ledger. */
final class FinalDebtClaimReader
{
    private const SELECT = "SELECT i.ID,i.`ANY`,i.MES,i.CURS,i.NOM,i.COGNOMS,CAST(i.A_PAGAR AS CHAR) AS A_PAGAR,CAST(i.PAGAMENT AS CHAR) AS PAGAMENT,
        i.TIPUS_INSC,i.ENTITAT,i.IDPAG,i.CERTIFICAT,i.GENERAT,i.reclamat,i.data_reclamacio,
        i.pag_observacions,i.OBSERVACIONS,i.QUI_BAIXA,i.Grup,i.usuari,i.DNI,i.`INSC CURS` AS STATE,i.FRACCIONAT,i.FRACCIO,i.MOTIU_BAIXA,i.DATA_BAIXA,
        c.DATAF,c.NOM_CURS,c.HORES,
        (SELECT COUNT(*) FROM inscripcions m WHERE m.IDPAG=i.IDPAG) AS MEMBERS
        FROM inscripcions i JOIN curs c ON c.`ANY`=i.`ANY` AND c.MES=i.MES AND c.CURS=i.CURS";
    // Same window and active + outstanding rows as cnsCursosClaimBaixes/cnsAlumnClaimPag.
    private const CANDIDATE = "i.`INSC CURS`='1' AND i.A_PAGAR-i.PAGAMENT>0 AND DATEDIFF(?,c.DATAF)>7";
    // A separate reconciliation list, not a second eligible-candidate list.
    // Legacy text alone does not establish that SIF or communication was applied.
    private const HISTORICAL = "(LOCATE('[SIF_UC012_FINAL:',COALESCE(i.OBSERVACIONS,''))>0 OR
        (LOCATE('[SIF_UC006:',COALESCE(i.OBSERVACIONS,''))>0 AND
         LOCATE('Baixa no aprovat i no pagat',COALESCE(i.MOTIU_BAIXA,''))>0) OR
        (i.`INSC CURS` IN ('X','M') AND DATEDIFF(?,c.DATAF)>7 AND
        (LOCATE('Baixa no aprovat i no pagat',COALESCE(i.MOTIU_BAIXA,''))>0 OR
         LOCATE('Deutor',COALESCE(i.MOTIU_BAIXA,''))>0)))";
    private const SORT = ['codi'=>'i.CURS,i.`ANY`,i.MES,i.COGNOMS','nom'=>'i.NOM,i.COGNOMS,i.`ANY`,i.MES',
        'cog'=>'i.COGNOMS,i.NOM,i.`ANY`,i.MES,i.CURS','pendent'=>'(i.A_PAGAR-i.PAGAMENT)'];
    public const PAGE_SIZE = 100;

    public function __construct(private PDO $web) {}

    public static function today(): string
    { return (new DateTimeImmutable('now',new DateTimeZone('Europe/Madrid')))->format('Y-m-d'); }

    public static function cents(mixed $value): ?int
    {
        if ((!is_string($value) && !is_int($value)) || !preg_match('/^([0-9]{1,10})(?:\.([0-9]{1,2})0*)?$/D',(string)$value,$m)) return null;
        return (int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
    }

    public static function project(array $row): array
    {
        $total=self::cents($row['A_PAGAR']??null); $paid=self::cents($row['PAGAMENT']??null);
        $type=(string)($row['TIPUS_INSC']??''); $entity=trim((string)($row['ENTITAT']??''));
        $cert=trim((string)($row['CERTIFICAT']??''));
        // Empty/unknown academic assessment cannot prove approval, even though
        // the original writer's else branch treated any non-'no aprovat' as such.
        $academic=$cert===''?'UNKNOWN':($cert==='no aprovat'?'NOT_APPROVED':'APPROVED');
        $shared=$type==='G'||$entity!==''||$row['ENTITAT']!==null;
        $issues=[];
        if ($total===null||$paid===null||$paid>$total) $issues[]='WEB_BALANCE';
        elseif($total===$paid) $issues[]='NO_WEB_PENDING';
        if ($academic==='UNKNOWN') $issues[]='ACADEMIC_UNKNOWN';
        if ($shared||$type!=='I'||(int)($row['MEMBERS']??0)!==1) $issues[]='PAYER_ATTRIBUTION';
        if($academic==='NOT_APPROVED'){
            if($shared) $issues[]='SHARED_X_REQUIRES_PAY_SCOPE';
            elseif($type==='P') $issues[]='PACK_X_REQUIRES_UC006_SCOPE';
            elseif($type!=='I'||(int)($row['MEMBERS']??0)!==1) $issues[]='SHARED_X_REQUIRES_PAY_SCOPE';
        }
        if ($paid!==null&&$paid>0) $issues[]='PARTIAL_PAYMENT';
        if (!empty($row['FRACCIONAT'])||!empty($row['FRACCIO'])) $issues[]='INSTALLMENTS';
        if (!empty($row['GENERAT'])) $issues[]='CERTIFICATE_GENERATED';
        // No UC096 registry/negative evidence is exposed by main. Do not equate
        // the absence of a local column or a comment with no active extension.
        $issues[]='EXTENSION_UNVERIFIED';
        return ['id'=>(string)$row['ID'],'year'=>(string)$row['ANY'],'month'=>(string)$row['MES'],
            'course'=>(string)$row['CURS'],'title'=>(string)$row['NOM_CURS'],'hours'=>(string)$row['HORES'],
            'end'=>(string)$row['DATAF'],'name'=>(string)$row['NOM'],'surname'=>(string)$row['COGNOMS'],
            'type'=>$type,'entity'=>$entity!=='','academic'=>$academic,
            'certificate'=>(string)($row['GENERAT']??''),'state'=>(string)$row['STATE'],
            'total'=>$total,'paid'=>$paid,'pending'=>$total!==null&&$paid!==null?$total-$paid:null,
            'last_claim'=>(string)($row['reclamat']??''),'last_claim_date'=>(string)($row['data_reclamacio']??''),
            'notes'=>(string)($row['pag_observacions']??''),'withdrawal_reason'=>(string)($row['MOTIU_BAIXA']??''),'withdrawal_date'=>(string)($row['DATA_BAIXA']??''),'issues'=>$issues,
            'legacy_plan'=>['target'=>$academic==='UNKNOWN'?null:($academic==='NOT_APPROVED'?'X':'M'),
                'reason'=>$academic==='UNKNOWN'?null:($academic==='NOT_APPROVED'?'Baixa no aprovat i no pagat':'Deutor'),
                'paid_notice_variant'=>$academic==='NOT_APPROVED'&&!$shared&&($type==='P'||($type==='I'&&(int)($row['MEMBERS']??0)===1))&&$paid!==null?($paid===0?'NO_PAYMENT':'RESERVATION'):null,
                'withdraw_campus'=>!$shared,'recipient'=>$shared?($entity!==''||$type!=='G'?'ENTITY_RESPONSIBLE':'GROUP_RESPONSIBLE'):'STUDENT_AND_TUTOR'],
            'fingerprint'=>hash('sha256',json_encode($row,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE))];
    }

    public function list(array $filter): array
    {
        $search=$filter['search']??''; $type=$filter['type']??''; $sort=$filter['sort']??'codi'; $direction=$filter['direction']??'asc';
        $scope=$filter['scope']??'candidate';
        $page=filter_var($filter['page']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>10000]]);
        if (!is_string($search)||strlen($search)>120||!is_string($type)||!in_array($type,['','I','G','P','R','E'],true)
            ||!in_array($scope,['candidate','historical'],true)||!is_string($sort)||!isset(self::SORT[$sort])||!in_array($direction,['asc','desc'],true)||$page===false) {
            throw new RuntimeException('Filtres no vàlids',422);
        }
        $where=$scope==='historical'?self::HISTORICAL:self::CANDIDATE; $params=[self::today()];
        if ($search!=='') { $where.=" AND LOCATE(?,CONCAT_WS(' ',i.ID,i.NOM,i.COGNOMS,i.CURS,c.NOM_CURS))>0"; $params[]=$search; }
        if ($type==='E') $where.=" AND i.ENTITAT IS NOT NULL AND i.ENTITAT<>''";
        elseif ($type!=='') { $where.=' AND i.TIPUS_INSC=?'; $params[]=$type; }
        $order=implode(' '.strtoupper($direction).',',explode(',',self::SORT[$sort])).' '.strtoupper($direction).',i.ID ASC';
        $sql=self::SELECT.' WHERE '.$where.' ORDER BY '.$order.' LIMIT '.(self::PAGE_SIZE+1).' OFFSET '.($page*self::PAGE_SIZE);
        $stmt=$this->web->prepare($sql); $stmt->execute($params); $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
        $more=count($rows)>self::PAGE_SIZE; $rows=array_slice($rows,0,self::PAGE_SIZE);
        $ids=array_column($rows,'ID'); if(count(array_unique($ids))!==count($ids)) throw new RuntimeException('Edicions WEB ambigües',409);
        return ['rows'=>array_map([self::class,'project'],$rows),'page'=>$page,'has_more'=>$more,'scope'=>$scope];
    }

    public static function reviewable(array $row): bool
    {
        $p=self::project($row);
        // An original FINAL can have been paid/reactivated or the edition
        // rescheduled since acceptance. The durable WEB marker admits only
        // review/history; the signed SIF journal still owns every action.
        if(self::hasFinalMarker($row)||self::hasFinalCancellationTrace($row)) return true;
        $raw=substr((string)$row['DATAF'],0,10);
        $date=DateTimeImmutable::createFromFormat('!Y-m-d',$raw,new DateTimeZone('Europe/Madrid'));
        if (!$date||$date->format('Y-m-d')!==$raw||$date->modify('+8 days')->format('Y-m-d')>self::today()) return false;
        if($p['state']==='1') return $p['pending']!==null&&$p['pending']>0;
        return in_array($p['state'],['X','M'],true)&& (str_contains($p['withdrawal_reason'],'Baixa no aprovat i no pagat')||str_contains($p['withdrawal_reason'],'Deutor'));
    }

    public static function hasFinalMarker(array $row): bool
    {
        $observations=(string)($row['OBSERVACIONS']??'');
        return substr_count($observations,'[SIF_UC012_FINAL:')===1
            &&preg_match('/\[SIF_UC012_FINAL:[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}\]/D',$observations)===1;
    }

    /** The original FINAL X keeps the UC006 academic marker, not a second
     * independent FINAL marker. Admit historical review after a reschedule
     * without inferring SIF acceptance from WEB. The signed journal still
     * verifies the exact digest, request and outbox before any action. */
    public static function hasFinalCancellationTrace(array $row): bool
    {
        $observations=(string)($row['OBSERVACIONS']??'');
        return str_contains((string)($row['MOTIU_BAIXA']??''),'Baixa no aprovat i no pagat')
            &&substr_count($observations,'[SIF_UC006:')===1
            &&preg_match('/\[SIF_UC006:[a-f0-9]{64}:10\]/D',$observations)===1;
    }

    public function source(int $id): array
    {
        // Read exact selection again even if a concurrent settlement changed its state.
        $stmt=$this->web->prepare(self::SELECT.' WHERE i.ID=? LIMIT 2'); $stmt->execute([$id]); $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
        if(count($rows)!==1) throw new RuntimeException('Inscripció absent o edició ambigua',409);
        return $rows[0];
    }

    /** Display-only scope, separate from the canonical payer proof. The
     * inscription was already checked against the FINAL list and fingerprint. */
    public function responsibleForConsultation(array $row): array
    {
        $type=(string)$row['TIPUS_INSC']; $entity=trim((string)$row['ENTITAT']);
        if(!in_array($type,['G','P'],true)&&$entity==='')
            throw new RuntimeException('No hi ha responsable compartit a consultar',422);
        $result=$this->responsible($row);
        if($type==='P'&&$entity==='')
            $result=['status'=>'LEGACY_STUDENT_ONLY','contact'=>['NOM'=>(string)$row['NOM'],'COGNOMS'=>(string)$row['COGNOMS']]];
        // For group/entity and PACK, expose only the same registered payer
        // family. Not a post-cancellation debt or a payable membership proof.
        if(in_array($type,['G','P'],true)&&($type==='P'||$entity!=='')) {
            if((int)$row['IDPAG']<1) return ['status'=>'UNVERIFIED'];
            $stmt=$this->web->prepare("SELECT ID,NOM,COGNOMS,CURS,`ANY`,MES,A_PAGAR,PAGAMENT,`INSC CURS` AS STATE
                FROM inscripcions WHERE IDPAG=? AND TIPUS_INSC=? AND COALESCE(ENTITAT,'')=?
                AND `INSC CURS` IN ('0','1','M') ORDER BY COGNOMS,NOM,ID LIMIT 501");
            $stmt->execute([$row['IDPAG'],$type,$entity]); $members=$stmt->fetchAll(PDO::FETCH_ASSOC);
            if(count($members)>500) return ['status'=>'AMBIGUOUS'];
            $result['members']=$members;
        }
        return $result;
    }

    public function responsible(array $row): array
    {
        $type=(string)$row['TIPUS_INSC']; $entity=trim((string)$row['ENTITAT']);
        if($type==='G'&&$entity==='') {
            if ((int)$row['IDPAG']<1) return ['status'=>'UNVERIFIED'];
            $stmt=$this->web->prepare('SELECT NOM,COGNOMS,CORREU FROM respGrups WHERE IDPAG=? LIMIT 2');
            $stmt->execute([$row['IDPAG']]); $contacts=$stmt->fetchAll(PDO::FETCH_ASSOC);
            $stmt=$this->web->prepare("SELECT ID,NOM,COGNOMS,CURS,`ANY`,MES,A_PAGAR,PAGAMENT,`INSC CURS` AS STATE FROM inscripcions WHERE IDPAG=? AND TIPUS_INSC='G' AND `INSC CURS` IN ('0','1','M') ORDER BY COGNOMS,NOM,ID LIMIT 501");
            $stmt->execute([$row['IDPAG']]); $members=$stmt->fetchAll(PDO::FETCH_ASSOC);
            if(count($members)>500) return ['status'=>'AMBIGUOUS'];
            return ['status'=>count($contacts)===1?'LEGACY_CONTACT_ONLY':'AMBIGUOUS','contact'=>count($contacts)===1?$contacts[0]:null,'members'=>$members];
        }
        if($entity!=='') {
            // Original buscarRespEntitatByCIF, but reject several active contacts.
            $conn=new ConnexioIntranet();
            try {
                $conn->connectarBD();
                $identity=$conn->connexio->query('SELECT DATABASE()');
                if(!$identity||($identity->fetch_row()[0]??null)!=='intra_dev') throw new RuntimeException('Connexió INTRA no acreditada',503);
                $identity->free();
                $stmt=$conn->prepare('SELECT RAO,NOM,COGNOMS,CORREU FROM entitats e JOIN entitats_resp r ON r.ID_RESP=e.ID_RESP WHERE CIF=? AND DATAI<=CURRENT_TIMESTAMP AND (DATAF>=CURRENT_TIMESTAMP OR DATAF IS NULL) LIMIT 2');
                if(!$stmt||!$stmt->bind_param('s',$entity)||!$stmt->execute()||!$stmt->store_result()) throw new RuntimeException('Contacte no disponible',503);
                try {
                    if($stmt->num_rows!==1) return ['status'=>'AMBIGUOUS'];
                    if(!$stmt->bind_result($name,$nom,$cognoms,$email)||$stmt->fetch()!==true) throw new RuntimeException('Contacte no disponible',503);
                    return ['status'=>'LEGACY_CONTACT_ONLY','contact'=>['RAO'=>$name,'NOM'=>$nom,'COGNOMS'=>$cognoms,'CORREU'=>$email]];
                } finally { $stmt->close(); }
            } finally { if($conn->connexio instanceof mysqli) $conn->desconectarBD(); }
        }
        return ['status'=>$row['ENTITAT']===null&&$type==='I'?'INDIVIDUAL_UNVERIFIED':'UNVERIFIED'];
    }
}
