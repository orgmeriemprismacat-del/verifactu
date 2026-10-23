<?php
declare(strict_types=1);
namespace Prisma\Sif\Exception {
    final class SifException extends \RuntimeException {
        public static function conflict(string $message): self { return new self($message, 409); }
    }
}
namespace {
    require dirname(__DIR__) . '/src/Service/Uc002PostcommitReceiptSourceGuard.php';
    require dirname(__DIR__) . '/src/Service/Uc002ManualReceiptReplayIdentity.php';
    use Prisma\Sif\Service\Uc002ManualReceiptReplayIdentity as Guard;
    use Prisma\Sif\Exception\SifException;
    $payload = ['source_channel'=>'INTRANET', 'movement_type'=>'CHARGE',
        'method'=>'TRANSFERENCIA', 'reference'=>'BANC-0042', 'bank'=>'Bank A'];
    $existing = ['SOURCE_CHANNEL'=>'INTRANET', 'TIPUS_MOVIMENT'=>'CHARGE',
        'METODE'=>'TRANSFERENCIA', 'REFERENCIA_BANCARIA'=>'BANC-0042', 'BANK_NAME'=>'Bank A'];
    $cases = [
        'exact matching transfer permitted' => [[], [], true],
        'wrong channel stored' => [[], ['SOURCE_CHANNEL'=>'WEB'], false],
        'missing channel stored' => [[], ['SOURCE_CHANNEL'=>null], false],
        'different stored payment method' => [[], ['METODE'=>'MANUAL'], false],
        'different stored bank' => [[], ['BANK_NAME'=>'Bank B'], false],
        'empty stored bank' => [[], ['BANK_NAME'=>null], false],
        'different stored reference' => [[], ['REFERENCIA_BANCARIA'=>'BANC-0043'], false],
        'empty stored reference' => [[], ['REFERENCIA_BANCARIA'=>null], false],
        'reference coercion prohibited' => [['reference'=>'42'], ['REFERENCIA_BANCARIA'=>42], false],
        'manual origin exact' => [['method'=>'MANUAL'], ['METODE'=>'MANUAL'], true],
        'manual origin with bank omitted' => [['method'=>'MANUAL','bank'=>null], ['METODE'=>'MANUAL','BANK_NAME'=>null], true],
        'manual origin with changed bank' => [['method'=>'MANUAL'], ['METODE'=>'MANUAL','BANK_NAME'=>'Bank B'], false],
        'source reference missing' => [['reference'=>''], [], false],
        'source transfer bank missing' => [['bank'=>''], [], false],
        'other source channel not newly guarded' => [['source_channel'=>'WEB'], [], true],
        'non-charge movement governed elsewhere' => [['movement_type'=>'REFUND'], [], true],
        'other payment method governed elsewhere' => [['method'=>'REDSYS'], [], true],
        'different source channel stored during manual command' => [[], ['SOURCE_CHANNEL'=>'SIF_API'], false],
    ];
    $passed=0;
    foreach ($cases as $name => [$changes,$stored,$allow]) {
        try { Guard::assert(array_replace($payload,$changes),array_replace($existing,$stored)); $accepted=true; }
        catch(SifException $e) { if ($e->getCode() !== 409) throw $e; $accepted=false; }
        if ($accepted!==$allow) { fwrite(STDERR,"FAIL $name\n"); exit(1); }
        ++$passed;
    }
    echo "UC002 manual receipt replay identity: $passed/".count($cases)." PASS\n";
}
