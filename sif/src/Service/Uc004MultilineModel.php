<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Versioned UC004 multi-line fiscal draft and immutable ownership manifest.
 * The current A_PAGAR amounts already include legacy commercial discounts.
 * An operator discount is ADDITIONAL to that amount. Free lines belong to
 * the billing entity, never to an arbitrary enrollment.
 */
final class Uc004MultilineModel
{
    public const SCHEMA = 'UC004_MULTILINE_V1';
    public const MAX_CENTS = 999999999999;
    public const ISSUE_BLOCK = 'UC004_ISSUE_MULTILINE_SETTLEMENT_BLOCKED';

    public static function normalize(mixed $raw): array
    {
        if (!is_array($raw) || array_diff(array_keys($raw),['course_discount','free_lines','course_text','course_units','presentation_version'])!==[] || !array_key_exists('course_discount',$raw)
            || !is_array($raw['free_lines']??null) || !array_is_list($raw['free_lines'])
            || count($raw['free_lines'])>29) {
            throw SifException::validation('Invalid UC004 multiline declaration');
        }
        $discount=self::money(self::cents($raw['course_discount']));
        $lines=[];
        foreach ($raw['free_lines'] as $line) {
            if (!is_array($line) || count($line)!==5
                || array_diff(array_keys($line),['concept','detail','amount','discount','tax'])!==[]) {
                throw SifException::validation('Invalid UC004 free line');
            }
            $concept=self::text($line['concept']??null,180,false);
            $detail=self::text($line['detail']??null,500,true);
            $amount=self::cents($line['amount']??null);
            $reduction=self::cents($line['discount']??null);
            if ($amount<=0 || $reduction >= $amount) {
                throw SifException::validation('UC004 free line must have a positive net amount');
            }
            $tax=$line['tax']??null;
            self::taxRate($tax);
            $lines[]=['concept'=>$concept,'detail'=>$detail,'amount'=>self::money($amount),
                'discount'=>self::money($reduction),'tax'=>$tax];
        }
        $result=['course_discount'=>$discount,'free_lines'=>$lines];
        if(array_key_exists('course_text',$raw)){
            $text=$raw['course_text'];
            if(!is_array($text)||count($text)!==2||array_diff(array_keys($text),['concept','detail'])!==[])
                throw SifException::validation('Invalid UC004 course text');
            $result['course_text']=['concept'=>self::text($text['concept']??null,180,false),
                'detail'=>self::courseDetail($text['detail']??null)];
        }
        if(array_key_exists('presentation_version',$raw)){
            if($raw['presentation_version']!==2||!isset($result['course_text']))throw SifException::validation('Invalid UC004 course units');
            $result['presentation_version']=2;
        }
        if(array_key_exists('course_units',$raw)){
            $u=$raw['course_units'];
            if(!isset($result['presentation_version'])||!is_array($u)||count($u)!==2||
                array_diff(array_keys($u),['quantity','unit_price'])!==[]||
                !is_int($u['quantity']??null)||$u['quantity']<1||$u['quantity']>2000)
                throw SifException::validation('Invalid UC004 course units');
            $price=self::cents($u['unit_price']??null);
            if($price<1)throw SifException::validation('Invalid UC004 course units');
            $result['course_units']=['quantity'=>$u['quantity'],'unit_price'=>self::money($price)];
        }
        return $result;
    }

    private static function courseDetail(mixed $value):string
    {
        if(!is_string($value)||strlen($value)>64000||preg_match('//u',$value)!==1
            ||preg_match('/[\x00-\x09\x0b-\x1f\x7f<>]|\p{Cf}/u',$value)===1)
            throw SifException::validation('Invalid UC004 course text');
        return trim($value);
    }

    private static function text(mixed $value,int $max,bool $detail):string
    {
        if (!is_string($value)||preg_match('//u',$value)!==1
            ||preg_match($detail?'/[\x00-\x09\x0b-\x1f\x7f<>]|\p{Cf}/u':'/[\x00-\x1f\x7f<>]|\p{Cf}/u',$value)===1
            ||preg_match('/\A[\x{A}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]*\z/uD',$value)!==1) {
            throw SifException::validation('Invalid UC004 line text');
        }
        $value=trim($value);
        if ((!$detail&&$value==='')||preg_match_all('/./us',$value)>$max||($detail&&strlen($value)>500)) {
            throw SifException::validation('Invalid UC004 line length');
        }
        return $value;
    }

