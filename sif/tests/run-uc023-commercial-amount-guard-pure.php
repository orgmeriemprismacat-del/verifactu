<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualFirstFractionCommercialAmountGuard;

$operation = [
    'SOURCE_TYPE' => 'CURS', 'CURRENCY'=>'EUR',
    'GROSS_AMOUNT'=>'100.00', 'DISCOUNT_AMOUNT'=>'10.00', 'NET_AMOUNT'=>'90.00',
];
$resolved = ['contract_total'=>'90.00'];
$payload = [
    'payment'=>['amount'=>'40.00'], 'relations'=>[['source_id'=>42]],
    'totals'=>['import_base'=>'44.44','discount'=>'4.44','taxable_base'=>'40.00','total'=>'40.00'],
    'lines'=>[['total'=>'44.44','source_type'=>'INSCRIPCIO','source_id'=>42]],
];
$guard = new ManualFirstFractionCommercialAmountGuard();
$tests = [
    'first CURS discounted fraction matches frozen contract' =>
        static function () use ($guard,$operation,$resolved,$payload): bool {
            $guard->assertMatches($operation,$resolved,$payload);
            return true;
        },
    'CURS_PAYMENT with full frozen gross and discount' =>
        static function () use ($guard,$operation,$resolved,$payload): bool {
            $o = $operation;
            $o['SOURCE_TYPE']='CURS_PAYMENT';
            $o['NET_AMOUNT']='40.00';
            $o['PRICE_SNAPSHOT_JSON'] = json_encode([
                'source'=>'legacy_pending_balance',
                'contract_total'=>'90.00', 'contract_gross'=>'100.00',
                'contract_discount'=>'10.00',
            ],JSON_THROW_ON_ERROR);
            $guard->assertMatches($o,$resolved,$payload);
            return true;
        },
];
$cases = [
    'forged gross 45.00' => [$operation,$resolved,array_replace($payload, ['totals'=>array_replace($payload['totals'],['import_base'=>'45.00'])])],
    'forged discount 0' => [$operation,$resolved,array_replace($payload, ['totals'=>array_replace($payload['totals'],['discount'=>'0.00'])])],
    'forged product line gross' => [$operation,$resolved,array_replace($payload, ['lines'=>[['total'=>'40.00','source_type'=>'INSCRIPCIO','source_id'=>42]]])],
    'other enrollment line' => [$operation,$resolved,array_replace($payload, ['lines'=>[['total'=>'44.44','source_type'=>'INSCRIPCIO','source_id'=>43]]])],
    'wrong locked net' => [array_replace($operation,['NET_AMOUNT'=>'80.00']),$resolved,$payload],
    'wrong locked currency' => [array_replace($operation,['CURRENCY'=>'USD']),$resolved,$payload],
    'legacy incomplete snapshot cannot invent gross' => [
        array_replace($operation, ['SOURCE_TYPE'=>'CURS_PAYMENT','NET_AMOUNT'=>'40.00',
            'PRICE_SNAPSHOT_JSON'=>'{"source":"legacy_pending_balance","contract_total":"90.00"}'
        ]),$resolved,$payload],
    'missing price snapshot' => [array_replace($operation,['SOURCE_TYPE'=>'CURS_PAYMENT']),$resolved,$payload],
    'malformed snapshot' => [array_replace($operation,['SOURCE_TYPE'=>'CURS_PAYMENT','PRICE_SNAPSHOT_JSON'=>'{']),$resolved,$payload],
    'oversold fraction' => [$operation,$resolved,array_replace($payload,['payment'=>['amount'=>'90.01']])],
];
foreach($cases as $name=>[$o,$sc,$p]){
    $tests[$name]=static function () use ($guard,$o,$sc,$p): bool {
        try{$guard->assertMatches($o,$sc,$p);}
        catch(SifException $e){return in_array($e->getCode(),[409,422],true);}
        return false;
    };
}
$pass=0;$fail=0;
foreach($tests as $name=>$fn){
    try{
        if(!$fn()){throw new RuntimeException('unexpected guard verdict');}
        echo "PASS $name\n"; $pass++;
    }catch(Throwable $e){echo "FAIL $name: {$e->getMessage()}\n";$fail++;}
}
echo "UC023 frozen commercial amount guard: $pass PASS / $fail FAIL\n";
exit($fail>0?1:0);
