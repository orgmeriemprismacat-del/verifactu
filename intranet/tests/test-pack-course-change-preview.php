<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/PackCourseChangePreview.php';
$passed = 0;
$check = static function(bool $ok, string $label) use (&$passed): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $label);
    ++$passed;
};
$deny = static function(callable $fn, string $reason) use ($check): void {
    try { $fn(); } catch (RuntimeException $error) {
        $check($error->getMessage() === $reason, $reason); return;
    }
    throw new RuntimeException('Missing denial ' . $reason);
};
$family = [
    ['ID'=>11,'DNI'=>'TEST','IDPAG'=>100,'TIPUS_INSC'=>'P','ESTAT'=>'1','ANY'=>2026,'MES'=>'12','CURS'=>'A','HORES'=>40,'NOM_CURS'=>'A',
        'A_PAGAR'=>'67.50','PAGAMENT'=>'67.50','OBSERVACIONS'=>'PACK|9 PACK_ORDINAL|1 PACK_BASE|90.00 PACK_DISCOUNT|22.50 PACK_DISCOUNT_PCT|25.00 PACK_TOTAL|67.50'],
    ['ID'=>12,'DNI'=>'TEST','IDPAG'=>100,'TIPUS_INSC'=>'P','ESTAT'=>'1','ANY'=>2027,'MES'=>'01','CURS'=>'B','HORES'=>30,'NOM_CURS'=>'B',
        'A_PAGAR'=>'52.50','PAGAMENT'=>'52.50','OBSERVACIONS'=>'PACK|9 PACK_ORDINAL|2 PACK_BASE|70.00 PACK_DISCOUNT|17.50 PACK_DISCOUNT_PCT|25.00 PACK_TOTAL|52.50'],
];
$target = ['ANY'=>2027,'MES'=>'02','CURS'=>'C','HORES'=>30,'NOM_CURS'=>'C'];
$called = 0;
$tariff = static function(string $type,string $combination) use (&$called): array {
    ++$called;
    $prices=['PACK:40+40'=>'135.00','PACK:30+30'=>'105.00','INDIVIDUAL:40'=>'90.00','INDIVIDUAL:30'=>'70.00'];
    $price = $prices[$type . ':' . $combination] ?? null;
    if ($price === null) throw new RuntimeException('PACK_REFERENCE_TARIFF_MISSING',409);
    return ['amount'=>$price];
};
$run = static fn(array $members,array $dest,int $id=12) => PackCourseChangePreview::plan($members,$id,'TEST',100,$dest,$tariff);
$same=$run($family,$target);
$check($called===0,'no reprice same hours');
$check($same['total_after']==='120.00' && $same['delta']==='0.00','same total');
$check(array_column($same['lines'],'a_pagar_after')===['67.50','52.50'],'same allocations');
$check($same['source']['month']==='01' && $same['target']['month']==='02','source and target months');
$check($same['can_confirm']===false,'commercial only');
$up=$run($family,array_replace($target,['HORES'=>40]));
$check($up['combination_after']==='40+40' && $up['total_after']==='135.00','higher tariff');
$check(array_column($up['lines'],'a_pagar_after')===['67.50','67.50'],'reallocate whole pack');
$check($up['web_projection']['potential_pending_excluding_fee']==='15.00','pending projection');
$down=$run($family,$target,11);
$check($down['combination_after']==='30+30' && $down['total_after']==='105.00','lower tariff');
$check(array_column($down['lines'],'a_pagar_after')===['52.50','52.50'],'all lines changed');
$check($down['web_projection']['potential_excess_excluding_fee']==='15.00' && $down['web_projection']['is_confirmed_funds']===false,'not spendable credit');
$deny(fn()=>$run($family,array_replace($target,['HORES'=>100])),'PACK_REFERENCE_TARIFF_MISSING');
$bad=$family; $bad[1]['DNI']='OTHER'; $deny(fn()=>$run($bad,$target),'PACK_SCOPE_AMBIGUOUS');
$bad=$family; $bad[1]['ESTAT']='X'; $deny(fn()=>$run($bad,$target),'PACK_INACTIVE_MEMBER_REVIEW');
$bad=$family; $bad[1]['OBSERVACIONS'].=' PACK_TOTAL|99.00'; $deny(fn()=>$run($bad,$target),'PACK_SNAPSHOT_AMBIGUOUS');
$bad=$family; $bad[1]['A_PAGAR']='55.00'; $deny(fn()=>$run($bad,$target),'PACK_SNAPSHOT_OR_FUNDS_REVIEW');
$bad=$family; $bad[1]['OBSERVACIONS']='PACK|9'; $deny(fn()=>$run($bad,$target),'PACK_SNAPSHOT_NOT_READY');
$bad=$family; $bad[1]['PAGAMENT']='53.00'; $deny(fn()=>$run($bad,$target),'PACK_SNAPSHOT_OR_FUNDS_REVIEW');
$bad=$family; $bad[]=array_replace($family[1],['ID'=>13,'ESTAT'=>'C','PAGAMENT'=>'0.00']);
$check($run($bad,$target)['total_after']==='120.00','preserve C');
$bad[2]['PAGAMENT']='1.00'; $deny(fn()=>$run($bad,$target),'PACK_HISTORICAL_FUNDS_REVIEW');
$bad=$family; $bad[]=array_replace($family[1],['ID'=>13,'ESTAT'=>'D','DNI'=>'OTHER']);
$check($run($bad,$target)['total_after']==='120.00','ignore D');
$deny(fn()=>$run($family,$family[0]),'PACK_DESTINATION_ALREADY_MEMBER');
$feeCalls = 0;
$feeResolver = static function(int $hours) use (&$feeCalls): string {
    ++$feeCalls;
    if ($hours !== 40) throw new RuntimeException('Wrong fee basis');
    return '20.00';
};
$none = PackCourseChangePreview::withManagementFee($down,false,'PRISMA',$feeResolver);
$check($none['management_fee']['amount']==='0.00' && $feeCalls===0,'PrisMa no charge');
$deny(fn()=>PackCourseChangePreview::withManagementFee($down,true,'PRISMA',$feeResolver),'PACK_FEE_NOT_ALLOWED');
$deny(fn()=>PackCourseChangePreview::withManagementFee($down,true,'UNSPECIFIED',$feeResolver),'PACK_FEE_NOT_ALLOWED');
$fee = PackCourseChangePreview::withManagementFee($down,true,'STUDENT',$feeResolver);
$check($feeCalls===1 && $fee['management_fee']['basis_hours']===40,'source hour fee');
$check($fee['total_after']==='105.00' && $fee['total_after_including_fee']==='125.00','fee separate from pack');
$check($fee['web_projection']['potential_pending_including_fee']==='5.00' && $fee['can_confirm']===false,'fee still not authorization');
$check(array_column($fee['lines'],'a_pagar_after')===['52.50','52.50'],'fee does not modify pack shares');
$deny(fn()=>PackCourseChangePreview::withManagementFee($down,'1','STUDENT',$feeResolver),'PACK_FEE_SELECTION_INVALID');
echo "UC071 PACK commercial preview: {$passed} PASS / 0 FAIL (no DB)\n";
