<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\SharedRecipientScopeRepository;
use Prisma\Sif\Service\SharedRecipientPartyBindingService;
use Prisma\Sif\Service\SharedRecipientPaymentIntentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\RecipientScopedCheckoutFixture as Fixture;
use Prisma\Sif\Tests\Support\TestDatabase;

final class SharedRecipientScopeTest
{
    public function testBindingPreservesAcademicParticipantAndReusesTheFirstFiscalProof(): void
    {
        Fixture::withRuntime(function (): void {
            $db=TestDatabase::fresh();
            $preview=(new SharedRecipientPaymentIntentService())->preview($db,
                ['source_type'=>'GRUP','idpag'=>950],Fixture::groupSnapshot());
            $operation=$preview['uuid_operation'];
            $before=$db->query('SELECT UUID_LINE,PARTICIPANT_PARTY_KEY FROM commercial_operation_line ORDER BY ORDRE')->fetchAll(\PDO::FETCH_ASSOC);
            $db->beginTransaction();
            $binder=new SharedRecipientPartyBindingService();
            $first=$binder->bindLocked($db,$operation,950,[751],Fixture::billing(),str_repeat('a',64));
            $second=$binder->bindLocked($db,$operation,950,[751],Fixture::billing(),str_repeat('b',64));
            Assert::same($first['scope_sha256'],$second['scope_sha256']);
            Assert::same('NIF:12345678Z',$second['lines'][0]['recipient_key']);
            Assert::same(null,$second['lines'][1]['recipient_key']);
            Assert::same('120.00',$second['lines'][0]['pending_amount']);
            Assert::same('80.00',$second['lines'][1]['pending_amount']);
            Assert::same($before,$db->query('SELECT UUID_LINE,PARTICIPANT_PARTY_KEY FROM commercial_operation_line ORDER BY ORDRE')->fetchAll(\PDO::FETCH_ASSOC));
            Assert::same(str_repeat('a',64),$db->query('SELECT CONSENT_SHA256 FROM commercial_operation_line_recipient')->fetchColumn());
            Assert::same(1,(int)$db->query("SELECT COUNT(*) FROM commercial_operation_party WHERE PARTY_ROLE='BILLING_RECIPIENT'")->fetchColumn());
            $db->commit();
            foreach(['redsys_payment_intent','payment_transaction','factura']as$table)Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM '.$table)->fetchColumn());
        });
    }

    public function testConflictingRecipientAndForeignEnrollmentCannotMutateBinding(): void
    {
        Fixture::withRuntime(function (): void {
            $db=TestDatabase::fresh();
            $preview=(new SharedRecipientPaymentIntentService())->preview($db,
                ['source_type'=>'GRUP','idpag'=>950],Fixture::groupSnapshot());
            $db->beginTransaction();
            $binder=new SharedRecipientPartyBindingService();
            $binder->bindLocked($db,$preview['uuid_operation'],950,[751],Fixture::billing(),str_repeat('a',64));
            Assert::throws(SifException::class,fn()=>$binder->bindLocked($db,$preview['uuid_operation'],950,[751],Fixture::billing('87654321X'),str_repeat('b',64)),409);
            Assert::throws(SifException::class,fn()=>$binder->bindLocked($db,$preview['uuid_operation'],950,[99999],Fixture::billing(),str_repeat('b',64)),409);
            Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM commercial_operation_line_recipient')->fetchColumn());
            Assert::same(1,(int)$db->query("SELECT COUNT(*) FROM commercial_operation_party WHERE PARTY_ROLE='BILLING_RECIPIENT'")->fetchColumn());
            $db->commit();
        });
    }

    public function testSelectionUsesOnlyConfirmedSelectedEnrollmentCapacity(): void
    {
        Fixture::withRuntime(function (): void {
            $db=TestDatabase::fresh();
            $preview=(new SharedRecipientPaymentIntentService())->preview($db,
                ['source_type'=>'GRUP','idpag'=>950],Fixture::groupSnapshot());
            $db->beginTransaction();
            $scope=(new SharedRecipientPartyBindingService())->bindLocked($db,$preview['uuid_operation'],950,[751,752],Fixture::billing(),str_repeat('a',64));
            $reader=new SharedRecipientScopeRepository();
            $payment=$reader->selectLockedPayment($scope,'NIF:12345678Z',[752],'40.00');
            Assert::same([752],$payment['selected_inscription_ids']);
            Assert::same([752],array_column($payment['allocations'],'id_insc'));
            Assert::same('40.00',$payment['selected_remaining_after']);
            Assert::throws(SifException::class,fn()=>$reader->selectLockedPayment($scope,'NIF:12345678Z',[752],'80.01'),409);
            Assert::throws(SifException::class,fn()=>$reader->selectLockedPayment($scope,'NIF:87654321X',[752],'1.00'),409);
            Assert::throws(SifException::class,fn()=>$reader->selectLockedPayment($scope,'NIF:12345678Z',[751,752],'0.01'),409);
            Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
            $db->rollBack();
        });
    }

    public function testSingleParticipantGroupIsAValidCompleteFamily(): void
    {
        Fixture::withRuntime(function (): void {
            $db=TestDatabase::fresh();$snapshot=Fixture::groupSnapshot();
            $snapshot['items']=[$snapshot['items'][0]];$snapshot['payment']['amount']='120.00';
            $preview=(new SharedRecipientPaymentIntentService())->preview($db,['source_type'=>'GRUP','idpag'=>950],$snapshot);
            Assert::same(1,count($preview['lines']));
            $db->beginTransaction();
            $scope=(new SharedRecipientPartyBindingService())->bindLocked($db,$preview['uuid_operation'],950,[751],Fixture::billing(),str_repeat('a',64));
            Assert::same('120.00',$scope['total_amount']);
            Assert::same('120.00',(new SharedRecipientScopeRepository())->selectLockedPayment($scope,'NIF:12345678Z',[751],'120.00')['receipt_amount']);
            $db->rollBack();
        });
    }
}
