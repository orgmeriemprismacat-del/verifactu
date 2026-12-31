<?php
declare(strict_types=1);
require_once __DIR__.'/initial-source.php';
require_once __DIR__.'/pending-issue.php';

/** A single identity namespace for reviewed candidates, the coordinator and
 * the production controller. Neither DEV UUIDs nor enrollment family/IDPAG
 * identify a fiscal document. Separate event refs match the durable journal. */
final class MigrationDocumentPlan
{
    const FORMAT='SIF_COORDINATED_DOCUMENTS_V1';
    const MAX_KEYS=200000;
    const RECORD_POLICY='SIF_DEV_RECORDS_NO_PDF_V1';
    static function check(bool $ok,string $why):void{MigrationInitialSource::check($ok,$why);}
    static function key(array $e):string{
        $k=$e['kind']??null;$d=$e['decision']??[];
        if(in_array($k,['INVOICE','BRIDGE','PENDING_ISSUE'],true)){
            self::check(is_int($e['invoice']??null)&&$e['invoice']>0,'DOCUMENT_ID');
            return $k.':'.$e['invoice'];
        }
        if($k==='PRICE'){
            self::check(is_int($d['idpag']??null)&&$d['idpag']>0,'DOCUMENT_PRICE_ID');
            return 'PRICE:'.$d['idpag'];
        }
        self::check($k==='EVENT'&&in_array($d['kind']??null,['CHARGE','REFUND','TRANSFER','EXIT','CREDIT','CHANGE'],true)
            &&is_string($d['ref']??null)&&preg_match('~^[a-zA-Z0-9._/-]{1,64}$~D',$d['ref'])===1,'DOCUMENT_EVENT_ID');
        return 'EVENT:'.$d['kind'].':'.$d['ref'];
    }
    static function stage(array $e):int{
        return match($e['kind']){
            'INVOICE'=>($e['decision']['type']??null)==='F1'?0:1,
            'BRIDGE','PENDING_ISSUE'=>2,'PRICE'=>3,'EVENT'=>($e['decision']['kind']??null)==='CHARGE'?4:5,
            default=>throw new DomainException('INITIAL_DOCUMENT_KIND')};
    }
    static function canonical(mixed $v):mixed{
        if(!is_array($v))return $v;
        if(!array_is_list($v))ksort($v,SORT_STRING);
        foreach($v as &$x)$x=self::canonical($x);unset($x);return $v;
    }
    static function digest(array $e):string{return MigrationInitialSource::hash(self::canonical($e));}
    /** Historical method is display metadata from the exact GESTIO invoice,
     * not settlement evidence. Empty or conflicting values are never invented. */
    static function originalMethod(array $source):?string{
        $method=$source['forma_pagament']??null;
        if(!is_string($method)||trim($method)===''||strlen($method)>40||preg_match('/[\x00-\x1f\x7f]/',$method))return null;
        return $method;
    }
    const HISTORICAL_BRIDGE_POLICY='HISTORICAL_OPTIONAL_BRIDGE_FIELDS_V1';
    static function absentMethod(array $row,string $key):bool{
        return array_key_exists($key,$row)&&($row[$key]===null||(is_string($row[$key])&&trim($row[$key])===''));
    }
    /** Optional metadata approved for an exact existing historical bridge.
     * Invalid nonempty values or conflicting originals are not absence. */
    static function optionalBridgeMethod(array $bridge,array $source):?array{
        $original=self::originalMethod($source);
        $dev=self::originalMethod(['forma_pagament'=>$bridge['FORMA_PAGAMENT']??null]);
        if(($original===null&&!self::absentMethod($source,'forma_pagament'))
            ||($dev===null&&!self::absentMethod($bridge,'FORMA_PAGAMENT')))return null;
        if($original!==null&&$dev!==null&&$original!==$dev)return null;
        if($original!==null)return ['method'=>$original,'method_source'=>'GESTIO_FACTURES'];
        if($dev!==null)return ['method'=>$dev,'method_source'=>'DEV_BRIDGE'];
        return ['method'=>null,'method_source'=>'ORIGINAL_AND_BRIDGE_ABSENT'];
    }
    static function optionalBridgeDecision(array $a,array $source):bool{
        if(($a['bridge_policy']??null)!==self::HISTORICAL_BRIDGE_POLICY||!is_int($a['member_count']??null)||$a['member_count']<0
            ||!array_key_exists('method',$a)||!is_array($a['member_ids']??null)||!array_is_list($a['member_ids'])
            ||count($a['member_ids'])!==$a['member_count'])return false;
        $previous=0;foreach($a['member_ids'] as $id){if(!is_int($id)||$id<=$previous)return false;$previous=$id;}
        $method=$a['method'];$original=self::originalMethod($source);
        return match($a['method_source']??null){
            'GESTIO_FACTURES'=>is_string($method)&&$original===$method,
            'DEV_BRIDGE'=>self::absentMethod($source,'forma_pagament')&&self::originalMethod(['forma_pagament'=>$method])!==null,
            'ORIGINAL_AND_BRIDGE_ABSENT'=>self::absentMethod($source,'forma_pagament')&&$method===null,
            default=>false
        };
    }
    static function originalOrderMatches(array $source,string $order):bool{
        $raw=$source['num_comanda']??null;
        if(!is_string($raw)&&!is_int($raw))return false;
        $original=(string)$raw;
        if(!preg_match('~^[A-Za-z0-9._/-]{1,40}$~D',$order)||$original==='')return false;
        if(ctype_digit($original)&&ctype_digit($order)){
            $a=ltrim($original,'0');$b=ltrim($order,'0');
            return $a!==''&&$a===$b;
        }
        return $original===$order;
    }
    /** Already-existing metadata, not a change of fiscal classification. Never
     * silently truncate or normalize the text captured in DEV. */
    static function historicalDescription(mixed $v):bool{
        return is_string($v)&&trim($v)===$v&&$v!==''&&preg_match('/^.{1,500}$/usD',$v)===1
            &&!preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$v);
    }
    static function historicalRectificationDetail(mixed $v):bool{
        if($v===null)return true;
        // A text note can be conserved verbatim. Structured data, identifiers
        // or environment-specific references must be interpreted before copy.
        return is_string($v)&&strlen($v)<=65535&&preg_match('//u',$v)===1
            &&!preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$v)
            &&!preg_match('~(?:[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}|\buuid\b|\buuid_|\bid[ _-]+(?:factura|factura[ _-]+linia|payment|movement|moviment)\b|https?://|^\s*[\[{])~i',$v);
    }
    const HISTORICAL_RECTIFICATION_DETAILS='GESTIO_HISTORICAL_RECTIFICATION_IDS_V1';
    /** Exact legacy IDs, not auto-increment IDs in DEV or a bank/fiscal proof.
     * The diagnostic established this four-key JSON structure, but every
     * individual value and key multiplicity must still be checked. */
    static function historicalStructuredRectification(mixed $v,int $parent,int $rectifier):bool{
        if(!is_string($v)||strlen($v)>65535||$parent<=0||$rectifier<=0||$parent===$rectifier)return false;
        try{$d=json_decode($v,true,8,JSON_THROW_ON_ERROR);}catch(JsonException){return false;}
        if(!is_array($d)||array_is_list($d)||count($d)!==4)return false;
        $keys=['historical_only','legacy_original_id','legacy_rectification_id','review_reference_sha256'];
        // Duplicate or escaped keys are deliberately not accepted although a
        // general JSON decoder would silently normalize them.
        preg_match_all('/"([A-Za-z0-9_]+)"\s*:/',$v,$m);$rawKeys=$m[1];sort($rawKeys,SORT_STRING);
        $decodedKeys=array_keys($d);sort($decodedKeys,SORT_STRING);
        return $rawKeys===$keys&&$decodedKeys===$keys&&$d['historical_only']===true
            &&$d['legacy_original_id']===$parent&&$d['legacy_rectification_id']===$rectifier
            &&MigrationInitialSource::hex($d['review_reference_sha256']);
    }
    static function historicalRectification(array $x):bool{
        $structured=array_key_exists('details_policy',$x)||array_key_exists('rectifier_invoice',$x);
        if(!is_int($x['invoice']??null)||$x['invoice']<=0||!array_key_exists('details',$x))return false;
        $detailsOK=$structured?count($x)===9&&($x['details_policy']??null)===self::HISTORICAL_RECTIFICATION_DETAILS
            &&is_int($x['rectifier_invoice']??null)&&self::historicalStructuredRectification($x['details'],$x['invoice'],$x['rectifier_invoice'])
            :count($x)===7&&self::historicalRectificationDetail($x['details']);
        return $detailsOK
            &&in_array($x['mode']??null,['DIFERENCIES','SUBSTITUCIO'],true)
            &&is_string($x['reason']??null)&&trim($x['reason'])!==''&&preg_match('/^.{1,80}$/usD',$x['reason'])===1&&!preg_match('/[\x00-\x1f\x7f]/',$x['reason'])
            &&MigrationInitialSource::hex($x['parent_source_digest']??null)
            &&is_string($x['parent_number']??null)&&$x['parent_number']!==''
            &&is_string($x['parent_total']??null)&&preg_match('/^-?[0-9]{1,10}(?:\.[0-9]{1,2})?$/D',$x['parent_total'])===1;
    }
    /** A reference uses the immutable line ORDER, never the DEV auto-ID.
     * Enrich existing canonical links only; no new membership or payment. */
    static function applyRelationReferences(array $rels,array $refs,array $source,int $lineCount):array{
        self::check(array_is_list($refs)&&$refs&&count($refs)<=count($rels),'TRANSFER_RELATION_REFERENCES');
        $positions=[];foreach($rels as $i=>$rel)$positions[$rel['source_type'].':'.$rel['source_id']]=$i;
        $seen=[];
        foreach($refs as $ref){
            self::check(is_array($ref),'TRANSFER_RELATION_REFERENCE');
            $key=($ref['source_type']??'').':'.($ref['source_id']??'');
            $line=$ref['line_order']??null;$order=$ref['ds_order']??null;
            self::check(is_array($ref)&&count($ref)===4&&is_int($ref['source_id']??null)
                &&array_key_exists('line_order',$ref)&&array_key_exists('ds_order',$ref)&&isset($positions[$key])&&!isset($seen[$key])
                &&($line!==null||$order!==null)&&($line===null||(is_int($line)&&$line>=1&&$line<=$lineCount))
                &&($order===null||(is_string($order)&&self::originalOrderMatches($source,$order))),'TRANSFER_RELATION_REFERENCE');
            $i=$positions[$key];$seen[$key]=true;
            if($line!==null)$rels[$i]['line_order']=$line;
            if($order!==null)$rels[$i]['ds_order']=$order;
        }
        return $rels;
    }
    const HISTORICAL_MEMBER_POLICY='HISTORICAL_ORIGINAL_MEMBER_LINK_V1';
    /** Historical NULL is preserved; zero/noncanonical values are not silently
     * converted. Current membership may use zero as its own empty sentinel. */
    static function historicalId(mixed $v,bool $current=false):?int{
        if($v===null||($current&&in_array($v,[0,'0',''],true)))return null;
        self::check((is_int($v)||is_string($v))&&preg_match('/^[1-9][0-9]{0,9}$/D',(string)$v)===1
            &&(int)$v<=2147483647,'TRANSFER_HISTORICAL_LINK_ID');
        return (int)$v;
    }
    static function historicalMember(array $link,array $gest,array $web,array $cols):array{
        foreach(['ID','FACTURA_RELACIONADA','IDPAG'] as $k){
            self::check(array_key_exists($k,$gest)&&array_key_exists($k,$web)
                &&self::historicalId($gest[$k],true)===self::historicalId($web[$k],true),'TRANSFER_HISTORICAL_MEMBER_SOURCE_DIFFERS');
        }
        foreach(['SOURCE_ID','FACTURA_RELACIONADA','IDPAG'] as $k)self::check(array_key_exists($k,$link),'TRANSFER_HISTORICAL_LINK_ID');
        $id=self::historicalId($link['SOURCE_ID']);
        self::check($id!==null&&$id===self::historicalId($gest['ID']),'TRANSFER_HISTORICAL_MEMBER_SOURCE_DIFFERS');
        // WEB DEV is a corroborating source for the stable identity, not
        // the authority for unrelated mutable enrollment fields. GESTIO's
        // complete row is sealed and pinned against WEB PROD at execution.
        self::check(array_key_exists('DNI',$gest)&&array_key_exists('DNI',$web)&&$gest['DNI']===$web['DNI'],'TRANSFER_HISTORICAL_MEMBER_SOURCE_DIFFERS');
        $digest=MigrationInitialSource::digest($gest,$cols);
        return ['source_id'=>$id,'family'=>self::historicalId($link['FACTURA_RELACIONADA']),
            'idpag'=>self::historicalId($link['IDPAG']),'current_family'=>self::historicalId($gest['FACTURA_RELACIONADA'],true),
            'current_idpag'=>self::historicalId($gest['IDPAG'],true),'source_digest'=>$digest];
    }
    /** Keep original family on the fiscal root, original nullable values
     * on each member edge. A divergent positive historical IDPAG needs an
     * exact original order, and a cross-family link needs explicit line/order
     * evidence. No new links or economic events are inferred. */
    static function historicalMemberRelations(array $a,array $source,array $members):array{
        self::check(($a['member_policy']??null)===self::HISTORICAL_MEMBER_POLICY
            &&is_array($a['historical_members']??null)&&array_is_list($a['historical_members'])
            &&count($a['historical_members'])===count($members)&&count($members)>0,'TRANSFER_HISTORICAL_MEMBER_POLICY');
        $byId=[];foreach($members as $m){
            $id=self::historicalId($m['ID']);self::check($id!==null&&!isset($byId[$id]),'TRANSFER_HISTORICAL_MEMBER_POLICY');$byId[$id]=$m;
        }
        $refs=[];foreach($a['relation_references']??[] as $r)if(($r['source_type']??null)==='INSCRIPCIO')$refs[$r['source_id']]=$r;
        $rel=[];$seen=[];$family=(int)$source['factura_relacionada'];
        foreach($a['historical_members'] as $x){
            self::check(is_array($x)&&count($x)===6&&is_int($x['source_id']??null)
                &&array_key_exists('family',$x)&&array_key_exists('idpag',$x)&&array_key_exists('current_family',$x)&&array_key_exists('current_idpag',$x)
                &&MigrationInitialSource::hex($x['source_digest']??null),'TRANSFER_HISTORICAL_MEMBER_POLICY');
            $id=$x['source_id'];$m=$byId[$id]??null;
            self::check($m!==null&&!isset($seen[$id])&&$x['family']===self::historicalId($x['family'])
                &&$x['idpag']===self::historicalId($x['idpag'])
                &&$x['current_family']===self::historicalId($m['FACTURA_RELACIONADA'],true)
                &&$x['current_idpag']===self::historicalId($m['IDPAG'],true),'TRANSFER_HISTORICAL_MEMBER_SOURCE_DIFFERS');
            $seen[$id]=true;$current=$x['current_family'];$historic=$x['family'];
            $ref=$refs[$id]??[];$order=$ref['ds_order']??null;$line=$ref['line_order']??null;
            $orderOK=is_string($order)&&self::originalOrderMatches($source,$order);
            $lineOK=is_int($line)&&$line>0&&$line<=count($a['lines']);
            // The original enrollment family or the exact stored positive link
            // family must be corroborated by the current enrollment in both sources.
            self::check($family>0&&$current!==null&&($current===$family||$current===$historic)
                &&($historic===null||$historic===$family||$historic===$current),'TRANSFER_HISTORICAL_FAMILY_REVIEW');
            if($current!==$family||($historic!==null&&$historic!==$family)){
                self::check($historic===$current&&$x['idpag']!==null&&$x['idpag']===$x['current_idpag']
                    &&($lineOK||$orderOK),'TRANSFER_HISTORICAL_CROSS_FAMILY_REVIEW');
            }
            if($x['idpag']!==null&&$x['idpag']!==$x['current_idpag'])
                self::check($orderOK,'TRANSFER_HISTORICAL_IDPAG_REVIEW');
            $rel[]=['source_type'=>'INSCRIPCIO','source_id'=>$id,'relation_type'=>'ORIGIN','factura_relacionada'=>$historic,
                'idpag'=>$x['idpag'],'visible_alumne'=>0];
        }
        if(($a['before']??null)===1)self::check((bool)array_filter($a['historical_members'],fn($x)=>$x['current_family']===$family),
            'TRANSFER_HISTORICAL_BEFORE_PAYMENT_MEMBER');
        return $rel;
    }
    /** Bind the exact canonical DEV record, not an archival or payment claim. */
    static function recordEvidence(array $e):array{
        $t=$e['dev_transfer']??[];
        $key=self::key($e);
        self::check(($e['record_policy']??null)===self::RECORD_POLICY&&in_array($e['kind'],['INVOICE','BRIDGE','PENDING_ISSUE'],true)
            &&($t['key']??null)===$key&&MigrationInitialSource::hex($t['dev_digest']??null)
            &&MigrationInitialSource::hex($t['source_digest']??null)&&($e['source_digest']??null)===$t['source_digest']
            &&($e['decision']['approved']??null)===true&&!isset($e['decision']['document_archive'])
            &&($e['kind']!=='INVOICE'||!array_key_exists('document',$e['decision'])),'TRANSFER_RECORD_POLICY');
        if($e['kind']==='PENDING_ISSUE')MigrationPendingIssue::proof($e);
        unset($e['decision']['proof']);
        return ['key'=>$key,'dev_digest'=>$t['dev_digest'],'source_digest'=>$t['source_digest'],'entry_digest'=>self::digest($e)];
    }
    static function recordProof(array $proof,array $expected):void{
        self::check(($proof['format']??null)===self::RECORD_POLICY&&($proof['apply_authorized']??null)===false
            &&is_array($proof['records']??null)&&count($proof['records'])<=100
            &&isset($proof['records'][$expected['key']])
            &&self::canonical($proof['records'][$expected['key']])===self::canonical($expected),'TRANSFER_RECORD_PROOF');
    }
    /** Strict equality of reviewed content, original digest and proof. Only
     * DEV verification metadata can be extra. Never choose between different
     * amounts, fiscal decisions, members, original proofs or document bytes. */
    static function comparable(array $e):string{
        unset($e['dev_transfer']);
        // prodJob already treats absent rectifies as the empty list for F1.
        if($e['kind']==='INVOICE'&&($e['decision']['type']??null)==='F1'&&!isset($e['decision']['rectifies']))$e['decision']['rectifies']=[];
        if(in_array($e['kind'],['INVOICE','BRIDGE'],true))unset($e['member_digests']);
        return self::digest($e);
    }
    static function record(array $e,int $file,int $entry,bool $dev):string{
        $extra=in_array($e['kind'],['INVOICE','BRIDGE'],true)&&isset($e['member_digests'])?self::digest($e['member_digests']):'-';
        return implode('|',[self::comparable($e),self::digest($e),$extra,$file,$entry,self::stage($e),$dev?'D':'G']);
    }
    static function add(array &$selected,array &$stats,array &$eventProofs,array $e,int $file,int $entry,bool $dev):void{
        $key=self::key($e);$new=self::record($e,$file,$entry,$dev);
        self::pendingDisjoint($selected,[$key=>true]);
        if($e['kind']==='EVENT'){
            $proof=$e['decision']['proof'];
            self::check(!isset($eventProofs[$proof])||$eventProofs[$proof]===$key,'COORDINATED_EVENT_PROOF_REUSED');
            $eventProofs[$proof]=$key;
        }
        if(!isset($selected[$key])){
            self::check(count($selected)<self::MAX_KEYS,'COORDINATED_CAPACITY');$selected[$key]=$new;return;
        }
        $old=explode('|',$selected[$key]);$next=explode('|',$new);
        self::check($old[6]!==$next[6],'COORDINATED_DUPLICATE_SOURCE');
        self::check($old[0]===$next[0]&&($old[2]==='-'||$next[2]==='-'||$old[2]===$next[2]),'COORDINATED_CONTENT_CONFLICT');
        // Both independently approved, same material and proof. Preserve the
        // stronger DEV verification metadata. No extra entry is generated.
        if($dev)$selected[$key]=$new;
        $stats['overlap_identical']++;
    }
    static function chosen(array $selected,array $e,int $file,int $entry,int $stage):bool{
        $r=explode('|',$selected[self::key($e)]??'');
        return count($r)===7&&(int)$r[3]===$file&&(int)$r[4]===$entry&&(int)$r[5]===$stage;
    }
    static function fingerprints(array $selected):array{
        $out=[];foreach($selected as $k=>$r)$out[$k]=explode('|',$r)[1];return $out;
    }
    static function delta(array $old,array $new):array{
        $out=['new'=>0,'unchanged'=>0,'changed_review'=>0,'not_selected_review'=>0];
        foreach($new as $k=>$digest)$out[!isset($old[$k])?'new':($old[$k]===$digest?'unchanged':'changed_review')]++;
        foreach($old as $k=>$digest)if(!isset($new[$k]))$out['not_selected_review']++;
        return $out;
    }
    static function pendingDisjoint(array $old,array $new):void{
        foreach($new as $key=>$v){
            [$kind,$id]=explode(':',$key,2);
            if($kind==='PENDING_ISSUE')self::check(!isset($old['INVOICE:'.$id])&&!isset($old['BRIDGE:'.$id])
                &&!isset($new['INVOICE:'.$id])&&!isset($new['BRIDGE:'.$id]),'PENDING_ISSUE_OVERLAP');
            if(in_array($kind,['INVOICE','BRIDGE'],true))self::check(!isset($old['PENDING_ISSUE:'.$id])
                &&!isset($new['PENDING_ISSUE:'.$id]),'PENDING_ISSUE_OVERLAP');
        }
    }
    static function supplementDisjoint(array $old,array $new):void{
        self::check(!array_intersect_key($old,$new),'SUPPLEMENT_BASELINE_OVERLAP');
        self::pendingDisjoint($old,$new);
    }
    static function validate(array $p,string $snapshot,string $server):void{
        self::check(($p['format']??null)===self::FORMAT&&($p['status']??null)==='COMPILED_REQUIRES_PROD_PREFLIGHT'
            &&($p['go']??null)==='NO_GO'&&($p['environment']??null)==='production'&&($p['source']??null)==='gestio'
            &&($p['snapshot']??null)===$snapshot&&MigrationInitialSource::hex($snapshot)&&($p['source_server']??null)===$server
            &&MigrationInitialSource::hex($p['dev_final_manifest']??null)&&MigrationInitialSource::hex($p['gestio_index']??null)
            &&MigrationInitialSource::hex($p['sif_dev_index']??null)&&MigrationInitialSource::hex($p['fingerprint_index']??null)
            &&is_array($p['manifests']??null)&&array_is_list($p['manifests'])&&count($p['manifests'])===count(array_unique($p['manifests']))
            &&!array_filter($p['manifests'],fn($h)=>!MigrationInitialSource::hex($h)),'COORDINATED_PLAN_REQUIRED');
    }
}
