<?php
declare(strict_types=1);
spl_autoload_register(static function(string $name):void {
    $prefix='Prisma\\Sif\\';
    if(str_starts_with($name,$prefix)){
        $file=__DIR__.'/../src/'.str_replace('\\','/',substr($name,strlen($prefix))).'.php';
        if(is_file($file)) require_once $file;
    }
});
use Prisma\Sif\Service\TransitionalCourseChangeFiscalHandoff as H;
$ids=[];
for($i=1;$i<=6;$i++)$ids[$i]=sprintf('00000000-0000-4000-8000-%012d',$i);
$d=['original_invoice_uuid'=>$ids[1],'rectification_invoice_uuid'=>$ids[2],
    'replacement_invoice_uuid'=>$ids[3],'classification_event_uuid'=>$ids[4]];
$a=['fiscal_action'=>'RECTIFY_AND_REISSUE','requires_invoice_scope'=>true,'amounts'=>['price'=>7700],
    'fiscal_documents'=>$d,'parts'=>[$ids[5]=>1000,$ids[6]=>2000],
    'invoice_scope'=>['schema'=>'UC071_EXISTING_INVOICE_SCOPE_V1','by_lot'=>[
        $ids[5]=>['source_invoice'=>$ids[1],'destination_invoice'=>$ids[3]],
        $ids[6]=>['source_invoice'=>$ids[1],'destination_invoice'=>$ids[3]]]]];
if(H::envelope($a)!==array_replace(array_fill_keys(['classification_event_uuid','original_invoice_uuid','rectification_invoice_uuid','replacement_invoice_uuid'],null),$d))throw new RuntimeException('Scope not canonical');
$bad=[
    static function($x){$x['fiscal_action']='NONE';return $x;},
    static function($x){$x['requires_invoice_scope']=false;return $x;},
    static function($x){$x['amounts']['price']=0;return $x;},
    static function($x){$x['amounts']['price']='7700';return $x;},
    static function($x){unset($x['fiscal_documents']['classification_event_uuid']);return $x;},
    static function($x){$x['fiscal_documents']['classification_event_uuid']=$x['fiscal_documents']['original_invoice_uuid'];return $x;},
    static function($x){$x['fiscal_documents']['classification_event_uuid']='bad';return $x;},
    static function($x)use($ids){unset($x['invoice_scope']['by_lot'][$ids[6]]);return $x;},
    static function($x)use($ids){$x['invoice_scope']['by_lot'][$ids[6]]['destination_invoice']=$ids[4];return $x;},
];
foreach($bad as $f){try{H::envelope($f($a));throw new RuntimeException('Invalid scope allowed');}catch(DomainException $e){}}
$link=['UUID_FACTURA_RECTIFICATIVA'=>$ids[2],'MODE_RECTIFICACIO'=>'DIFERENCIES'];
$inverse=[['UUID_FACTURA_RECTIFICADA'=>$ids[1]]];
H::assertSingleDifferenceRelation($link,$inverse,$ids[1],$ids[2]);
foreach([
    [array_replace($link,['MODE_RECTIFICACIO'=>'I']),$inverse],
    [array_replace($link,['MODE_RECTIFICACIO'=>'SUBSTITUCIO']),$inverse],
    [$link,[...$inverse,['UUID_FACTURA_RECTIFICADA'=>$ids[3]]]],
] as [$l,$i]){
    try{H::assertSingleDifferenceRelation($l,$i,$ids[1],$ids[2]);throw new RuntimeException('Invalid native relation allowed');}
    catch(DomainException $e){}
}
echo "OK: 14 fiscal handoff checks\n";