    public static function cents(mixed $value):int
    {
        if (!is_string($value)||preg_match('/^(0|[1-9][0-9]{0,9})(?:\.([0-9]{1,2}))?$/D',$value,$m)!==1) {
            throw SifException::validation('UC004 amount requires exact decimal cents');
        }
        return (int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
    }

    public static function money(int $value):string
    {
        if ($value<0||$value>self::MAX_CENTS) throw SifException::validation('UC004 amount exceeds supported range');
        return intdiv($value,100).'.'.str_pad((string)($value%100),2,'0',STR_PAD_LEFT);
    }

    private static function taxRate(mixed $tax):int
    {
        return match($tax) {
            'EXEMPT_E1'=>0,'IVA_4'=>4,'IVA_10'=>10,'IVA_21'=>21,
            default=>throw SifException::validation('Select an explicit UC004 line tax classification'),
        };
    }

    /** Quotient and remainder of a*b/d without floats or overflowing int64.
     * Here a,b<=d<=MAX_CENTS; all intermediates are bounded by 3*d.
     */
    private static function mulDiv(int $a,int $b,int $d):array
    {
        $q=0;$r=0;
        foreach(str_split(decbin($b)) as $bit) {
            $r=$r*2+($bit==='1'?$a:0);
            $q=$q*2+intdiv($r,$d);
            $r%=$d;
        }
        return [$q,$r];
    }

    /** Largest remainder, tie broken by numeric enrollment ID. */
    public static function memberPricing(array $members,int $discount):array
    {
        if ($members===[]||count($members)>200) throw SifException::validation('UC004 members unavailable');
        ksort($members,SORT_NUMERIC);$sum=0;
        foreach($members as $id=>$gross) {
            if (!is_int($id)||$id<1||!is_int($gross)||$gross<=0||$sum>self::MAX_CENTS-$gross) {
                throw SifException::validation('Invalid UC004 member amount');
            }
            $sum+=$gross;
        }
        if ($discount<0||$discount>=$sum) throw SifException::validation('UC004 discount must leave positive course coverage');
        $shares=[];$remainders=[];$allocated=0;
        foreach($members as $id=>$gross) {
            [$part,$remainder]=self::mulDiv($discount,$gross,$sum);
            $shares[$id]=$part;$remainders[$id]=$remainder;$allocated+=$part;
        }
        $order=array_keys($members);
        usort($order,static fn($a,$b)=>($remainders[$b]<=>$remainders[$a])?:($a<=>$b));
        $left=$discount-$allocated;
        for($i=0;$i<$left;$i++) $shares[$order[$i]]++;
        $result=[];
        foreach($members as $id=>$gross) {
            $net=$gross-$shares[$id];
            if($net<=0) throw SifException::validation('UC004 discount leaves a member without positive capacity');
            $result[]=['id_insc'=>$id,'gross'=>self::money($gross),'discount'=>self::money($shares[$id]),'net'=>self::money($net)];
        }
        return $result;
    }

    /** Apply operator declarations to trusted V1 gross (the current WEB due). */
    public static function apply(array $base,array $raw):array
    {
        $draft=self::normalize($raw);
        $ctx=$base['uc004_context']??[];
        if (($ctx['line_schema']??null)!==GroupedUc004Coverage::SCHEMA||count($base['lines']??[])!==1
            ||!is_int($ctx['billing_entity_id']??null)||$ctx['billing_entity_id']<1) {
            throw SifException::conflict('UC004 multiline requires a canonical course and entity');
        }
        $gross=[];
        foreach($base['relations'] as $relation) {
            $id=$relation['source_id']??null;
            if(!is_int($id)||isset($gross[$id])) throw SifException::conflict('UC004 duplicate origin');
            $gross[$id]=self::cents($relation['uc004_amount']??null);
        }
        $pricing=self::memberPricing($gross,self::cents($draft['course_discount']));
        $byId=array_column($pricing,'net','id_insc');
        foreach($base['relations'] as &$relation) $relation['uc004_amount']=$byId[$relation['source_id']];
        unset($relation);
        $courseGross=array_sum($gross);
        $course=$base['lines'][0];
        $original = isset($ctx['original_course_pricing'])?Uc004OriginalPricing::summary($ctx['original_course_pricing'],$gross)['discount']:self::originalGroupDiscount($ctx, $gross);
        if(($draft['presentation_version']??null)===2 && self::cents($draft['course_discount'])>0 && !isset($ctx['group_original_pricing']))
            throw SifException::validation('UC004 edited group discount requires accepted original group pricing');
        if(isset($draft['course_units'])){
            $u=$draft['course_units'];$grossOriginal=$courseGross+$original;
            if($u['quantity']*self::cents($u['unit_price'])!==$grossOriginal)
                throw SifException::validation('UC004 course units must reconcile to original commercial amount');
        }
        $line=self::lineAmounts($course,$courseGross+$original,self::cents($draft['course_discount'])+$original,0,
            isset($ctx['original_course_pricing'])?'Descompte':($original>0 && self::cents($draft['course_discount'])>0 ? 'Descompte grup i addicional' : 'Descompte grup'));
        if(isset($draft['course_text'])){
            $names=$ctx['participant_names']??null;
            if(!is_array($names)||!array_is_list($names)||count($names)!==count($gross))
                throw SifException::conflict('UC004 participant evidence missing');
            foreach($names as $name)if(!is_string($name)||trim($name)===''||preg_match('//u',$name)!==1)
                throw SifException::conflict('UC004 participant evidence invalid');
            $joined=count($names)===1?$names[0]:implode(', ',array_slice($names,0,-1)).' i '.$names[count($names)-1];
            if($ctx['participant_detail']!=='Realitzat per: '.$joined.'.')
                throw SifException::conflict('UC004 participant evidence differs');
            $line['concept']=$draft['course_text']['concept'];
            $line['detail']=$draft['course_text']['detail'];
        }
        $lines=[$line];$entity=[];
        foreach($draft['free_lines'] as $i=>$free) {
            $f=self::lineAmounts(['concept'=>$free['concept'],'detail'=>$free['detail']],
                self::cents($free['amount']),self::cents($free['discount']),self::taxRate($free['tax']),'Descompte');
            if($f['iva_regim']==='TAXABLE')$f['tax_qualification']='S1';
            $lines[]=$f;
            // Fiscal line order is explicit but no invented enrollment origin.
            $entity[]=['order'=>$i+2,'entity_id'=>$ctx['billing_entity_id'],'total'=>$f['total']];
        }
        $base['lines']=$lines;
        $totals=['import_base'=>0,'discount'=>0,'taxable_base'=>0,'iva_import'=>0,'total'=>0];
        $regimes=[];$rates=[];
        foreach($lines as $l) {
            foreach($totals as $k=>&$sum) {
                $sum+=self::cents($l[$k==='discount'?'discount_amount':$k]);
                if($sum>self::MAX_CENTS)throw SifException::validation('UC004 invoice exceeds supported range');
            }
            unset($sum);
            $regimes[$l['iva_regim']]=true;$rates[$l['iva_pct']]=true;
        }
        $regime=count($regimes)===1?array_key_first($regimes):'MIXED';
        $base['totals']=array_map([self::class,'money'],$totals)+[
            'iva_regim'=>$regime,'iva_pct'=>count($rates)===1?(string)array_key_first($rates):'0.00',
            'exemption_reason'=>$regime==='EXEMPT'?'E1':'',
        ];
        $base['uc004_context']['line_schema']=self::SCHEMA;
        $base['uc004_context']['multiline']=$draft;
        $base['uc004_context']['multiline_ownership']=[
            'members'=>$pricing,'entity_lines'=>$entity,
            'course_total'=>$line['total'],'entity_total'=>self::money(array_sum(array_map(
                static fn($r)=>self::cents($r['total']),$entity))),
        ];
        return $base;
    }

    /** The commercial net remains the economic gross for additional discounts. */
    public static function originalGroupDiscount(array $ctx, array $gross): int
    {
        if (!array_key_exists('group_original_pricing', $ctx)) return 0;
        $rows = $ctx['group_original_pricing'];
        if (!is_array($rows) || !array_is_list($rows) || count($rows)!==count($gross))
            throw SifException::conflict('UC004 original group price coverage incomplete');
        $seen=[]; $sum=0; $baseSum=0;
        foreach ($rows as $r) {
            $id=$r['id_insc']??null;
            if (!is_int($id) || !isset($gross[$id]) || isset($seen[$id]) || count($r)!==4)
                throw SifException::conflict('UC004 original group member differs');
            $base=self::cents($r['base']??null); $discount=self::cents($r['discount']??null);
            $net=self::cents($r['net']??null);
            if ($net!==$gross[$id] || $base-$discount!==$net)
                throw SifException::conflict('UC004 original group money differs');
            $seen[$id]=true; $sum+=$discount; $baseSum+=$base;
            if ($baseSum>self::MAX_CENTS) throw SifException::validation('UC004 original group gross exceeds range');
        }
        return $sum;
    }

    private static function lineAmounts(array $line,int $gross,int $discount,int $rate,string $label):array
    {
        $net=$gross-$discount;$tax=intdiv($net*$rate+50,100);
        $line=array_replace($line,[
            'quantity'=>'1.00','unit_price'=>self::money($gross),'base'=>self::money($gross),
            'import_base'=>self::money($gross),'discount_amount'=>self::money($discount),
            'taxable_base'=>self::money($net),'iva_regim'=>$rate===0?'EXEMPT':'TAXABLE',
            'iva_pct'=>self::money($rate*100),'iva_import'=>self::money($tax),
            'exemption_reason'=>$rate===0?'E1':'','total'=>self::money($net+$tax),
        ]);
        if($discount>0) $line+=['discount_origin'=>'DESCOMPTE','discount_mode'=>'AMOUNT','discount_text'=>$label];
        return $line;
    }

    /** Rebuild from the frozen source amounts; reject modified member or entity
     * allocations, tax, line order or total, including on an internal call.
     */
    public static function validate(array $payload):array
    {
        $ctx=$payload['uc004_context']??[];
        $ownership=$ctx['multiline_ownership']??null;
        $draft=self::normalize($ctx['multiline']??null);
        if (!is_array($ownership)||!is_array($ownership['members']??null)||!array_is_list($ownership['members'])
            ||!is_array($payload['relations']??null)||count($ownership['members'])!==count($payload['relations'])
            ||!is_array($payload['lines']??null)||count($payload['lines'])!==count($draft['free_lines'])+1) {
            throw SifException::conflict('Missing UC004 multiline ownership');
        }
        $gross=[];
        foreach($ownership['members'] as $member) {
            $id=$member['id_insc']??null;
            if(!is_int($id)||isset($gross[$id]))throw SifException::conflict('Invalid multiline member ownership');
            $gross[$id]=self::cents($member['gross']??null);
        }
        $legacy=$payload;
        $legacy['uc004_context']['line_schema']=GroupedUc004Coverage::SCHEMA;
        unset($legacy['uc004_context']['multiline'],$legacy['uc004_context']['multiline_ownership']);
        foreach($legacy['relations'] as &$relation) {
            $id=$relation['source_id']??null;
            if(!isset($gross[$id]))throw SifException::conflict('Unknown multiline member');
            $relation['uc004_amount']=self::money($gross[$id]);
        }
        unset($relation);
        $course=$payload['lines'][0];$sum=array_sum($gross);
        if(isset($draft['course_text'])){
            // Recreate the original source line before applying the signed
            // edited wording. Economic ownership and immutable source IDs
            // remain exactly the same.
            $course['concept']=$ctx['course_concept']??$ctx['course_title'];
            $course['detail']=$ctx['participant_detail'].(($ctx['additional_detail']??'')===''?'':"\n".$ctx['additional_detail']);
        }
        unset($course['discount_origin'],$course['discount_mode'],$course['discount_text']);
        $course=self::lineAmounts($course,$sum,0,0,'');
        $legacy['lines']=[$course];
        $legacy['totals']=['import_base'=>self::money($sum),'discount'=>'0.00','taxable_base'=>self::money($sum),
            'iva_regim'=>'EXEMPT','iva_pct'=>'0.00','iva_import'=>'0.00','exemption_reason'=>'E1','total'=>self::money($sum)];
        if(isset($ctx['original_course_pricing'])){
            $original=Uc004OriginalPricing::summary($ctx['original_course_pricing'],$gross);
            $legacy['lines'][0]=Uc004OriginalPricing::line($legacy['lines'][0],$original);
            $legacy['totals']['import_base']=self::money($original['gross']);
            $legacy['totals']['discount']=self::money($original['discount']);
        }
        GroupedUc004Coverage::validate($legacy);
        $expected=self::apply($legacy,$draft);
        $hashes=new PayloadIdempotencyValidator();
        foreach(['lines','totals','relations','uc004_context'] as $key) {
            if(!hash_equals($hashes->calculateHash($expected[$key]),$hashes->calculateHash($payload[$key]??[]))) {
                throw SifException::conflict('UC004 multiline differs from fiscal ownership manifest');
            }
        }
        $map=[];
        foreach($payload['relations'] as $r)$map[$r['source_id']]=['amount'=>$r['uc004_amount'],'idpag'=>$r['idpag']??null];
        ksort($map,SORT_NUMERIC);
        return $map;
    }

    /** Transitional release boundary: do not create an immutable fiscal
     * obligation until the independent entity line payment/refund owner and
     * the discounted WEB commercial baseline are both connected.
     * This is not a switch and cannot be bypassed with a runtime flag.
     */
    public static function assertIssueSupported(array $payload,?Uc004MultilineInitialIssue $owner=null):void
    {
        if (($payload['uc004_context']['line_schema']??null)===self::SCHEMA
            ||isset($payload['uc004_context']['multiline'])||isset($payload['uc004_context']['multiline_ownership'])) {
            if($owner!==null&&($payload['uc004_context']['line_schema']??null)===self::SCHEMA){$owner->assertPayload($payload);return;}
            throw SifException::conflict(self::ISSUE_BLOCK.': UC004 multiline economic settlement and rectification owner not yet available');
        }
    }
}
