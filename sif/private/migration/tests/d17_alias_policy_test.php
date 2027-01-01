<?php
declare(strict_types=1);
// No real data in version control. Optional private JSON fixture:
// [[legacy ID, original number, archive number], ...] (exact 17 entries).
require_once dirname(__DIR__,3).'/src/Exception/SifException.php';
require_once dirname(__DIR__,3).'/src/Service/HistoricalLegacyAliasPolicy.php';
require_once dirname(__DIR__,3).'/src/Service/HistoricalInvoicePayloadBuilder.php';
use Prisma\Sif\Service\HistoricalLegacyAliasPolicy as D17;
use Prisma\Sif\Service\HistoricalInvoicePayloadBuilder;
use Prisma\Sif\Exception\SifException;
$n=0;
function checkD17(bool $v):void{global $n;if(!$v)throw new RuntimeException('D17 check '.($n+1));$n++;}
function rejectedD17(callable $f):void{try{$f();}catch(SifException){checkD17(true);return;}checkD17(false);}
$b=new HistoricalInvoicePayloadBuilder();
checkD17(count(D17::CASES)===17);
checkD17(isset(D17::CASES[D17::PENDING_KEY]));
checkD17(!D17::known(987654321));
checkD17(!D17::exactIds(array_fill(0,17,987654321)));
checkD17(!D17::exactIds([]));
checkD17(D17::components('D2000/001')===['series'=>'D','year'=>2000,'seq'=>1]);
checkD17(D17::components('D2000/0')===null);
checkD17(D17::components('A2000/1')===null);
checkD17(!D17::target(987654321,'D2000/1'));
rejectedD17(fn()=>$b->build(['num_visible'=>'D2000/1']));
rejectedD17(fn()=>$b->buildApprovedLegacyAlias(['legacy_id'=>987654321,'num_visible'=>'D2000/1']));
if(isset($argv[1])){
    $fixture=json_decode(file_get_contents($argv[1]),true,32,JSON_THROW_ON_ERROR);
    $ids=array_column($fixture,0);checkD17(D17::exactIds($ids));$bad=$ids;$bad[1]=$bad[0];checkD17(!D17::exactIds($bad));
    $pending=0;$approved=0;
    foreach($fixture as [$id,$old,$target]){
        checkD17(D17::known($id));checkD17(D17::sourceState($id,$old)==='ORIGINAL');
        checkD17(D17::sourceState($id,$target)==='RENAMED');checkD17(D17::sourceState($id,$target.'X')===null);
        if(D17::pending($id)){$pending++;checkD17(!D17::target($id,$target));continue;}
        $approved++;$parts=D17::components($target);checkD17($parts!==null);
        $source=['id'=>$id,'num'=>$old,'data'=>$parts['year'].'-01-01 00:00:00','any'=>$parts['year'],'tipus'=>'A','ordre'=>1];
        $f=['NUM_VISIBLE'=>$target,'TIPUS_SERIE'=>'D','ANY_FACT'=>$parts['year'],'NUM_SEQ'=>$parts['seq'],
            'TIPUS_FACTURA'=>'F1','ESTAT_FACTURA'=>'HISTORICAL','ESTAT_AEAT'=>'NO_VERIFACTU','SOURCE_CHANNEL'=>'MIGRACIO',
            'IDEMPOTENCY_KEY'=>'HISTORIC_WEB_FACTURES:'.$id];
        $a=D17::metadata($source,$f);checkD17($a!==null&&D17::sourceMatches($source,$a));
        $renamed=array_replace($source,['num'=>$target,'tipus'=>'D','ordre'=>$parts['seq']]);
        checkD17(D17::metadata($renamed,$f)!==null);checkD17(D17::metadata(array_replace($renamed,['tipus'=>'A']),$f)===null);
        checkD17(D17::metadata($source,array_replace($f,['NUM_SEQ'=>0]))===null);
        checkD17(D17::metadata($source,array_replace($f,['ESTAT_AEAT'=>'SENT']))===null);
        checkD17(D17::metadata($source,array_replace($f,['IDEMPOTENCY_KEY'=>'WRONG']))===null);
        $p=['legacy_id'=>$id,'legacy_alias'=>$a,'num_visible'=>$target,'type'=>'F1','idempotency_key'=>$f['IDEMPOTENCY_KEY'],
            'issue_date'=>$source['data'],'billing'=>['name'=>'Synthetic Test','nif'=>'TEST123'],
            'totals'=>['import_base'=>'1.00','taxable_base'=>'1.00','total'=>'1.00'],
            'lines'=>[['concept'=>'Test','quantity'=>1,'unit_price'=>'1.00','base'=>'1.00','total'=>'1.00']],
            'relations'=>[['source_type'=>'HISTORIC_WEB_FACTURES','source_id'=>$id,'relation_type'=>'HISTORIC_LINK']]];
        checkD17(D17::payloadMatches($p));$ready=$b->buildApprovedLegacyAlias($p);
        checkD17($ready['series']==='D'&&$ready['year']===$parts['year']&&$ready['num_seq']===$parts['seq']
            &&$ready['invoice_status']==='HISTORICAL'&&$ready['aeat_status']==='NO_VERIFACTU');
        rejectedD17(fn()=>$b->build($p));
        rejectedD17(fn()=>$b->buildApprovedLegacyAlias(array_replace($p,['type'=>'R1'])));
        rejectedD17(fn()=>$b->buildApprovedLegacyAlias(array_replace($p,['document'=>['type'=>'PDF']])));
        rejectedD17(fn()=>$b->buildApprovedLegacyAlias(array_replace($p,['legacy_id'=>987654321])));
    }
    checkD17($pending===1&&$approved===16);
}
echo "D17 checks PASS: ".$n."\n";
