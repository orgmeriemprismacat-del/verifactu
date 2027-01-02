<?php
declare(strict_types=1);

require_once __DIR__.'/IntranetEnrollmentKindReader.php';
require_once __DIR__.'/FiscalProvinceProposal.php';

/**
 * DEC-INTRA-FACTURA-MANUAL-2026-12-21-02.
 * Candidate discovery only: WEB net/paid fields are a projection, not fiscal
 * coverage, ownership, a receipt or permission to write. No IDPAG-only grant.
 */
final class ManualInvoiceEnrollmentReadModel
{
    private const LIMIT = 50;
    private const MEMBERS_LIMIT = 500;
    private const FIELDS = "i.ID,i.DNI,i.NOM,i.COGNOMS,i.ANY,i.MES,i.CURS,i.Grup,
        i.TIPUS_INSC,i.IDPAG,i.`INSC CURS` AS ESTAT,LEFT(i.OBSERVACIONS,2000) AS MARKERS,
        i.ENTITAT,i.USOC_PAYMENT_MODEL,EXISTS(SELECT 1 FROM regal rg WHERE rg.USAT=i.ID) AS HAS_GIFT,CAST(i.A_PAGAR AS CHAR) AS A_PAGAR,CAST(i.PAGAMENT AS CHAR) AS PAGAMENT,i.FACTURA_RELACIONADA,
        c.NOM_CURS AS TITOL,c.DATAI,c.DATAF";
    private const JOIN_COURSE = " LEFT JOIN curs c ON c.ID_CURS=CONCAT(i.ANY,i.CURS,i.MES) ";
    private const ACTIVE = ['0','1','M'];

    /**
     * @param callable(string,string,array):array $web
     * @param callable(string,string,array):array $intra
     * @param callable(int):array $familyEvidence
     */
    public function __construct(private Closure $web,private Closure $intra,private Closure $familyEvidence,private Closure $requireEconomicRead,private ?Closure $identityAliases=null) {}

    /** The new single-button search has an explicit server-side filter.
     * Keep the two legacy payloads for coordinated FTP/rolling deployment. */
    public static function filterForRequest(array $input):string
    {
        $action=$input['action']??null;
        $keys=array_keys($input);
        if($action==='SEARCH_ENROLLMENTS'&&$keys===['action','criterion','term','filter']){
            $filter=$input['filter'];
            if(!in_array($filter,['ALL','PENDING','EXISTING'],true))
                throw new InvalidArgumentException('Filtre de cerca no vàlid',422);
            if(in_array($input['criterion'],['INVOICE','REGALA'],true)&&$filter!=='ALL')
                throw new InvalidArgumentException('La cerca per referència exacta no admet filtres de pagament',422);
            return $filter;
        }
        if($keys===['action','criterion','term']&&in_array($action,['SEARCH_ENROLLMENTS','SEARCH_HISTORICAL_ENROLLMENTS'],true)){
            if(in_array($input['criterion'],['INVOICE','REGALA'],true))return 'ALL';
            return $action==='SEARCH_HISTORICAL_ENROLLMENTS'?'EXISTING':'ALL';
        }
        throw new InvalidArgumentException('Cerca d’inscripcions no vàlida',422);
    }

    /** Single bounded discovery query for ALL, not two overlapping searches.
     * No change to exact-number/REGALA routing or family/selection policy. */
    public function searchFiltered(mixed $criterion,mixed $raw,string $filter,array $invoiceIds=[]):array
    {
        if(!in_array($filter,['ALL','PENDING','EXISTING'],true)
            ||(in_array($criterion,['INVOICE','REGALA'],true)&&$filter!=='ALL'))
            throw new InvalidArgumentException('Filtre de cerca no vàlid',422);
        return $this->search($criterion,$raw,$filter==='EXISTING',$invoiceIds,
            $filter==='ALL'&&!in_array($criterion,['INVOICE','REGALA'],true));
    }

    /** For specialist summaries the amounts come from their authoritative
     * reader. Null/invalid is unknown, never a positive/zero balance. */
    public static function matchesSpecialistFilter(array $item,string $filter):?bool
    {
        if($filter==='ALL')return true;
        if(!in_array($filter,['PENDING','EXISTING'],true))
            throw new InvalidArgumentException('Filtre de cerca no vàlid',422);
        try{return self::cents($item[$filter==='PENDING'?'pending':'paid']??null)>0;}
        catch(RuntimeException){return null;}
    }

