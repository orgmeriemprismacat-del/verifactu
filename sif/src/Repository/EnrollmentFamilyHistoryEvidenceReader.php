<?php
declare(strict_types=1);

namespace Prisma\Sif\Repository;

use PDO;

/**
 * #2031: administrative family evidence, not a financial allocation.
 * Only immutable commercial lines + matching frozen WEB snapshots and completed
 * canonical course-change edges may extend a PACK/GRUP across editions/types.
 * Never returns documents, contact details, amounts, tokens or operation UUIDs.
 */
final class EnrollmentFamilyHistoryEvidenceReader
{
    private const MAX_MEMBERS = 500;
    private const MAX_INTENTS = 100;
    private const FIELDS = ['ID','DNI','IDPAG','TIPUS_INSC','ANY','MES','CURS','Grup','ESTAT','MARKERS'];

    private static function rows(PDO $db, string $sql, array $params): array
    {
        $stmt = $db->prepare($sql);
        if (!$stmt instanceof \PDOStatement || !$stmt->execute($params)) {
            throw new \RuntimeException('Family evidence query unavailable');
        }
        try {
            $result = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if ($stmt->errorCode() !== '00000') throw new \RuntimeException('Incomplete family evidence');
            return $result;
        } finally { $stmt->closeCursor(); }
    }

    /** Same exact contact equivalence as INTRA; conflicting values fail closed. */
    public static function uniqueResponsible(array $contacts): array
    {
        if ($contacts===[] || count($contacts)>500) throw new \DomainException('Group responsible changed');
        $first=$contacts[0];
        foreach ($contacts as $row) if ($row!==$first) throw new \DomainException('Group responsible changed');
        return $first;
    }

    private static function id(mixed $raw): int
    {
        if ((!is_int($raw) && !is_string($raw)) || preg_match('/^[1-9][0-9]{0,9}$/D', (string)$raw) !== 1
            || (int)$raw > 2147483647) throw new \DomainException('Invalid family identifier');
        return (int)$raw;
    }

    /** Keep the same token boundary as INTRA's protected note editor and
     * family validator: punctuation does not erase a conflicting marker. */
    public static function assertPackMarkers(array $members,int $pack): void
    {
        foreach ($members as $member) {
            preg_match_all('/(?<![A-Z0-9_])PACK\|([0-9]+)(?![A-Z0-9_])/i',(string)($member['MARKERS']??''),$matches);
            foreach ($matches[1] as $marker) if (self::id($marker)!==$pack)
                throw new \DomainException('Conflicting pack marker');
        }
    }

