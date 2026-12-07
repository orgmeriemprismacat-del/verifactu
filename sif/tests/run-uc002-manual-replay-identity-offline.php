<?php
declare(strict_types=1);
namespace Prisma\Sif\Exception {
    final class SifException extends \RuntimeException {
        public static function conflict(string $message): self { return new self($message, 409); }
    }
}
namespace {
    require dirname(__DIR__) . '/src/Service/Uc002ManualReceiptReplayIdentity.php';
    use Prisma\Sif\Service\Uc002ManualReceiptReplayIdentity as Guard;
    use Prisma\Sif\Exception\SifException;
    $payload = ['source_channel'=>'INTRANET','movement_type'=>'CHARGE',
        'method'=>'TRANSFERENCIA','reference'=>'BANC-0042','bank'=>'Bank A'];
    $existing = ['SOURCE_CHANNEL'=>'INTRANET','METODE'=>'TRANSFERENCIA',
        'REFERENCIA_BANCARIA'=>'BANC-0042','BANK_NAME'=>'Bank A',
        'PROVIDER_REF'=>null,'DS_ORDER'=>null];
    $cases = [
      'exact transfer replay' => [[],[],true],
      'foreign channel' => [[],['SOURCE_CHANNEL'=>'WEB'],false],
      'missing channel' => [[],['SOURCE_CHANNEL'=>null],false],
      'different method' => [[],['METODE'=>'MANUAL'],false],
      'different transfer bank' => [[],['BANK_NAME'=>'Bank B'],false],
      'missing transfer bank' => [[],['BANK_NAME'=>null],false],
      'changed persisted bank reference' => [[],['REFERENCIA_BANCARIA'=>'BANC-0043'],false],
      'missing legacy reference with claimed original key' => [[],['REFERENCIA_BANCARIA'=>null],true],
      'non-text receipt reference' => [['reference'=>42],[],false],
      'manual same bank' => [['method'=>'MANUAL'],['METODE'=>'MANUAL'],true],
      'manual optional bank' => [['method'=>'MANUAL','bank'=>null],['METODE'=>'MANUAL','BANK_NAME'=>null],true],
      'manual bank contradiction' => [['method'=>'MANUAL'],['METODE'=>'MANUAL','BANK_NAME'=>'Bank B'],false],
      'manual without any external identifier rejected' => [['method'=>'MANUAL','reference'=>'','bank'=>null],['METODE'=>'MANUAL','BANK_NAME'=>null],false],
      'transfer with missing incoming bank rejected' => [['bank'=>''],[],false],
      'provider-only manual replay preserved' => [['method'=>'MANUAL','reference'=>'','bank'=>null,'provider_ref'=>'PSP-0042'],['METODE'=>'MANUAL','BANK_NAME'=>null,'REFERENCIA_BANCARIA'=>null,'PROVIDER_REF'=>'PSP-0042'],true],
      'provider-only original may add verified bank alias' => [['method'=>'MANUAL','reference'=>'NEW-ALIAS','bank'=>null,'provider_ref'=>'PSP-0042'],['METODE'=>'MANUAL','BANK_NAME'=>null,'REFERENCIA_BANCARIA'=>null,'PROVIDER_REF'=>'PSP-0042'],true],
      'original bank receipt may add verified provider alias' => [['provider_ref'=>'PSP-NEW'],['PROVIDER_REF'=>null],true],
      'original provider reference cannot change' => [['provider_ref'=>'PSP-FOREIGN'],['PROVIDER_REF'=>'PSP-OLD'],false],
      'original DS_ORDER cannot change' => [['ds_order'=>'NEW-ORDER'],['DS_ORDER'=>'OLD-ORDER'],false],
      'no-reference DS_ORDER-only manual replay' => [['method'=>'MANUAL','reference'=>'','bank'=>null,'ds_order'=>'ORDER-001'],['METODE'=>'MANUAL','REFERENCIA_BANCARIA'=>null,'BANK_NAME'=>null,'DS_ORDER'=>'ORDER-001'],true],
      'nontext provider ref blocked' => [['provider_ref'=>42],[],false],
      'nontext order blocked' => [['ds_order'=>[]],[],false],
      'other channel untouched' => [['source_channel'=>'WEB'],[],true],
      'refund routed elsewhere' => [['movement_type'=>'REFUND'],[],true],
      'Redsys routed elsewhere' => [['method'=>'REDSYS'],[],true],
      'wrong stored channel despite matched provider' => [['method'=>'MANUAL','provider_ref'=>'PSP-0042'],['SOURCE_CHANNEL'=>'SIF_API','METODE'=>'MANUAL','PROVIDER_REF'=>'PSP-0042'],false],
    ];
    $count=0;
    foreach($cases as $name=>[$changes,$stored,$allow]) {
      try { Guard::assert(array_replace($payload,$changes),array_replace($existing,$stored)); $result=true; }
      catch(SifException $e) { if($e->getCode()!==409)throw $e; $result=false; }
      if($result!==$allow) { fwrite(STDERR,"FAIL $name\n");exit(1); }
      ++$count;
    }
    echo "UC002 manual receipt replay identity: $count/".count($cases)." PASS\n";
}