    /** Caller owns a manual-invoice authenticated read-only POST boundary. */
    public function search(mixed $criterion,mixed $raw,bool $historical=false,array $invoiceIds=[],bool $all=false):array
    {
        [$criterion,$term]=self::validateSearch($criterion,$raw);
        $where='';$params=[];$types='';
        if ($criterion==='INVOICE') {
            if($invoiceIds===[])return ['scopes'=>[],'requires_review'=>0];
            if(count($invoiceIds)>50)throw new RuntimeException('Acota la factura',409);
            foreach($invoiceIds as $id)self::id($id);
            $where='i.ID IN ('.implode(',',array_fill(0,count($invoiceIds),'?')).')';
            $types=str_repeat('i',count($invoiceIds));$params=$invoiceIds;
        } elseif ($criterion==='REGALA') {
            return ['scopes'=>[],'requires_review'=>0];
        } elseif ($criterion==='SCHOOL') {
            // Original WEB ENTITAT stores CIF, not the name of the school.
            // Separate connections: no cross-server JOIN or guessed CIF.
            $schools=($this->intra)(
                'SELECT DISTINCT CIF FROM entitats WHERE (RAO LIKE ? OR CIF = ?) ORDER BY CIF LIMIT 26',
                'ss',[$term.'%',$term]
            );
            if(count($schools)>25) throw new InvalidArgumentException('Acota el nom de l’escola',422);
            $cifs=[];
            foreach($schools as $school) {
                $cif=trim((string)($school['CIF']??''));
                if($cif!=='' && strlen($cif)<=32) $cifs[$cif]=$cif;
            }
            if($cifs===[]) return ['scopes'=>[],'requires_review'=>0];
            $params=array_values($cifs);
            $where='i.ENTITAT IN ('.implode(',',array_fill(0,count($params),'?')).')';
            $types=str_repeat('s',count($params));
        } elseif ($criterion==='IDPAG') {
            $where='i.IDPAG=?';$types='i';$params=[(int)$term];
        } elseif ($criterion==='EMAIL') {
            // Bound partial email search including the GRUP responsible.
            $where="(i.CORREU LIKE ? ESCAPE '!' OR (i.TIPUS_INSC='G' AND i.IDPAG>0 AND EXISTS
                (SELECT 1 FROM respGrups r WHERE r.IDPAG=i.IDPAG AND r.CORREU LIKE ? ESCAPE '!')))";
            $pattern='%'.strtr($term,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
            $types='ss';$params=[$pattern,$pattern];
        } else {
            // Match the Consultation predicates (prefix for DNI as in
            // Passar pagaments); also match the original GRUP responsible.
            $column=['NAME'=>'NOM','SURNAME'=>'COGNOMS','DNI'=>'DNI','PHONE'=>'TELEFON'][$criterion];
            $pattern=$criterion==='DNI'?$term.'%':'%'.$term.'%';
            $where="i.$column LIKE ?";$types='s';$params=[$pattern];
            if($criterion!=='PHONE') {
                $where.=" OR (i.TIPUS_INSC='G' AND i.IDPAG>0 AND EXISTS
                    (SELECT 1 FROM respGrups r WHERE r.IDPAG=i.IDPAG AND r.$column LIKE ?))";
                $types.='s';$params[]=$pattern;
            }
            if($criterion==='DNI' && $this->identityAliases!==null) {
                $aliases=($this->identityAliases)($term);
                if(!is_array($aliases)||count($aliases)>self::LIMIT)
                    throw new InvalidArgumentException('Acota el document de cerca',422);
                foreach($aliases as $alias) {
                    if(!is_string($alias)||$alias===''||strlen($alias)>32)
                        throw new RuntimeException('Projecció d’identitat no disponible',409);
                }
                if($aliases!==[]) {
                    $where.=' OR i.DNI IN ('.implode(',',array_fill(0,count($aliases),'?')).')';
                    $types.=str_repeat('s',count($aliases));$params=array_merge($params,$aliases);
                }
            }
            $where='('.$where.')';
        }
        // A matched participant can be fully paid while another member of
        // their PACK/GRUP still owes money. Scope net is checked below.
        $balanceCondition=$historical?'m.PAGAMENT>0':'m.A_PAGAR>0 AND m.A_PAGAR>m.PAGAMENT';
        $rootCondition=$historical?'i.PAGAMENT>0':'i.A_PAGAR>0 AND i.A_PAGAR>i.PAGAMENT';
        if($all){
            $balanceCondition='((m.A_PAGAR>0 AND m.A_PAGAR>m.PAGAMENT) OR m.PAGAMENT>0)';
            $rootCondition='((i.A_PAGAR>0 AND i.A_PAGAR>i.PAGAMENT) OR i.PAGAMENT>0)';
        }
        $roots=($this->web)('SELECT '.self::FIELDS.' FROM inscripcions i'.self::JOIN_COURSE
            ." WHERE ($where) AND i.TIPUS_INSC IN ('I','P','G')
               AND COALESCE(i.USOC_PAYMENT_MODEL,'')<>'ENTITY_FINANCING' AND NOT EXISTS (SELECT 1 FROM regal rg WHERE rg.USAT=i.ID)
               AND i.`INSC CURS` IN ('0','1','M')
               AND (($rootCondition)
                 OR (i.TIPUS_INSC IN ('P','G') AND i.IDPAG>0 AND EXISTS
                    (SELECT 1 FROM inscripcions m WHERE m.IDPAG=i.IDPAG
                       AND m.TIPUS_INSC=i.TIPUS_INSC AND m.`INSC CURS` IN ('0','1','M')
                       AND $balanceCondition)))
               ORDER BY i.COGNOMS,i.NOM,i.ID LIMIT ".(self::LIMIT+1),$types,$params);
        if(count($roots)>self::LIMIT) throw new InvalidArgumentException('Massa inscripcions; afina la cerca',422);
        // Maintain the FULL economic read boundary used by Consulta informació.
        // This is a scoped positive-method read, not reconciliation or a grant.
        if($roots!==[])($this->requireEconomicRead)(array_values(array_unique(array_map(
            static fn(array $root):int=>self::id($root['ID']??null),$roots))));
        $families=[];
        foreach($roots as $root) {
            if(in_array($root['TIPUS_INSC']??null,['P','G'],true))
                $families[(string)($root['IDPAG']??'')]=true;
        }
        if(count($families)>15)throw new InvalidArgumentException('Acota la cerca de packs o grups',422);
        $scopes=[];$seen=[];$requiresReview=0;
        foreach($roots as $root) {
            $kind=$root['TIPUS_INSC']??null;
            $id=self::id($root['ID']??null);
            $idpag=self::id($root['IDPAG']??null,true);
            $key=$kind==='I'?'I:'.$id:$kind.':'.$idpag;
            // Do not process the same commercial unit once per matched member.
            if(isset($seen[$key]))continue;
            $seen[$key]=true;
            try {
                $scope=$this->scope($root,$historical,$all);
                if($scope!==null)$scopes[]=$scope;
            } catch (RuntimeException $error) {
                // Inconsistent or unavailable family evidence never exposes
                // third-party members, nor turns a remainder into available funds.
                $requiresReview++;
            }
        }
        return ['scopes'=>$scopes,'requires_review'=>$requiresReview];
    }

    /** Re-resolve the exact server-selected candidate; no arbitrary row list. */
    public function select(array $selection):array
    {
        $id=self::id($selection['root_id']??null);
        ($this->requireEconomicRead)([$id]);
        $rows=($this->web)('SELECT '.self::FIELDS.' FROM inscripcions i'.self::JOIN_COURSE
            .' WHERE i.ID=? LIMIT 2','i',[$id]);
        if(count($rows)!==1)throw new RuntimeException('La inscripció ja no és inequívoca',409);
        $scope=$this->scope($rows[0],($selection['historical_search']??false)===true);
        if($scope===null || $scope['key']!==($selection['key']??null)
            || !is_string($selection['fingerprint']??null)
            || !hash_equals($scope['fingerprint'],$selection['fingerprint'])) {
            throw new RuntimeException('La inscripció ha canviat. Torna a cercar-la.',409);
        }
        return $scope;
    }

    /** Display-only receiver of the exact selected scope; never a fiscal approval.
     * Do not add these addresses/contact details to the search result list.
     * PACK/GRUP and the fiscal preview still resolve their canonical owner in PAY. */
    public function originalBilling(array $selection):array
    {
        $scope=$this->select($selection);
        $group=$scope['kind']==='GRUP';
        $table=$group?'respGrups':'inscripcions';
        $field=$group?'IDPAG':'ID';
        $id=$group?$scope['idpag']:$scope['root_id'];
        $columns='NOM,COGNOMS,DNI,CORREU,ADRECA,Poblacio AS Poblacio,Codi_Postal AS Codi_Postal';
        try {
            // Some original schemas omit Provincia. Retain the original value;
            // a separate editable proposal uses the existing ES fiscal circuit.
            $rows=($this->web)('SELECT '.$columns.',Provincia AS Provincia FROM '.$table.' WHERE '.$field.'=? LIMIT 2','i',[$id]);
        } catch (Throwable) {
            $rows=($this->web)('SELECT '.$columns.' FROM '.$table.' WHERE '.$field.'=? LIMIT 2','i',[$id]);
        }
        if(count($rows)!==1)throw new RuntimeException('Destinatari original ambigu o no disponible',409);
        $row=$rows[0];
        $rootMember=null;
        foreach($scope['members'] as $member)if($member['enrollment_id']===$scope['root_id']){$rootMember=$member;break;}
        $name=trim((string)($row['NOM']??'').' '.(string)($row['COGNOMS']??''));
        $dni=trim((string)($row['DNI']??''));
        if($name!==$scope['subject']||(!$group&&($rootMember===null||$dni!==trim((string)$rootMember['dni']))))
            throw new RuntimeException('Les dades del destinatari han canviat',409);
        $email=trim((string)($row['CORREU']??''));
        // The original UC023 recipient contract is ES-only. This is a draft,
        // never a persisted province, nor proof of an address.
        $billing=['name'=>$name,'nif'=>$dni,'address'=>trim((string)($row['ADRECA']??'')),
            'city'=>trim((string)($row['Poblacio']??'')),'cp'=>trim((string)($row['Codi_Postal']??'')),
            'province'=>trim((string)($row['Provincia']??'')),'country'=>'ES'];
        return ['billing'=>$billing,'province_suggestion'=>FiscalProvinceProposal::missing($billing),
            'contact'=>['name'=>(string)($row['NOM']??''),'surname'=>(string)($row['COGNOMS']??''),
                'email'=>filter_var($email,FILTER_VALIDATE_EMAIL)!==false?$email:'']];
    }

    private function scope(array $root,bool $historical=false,bool $all=false):?array
    {
        $kind=$root['TIPUS_INSC']??null;
        $id=self::id($root['ID']??null);
        $idpag=self::id($root['IDPAG']??null,true);
        if(($root['USOC_PAYMENT_MODEL']??null)==='ENTITY_FINANCING'||(int)($root['HAS_GIFT']??0)!==0)
            throw new RuntimeException('Operació de propietari especialista',409);
        if(!in_array($kind,['I','P','G'],true)||!in_array((string)($root['ESTAT']??''),self::ACTIVE,true))
            throw new RuntimeException('Inscripció fora d’àmbit',409);
        $members=[$root];$responsible=null;$evidence=null;
        if($idpag>0) {
            $members=$this->members($idpag);
        }
        $physicalMembers=$members;
        if($kind==='I') {
            if(count($physicalMembers)>self::MEMBERS_LIMIT)throw new RuntimeException('Àmbit individual supera el límit de lectura',409);
            // Only C/X siblings are historical, never an alternative anchor.
            // Keep the full physical re-read below, including excluded rows.
            $members=array_values(array_filter($members,static fn(array $m):bool=>!in_array($m['ESTAT']??null,['C','X'],true)));
            if($members!==[$root])throw new RuntimeException('IDPAG individual compartit o ambigu',409);
        } else {
            if($idpag<1||$members===[]||count($members)>self::MEMBERS_LIMIT)
                throw new RuntimeException('No es pot identificar la compra completa',409);
            // The canonical existing reader uses the same keys and marker
            // fingerprint; this proves grouping, not entitlement to money.
            $evidence=($this->familyEvidence)($id);
            if(($evidence['state']??null)==='NO_CANONICAL') {
                if(!is_string($evidence['fingerprint']??null)
                    ||!hash_equals(IntranetEnrollmentKindReader::familyFingerprint($members),$evidence['fingerprint']))
                    throw new RuntimeException('Històric WEB no confirmat',409);
                IntranetEnrollmentKindReader::validateMembers($root,$members);
            } else {
                $origins=IntranetEnrollmentKindReader::verifiedOrigins($root,$members,$evidence);
                // Changed/cancelled lineage needs the economic resolver, not
                // a sum over historical and replacement enrollments.
                foreach($origins as $memberId=>$originId)
                    if((int)$memberId!==$originId)throw new RuntimeException('Compra amb canvi de curs',409);
                IntranetEnrollmentKindReader::validateMembers($root,$members);
            }
            if($kind==='G') {
                $contacts=$this->contacts($idpag);
                if(count($contacts)!==1)throw new RuntimeException('Responsable de grup ambigu',409);
                $responsible=$contacts[0];
                if(($evidence['state']??null)==='VERIFIED') {
                    $hash=hash('sha256',json_encode(array_values($responsible),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
                    if(!is_string($evidence['contact_fingerprint']??null)
                        ||!hash_equals($hash,$evidence['contact_fingerprint']))
                        throw new RuntimeException('Responsable de grup canviat',409);
                }
            }
        }
        // Re-read the complete physical scope after any SIF round-trip.
        if(($idpag>0 && $this->members($idpag)!==$physicalMembers)
            ||($kind==='G' && $this->contacts($idpag)!==[$responsible]))
            throw new RuntimeException('La compra ha canviat durant la consulta',409);
        $current=($this->web)('SELECT '.self::FIELDS.' FROM inscripcions i'.self::JOIN_COURSE
            .' WHERE i.ID=? LIMIT 2','i',[$id]);
        if($current!==[$root])throw new RuntimeException('La inscripció ha canviat durant la consulta',409);
        $net=0;$paid=0;$items=[];$ids=[];$hasInvoice=false;
        foreach($members as $member) {
            $memberId=self::id($member['ID']??null);
            if(isset($ids[$memberId])||!in_array((string)($member['ESTAT']??''),self::ACTIVE,true)
                ||($member['USOC_PAYMENT_MODEL']??null)==='ENTITY_FINANCING'||(int)($member['HAS_GIFT']??0)!==0
                ||($member['TIPUS_INSC']??null)!==$kind
                ||trim((string)($member['TITOL']??''))==='')throw new RuntimeException('Àmbit acadèmic ambigu',409);
            $ids[$memberId]=true;
            $n=self::cents($member['A_PAGAR']??null);$p=self::cents($member['PAGAMENT']??null);
            if($p>$n)throw new RuntimeException('Imports WEB necessiten conciliació',409);
            $net+=$n;$paid+=$p;
            $relation=$member['FACTURA_RELACIONADA']??null;
            $hasInvoice=$hasInvoice||($relation!==null&&trim((string)$relation)!==''&&(string)$relation!=='0');
            $items[]=[
                'enrollment_id'=>$memberId,'student'=>trim((string)$member['NOM'].' '.(string)$member['COGNOMS']),
                'dni'=>(string)$member['DNI'],'title'=>(string)$member['TITOL'],
                'edition'=>(string)$member['ANY'].' · '.(string)$member['MES'].' · '.(string)$member['CURS'],
                'start'=>(string)$member['DATAI'],'end'=>(string)$member['DATAF'],
                'net'=>self::money($n),'paid'=>self::money($p),'pending'=>self::money($n-$p),
                // Never reconstruct original price using the live tariff.
                'original_price'=>null,'discount'=>null,
            ];
        }
        // In ALL, a fully paid scope remains historical-only. A partially
        // paid scope keeps the ordinary pending route; EXISTING explicitly
        // marks even partial scopes historical-only for receipt recovery.
        if($all)$historical=$paid>0&&$net===$paid;
        if($historical?($paid===0||$net===0):($net<=$paid))return null;
        return ['key'=>$kind==='I'?'I:'.$id:$kind.':'.$idpag,'root_id'=>$id,'idpag'=>$idpag,
            'kind'=>['I'=>'CURS','P'=>'PACK','G'=>'GRUP'][$kind],
            'subject'=>$kind==='G'?trim((string)$responsible['NOM'].' '.(string)$responsible['COGNOMS']):
                trim((string)$root['NOM'].' '.(string)$root['COGNOMS']),
            'net'=>self::money($net),'paid'=>self::money($paid),'pending'=>self::money($net-$paid),
            'members'=>$items,'has_legacy_invoice_reference'=>$hasInvoice,
            'fingerprint'=>hash('sha256',json_encode([$root,$members,$responsible,$evidence],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)),
            'source'=>'WEB_PROJECTION','can_issue_invoice'=>false,'can_register_payment'=>false]+($historical?['historical_search'=>true]:[]);
    }

    private function members(int $idpag):array
    {
        // Deliberately include every row, even inactive/mixed types, to
        // detect collisions and prevent a convenient partial family.
        return ($this->web)('SELECT '.self::FIELDS.' FROM inscripcions i'.self::JOIN_COURSE
            .' WHERE i.IDPAG=? ORDER BY i.ID LIMIT '.(self::MEMBERS_LIMIT+1),'i',[$idpag]);
    }
    private function contacts(int $idpag):array
    {
        return ($this->web)('SELECT NOM,COGNOMS,DNI,CORREU FROM respGrups WHERE IDPAG=? LIMIT 2','i',[$idpag]);
    }
    public static function validateSearch(mixed $criterion,mixed $raw):array
    {
        if(!in_array($criterion,['NAME','SURNAME','DNI','PHONE','IDPAG','SCHOOL','EMAIL','INVOICE','REGALA'],true)
            ||!is_string($raw)||strlen($raw)>80||trim($raw)!==$raw
            ||preg_match('//u',$raw)!==1||preg_match('/[\x00-\x1f\x7f]/',$raw)===1
            ||(!in_array($criterion,['EMAIL','REGALA'],true) && preg_match('/[%_\\\\]/',$raw)===1))
            throw new InvalidArgumentException('Criteri o text de cerca no vàlid',422);
        if($criterion==='IDPAG') {
            try{self::id($raw);}catch(RuntimeException $error){throw new InvalidArgumentException('IDPAG de cerca no vàlid',422);}
        }
        elseif(mb_strlen($raw,'UTF-8')<2)throw new InvalidArgumentException('Introdueix com a mínim dos caràcters',422);
        if($criterion==='INVOICE'&&strlen($raw)>40)throw new InvalidArgumentException('Número de factura no vàlid',422);
        if($criterion==='PHONE'&&!preg_match('/^[0-9+ ().-]{2,32}$/D',$raw))
            throw new InvalidArgumentException('Telèfon de cerca no vàlid',422);
        return [$criterion,$raw];
    }
    private static function id(mixed $raw,bool $zero=false):int
    {
        if($zero && $raw===null)return 0;
        if(!is_int($raw)&&!is_string($raw))throw new RuntimeException('Identificador no vàlid',409);
        if($zero && (string)$raw==='0')return 0;
        if(preg_match('/^[1-9][0-9]{0,9}$/D',(string)$raw)!==1||(int)$raw>2147483647)
            throw new RuntimeException('Identificador no vàlid',409);
        return (int)$raw;
    }
    private static function cents(mixed $raw):int
    {
        if(!is_int($raw)&&!is_string($raw))throw new RuntimeException('Import WEB no vàlid',409);
        if(preg_match('/^(0|[1-9][0-9]{0,8})(?:\.([0-9]{1,2}))?$/D',(string)$raw,$m)!==1)
            throw new RuntimeException('Import WEB no exacte',409);
        return (int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
    }
    private static function money(int $value):string
    {
        return intdiv($value,100).'.'.str_pad((string)($value%100),2,'0',STR_PAD_LEFT);
    }

    /** mysqli adapter compatible with the existing readers on Comvive. */
    public static function rows(object $db,string $sql,string $types,array $params):array
    {
        // The managed read adapter otherwise retains a closed statement and
        // closes it again on its next prepare/disconnect (e.g. school lookup).
        $stmt=$db instanceof InvoiceReadDatabaseConnection
            ? $db->prepareIndependent($sql) : $db->prepare($sql);
        if(!$stmt instanceof mysqli_stmt)throw new RuntimeException('Consulta WEB/INTRA no disponible',503);
        try {
            if(!$stmt->bind_param($types,...$params)||!$stmt->execute()||!$stmt->store_result())
                throw new RuntimeException('Consulta incompleta',503);
            $meta=$stmt->result_metadata();if(!$meta)throw new RuntimeException('Metadades no disponibles',503);
            $row=[];$bindings=[];
            try {
                foreach($meta->fetch_fields() as $field){$row[$field->name]=null;$bindings[]=&$row[$field->name];}
            } finally {$meta->free();}
            if(!$stmt->bind_result(...$bindings))throw new RuntimeException('Consulta incompleta',503);
            $result=[];
            while(($ok=$stmt->fetch())===true) {
                $copy=[];foreach($row as $k=>$v)$copy[$k]=$v;$result[]=$copy;
            }
            if($ok===false||count($result)!==(int)$stmt->num_rows)throw new RuntimeException('Consulta incompleta',503);
            return $result;
        } finally {$stmt->close();}
    }
}