    /** Same ordered, byte-exact scope encoding as the INTRA reader. */
    public static function fingerprint(array $rows): string
    {
        $tuples = [];
        foreach ($rows as $row) {
            $id = self::id($row['ID'] ?? null);
            if (isset($tuples[$id])) throw new \DomainException('Duplicate family member');
            $tuple = [];
            foreach (self::FIELDS as $field) {
                if (!array_key_exists($field,$row)) throw new \DomainException('Incomplete family row');
                $tuple[] = $row[$field] === null ? null : (string)$row[$field];
            }
            $tuples[$id] = $tuple;
        }
        ksort($tuples,SORT_NUMERIC);
        return hash('sha256',json_encode(array_values($tuples),JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    private static function webRows(PDO $web, int $id): array
    {
        return self::rows($web, 'SELECT m.ID,m.DNI,m.IDPAG,m.TIPUS_INSC,m.ANY,m.MES,m.CURS,m.Grup,
            m.`INSC CURS` AS ESTAT,LEFT(m.OBSERVACIONS,2000) AS MARKERS FROM inscripcions i JOIN inscripcions m ON m.IDPAG=i.IDPAG
            WHERE i.ID=? AND i.IDPAG>0 AND i.TIPUS_INSC IN (\'P\',\'G\') ORDER BY m.ID LIMIT 501', [$id]);
    }

    private static function edition(array $row): array
    {
        return [(string)($row['ANY']??''),(string)($row['MES']??''),(string)($row['CURS']??'')];
    }

    /** Frozen JSON may encode the same month as 3 or 03. Compare only
     * the validated academic identity here; retain byte-exact WEB
     * fingerprints and historical manual-pack audit digests unchanged. */
    public static function sameFrozenEdition(array $frozen,array $web):bool
    {
        $normalize=static function(array $row):?array {
            $year=$row['ANY']??null;$month=$row['MES']??null;$course=$row['CURS']??null;
            if ((!is_string($year)&&!is_int($year))||(!is_string($month)&&!is_int($month))
                ||!is_string($course)||$course===''||!preg_match('/^[0-9]{4}$/D',(string)$year)
                ||!preg_match('/^(?:0?[1-9]|1[0-2])$/D',(string)$month)) return null;
            return [(string)$year,(int)$month,$course];
        };
        $a=$normalize($frozen);$b=$normalize($web);
        return $a!==null&&$a===$b;
    }

    private static function byId(array $rows): array
    {
        if ($rows === [] || count($rows)>self::MAX_MEMBERS) throw new \DomainException('Family scope unavailable');
        $map=[];
        foreach ($rows as $row) {
            $id=self::id($row['ID']??null);
            if (isset($map[$id]) || !is_string($row['DNI']??null) || trim($row['DNI'])===''
                || !in_array((string)($row['ESTAT']??''),['0','1','M','X','C','D'],true)) {
                throw new \DomainException('Invalid family row');
            }
            $map[$id]=$row;
        }
        return $map;
    }

    /**
     * Every current WEB member must be a frozen original or reachable by a
     * unique, completed, same-person change from one. No guessed edges, forks,
     * cycles, unrelated rows, or cross-IDPAG transfers are accepted.
     *
     * @return list<array{id:int,origin:int}>
     */
    public static function resolve(array $rows, array $originalIds, array $events, int $idpag, string $kind): array
    {
        $members=self::byId($rows);
        if (!in_array($kind,['P','G'],true) || $originalIds===[]) throw new \DomainException('Missing family origin');
        $originals=[];
        $first=null;
        foreach ($originalIds as $raw) {
            $id=self::id($raw);
            if (!isset($members[$id]) || isset($originals[$id]) || $members[$id]['TIPUS_INSC']!==$kind)
                throw new \DomainException('Invalid original member');
            $first??=$members[$id];
            if (($kind==='G' && self::edition($members[$id])!==self::edition($first))
                || ($kind==='P' && $members[$id]['DNI']!==$first['DNI'])) {
                throw new \DomainException('Contradictory purchase scope');
            }
            $originals[$id]=true;
        }
        $parents=$children=[];
        foreach ($events as $event) {
            $from=self::id($event['SOURCE_ENROLLMENT_ID']??null);
            $to=self::id($event['TARGET_ENROLLMENT_ID']??null);
            if (!isset($members[$from],$members[$to]) || $from===$to
                || isset($children[$from]) || isset($parents[$to]) || isset($originals[$to])
                || ($event['STATUS']??null)!=='COMPLETED' || empty($event['ACADEMIC_COMPLETED_AT'])
                || (string)$members[$from]['ESTAT']!=='C'
                || $members[$from]['DNI']!==$members[$to]['DNI']) {
                throw new \DomainException('Unverified course-change edge');
            }
            $parents[$to]=$from;
            $children[$from]=$to;
        }
        $result=[];
        foreach ($members as $id=>$row) {
            if (self::id($row['IDPAG']??null)!==$idpag
                || !in_array($row['TIPUS_INSC'],[$kind,'I'],true)
                || ($kind==='P' && $row['DNI']!==$first['DNI'])) {
                throw new \DomainException('Mixed family scope');
            }
            $cursor=$id;
            $seen=[];
            while (!isset($originals[$cursor])) {
                if (isset($seen[$cursor]) || !isset($parents[$cursor])) throw new \DomainException('Unrelated or cyclic member');
                $seen[$cursor]=true;
                $cursor=$parents[$cursor];
            }
            if ((string)$row['ESTAT']==='C' && !isset($children[$id]))
                throw new \DomainException('Missing successor of changed enrollment');
            $result[]=['id'=>$id,'origin'=>$cursor];
        }
        usort($result,static fn(array $a,array $b):int=>$a['id']<=>$b['id']);
        return $result;
    }

    /** Exact canonical commercial line source, not a receipt or inferred payment. */
    public static function lineIds(array $lines, array $members, int $idpag, ?int $pack): array
    {
        $ids=[]; $uuids=[];
        foreach ($lines as $line) {
            $data=json_decode((string)($line['SNAPSHOT_JSON']??''),true,512,JSON_THROW_ON_ERROR);
            $id=self::id($data['source_id']??null);
            $uuid=(string)($line['UUID_LINE']??'');
            if ($uuid==='' || isset($uuids[$uuid]) || isset($ids[$id])
                || ($line['LINE_TYPE']??null)!=='PRODUCT' || ($line['PRODUCT_TYPE']??null)!=='CURS'
                || ($data['source_type']??null)!=='INSCRIPCIO' || self::id($data['idpag']??null)!==$idpag
                || ($pack!==null && self::id($data['pack_id']??null)!==$pack) || !isset($members[$id])) {
                throw new \DomainException('Invalid commercial line scope');
            }
            $m=$members[$id];
            $edition=(string)$m['ANY'].'/'.str_pad((string)$m['MES'],2,'0',STR_PAD_LEFT);
            if ((string)$line['PRODUCT_CODE']!==(string)$m['CURS'] || (string)$line['PRODUCT_EDITION']!==$edition)
                throw new \DomainException('Original edition no longer matches commercial line');
            $ids[$id]=$uuid;
            $uuids[$uuid]=true;
        }
        if ($ids===[] || count($ids)>self::MAX_MEMBERS) throw new \DomainException('Missing commercial lines');
        return $ids;
    }

    /** Manual PACK has no Redsys intent. Only a paired, committed fiscal
     * command with exact original members can replace that evidence. */
    public static function manualPackMembers(array $members):array
    {
        $out=[];
        foreach($members as $id=>$row){
            $out[(string)$id]=hash('sha256',json_encode([(string)$id,(string)$row['DNI'],self::edition($row)],
                JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
        }
        ksort($out,SORT_NUMERIC);return $out;
    }

    private static function assertManualPack(PDO $sif,string $uuid,int $idpag,array $members):void
    {
        $rows=self::rows($sif,"SELECT a.CHANGESET_JSON,d.CHANGESET_JSON AS DISPATCH_JSON
            FROM sif_audit_event a JOIN sif_audit_event d ON d.RESOURCE_TYPE=a.RESOURCE_TYPE AND d.RESOURCE_ID=a.RESOURCE_ID
                AND d.REQUEST_ID=a.REQUEST_ID AND BINARY d.ACTOR_ID=BINARY a.ACTOR_ID AND d.AFTER_HASH=a.AFTER_HASH
                AND d.ACTION='DISPATCH' AND d.RESULT='REQUESTED' AND d.SOURCE_ENVIRONMENT='DEVELOPMENT' AND d.SOURCE_CHANNEL='INTRANET'
            JOIN factura f ON f.UUID_FACTURA=JSON_UNQUOTE(JSON_EXTRACT(a.CHANGESET_JSON,'$.uuid_factura'))
                AND f.IDEMPOTENCY_KEY=JSON_UNQUOTE(JSON_EXTRACT(d.CHANGESET_JSON,'$.idempotency_key'))
                AND f.ESTAT_FACTURA='ISSUED' AND f.TIPUS_FACTURA='F1'
            WHERE a.RESOURCE_TYPE IN ('MANUAL_SHARED_FISCAL_COMMAND','MANUAL_HISTORICAL_FISCAL_COMMAND') AND a.ACTION='COMPLETE' AND a.RESULT='SUCCEEDED'
              AND a.SOURCE_ENVIRONMENT='DEVELOPMENT' AND a.SOURCE_CHANNEL='INTRANET'
              AND JSON_UNQUOTE(JSON_EXTRACT(a.CHANGESET_JSON,'$.uuid_operation'))=? LIMIT 501",[$uuid]);
        if($rows===[]||count($rows)>500)throw new \DomainException('Missing original manual PACK command');
        foreach($rows as $row){
        $done=json_decode($row['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
        $dispatch=json_decode($row['DISPATCH_JSON'],true,32,JSON_THROW_ON_ERROR);
        $ids=array_keys($members);sort($ids,SORT_NUMERIC);
        if(($dispatch['scope']??null)!==($done['scope']??null)||($done['scope']['kind']??null)!=='PACK'
            ||($done['scope']['idpag']??null)!==$idpag||($done['scope']['member_ids']??null)!==$ids
            ||($done['member_evidence']??null)!==self::manualPackMembers($members))
            throw new \DomainException('Manual PACK original members differ');
        }
    }

    private static function readCanonical(PDO $web, PDO $sif, array $members, int $idpag, string $kind, ?string $directUc004Invoice=null): array
    {
        // Look up BOTH types to detect IDPAG reuse/collision, not just the type
        // selected by the browser. The source contracts are those of
        // GroupInvoiceCommercialStager and PackPaymentCommercialStager.
        $prefix='IDPAG:'.$idpag;
        $operations=self::rows($sif,"SELECT UUID_OPERATION,SOURCE_TYPE,SOURCE_ID,OPERATION_TYPE,STATUS,CLASSIFICATION_REASON,CLASSIFICATION,SOURCE_CHANNEL,IDEMPOTENCY_KEY,UUID_FACTURA
            FROM commercial_operation WHERE (SOURCE_TYPE='GRUP_INVOICE' AND SOURCE_ID=?)
              OR (SOURCE_TYPE='PACK_PAYMENT' AND SOURCE_ID LIKE CONCAT(?, '|PACK:%')) LIMIT 2",[$prefix,$prefix]);
        if ($operations===[]) {
            // Distinguish a genuinely unregistered legacy group from an
            // incomplete/conflicting SIF family. A bank snapshot without the
            // commercial origin must never authorize the legacy fallback.
            $intents=self::rows($sif,"SELECT UUID_INTENT FROM redsys_payment_intent
                WHERE IDPAG=? AND SOURCE_TYPE IN ('PACK','GRUP') LIMIT 1",[$idpag]);
            if ($intents!==[]) throw new \DomainException('Missing commercial origin');
            return ['state'=>'NO_CANONICAL'];
        }
        if (count($operations)!==1) throw new \DomainException('No unique commercial family');
        $op=$operations[0]; $pack=null;
        if ($kind==='G') {
            if ($op['SOURCE_TYPE']!=='GRUP_INVOICE' || $op['OPERATION_TYPE']!=='GROUP_INVOICE'
                || $op['SOURCE_ID']!==$prefix) throw new \DomainException('Wrong group origin');
        } else {
            if ($op['SOURCE_TYPE']!=='PACK_PAYMENT' || $op['OPERATION_TYPE']!=='PACK_PAYMENT'
                || preg_match('/^'.preg_quote($prefix,'/').'\|PACK:([1-9][0-9]{0,9})$/D',(string)$op['SOURCE_ID'],$m)!==1)
                throw new \DomainException('Wrong pack origin');
            $pack=self::id($m[1]);
        }
        $scoped=($op['CLASSIFICATION_REASON']??null)==='RECIPIENT_SCOPED_EDUCATIONAL_OBLIGATION';
        // Only the locked invoice-link owner may use the native direct UC004
        // proof. Administrative/legacy/manual callers retain their old gate.
        if($scoped&&($kind!=='G'||$directUc004Invoice===null||!$sif->inTransaction()
            ||getenv('SIF_ENV')!=='development'||!\Prisma\Sif\Service\ManualLinkedRuntime::fenceEnabled()
            ||($op['UUID_FACTURA']??null)!==$directUc004Invoice||($op['SOURCE_CHANNEL']??null)!=='WEB'
            ||($op['CLASSIFICATION']??null)!=='BILLABLE'||($op['IDEMPOTENCY_KEY']??null)!=='UC016|GROUP_INVOICE|'.$prefix))
            throw new \DomainException('Scoped group requires original UC004 owner');
        $statuses=['READY_FOR_INVOICE','READY_FOR_PAYMENT','PAID','INVOICED','COMPLETED'];
        if($scoped)$statuses=array_merge($statuses,['CONFIRMED','PARTIALLY_PAID']);
        if (!in_array($op['STATUS'],$statuses,true))
            throw new \DomainException('Commercial family not confirmed');
        $uuid=(string)$op['UUID_OPERATION'];
        $lines=self::rows($sif,'SELECT UUID_LINE,LINE_TYPE,PRODUCT_TYPE,PRODUCT_CODE,PRODUCT_EDITION,PARTICIPANT_PARTY_KEY,SNAPSHOT_JSON,PRICE_RULE_VERSION,NET_AMOUNT
            FROM commercial_operation_line WHERE UUID_OPERATION=? ORDER BY ORDRE LIMIT 501',[$uuid]);
        $ids=self::lineIds($lines,$members,$idpag,$pack);

        $responsibleDni=null;
        if ($scoped) {
            // UC088 stores enrollment-keyed participants with no personal NIF
            // and no fictional PAYER. Prove the exact already-issued native
            // fiscal root and the immutable family under the caller's FLOW.
            $native=Uc004MultilineEconomicJournal::discover($sif,$directUc004Invoice);
            if($native===null)throw new \DomainException('Scoped group requires original UC004 owner');
            $account=(new Uc004MultilineEconomicJournal())->account($sif,$directUc004Invoice);
            \Prisma\Sif\Service\Uc004MultilineCommercialBinding::assertLinked($sif,$account,$uuid,'GRUP',$idpag);
            $parties=self::rows($sif,"SELECT PARTY_KEY,PARTY_ROLE,NIF_CIF,NOM_RAO,LINE_AMOUNT,SNAPSHOT_JSON
                FROM commercial_operation_party WHERE UUID_OPERATION=? AND PARTY_ROLE IN ('PARTICIPANT','PAYER')
                ORDER BY PARTY_KEY LIMIT 502",[$uuid]);
            $names=self::rows($web,'SELECT ID,NOM,COGNOMS FROM inscripcions WHERE IDPAG=? ORDER BY ID LIMIT 501',[$idpag]);
            self::assertScopedUc004Participants($account,$idpag,$ids,$lines,$parties,$names);
        } elseif ($kind==='G') {
            // GRUP also supports manual/transfer receipts: its canonical
            // participants are separate from the fiscal recipient. Check each
            // exact line's participant and the original responsible party.
            $parties=self::rows($sif,"SELECT PARTY_KEY,PARTY_ROLE,NIF_CIF,PRODUCT_CODE,PRODUCT_EDITION,SNAPSHOT_JSON
                FROM commercial_operation_party WHERE UUID_OPERATION=? AND
                (PARTY_ROLE='PARTICIPANT' OR (PARTY_ROLE='PAYER' AND PARTY_KEY=?)) LIMIT 502",
                [$uuid,'group-responsible-idpag:'.$idpag]);
            if (count($parties)!==count($ids)+1) throw new \DomainException('Incomplete group participants');
            $participantKeys=[];
            foreach ($parties as $party) {
                $snapshot=json_decode((string)$party['SNAPSHOT_JSON'],true,512,JSON_THROW_ON_ERROR);
                if ($party['PARTY_ROLE']==='PAYER') {
                    if ($responsibleDni!==null || $party['PARTY_KEY']!=='group-responsible-idpag:'.$idpag
                        || ($snapshot['source']??null)!=='legacy_respGrups'
                        || self::id($snapshot['idpag']??null)!==$idpag
                        || !is_string($party['NIF_CIF']) || trim($party['NIF_CIF'])==='') {
                        throw new \DomainException('Invalid canonical group responsible');
                    }
                    $responsibleDni=$party['NIF_CIF'];
                    continue;
                }
                $id=self::id($snapshot['source_id']??null);
                $key='legacy-inscription:'.$id;
                if (($snapshot['source']??null)!=='legacy_inscripcions' || !isset($ids[$id])
                    || isset($participantKeys[$key]) || $party['PARTY_KEY']!==$key
                    || $party['NIF_CIF']!==trim($members[$id]['DNI'])) {
                    throw new \DomainException('Invalid canonical group participant');
                }
                $participantKeys[$key]=$ids[$id];
            }
            if ($responsibleDni===null || count($participantKeys)!==count($ids))
                throw new \DomainException('Missing canonical group responsible');
            foreach ($lines as $line) {
                if (($participantKeys[$line['PARTICIPANT_PARTY_KEY']]??null)!==$line['UUID_LINE'])
                    throw new \DomainException('Group participant does not own commercial line');
            }
        }
        // PACK's commercial party can be a third-party payer. Its frozen
        // enrollment snapshot is mandatory. For GRUP it corroborates the
        // separate commercial participants, when bank intents exist.
        $intents=self::rows($sif,"SELECT ".($scoped?'*':'SOURCE_TYPE,SOURCE_ID,SNAPSHOT_JSON')." FROM redsys_payment_intent
            WHERE IDPAG=? AND SOURCE_TYPE IN ('PACK','GRUP') ORDER BY UUID_INTENT LIMIT 101".($scoped?' FOR UPDATE':''),[$idpag]);
        // Only a definitive signed refusal of the original UC088 request
        // can coexist with this unpaid native F1. Legacy, open, expired,
        // approved, or otherwise uncertain orders still require reconciliation.
        if($kind==='P'&&$intents===[])self::assertManualPack($sif,$uuid,$idpag,$members);
        if (count($intents)>self::MAX_INTENTS)
            throw new \DomainException('Missing bounded original snapshot');
        foreach ($intents as $intent) {
            $s=json_decode((string)$intent['SNAPSHOT_JSON'],true,512,JSON_THROW_ON_ERROR);
            if($scoped&&!(new SharedRecipientScopeRepository())->isFinalScopedDeclineForInvoice($sif,$uuid,$idpag,$intent))
                throw new \DomainException('Scoped group bank origin requires reconciliation');
            if ($intent['SOURCE_TYPE']!==($kind==='G'?'GRUP':'PACK')
                || ($kind==='G' && ($scoped?$intent['SOURCE_ID']!==(string)$idpag:preg_match('/^'.preg_quote($prefix,'/').'\|PAID_BEFORE:[0-9]+$/D',(string)$intent['SOURCE_ID'])!==1))
                || ($kind==='P' && self::id($intent['SOURCE_ID'])!==$pack)
                || ($s['operation']['uuid']??null)!==$uuid || self::id($s['payment']['idpag']??null)!==$idpag
                || !is_array($s['items']??null) || count($s['items'])!==count($ids)) {
                throw new \DomainException('Conflicting frozen purchase');
            }
            $seen=[];
            foreach ($s['items'] as $item) {
                $row=$item['inscription']??[];
                $id=self::id($row['ID']??null);
                if (!isset($ids[$id]) || isset($seen[$id]) || ($item['operation_line_uuid']??null)!==$ids[$id]
                    || self::id($row['IDPAG']??null)!==$idpag || ($row['TIPUS_INSC']??null)!==$kind
                    || ($row['DNI']??null)!==$members[$id]['DNI'] || !self::sameFrozenEdition($row,$members[$id])) {
                    throw new \DomainException('Frozen purchase member mismatch');
                }
                $seen[$id]=true;
            }
            if ($kind==='G'&&!$scoped) {
                $dni=$s['responsible']['DNI']??null;
                if (!is_string($dni) || trim($dni)==='' || ($responsibleDni!==null && $responsibleDni!==$dni))
                    throw new \DomainException('Conflicting group responsible');
                $responsibleDni=$dni;
            }
        }
        $contactFingerprint=null;
        if ($kind==='G') {
            $contact=self::uniqueResponsible(self::rows($web,'SELECT NOM,COGNOMS,DNI,CORREU FROM respGrups WHERE IDPAG=? ORDER BY ID LIMIT 501',[$idpag]));
            if (!is_string($contact['DNI']??null)||trim($contact['DNI'])===''||(!$scoped&&$contact['DNI']!==$responsibleDni))
                throw new \DomainException('Group responsible changed');
            $contactFingerprint=hash('sha256',json_encode(array_values($contact),JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        } else {
            // A conflicting PACK marker must not be overridden by a matching
            // IDPAG or a valid change event.
            self::assertPackMarkers($members,$pack);
        }

        $keys=array_keys($members); $marks=implode(',',array_fill(0,count($keys),'?'));
        $events=self::rows($sif,"SELECT SOURCE_ENROLLMENT_ID,TARGET_ENROLLMENT_ID,STATUS,ACADEMIC_COMPLETED_AT
            FROM course_change_event WHERE SOURCE_ENROLLMENT_ID IN ($marks) OR TARGET_ENROLLMENT_ID IN ($marks)
            ORDER BY UUID_EVENT LIMIT 1001",[...$keys,...$keys]);
        if (count($events)>1000) throw new \DomainException('Course change scope too large');
        return ['state'=>'VERIFIED','origins'=>self::resolve(array_values($members),array_keys($ids),$events,$idpag,$kind),
            'contact_fingerprint'=>$contactFingerprint];
    }

    /** UC088 native participant proof; no invented PAYER or recipient/contact
     * equality. The caller additionally verifies the fiscal recipient and
     * every cent of the shared commercial/receipt scope. */
    public static function assertScopedUc004Participants(array $account,int $idpag,array $ids,array $lines,array $parties,array $names):void
    {
        $targets=$account['targets']??[];
        $memberIds=array_keys($ids);sort($memberIds,SORT_NUMERIC);
        if($idpag<1||count($memberIds)<2||count($memberIds)>100||count($targets)!==count($ids)
            ||count($lines)!==count($ids)||count($parties)!==count($ids)||count($names)!==count($ids)
            ||array_filter($account['events']??[],static fn(array $e):bool=>($e['kind']??null)==='CORRECTION')!==[])
            throw new \DomainException('Scoped group original member scope differs');
        $nameMap=[];
        foreach($names as $row){
            $id=self::id($row['ID']??null);
            if(!isset($ids[$id])||isset($nameMap[$id])||!array_key_exists('NOM',$row)||!array_key_exists('COGNOMS',$row)
                ||(!is_string($row['NOM'])&&$row['NOM']!==null)||(!is_string($row['COGNOMS'])&&$row['COGNOMS']!==null))
                throw new \DomainException('Scoped group participant identity differs');
            $nameMap[$id]=trim((string)$row['NOM'].' '.(string)$row['COGNOMS'])?:'Inscripcio '.$id;
        }
        $byParty=[];
        foreach($parties as $party){
            $snap=json_decode((string)($party['SNAPSHOT_JSON']??''),true,32,JSON_THROW_ON_ERROR);
            $id=self::id($snap['source_id']??null);
            $key='enrollment:'.$id;
            if(($snap['source_type']??null)!=='INSCRIPCIO'||!isset($ids[$id],$nameMap[$id])
                ||isset($byParty[$key])||($party['PARTY_ROLE']??null)!=='PARTICIPANT'
                ||($party['PARTY_KEY']??null)!==$key||!array_key_exists('NIF_CIF',$party)||$party['NIF_CIF']!==null
                ||($party['NOM_RAO']??null)!==$nameMap[$id])
                throw new \DomainException('Scoped group participant identity differs');
            $byParty[$key]=$party;
        }
        $seen=[];
        foreach($lines as $line){
            $snap=json_decode((string)($line['SNAPSHOT_JSON']??''),true,32,JSON_THROW_ON_ERROR);
            $id=self::id($snap['source_id']??null);$key='enrollment:'.$id;
            $target=$targets['M:'.$id]??null;$party=$byParty[$key]??null;
            if(!isset($ids[$id])||isset($seen[$id])||$ids[$id]!==($line['UUID_LINE']??null)
                ||($snap['source_type']??null)!=='INSCRIPCIO'||self::id($snap['idpag']??null)!==$idpag
                ||($line['PRICE_RULE_VERSION']??null)!=='UC088-SCOPED-V1'
                ||($line['PARTICIPANT_PARTY_KEY']??null)!==$key||!is_array($party)
                ||\Prisma\Sif\Service\ManualLinkedSettlementPolicy::cents($party['LINE_AMOUNT']??null)!==\Prisma\Sif\Service\ManualLinkedSettlementPolicy::cents($line['NET_AMOUNT']??null)
                ||($target['kind']??null)!=='MEMBER'||($target['id_insc']??null)!==$id||($target['idpag']??null)!==$idpag
                ||!is_int($target['total']??null)||$target['total']<=0
                ||\Prisma\Sif\Service\ManualLinkedSettlementPolicy::cents($line['NET_AMOUNT']??null)!==$target['total'])
                throw new \DomainException('Scoped group original member scope differs');
            $seen[$id]=true;
        }
        if(count($seen)!==count($ids))throw new \DomainException('Scoped group original member scope differs');
    }

    public function read(PDO $web, PDO $sif, int $id, ?string $directUc004Invoice=null): array
    {
        $rows=self::webRows($web,$id);
        try {
            $members=self::byId($rows);
            $root=$members[$id]??null;
            if ($root===null || !in_array($root['TIPUS_INSC'],['G','P'],true)) throw new \DomainException('Unknown root');
            $idpag=self::id($root['IDPAG']);
            $canonical=self::readCanonical($web,$sif,$members,$idpag,$root['TIPUS_INSC'],$directUc004Invoice);
            // Observe repeatable evidence without promising a cross-DB lock.
            if (self::webRows($web,$id)!==$rows
                || self::readCanonical($web,$sif,$members,$idpag,$root['TIPUS_INSC'],$directUc004Invoice)!==$canonical
                || self::webRows($web,$id)!==$rows) throw new \DomainException('Family changed during read');
            if ($canonical['state']==='NO_CANONICAL') return ['state'=>'NO_CANONICAL','fingerprint'=>self::fingerprint($rows)];
            return ['state'=>'VERIFIED','fingerprint'=>self::fingerprint($rows),'origins'=>$canonical['origins'],
                'contact_fingerprint'=>$canonical['contact_fingerprint']];
        } catch (\DomainException | \JsonException $error) {
            // Fixed categories only: no IDPAG, member identity or SQL in logs.
            $reason=match($error->getMessage()) {
                'Frozen purchase member mismatch'=>'FROZEN_MEMBER',
                'Conflicting frozen purchase'=>'FROZEN_PURCHASE',
                'Missing commercial origin','No unique commercial family'=>'COMMERCIAL_ORIGIN',
                'Invalid commercial line scope','Original edition no longer matches commercial line'=>'COMMERCIAL_LINE',
                'Missing original manual PACK command','Manual PACK original members differ'=>'MANUAL_PACK',
                'Conflicting pack marker'=>'PACK_MARKER',
                'Unverified course-change edge','Missing successor of changed enrollment','Unrelated or cyclic member'=>'CHANGE_GRAPH',
                'Mixed family scope','Contradictory purchase scope','Invalid family row'=>'FAMILY_SCOPE',
                'Group responsible changed','Conflicting group responsible'=>'GROUP_RESPONSIBLE',
                'Scoped group requires original UC004 owner','Scoped group original member scope differs','Scoped group participant identity differs','Scoped group bank origin requires reconciliation'=>'SCOPED_GROUP',
                'Family changed during read'=>'REVALIDATION',
                default=>'CANONICAL_EVIDENCE',
            };
            error_log('SIF_STUDENT_FAMILY_EVIDENCE_REVIEW reason='.$reason);
            // Preserve the actual controlled caller for the dedicated locked
            // link owner; ordinary administrative reads still return REVIEW.
            if($directUc004Invoice!==null)throw $error;
            return ['state'=>'REVIEW'];
        }
    }
}
