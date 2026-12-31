<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Repository\SifAuditEventRepository;

/** FAC044 aggregate owner. Each independently authorized source keeps its
 * native scoped writer and evidence; the parent journal owns the ONE SIF
 * transaction and ONE durable WEB projection. Never replay a child by itself. */
final class StudentWalletMultiOriginTransfer
{
    private const RESOURCE='FAC044_WALLET_MULTI_ORIGIN';
    private const ACTION='FAC044_MULTI_ORIGIN_VERIFIED';
    private static function need(bool $ok):void
    {if(!$ok)throw new \DomainException('REVIEW: multi-origin transfer not independently accredited');}
    private static function sha(array $v):string{return TransitionalCourseChangeEventBinding::digest($v);}

    public static function childRequest(string $request,int $origin):string
    {
        self::need(CourseReceiptOwnershipJournal::uuid($request)&&$origin>0);
        $h=hash('sha256','FAC044|MULTI_ORIGIN|'.$request.'|'.$origin);
        return substr($h,0,8).'-'.substr($h,8,4).'-5'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20,12);
    }

    public static function handles(mixed $action):bool
    {return in_array($action,['draft_wallet_multi_origin','preview_wallet_multi_origin','confirm_wallet_multi_origin','recover_wallet_multi_origin'],true);}

    public static function command(array $cmd):array
    {
        $action=$cmd['action']??null;$draft=$action==='draft_wallet_multi_origin';$confirm=$action==='confirm_wallet_multi_origin';
        self::need(self::handles($action)&&count($cmd)===($confirm?5:4)&&CourseReceiptOwnershipJournal::uuid($cmd['request_id']??null)
            &&is_array($cmd['origins']??null)&&array_is_list($cmd['origins'])&&count($cmd['origins'])>=2&&count($cmd['origins'])<=10
            &&(!$confirm||CourseReceiptOwnershipJournal::sha($cmd['review_token']??null)));
        $target=PendingRefundRuntimeOwner::directSelection($cmd['selected']??null);
        $origins=[];$amounts=[];$total=0;
        foreach($cmd['origins'] as $entry){
            self::need(is_array($entry)&&count($entry)===($draft?3:2));
            $s=PendingRefundRuntimeOwner::directSelection(array_intersect_key($entry,['id'=>true,'dni'=>true]));
            self::need($s['id']!==$target['id']&&!isset($origins[$s['id']]));
            $origins[$s['id']]=$s['dni'];
            if($draft){
                $n=$entry['amount_cents']??null;self::need(is_int($n)&&$n>0&&$n<=999999999999-$total);
                $amounts[$s['id']]=$n;$total+=$n;
            }
        }
        ksort($origins,SORT_NUMERIC);ksort($amounts,SORT_NUMERIC);
        return [$action,$cmd['request_id'],$target,$origins,$amounts,$cmd['review_token']??null];
    }

    public static function approval(array $record,string $request,string $actor,array $origins,int $target,string $now):array
    {
        self::need(count($record)===5&&($record['schema']??null)==='FAC044_MULTI_ORIGIN_APPROVAL_V1'
            &&($record['request_id']??null)===$request&&($record['actor_id']??null)===$actor&&($record['destination']??null)===$target
            &&is_array($record['children']??null)&&array_diff_key($record['children'],$origins)===[]&&array_diff_key($origins,$record['children'])===[]);
        ksort($record['children'],SORT_NUMERIC);
        foreach($origins as $id=>$_){
            $a=$record['children'][$id];
            self::need(is_array($a)&&in_array($a['schema']??null,['FAC044_FREE_SCOPED_APPROVAL_V1',StudentWalletFiscalHandoff::APPROVAL,StudentWalletFiscalProducer::APPROVAL],true));
            $record['children'][$id]=StudentWalletDirectTransfer::approval($a,self::childRequest($request,$id),$actor,$id,$target,$now);
        }
        if(self::native($record))self::batchClaims($record);
        return $record;
    }

    public static function readApproval(PDO $sif,PDO $web,array $cfg,string $request,string $actor,array $origins,int $target):array
    {
        CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
        $dir=RefundRegistrationEvidenceSource::assertPrivateDirectory($cfg['approval_directory']);
        $path=$dir.'/multi-transfer-'.$request.'.json';
        self::need(!is_writable($dir)&&!is_writable($path));
        $e=json_decode(RefundRegistrationEvidenceSource::readPrivateFile($path,262144),true,8,JSON_THROW_ON_ERROR);
        self::need(is_array($e)&&count($e)===2&&is_string($e['payload']??null)&&is_string($e['signature']??null));
        $payload=base64_decode($e['payload'],true);$sig=base64_decode($e['signature'],true);
        self::need(is_string($payload)&&is_string($sig)&&$sig!==''&&function_exists('openssl_verify')
            &&openssl_verify($payload,$sig,$cfg['approval_public_key'],OPENSSL_ALGO_SHA256)===1);
        $record=json_decode($payload,true,32,JSON_THROW_ON_ERROR);
        self::need(is_array($record));
        return self::approval($record,$request,$actor,$origins,$target,CourseReceiptOwnershipJournal::clock($sif));
    }

    private static function pair(array $baseline,int $origin,int $target):array
    {
        self::need(isset($baseline[$origin],$baseline[$target]));
        $p=[$origin=>$baseline[$origin],$target=>$baseline[$target]];ksort($p,SORT_NUMERIC);return $p;
    }

    /** A common issued invoice may cover separate direct member lines.
     * A V2 batch may also share the original only with a complete native
     * suffix of distinct member corrections (no new issuance). */
    private static function sameSourceFamily(array $baseline,int $first,int $other):bool
    {
        $a=$baseline[$first];$b=$baseline[$other];
        return isset($a['shared_family'],$b['shared_family'])
            &&in_array($a['shared_family']['owner'],['PACK','GRUP'],true)
            &&$a['idpag']===$b['idpag']&&$a['shared_family']===$b['shared_family'];
    }

    /** A shared original is authorized only by the exact signed V2 parent.
     * Each child names a distinct R/classification or ALL name the one
     * native multi-member correction. Partial duplicate sets are forbidden.
     * V3 preparation never reserves/emits a shared original per child. */
    public static function sharedCorrectionSet(?array $parent,array $child,string $doc,array $scope):array
    {
        if($parent===null)return [];
        $children=$parent['children']??[];
        $id=$child['origin'];
        $owners=[];
        foreach($children as $origin=>$a){
            if($a['schema']===StudentWalletFiscalHandoff::APPROVAL&&isset($a['fiscal_documents']['corrections'][$doc]))
                $owners[$origin]=$a['fiscal_documents']['corrections'][$doc];
        }
        if(count($owners)<2)return [];
        self::need(count($children)>=2&&count($children)<=10
            &&($children[$id]??null)===$child&&isset($owners[$id])
            &&$parent['destination']===$child['destination']&&$parent['actor_id']===$child['actor_id']
            &&!isset($scope['baseline'][$child['destination']]['shared_family']));
        $family=$scope['baseline'][$id]['shared_family']??null;
        self::need(is_array($family)&&in_array($family['owner']??null,['PACK','GRUP'],true));
        $joint=count(array_unique(array_column($owners,'rectification_invoice_uuid')))===1;
        $first=reset($owners);
        $claims=[$doc=>true];$set=[];
        foreach($children as $origin=>$a){
            self::need($a['schema']===StudentWalletFiscalHandoff::APPROVAL
                &&$a['origin']===$origin&&$a['destination']===$parent['destination']
                &&$a['actor_id']===$parent['actor_id']&&$a['request_id']===self::childRequest($parent['request_id'],$origin));
            if(!isset($owners[$origin]))continue;
            self::need(isset($family['members'][$origin]));
            $c=$owners[$origin];$r=$c['rectification_invoice_uuid'];$k=$c['classification_event_uuid'];
            if($joint){
                self::need($c===$first&&CourseReceiptOwnershipJournal::uuid($r)&&CourseReceiptOwnershipJournal::uuid($k)
                    &&$doc!==$r&&$doc!==$k&&$r!==$k);
            }else foreach([$r,$k] as $v){self::need(CourseReceiptOwnershipJournal::uuid($v)&&!isset($claims[$v]));$claims[$v]=true;}
            $set[$origin]=$r;
        }
        ksort($set,SORT_NUMERIC);return $set;
    }

    /** Collect the complete joint correction from each durable child;
     * one missing, extra or changed member makes the entire parent invalid. */
    public static function jointGroups(array $factsByOrigin,?string $batch=null):array
    {
        $groups=[];$seen=[];
        foreach($factsByOrigin as $origin=>$facts){
            foreach($facts['joint_corrections']??[] as $doc=>$group){
                $batch??=$group['parent_request'];
                $request=self::childRequest($batch,$origin);
                StudentWalletFiscalHandoff::jointClaims($facts,$request,$batch);
                self::need(!isset($groups[$doc])||self::sha($groups[$doc])===self::sha($group));
                $groups[$doc]=$group;$seen[$doc][$origin]=true;
            }
        }
        foreach($groups as $doc=>$g)self::need(array_diff_key($seen[$doc],$g['member_cents'])===[]
            &&array_diff_key($g['member_cents'],$seen[$doc])===[]);
        ksort($groups,SORT_STRING);return $groups;
    }

    /** Both the fiscal capacity by invoice and the commercial obligation
     * must cover ALL sources, not merely each source in isolation. */
    public static function aggregate(array $fresh,array $baseline,int $target):array
    {
        self::need(count($fresh)>=2&&count($fresh)<=10&&count($baseline)===count($fresh)+1&&isset($baseline[$target]));
        $groups=self::jointGroups(array_map(static fn(array $f):array=>$f['fiscal_facts']??[],$fresh));
        $total=0;$roots=[];$selectedLots=[];$sourceDocs=[];$sourceLines=[];$dest=[];$destFiscal=[];$capacity=null;$price=null;$taken=$retained=[];$lots=0;$children=0;$sharedFiscal=[];$fiscalClaims=[];$jointCents=[];
        foreach($fresh as $origin=>$f){
            $scope=$f['scope'];$p=$scope['parts'];$terms=$scope['terms'];
            $payload=$f['plan']['manifest']['payload'];
            self::need($payload['id_insc_origin']===$origin&&$payload['id_insc_destination']===$target);
            self::need($origin!==$target&&$scope['origin']===$origin&&$scope['destination']===$target
                &&self::sha($scope['baseline'])===self::sha(self::pair($baseline,$origin,$target)));
            $cap=$terms['destination_capacity'];$limit=$terms['destination']['price_cents'];
            if($capacity===null){$capacity=$cap;$price=$limit;}else self::need($cap===$capacity&&$limit===$price);
            self::need($terms['destination']['payment_cents']===$baseline[$target]['before_cents']);
            $n=array_sum($p);self::need($n>0&&$n<=999999999999-$total&&$n<=$baseline[$origin]['before_cents']);
            $total+=$n;$taken[$origin]=$n;$retained[$origin]=$baseline[$origin]['before_cents']-$n;$lots+=count($p);
            self::need(array_diff_key($p,$scope['attributions'])===[]&&array_diff_key($scope['attributions'],$p)===[]);
            foreach($scope['attributions'] as $lot=>$r){
                $root=$r['root_movement_uuid'];$doc=$r['current_invoice_uuid'];
                // A historical branch is a different residual lot of the same
                // physical receipt, not a second receipt. freshPlan has already
                // reconciled its locked ancestry, ownership and consent.
                self::need(!isset($selectedLots[$lot])&&is_int($p[$lot])&&$p[$lot]>0
                    &&$p[$lot]<=($r['remaining_cents']??0));
                $identity=[$r['uuid_payment'],$r['uuid_factura'],$r['line_id'],$r['root_enrollment_id']];
                self::need($lot===$root
                    ? !isset($r['incoming_transfer_uuid'])&&$r['root_enrollment_id']===$origin&&$r['uuid_factura']===$doc
                    : ($r['incoming_transfer_uuid']??null)===$lot);
                self::need(!isset($roots[$root])||$roots[$root]===$identity);
                $plain=!isset($f['fiscal_facts'])&&$lot===$root;
                $set=$f['fiscal_facts']['batch_shared_originals'][$doc]??[];
                $scoped=$lot===$root&&$set!==[]&&in_array($doc,$f['fiscal_facts']['scoped_originals']??[],true);
                $joint=$f['fiscal_facts']['joint_corrections'][$doc]??null;
                if($joint!==null){
                    self::need($scoped&&isset($groups[$doc])&&self::sha($groups[$doc])===self::sha($joint));
                    $jointCents[$doc][$origin]=($jointCents[$doc][$origin]??0)+$p[$lot];
                }
                if($scoped){
                    self::need(($set[$origin]??null)===($f['fiscal_facts']['corrections'][$doc]['rectification_invoice_uuid']??null)
                        &&(!isset($sharedFiscal[$doc]['set'])||$sharedFiscal[$doc]['set']===$set));
                    $sharedFiscal[$doc]['set']=$set;
                    $sharedFiscal[$doc]['origins'][$origin]=$set[$origin];
                }
                $first=$sourceDocs[$doc]??null;
                if($first!==null&&$first['origin']!==$origin){
                    self::need((($plain&&$first['plain'])||($scoped&&$first['scoped']))
                        &&self::sameSourceFamily($baseline,$first['origin'],$origin)
                        &&(!isset($sourceLines[$doc][$r['line_id']])||$sourceLines[$doc][$r['line_id']]===$origin
                            ||($joint!==null&&($joint['kind']??null)==='UC004_MEMBER_CORRECTION_V1')));
                    $sourceDocs[$doc]['shared']=true;
                }elseif($first!==null){
                    self::need(($plain||$scoped)||!($first['shared']??false));
                    $sourceDocs[$doc]['plain']=$first['plain']&&$plain;
                    $sourceDocs[$doc]['scoped']=$first['scoped']&&$scoped;
                }else $sourceDocs[$doc]=['origin'=>$origin,'plain'=>$plain,'scoped'=>$scoped];
                $sourceLines[$doc][$r['line_id']]=$origin;
                $roots[$root]=$identity;$selectedLots[$lot]=true;
            }
            foreach($f['fiscal_facts']['corrections']??[] as $o=>$c){
                $joint=isset($f['fiscal_facts']['joint_corrections'][$o]);
                foreach([$c['rectification_invoice_uuid'],$c['classification_event_uuid']] as $claim){
                    self::need(CourseReceiptOwnershipJournal::uuid($claim)&&(!isset($fiscalClaims[$claim])
                        ||($joint&&$fiscalClaims[$claim]===['doc'=>$o,'joint'=>true])));
                    $fiscalClaims[$claim]=['doc'=>$o,'joint'=>$joint];
                }
            }
            $planned=0;$plannedLots=[];
            foreach(TransitionalEnrollmentMultiInvoiceScopePlan::contracts($f['plan']) as $contract)$children+=count($contract['children']);
            foreach($f['plan']['manifest']['groups'] as $g){
                $m=$g['proposal']['manifest'];$doc=$m['destination_invoice'];
                self::need((!isset($destFiscal[$doc])||$destFiscal[$doc]===$origin)
                    &&(!isset($f['fiscal_facts'])||!isset($dest[$doc])||($destFiscal[$doc]??null)===$origin));
                foreach($m['lots'] as $lot=>$l){
                    $r=$scope['attributions'][$lot]??null;
                    self::need(!isset($plannedLots[$lot])&&is_array($r)&&$l['transfer_cents']===$p[$lot]
                        &&$l['root_movement_uuid']===$r['root_movement_uuid']&&$l['current_invoice_uuid']===$r['current_invoice_uuid']
                        &&$l['remaining_cents']===$r['remaining_cents']&&$l['uuid_payment']===$r['uuid_payment']
                        &&$l['original_invoice_uuid']===$r['uuid_factura']&&$l['original_line_id']===$r['line_id']
                        &&$l['root_enrollment_id']===$r['root_enrollment_id']);
                    $plannedLots[$lot]=true;
                }
                $planned+=$m['amount_cents'];
                $dest[$doc]=($dest[$doc]??0)+$m['amount_cents'];
                if(isset($f['fiscal_facts']))$destFiscal[$doc]=$origin;
            }
            self::need($planned===$n&&count($plannedLots)===count($p));
        }
        self::need($children<=256&&$lots<=256&&$total<=$price-$baseline[$target]['before_cents']);
        foreach($dest as $doc=>$n)self::need(!isset($sourceDocs[$doc])&&$n<=($capacity[$doc]??0));
        self::need(array_intersect_key($fiscalClaims,$sourceDocs+$dest)===[]);
        foreach($sharedFiscal as $doc=>$v){
            ksort($v['origins'],SORT_NUMERIC);
            self::need(($sourceDocs[$doc]['shared']??false)&&count($v['set'])>=2&&$v['origins']===$v['set']);
        }
        foreach($groups as $doc=>$g)self::need(isset($jointCents[$doc])&&self::sha($jointCents[$doc])===self::sha($g['member_cents'])
            &&isset($sharedFiscal[$doc]));
        ksort($retained,SORT_NUMERIC);ksort($taken,SORT_NUMERIC);
        return ['cents'=>$total,'amount_by_origin'=>$taken,'retained_by_origin'=>$retained,'target_after_cents'=>$baseline[$target]['before_cents']+$total,
            'invoice_count'=>count($dest),'lot_count'=>$lots,'origin_count'=>count($fresh)]
            +($sharedFiscal===[]?[]:['shared_fiscal_original_count'=>count($sharedFiscal)])
            +($groups===[]?[]:['joint_fiscal_original_count'=>count($groups)]);
    }

    public static function draft(PDO $sif,PDO $web,string $request,string $actor,array $amounts,int $target,array $baseline,array $cfg):array
    {
        $drafts=[];$total=0;$lots=[];$documents=[];$sharedFiscal=false;
        foreach($amounts as $id=>$amount){
            $pair=self::pair($baseline,$id,$target);
            $e=StudentWalletFamilyEvidence::transferEvidence($web,$cfg['providers'],$pair,true,null,$target,self::childRequest($request,$id));
            $drafts[$id]=StudentWalletDirectTransfer::draft($sif,$web,self::childRequest($request,$id),$actor,$id,$target,$amount,$pair,$e);
            foreach($drafts[$id]['source_invoices_by_lot'] as $lot=>$doc){
                $free=$drafts[$id]['schema']==='FAC044_FREE_SCOPED_REQUEST_V1';
                $first=$documents[$doc]??null;
                self::need(!isset($lots[$lot])&&($first===null||$first['origin']===$id
                    ||($free===$first['free']&&self::sameSourceFamily($baseline,$first['origin'],$id)
                        &&($free||!isset($baseline[$target]['shared_family'])))));
                if($first!==null&&$first['origin']!==$id&&!$free)$sharedFiscal=true;
                $lots[$lot]=true;
                if($first===null)$documents[$doc]=['origin'=>$id,'free'=>$free];
            }
            $total+=$amount;
        }
        self::need(count($lots)<=256&&(!$sharedFiscal||count(array_filter($drafts,
            static fn(array $d):bool=>$d['schema']===StudentWalletFiscalHandoff::REQUEST))===count($drafts)));
        $row=StudentWalletFamilyEvidence::lockedMember($web,$target,$baseline[$target]);
        self::need($total<=$row['price_cents']-$row['payment_cents']);
        return ['schema'=>'FAC044_MULTI_ORIGIN_REQUEST_V1','request_id'=>$request,'actor_id'=>$actor,'destination'=>$target,
            'children'=>$drafts,'amount_cents'=>$total,'executable'=>false];
    }

    /** Only the signed parent can establish the complete set of dedicated
     * replacement F1s of a PACK/GRUP destination. Each child retains exclusive
     * ownership of its documents. Mixed V1/V2 keeps the original checks. */
    public static function fiscalDestinationSet(array $parent,array $child,array $baseline):array
    {
        $target=$parent['destination'];
        $id=$child['origin'];
        self::need(($parent['children'][$id]??null)===$child&&$child['destination']===$target
            &&count($parent['children'])>=2&&count($parent['children'])<=10);
        $own=array_values(array_unique($child['destinations']));
        if(!in_array($baseline['shared_family']['owner']??null,['PACK','GRUP'],true))return $own;
        $docs=[];$claims=[];
        foreach($parent['children'] as $origin=>$a){
            if($a['schema']!==StudentWalletFiscalHandoff::APPROVAL)return $own;
            self::need($a['origin']===$origin&&$a['destination']===$target
                &&$a['request_id']===self::childRequest($parent['request_id'],$origin)
                &&$a['actor_id']===$parent['actor_id']&&$a['destinations']!==[]);
            foreach(array_unique($a['destinations']) as $doc){
                self::need(CourseReceiptOwnershipJournal::uuid($doc)&&!isset($docs[$doc]));
                $docs[$doc]=true;
            }
            foreach($a['fiscal_documents']['corrections'] as $o=>$c){
                foreach([$o,$c['rectification_invoice_uuid'],$c['classification_event_uuid']] as $claim){
                    self::need(CourseReceiptOwnershipJournal::uuid($claim)&&!isset($claims[$claim]));
                    $claims[$claim]=true;
                }
            }
        }
        self::need(count($docs)<=64&&array_intersect_key($docs,$claims)===[]);
        ksort($docs,SORT_STRING);return array_keys($docs);
    }

    public static function native(array $a):bool
    {
        return in_array(StudentWalletFiscalProducer::APPROVAL,array_column($a['children'],'schema'),true);
    }

    /** Bounded native V3 joint emission: ALL children authorize the same
     * single original and the very same UC074 case/fingerprint. No mixed
     * modes or partially duplicated fiscal cases can enter this variant. */
    public static function nativeJointPlan(array $parent):array
    {
        $children=$parent['children'];$common=null;$members=[];
        if(count($children)<2||count($children)>10)return [];
        foreach($children as $id=>$a){
            if($a['schema']!==StudentWalletFiscalProducer::APPROVAL)return [];
            $p=StudentWalletFiscalProducer::plan($a);
            if(count($p['corrections'])!==1)return [];
            if($common===null)$common=$p['corrections'];
            elseif(self::sha($common)!==self::sha($p['corrections']))return [];
            self::need(is_int($id)&&$a['origin']===$id&&$id!==$parent['destination']
                &&$a['destination']===$parent['destination']&&$a['actor_id']===$parent['actor_id']
                &&$a['request_id']===self::childRequest($parent['request_id'],$id));
            $n=array_sum($a['parts']);self::need(is_int($n)&&$n>0&&$n<=999999999999-array_sum($members));
            $members[$id]=$n;
        }
        ksort($members,SORT_NUMERIC);$doc=array_key_first($common);
        return ['parent_request'=>$parent['request_id'],'owner_request'=>self::childRequest($parent['request_id'],array_key_last($members)),
            'original'=>$doc,'case'=>$common[$doc],'member_cents'=>$members];
    }

    /** Verify all actual direct source roots and the complete common owner
     * before reserving or issuing. The native proof subsequently binds line
     * or member reductions to this exact vector, not merely its total. */
    public static function assertNativeJointScopes(array $parent,array $baseline,array $scopes,array $outputs):array
    {
        $joint=self::nativeJointPlan($parent);if($joint===[])return [];
        $children=$parent['children'];$doc=$joint['original'];$first=array_key_first($joint['member_cents']);
        self::need(!isset($baseline[$parent['destination']]['shared_family'])&&!isset($outputs[$doc])
            &&array_keys($children)===array_keys($scopes));
        $roots=[];
        foreach($children as $id=>$a){
            self::need(self::sameSourceFamily($baseline,$first,$id)
                &&isset($baseline[$id]['shared_family']['members'][$id])
                &&($scopes[$id]['baseline']??null)===self::pair($baseline,$id,$parent['destination']));
            $part=StudentWalletFiscalProducer::partition($a,$scopes[$id]);
            self::need($part['originals']===[$doc=>$joint['member_cents'][$id]]);
            foreach($scopes[$id]['attributions'] as $lot=>$r){
                self::need(isset($a['parts'][$lot])&&$lot===($r['root_movement_uuid']??null)
                    &&!isset($r['incoming_transfer_uuid'])&&!isset($roots[$lot])
                    &&($r['root_enrollment_id']??null)===$id&&($r['uuid_factura']??null)===$doc
                    &&($r['current_invoice_uuid']??null)===$doc&&is_int($r['remaining_cents']??null)
                    &&$r['remaining_cents']>=$a['parts'][$lot]);
                $roots[$lot]=true;
            }
        }
        foreach($outputs as $invoice=>$n)self::need(!isset($roots[$invoice])&&$invoice!==$joint['case']['case_uuid']);
        return $joint;
    }

    public static function batchClaims(array $parent):void
    {
        $joint=self::nativeJointPlan($parent);
        $claims=[];$lots=0;$slots=0;
        foreach($parent['children'] as $a){
            if($a['schema']===StudentWalletFiscalProducer::APPROVAL){
                $p=StudentWalletFiscalProducer::plan($a);
                $groups=[array_keys($a['parts']),array_keys($p['corrections']),array_column($p['corrections'],'case_uuid'),
                    array_keys($p['replacements'])];
                // Common original/case are reserved only once by the
                // deterministic owner; no collision with any lot or F1 slot.
                if($joint!==[]&&$a['request_id']!==$joint['owner_request'])
                    $groups=[array_keys($a['parts']),array_keys($p['replacements'])];
                $slots+=count($p['replacements']);
            }else{
                // Existing coverage is independently signed. V2 adds the
                // identities of the already executed correction, not a new
                // producer case. No original, R, event, F1 or lot may be
                // claimed by more than one child in this variant.
                self::need(in_array($a['schema'],['FAC044_FREE_SCOPED_APPROVAL_V1',StudentWalletFiscalHandoff::APPROVAL],true));
                $docs=array_values(array_unique($a['destinations']));
                $groups=[array_keys($a['parts']),$docs];$slots+=count($docs);
                if($a['schema']===StudentWalletFiscalHandoff::APPROVAL){
                    self::need(is_array($a['fiscal_documents']??null));
                    $d=StudentWalletFiscalHandoff::envelope($a['fiscal_documents'])['corrections'];
                    $groups[]=array_keys($d);$groups[]=array_column($d,'rectification_invoice_uuid');
                    $groups[]=array_column($d,'classification_event_uuid');
                }
            }
            foreach($groups as $group){
                foreach($group as $uuid){
                    self::need(!isset($claims[$uuid]));
                    $claims[$uuid]=true;
                }
            }
            $lots+=count($a['parts']);
        }
        self::need($lots<=256&&$slots<=64);
    }

    /** Before the first fiscal emission, validate a mixed batch's whole
     * source/destination partition. Existing F1s are only those explicitly
     * covered by independently signed V1/V2 children, never arbitrary capacity.
     * Each original document is exclusive across origins in this variant. */
    public static function mixedExistingDocuments(array $children,array $scopes,array $outputs):array
    {
        $existing=[];$sources=[];$roots=[];$lots=[];$otherClaims=[];
        self::need(array_keys($children)===array_keys($scopes));
        foreach($children as $id=>$a){
            if($a['schema']===StudentWalletFiscalHandoff::APPROVAL){
                foreach($a['fiscal_documents']['corrections'] as $c){
                    $otherClaims[$c['rectification_invoice_uuid']]=true;
                    $otherClaims[$c['classification_event_uuid']]=true;
                }
            }elseif($a['schema']===StudentWalletFiscalProducer::APPROVAL){
                $p=StudentWalletFiscalProducer::plan($a);
                foreach(array_merge(array_keys($p['replacements']),array_column($p['corrections'],'case_uuid')) as $claim)$otherClaims[$claim]=true;
            }else self::need($a['schema']==='FAC044_FREE_SCOPED_APPROVAL_V1');

            $scope=$scopes[$id];
            self::need(($scope['parts']??null)===$a['parts']
                &&array_diff_key($a['parts'],$scope['attributions'])===[]
                &&array_diff_key($scope['attributions'],$a['parts'])===[]);
            foreach($scope['attributions'] as $lot=>$r){
                $doc=$r['current_invoice_uuid'];$root=$r['root_movement_uuid'];
                self::need(is_int($a['parts'][$lot])&&$a['parts'][$lot]>0
                    &&$a['parts'][$lot]<=($r['remaining_cents']??0)
                    &&($lot===$root
                        ? !isset($r['incoming_transfer_uuid'])&&$r['root_enrollment_id']===$id&&$r['uuid_factura']===$doc
                        : ($r['incoming_transfer_uuid']??null)===$lot));
                $identity=[$r['uuid_payment'],$r['uuid_factura'],$r['line_id'],$r['root_enrollment_id']];
                self::need(CourseReceiptOwnershipJournal::uuid($doc)&&CourseReceiptOwnershipJournal::uuid($root)
                    &&!isset($lots[$lot])&&(!isset($sources[$doc])||$sources[$doc]===$id)
                    &&(!isset($roots[$root])||$roots[$root]===$identity));
                $lots[$lot]=true;$sources[$doc]=$id;$roots[$root]=$identity;
            }
            if($a['schema']!==StudentWalletFiscalProducer::APPROVAL){
                foreach(array_unique($a['destinations']) as $doc){
                    self::need(CourseReceiptOwnershipJournal::uuid($doc)&&!isset($existing[$doc])&&!isset($outputs[$doc]));
                    $existing[$doc]=true;
                }
            }
        }
        self::need($existing!==[]&&array_intersect_key($sources,$existing+$outputs)===[]
            &&array_intersect_key($otherClaims,$sources+$existing+$outputs)===[]);
        ksort($existing,SORT_STRING);return array_keys($existing);
    }

    /** Existing authorized F1 is already billed, even if it is unpaid.
     * Do not issue more than the remaining commercial billing headroom.
     * This bounded mixed variant admits only dedicated, unrectified F1s. */
    public static function assertMixedBilling(PDO $db,int $target,array $baseline,array $existing,int $newCents,int $price):void
    {
        self::need($db->inTransaction()&&$newCents>0&&$newCents<=$price&&$existing!==[]);
        $billed=$newCents;
        foreach($existing as $id){
            $rows=self::rows($db,"SELECT TIPUS_FACTURA,ESTAT_FACTURA,SOURCE_CHANNEL,TOTAL FROM factura WHERE UUID_FACTURA=? FOR UPDATE",[$id]);
            self::need(count($rows)===1&&$rows[0]['TIPUS_FACTURA']==='F1'&&$rows[0]['ESTAT_FACTURA']==='ISSUED'
                &&$rows[0]['SOURCE_CHANNEL']!=='MIGRACIO');
            $n=\Prisma\Sif\Domain\DecimalAmount::cents($rows[0]['TOTAL']);
            self::need($n>0&&$n<=$price-$billed
                &&self::rows($db,'SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 1 FOR UPDATE',[$id])===[]);
            StudentWalletFiscalHandoff::arrivalLine($db,$id,$target,(int)$baseline['idpag'],$n);
            StudentWalletFiscalProducer::assertReservation($db,$id,null);
            $billed+=$n;
        }
    }

    public static function fiscalBatch(PDO $sif,PDO $web,array $parent,array $baseline,array $cfg,
        array $base,array $identity,?array $issued=null):array
    {
        self::batchClaims($parent);
        $journal=StudentWalletFiscalProducer::checkpoint($sif,$parent);
        $ready=isset($journal['FAC044_FISCAL_READY']);
        $target=$parent['destination'];$digest=self::sha($parent);
        foreach($journal as $entry)self::need($entry['body']===['approval_sha256'=>$digest]);
        $children=$parent['children'];$resolved=$parent;
        self::need($issued===null||array_keys($issued)===array_keys($children));
        $mixed=count(array_filter($children,static fn(array $a):bool=>$a['schema']!==StudentWalletFiscalProducer::APPROVAL))>0;
        // Shared targets require an entirely native signed batch.
        self::need(!$mixed||!isset($baseline[$target]['shared_family']));
        $maps=$amounts=$scopes=$checks=$taken=$retained=$preexisting=[];$total=$lots=$invoices=0;
        foreach($children as $id=>$child){
            // Bind every child journal to this exact signed set. Standalone
            // V1/V2/V3 commands cannot adopt these PREPARED or READY events.
            self::need(StudentWalletDirectTransfer::status($sif,$child['request_id'],$child['actor_id'],$id,$target)===null);
            $child['batch_sha256']=$digest;$children[$id]=$child;
            $n=array_sum($child['parts']);self::need($n>0&&$n<=999999999999-$total);
            $total+=$n;$lots+=count($child['parts']);$taken[$id]=$n;$retained[$id]=$baseline[$id]['before_cents']-$n;
            self::need($retained[$id]>=0);
            if($child['schema']!==StudentWalletFiscalProducer::APPROVAL){$preexisting[$id]=$child;continue;}
            $pair=self::pair($baseline,$id,$target);
            $e=StudentWalletFamilyEvidence::transferEvidence($web,$cfg['providers'],$pair,true,null,$target,$child['request_id']);
            $scope=StudentWalletDirectTransfer::fiscalScope($sif,$web,$child,$pair,$e);
            $scopes[$id]=$scope;
            $part=StudentWalletFiscalProducer::partition($child,$scope);
            $maps[$id]=StudentWalletFiscalProducer::outputs($sif,$child,$base,$identity,isset($scope['terms']['first_usoc_student']));
            foreach($maps[$id] as $slot=>$doc){
                self::need(!isset($amounts[$doc]));
                $amounts[$doc]=$part['slots'][$slot];
            }
            $invoices+=count($part['slots']);
        }
        foreach($preexisting as $id=>$child){
            $pair=self::pair($baseline,$id,$target);
            $fiscal=$child['schema']===StudentWalletFiscalHandoff::APPROVAL;
            $e=StudentWalletFamilyEvidence::transferEvidence($web,$cfg['providers'],$pair,$fiscal);
            $f=StudentWalletDirectTransfer::freshPlan($sif,$web,$child,$pair,$e,$parent,$amounts);
            $scopes[$id]=$f['scope'];
            // V2 facts must be proven before any V3 effect, including on
            // every relock and retry. Prepare reserves its original claim,
            // not a second UC074 or F1. No V1 fiscal reservation is invented.
            $facts=$fiscal?$f['fiscal_facts']:null;
            $part=['originals'=>$facts['original_cents']??[],'slots'=>[]];
            $j=StudentWalletFiscalProducer::checkpoint($sif,$child);
            self::need(array_keys($j)===array_keys($journal));
            StudentWalletFiscalProducer::assertPreparedPartition($sif,$child,$part,$j);
            if($ready)self::need($j['FAC044_FISCAL_READY']['body']===['approval_sha256'=>self::sha($child)]);
            if($issued!==null)self::need(($issued[$id]??null)===[]);
            $checks[$id]=['checkpoint'=>$j,'partition'=>$part,'scoped_originals'=>$facts['scoped_originals']??[]];
            $resolved['children'][$id]=$child;
        }
        ksort($scopes,SORT_NUMERIC);
        $joint=self::assertNativeJointScopes($parent,$baseline,$scopes,$amounts);
        $existingSiblings=$mixed?self::mixedExistingDocuments($children,$scopes,$amounts):[];
        $invoices+=count($existingSiblings);
        if($mixed)self::assertMixedBilling($sif,$target,$baseline[$target],$existingSiblings,
            $total-array_sum(array_intersect_key($taken,$preexisting)),reset($scopes)['terms']['destination']['price_cents']);
        self::need($invoices<=64&&$lots<=256);
        $after=$baseline[$target]['before_cents']+$total;$common=reset($scopes)['terms'];
        if(($baseline[$target]['shared_family']['owner']??null)==='USOC'){
            $quote=$common['first_usoc_student']??null;
            self::need(is_array($quote)&&$after<=$quote['student_cents']&&$joint===[]
                &&count($children)<=10&&count($quote['prior']??[])+count($children)<=64);
            foreach($scopes as $scope)self::need(($scope['terms']['first_usoc_student']??null)===$quote);
        }
        foreach($children as $id=>$child){
            $scope=$scopes[$id];$terms=$scope['terms']['destination'];
            self::need($terms['payment_cents']===$baseline[$target]['before_cents']&&$after<=$terms['price_cents']
                &&$terms['price_cents']===$common['destination']['price_cents']
                &&$scope['terms']['destination_capacity']===$common['destination_capacity']);
            if(isset($preexisting[$id]))continue;
            $siblings=array_diff_key($amounts,array_flip($maps[$id]));
            $checks[$id]=StudentWalletFiscalProducer::inspect($sif,$child,$scope,$base,$identity,$siblings,$existingSiblings,$joint);
            if(isset($scope['terms']['first_usoc_student']))$checks[$id]['usoc_transfer']=true;
            $j=$checks[$id]['checkpoint'];
            self::need(array_keys($j)===array_keys($journal));
            if($ready||$issued!==null){
                $body=$ready?$j['FAC044_FISCAL_READY']['body']:$issued[$id];
                self::need(is_array($body['map']??null)
                    &&self::sha(['map'=>$body['map']])===self::sha(['map'=>$maps[$id]])
                    &&self::sha($body['documents']['corrections']??[])===self::sha($checks[$id]['native_rectifications']));
                $resolved['children'][$id]=StudentWalletFiscalProducer::resolved($child,$scope,$body,$siblings);
            }
        }
        ksort($checks,SORT_NUMERIC);
        $state=compact('journal','children','checks');
        if($ready||$issued!==null)return $state+['resolved'=>$resolved,'money'=>self::inspectPlans($sif,$web,$resolved,$baseline,$cfg,$amounts,array_keys($preexisting))];
        $fiscalByOrigin=[];
        foreach($children as $id=>$a)$fiscalByOrigin[$id]=isset($preexisting[$id])?0:$taken[$id];
        return $state+['preview'=>['cents'=>$total,'amount_by_origin'=>$taken,'retained_by_origin'=>$retained,'target_after_cents'=>$after,
            'invoice_count'=>$invoices,'lot_count'=>$lots,'origin_count'=>count($children),
            'fiscal_by_origin'=>$fiscalByOrigin,'fiscal_invoice_count'=>$invoices-count($existingSiblings)]
            +($joint===[]?[]:['fiscal_joint_original_count'=>1]),
            'review_token'=>self::sha(['phase'=>'MULTI_FISCAL','approval'=>$digest,'baseline'=>$baseline])];
    }

    public static function inspect(PDO $sif,PDO $web,array $a,array $baseline,array $cfg):array
    {
        StudentWalletFiscalProducer::assertNoPreparation($sif,$a['request_id']);
        foreach($a['children'] as $child)StudentWalletFiscalProducer::assertNoPreparation($sif,$child['request_id']);
        return self::inspectPlans($sif,$web,$a,$baseline,$cfg);
    }

    private static function inspectPlans(PDO $sif,PDO $web,array $a,array $baseline,array $cfg,array $batchOutputs=[],array $existingIds=[]):array
    {
        $fresh=[];$target=$a['destination'];
        foreach($a['children'] as $id=>$child){
            $pair=self::pair($baseline,$id,$target);
            $prepared=$batchOutputs!==[]&&isset($child['batch_sha256'])&&!in_array($id,$existingIds,true);
            $e=StudentWalletFamilyEvidence::transferEvidence($web,$cfg['providers'],$pair,$child['schema']===StudentWalletFiscalHandoff::APPROVAL,
                null,$prepared?$target:null,$prepared?$child['request_id']:null);
            $fresh[$id]=StudentWalletDirectTransfer::freshPlan($sif,$web,$child,$pair,$e,$a,
                in_array($id,$existingIds,true)?$batchOutputs:[],$prepared);
        }
        return ['fresh'=>$fresh,'preview'=>self::aggregate($fresh,$baseline,$target),
            'review_token'=>self::sha(['approval'=>self::sha($a),'fresh'=>$fresh,'baseline'=>$baseline])];
    }

    private static function rows(PDO $db,string $sql,array $params):array
    {$q=$db->prepare($sql);self::need($q!==false&&$q->execute($params));return $q->fetchAll(PDO::FETCH_ASSOC);}

    private static function record(PDO $db,string $request):?array
    {
        self::need($db->inTransaction()&&CourseReceiptOwnershipJournal::uuid($request));
        $rows=self::rows($db,'SELECT UUID_EVENT,RESOURCE_ID,ACTOR_ID,ACTION,RESULT,BEFORE_HASH,AFTER_HASH,CHANGESET_JSON
            FROM sif_audit_event WHERE RESOURCE_TYPE=? AND RESOURCE_ID=? LIMIT 2 FOR UPDATE',[self::RESOURCE,$request]);
        self::need(count($rows)<=1);return $rows[0]??null;
    }

    /** A later scoped correction may reuse the original only after the
     * joint parent sealed the sole claim owner and all member references. */
    public static function assertCommittedJointClaim(PDO $db,string $doc,array $group,string $approval):void
    {
        $row=self::record($db,$group['parent_request']);
        self::need($row!==null&&$row['ACTION']===self::ACTION&&$row['RESULT']==='SUCCESS'&&$row['BEFORE_HASH']===null);
        $b=json_decode($row['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
        self::need($row['AFTER_HASH']===self::sha($b)&&($b['request_id']??null)===$group['parent_request']
            &&self::sha($b['joint_fiscal_groups'][$doc]??[])===self::sha($group));
        $members=$group['member_cents'];ksort($members,SORT_NUMERIC);
        foreach($members as $id=>$n)
            self::need(($b['children'][$id]['request']??null)===self::childRequest($group['parent_request'],$id));
        self::need(($b['children'][array_key_last($members)]['approval_sha256']??null)===$approval);
    }

    /** Verify every native child and reconstruct the only permissible
     * combined projection from their original, durable per-pair baselines. */
    public static function verified(PDO $db,string $request,string $actor):array
    {
        $row=self::record($db,$request);self::need($row!==null&&$row['ACTOR_ID']===$actor&&$row['ACTION']===self::ACTION
            &&$row['RESULT']==='SUCCESS'&&$row['BEFORE_HASH']===null);
        $b=json_decode($row['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
        self::need(is_array($b)&&($b['request_id']??null)===$request&&($b['actor_id']??null)===$actor
            &&$row['AFTER_HASH']===self::sha($b)&&CourseReceiptOwnershipJournal::sha($b['approval_sha256']??null)
            &&is_array($b['children']??null)&&count($b['children'])>=2&&count($b['children'])<=10
            &&is_array($b['baseline']??null)&&count($b['baseline'])===count($b['children'])+1&&is_int($b['destination']??null));
        $target=$b['destination'];$effects=[];$children=[];$byRequest=[];$ids=[];$consumedLots=[];$facts=[];
        foreach($b['children'] as $origin=>$ref){
            self::need(is_int($origin)&&$origin!==$target&&is_array($ref)&&($ref['request']??null)===self::childRequest($request,$origin));
            $v=StudentWalletDirectTransfer::batchChild($db,$ref['request'],$request,$actor,$origin,$target);
            self::need($v['approval_sha256']===$ref['approval_sha256']&&$v['projection']['sha256']===$ref['projection_sha256']);
            $facts[$origin]=$v['joint_fiscal_facts']??[];
            $pair=self::pair($b['baseline'],$origin,$target);$observed=[];
            foreach($v['projection']['rows'] as $r){
                $id=$r['enrollment_id'];$observed[$id]=['idpag'=>$r['idpag'],'before_cents'=>$r['before_cents']];
                if(isset($r['shared_family']))$observed[$id]['shared_family']=$r['shared_family'];
            }
            self::need(self::sha($observed)===self::sha($pair));
            foreach($v['children'] as $move=>$child){
                self::need(!isset($children[$move]));$children[$move]=$child;
                foreach($child['parts'] as $lot=>$_){
                    self::need(!isset($consumedLots[$lot]));$consumedLots[$lot]=true;
                }
                $effects[]=['movement_uuid'=>$move,'origin'=>$origin,'destination'=>$target,'cents'=>array_sum($child['parts'])];
            }
            $byRequest[$ref['request']]=true;$ids[]=$origin;
        }
        self::need(self::sha(self::jointGroups($facts,$request))===self::sha($b['joint_fiscal_groups']??[]));
        sort($ids,SORT_NUMERIC);
        $projection=TransitionalEnrollmentPaymentProjection::plan('TRANSFER',$effects,$b['baseline']);
        self::need($projection['sha256']===$b['projection_sha256']);
        return ['projection'=>$projection,'children'=>$children,'children_by_request'=>$byRequest,'origins'=>$ids,'destination'=>$target];
    }

    /** No intermediate WEB projection and no intermediate commit. A failed
     * final child, journal or postcondition rolls back EVERY source. */
    public static function commit(PDO $db,array $a,array $inspection,array $baseline,array $audit):array
    {
        $request=$a['request_id'];$actor=$a['actor_id'];$target=$a['destination'];
        self::need($db->inTransaction()&&self::record($db,$request)===null
            &&array_keys($a['children'])===array_keys($inspection['fresh'])
            &&self::aggregate($inspection['fresh'],$baseline,$target)===$inspection['preview']
            &&self::sha(['approval'=>self::sha($a),'fresh'=>$inspection['fresh'],'baseline'=>$baseline])===$inspection['review_token']);
        foreach($a['children'] as $id=>$child)self::need(self::sha($child)===$inspection['fresh'][$id]['approval_sha256']);
        if($db->exec('SAVEPOINT fac044_multi_origin')===false)throw new \RuntimeException('FAC044 savepoint unavailable');
        try {
        $refs=[];$effects=[];$moves=[];
        $ordered=$a['children'];ksort($ordered,SORT_NUMERIC);
        $joint=self::jointGroups(array_map(static fn(array $f):array=>$f['fiscal_facts']??[],$inspection['fresh']),$request);
        foreach($ordered as $id=>$child){
            $f=$inspection['fresh'][$id];
            $m=StudentWalletDirectTransfer::commitChild($db,$child,$f,$audit,$request,$a);
            $v=StudentWalletDirectTransfer::batchChild($db,$child['request_id'],$request,$actor,$id,$target);
            sort($m,SORT_STRING);self::need($m===$v['projection']['movements']);
            $refs[$id]=['request'=>$child['request_id'],'approval_sha256'=>$v['approval_sha256'],'projection_sha256'=>$v['projection']['sha256']];
            foreach($v['children'] as $uuid=>$c){
                $moves[]=$uuid;$effects[]=['movement_uuid'=>$uuid,'origin'=>$id,'destination'=>$target,'cents'=>array_sum($c['parts'])];
            }
        }
        $projection=TransitionalEnrollmentPaymentProjection::plan('TRANSFER',$effects,$baseline);
        $b=['request_id'=>$request,'actor_id'=>$actor,'destination'=>$target,'baseline'=>$baseline,'children'=>$refs,
            'approval_sha256'=>self::sha($a),'projection_sha256'=>$projection['sha256']]
            +($joint===[]?[]:['joint_fiscal_groups'=>$joint]);
        (new SifAuditEventRepository())->append($db,['resource_type'=>self::RESOURCE,'resource_id'=>$request,'correlation_id'=>'FAC044|MULTI|'.$request,
            'action'=>self::ACTION,'result'=>'SUCCESS','before_hash'=>null,'after_hash'=>self::sha($b),'changeset'=>$b]+$audit);
        self::need(self::verified($db,$request,$actor)['projection']===$projection);
        $actual=(new TransitionalEnrollmentPaymentProjection())->prepareTransfer($db,$moves,$baseline,$audit);
        self::need($actual===$projection);
        if($db->exec('RELEASE SAVEPOINT fac044_multi_origin')===false)throw new \RuntimeException('FAC044 savepoint unavailable');
        return $projection;
        }catch(\Throwable $e){
            if($db->inTransaction()){
                try{if($db->exec('ROLLBACK TO SAVEPOINT fac044_multi_origin')===false)$db->rollBack();}
                catch(\Throwable){if($db->inTransaction())$db->rollBack();}
            }
            throw $e;
        }
    }

    public static function status(PDO $db,string $request,string $actor,array $ids,int $target):?array
    {
        $row=self::record($db,$request);if($row===null)return null;
        $v=self::verified($db,$request,$actor);sort($ids,SORT_NUMERIC);
        self::need($v['origins']===$ids&&$v['destination']===$target);
        $state=(new TransitionalEnrollmentPaymentProjection())->load($db,$v['projection']['operation']);
        self::need($state!==null&&$state['plan']===$v['projection']);
        return ['status'=>$state['acknowledged']?'ACKNOWLEDGED':'PROJECTION_PENDING','projection'=>$state['plan']];
    }
}
