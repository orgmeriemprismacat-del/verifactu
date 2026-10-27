<?php

declare(strict_types=1);
namespace Prisma\Sif\Tests\Integration;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\CreditCreationFixture as Fixture;
use Prisma\Sif\Tests\Support\TestDatabase;

final class CreditBalancePreproductionScriptTest
{
    public function testCliUsesDurableWorkflowAndCannotBypassConfirmedOwnershipOrCreateRawValue(): void
    {
        $db=TestDatabase::fresh(); $input=Fixture::create($db);
        [$exit,$preview]=$this->command($input);
        Assert::same(0,$exit); Assert::same('PREVIEWED',$preview['state']);
        Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM credit_balance')->fetchColumn());
        $confirm=['action'=>'confirm_credit','case_id'=>$preview['case_id'],'preview_hash'=>$preview['preview_hash']];
        [$exit,$first]=$this->command($confirm); Assert::same(0,$exit); Assert::same('COMPLETED',$first['state']);
        [$exit,$second]=$this->command($confirm); Assert::same(0,$exit);
        Assert::same($first['uuid_credit'],$second['uuid_credit']); Assert::same(true,$second['idempotency_reused']);
        [$exit,$bad]=$this->command($confirm+['amount'=>'1.00']); Assert::same(1,$exit); Assert::same(422,$bad['code']);
        [$exit,$denied]=$this->command($confirm,'LECTURA'); Assert::same(1,$exit); Assert::same(403,$denied['code']);
        Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM credit_balance')->fetchColumn());
        Assert::same(2,(int)$db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
        Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same('CLI',$db->query("SELECT SOURCE_CHANNEL FROM sif_audit_event WHERE ACTION='CREDIT_CREATION_COMPLETED'")->fetchColumn());
    }
    private function command(array $input,string $roles='GESTIO'): array
    {
        $args=[PHP_BINARY,dirname(__DIR__,2).'/scripts/process-credit-balance.php'];
        foreach($input as $key=>$value) $args[]='--'.str_replace('_','-',$key).'='.(is_bool($value)?($value?'true':'false'):$value);
        $env=array_merge(getenv(),['SIF_CREDIT_CREATION_ENABLED'=>'1','SIF_CREDIT_CREATION_WRITE_ROLES'=>'GESTIO',
            'SIF_CREDIT_CREATION_CLI_ACTOR_ID'=>'secretaria','SIF_CREDIT_CREATION_CLI_ROLES'=>$roles]);
        $process=proc_open($args,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$env);
        if(!is_resource($process))throw new \RuntimeException('Cannot start credit CLI');
        fclose($pipes[0]);$output=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);
        fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
        if($errors!=='')throw new \RuntimeException('Credit CLI warning/error: '.$errors);
        return [$exit,json_decode($output,true,64,JSON_THROW_ON_ERROR)];
    }
}
