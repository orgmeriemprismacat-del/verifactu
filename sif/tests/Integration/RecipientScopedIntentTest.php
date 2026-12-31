<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RedsysPaymentIntentService;
use Prisma\Sif\Service\SharedRecipientPaymentIntentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\RecipientScopedCheckoutFixture as Fixture;
use Prisma\Sif\Tests\Support\TestDatabase;

final class RecipientScopedIntentTest
{
    public function testPreviewAndIntentPersistOnlyTheSelectedRecipient(): void
    {
        Fixture::withRuntime(function (): void {
            $db = TestDatabase::fresh(); $service = new SharedRecipientPaymentIntentService();
            $snapshot = Fixture::groupSnapshot();
            $preview = $service->preview($db, ['source_type' => 'GRUP', 'idpag' => 950], $snapshot);
            Assert::stringContainsString('Anna', $preview['lines'][0]['title']);
            Assert::stringContainsString('Biel', $preview['lines'][1]['title']);
            Assert::same(false, str_contains(json_encode($preview, JSON_THROW_ON_ERROR), '22222222B'));
            $input = Fixture::request($service, $db, 'GRUP', $snapshot, [751], '50.00', '12345678Z', 'first');
            $result = $service->create($db, $input, $snapshot);
            Assert::same('PENDING', $result['status']);
            Assert::same('50.00', $result['expected_amount']);
            Assert::same('NIF:12345678Z', $result['recipient_key']);
            Assert::same([751], $result['selected_inscription_ids']);
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM shared_recipient_payment_request')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM commercial_operation_line_recipient')->fetchColumn());
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
            $raw = $db->query('SELECT SNAPSHOT_JSON FROM redsys_payment_intent')->fetchColumn();
            $frozen = json_decode((string) $raw, true, 512, JSON_THROW_ON_ERROR);
            Assert::same('UC088_V1', $frozen['recipient_scoped_protocol']);
            Assert::same('12345678Z', $frozen['confirmed_billing']['nif']);
            Assert::same('44444444G', $frozen['declared_payer']['document']);
            Assert::same('11111111A', $frozen['items'][0]['inscription']['DNI']);
            Assert::same('50.00', $frozen['scoped_receipt']['allocations'][0]['amount']);
        });
    }

    public function testEquivalentRequestReusesItsOrderAndChangedRequestIsRejected(): void
    {
        Fixture::withRuntime(function (): void {
            $db = TestDatabase::fresh(); $service = new SharedRecipientPaymentIntentService();
            $snapshot = Fixture::groupSnapshot();
            $input = Fixture::request($service, $db, 'GRUP', $snapshot, [751], '50.00', '12345678Z', 'retry');
            $first = $service->create($db, $input, $snapshot);
            $second = $service->create($db, $input, $snapshot);
            Assert::same($first['uuid_intent'], $second['uuid_intent']);
            Assert::same($first['ds_order'], $second['ds_order']);
            Assert::same(true, $second['idempotency_reused']);
            $changed = $input; $changed['terminal'] = '2';
            Assert::throws(SifException::class, fn() => $service->create($db, $changed, $snapshot), 409);
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM shared_recipient_payment_request')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
        });
    }

    public function testSameRequestAfterBankEvidenceReturnsRecoveryIdentityWithoutAnotherLaunch(): void
    {
        Fixture::withRuntime(function (): void {
            $db = TestDatabase::fresh(); $service = new SharedRecipientPaymentIntentService();
            $snapshot = Fixture::groupSnapshot();
            $input = Fixture::request($service, $db, 'GRUP', $snapshot, [751], '50.00', '12345678Z', 'bank-recovery');
            $first = $service->create($db, $input, $snapshot);
            Fixture::approvedReceipt($db, $first['ds_order'], 950, '50.00');
            $recovered = $service->create($db, $input, $snapshot);
            Assert::same('REVIEW', $recovered['status']);
            Assert::same(true, $recovered['recovery_required']);
            Assert::same($first['uuid_intent'], $recovered['uuid_intent']);
            Assert::same($first['ds_order'], $recovered['ds_order']);
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM shared_recipient_payment_request')->fetchColumn());
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
            $changed = $input; $changed['terminal'] = '2';
            Assert::throws(SifException::class, fn() => $service->create($db, $changed, $snapshot), 409);
        });
    }

    public function testAnInFlightOrderBlocksAnotherRecipientWithoutBindingIt(): void
    {
        Fixture::withRuntime(function (): void {
            $db = TestDatabase::fresh(); $service = new SharedRecipientPaymentIntentService();
            $snapshot = Fixture::groupSnapshot();
            $a = Fixture::request($service, $db, 'GRUP', $snapshot, [751], '50.00', '12345678Z', 'inflight-a');
            $b = Fixture::request($service, $db, 'GRUP', $snapshot, [752], '80.00', '87654321X', 'inflight-b');
            $service->create($db, $a, $snapshot);
            Assert::throws(SifException::class, fn() => $service->create($db, $b, $snapshot), 409);
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM commercial_operation_line_recipient')->fetchColumn());
        });
    }

    public function testFrozenTerminalAndExpiryCannotBeRewrittenDuringReplay(): void
    {
        Fixture::withRuntime(function (): void {
            $db = TestDatabase::fresh(); $service = new SharedRecipientPaymentIntentService();
            $snapshot = Fixture::groupSnapshot();
            $input = Fixture::request($service, $db, 'GRUP', $snapshot, [751], '50.00', '12345678Z', 'frozen-lifetime');
            $first = $service->create($db, $input, $snapshot);
            $originalExpiry = $db->query('SELECT EXPIRES_AT FROM redsys_payment_intent')->fetchColumn();
            $db->exec("UPDATE redsys_payment_intent SET TERMINAL='2'");
            Assert::throws(SifException::class, fn() => $service->create($db, $input, $snapshot), 409);
            $db->exec("UPDATE redsys_payment_intent SET TERMINAL='1'");
            $db->prepare('UPDATE redsys_payment_intent SET EXPIRES_AT=?')->execute([gmdate('Y-m-d H:i:s', time() + 7200)]);
            Assert::throws(SifException::class, fn() => $service->create($db, $input, $snapshot), 409);
            $db->prepare('UPDATE redsys_payment_intent SET EXPIRES_AT=?')->execute([$originalExpiry]);
            $changed = $input; $changed['expires_at'] = gmdate('Y-m-d H:i:s', time() + 3600);
            Assert::throws(SifException::class, fn() => $service->create($db, $changed, $snapshot), 409);
            $again = $service->create($db, $input, $snapshot);
            Assert::same($first['uuid_intent'], $again['uuid_intent']);
            Assert::same($originalExpiry, $db->query('SELECT EXPIRES_AT FROM redsys_payment_intent')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
        });
    }

    public function testStalePreviewCannotReserveMoneyOrBindARecipient(): void
    {
        Fixture::withRuntime(function (): void {
            $db = TestDatabase::fresh(); $service = new SharedRecipientPaymentIntentService();
            $snapshot = Fixture::groupSnapshot();
            $input = Fixture::request($service, $db, 'GRUP', $snapshot, [751], '50.00', '12345678Z', 'stale');
            $input['billing_confirmation']['recipient_payment_scope']['snapshot_sha256'] = str_repeat('0', 64);
            Assert::throws(SifException::class, fn() => $service->create($db, $input, $snapshot), 409);
            foreach (['redsys_payment_intent', 'shared_recipient_payment_request', 'commercial_operation_line_recipient'] as $table) {
                Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn());
            }
        });
    }

    public function testAuthoritativeCourseIdentityChangesRequireANewReviewBeforeBanking(): void
    {
        Fixture::withRuntime(function (): void {
            $db = TestDatabase::fresh(); $service = new SharedRecipientPaymentIntentService();
            $snapshot = Fixture::groupSnapshot();
            $input = Fixture::request($service, $db, 'GRUP', $snapshot, [751], '50.00', '12345678Z', 'course-identity');
            foreach (['CURS' => 'ALT', 'ANY' => 2027, 'MES' => '07', 'Grup' => 'B'] as $field => $value) {
                $changed = $snapshot; $changed['items'][0]['inscription'][$field] = $value;
                Assert::throws(SifException::class, fn() => $service->create($db, $input, $changed), 409);
            }
            $changed = $snapshot; $changed['items'][0]['course']['NOM_CURS'] = 'Un altre curs amb el mateix preu';
            Assert::throws(SifException::class, fn() => $service->create($db, $input, $changed), 409);
            foreach (['redsys_payment_intent', 'shared_recipient_payment_request', 'commercial_operation_line_recipient'] as $table) {
                Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn());
            }
        });
    }

    public function testPackWithDifferentLearnersCanSelectOneFiscalRecipient(): void
    {
        Fixture::withRuntime(function (): void {
            $db = TestDatabase::fresh(); $service = new SharedRecipientPaymentIntentService();
            $snapshot = Fixture::packSnapshot();
            $snapshot['items'][1]['inscription']['DNI'] = '22222222B';
            $snapshot['items'][1]['inscription']['NOM'] = 'Participant diferent';
            $input = Fixture::request($service, $db, 'PACK', $snapshot, [752], '40.00', '87654321X', 'pack-participant');
            $result = $service->create($db, $input, $snapshot);
            Assert::same('PACK', $result['source_type']);
            Assert::same('9', $result['source_id']);
            Assert::same('40.00', $result['expected_amount']);
            Assert::same('NIF:87654321X', $result['recipient_key']);
            Assert::same([752], $result['selected_inscription_ids']);
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM commercial_operation_line_recipient')->fetchColumn());
        });
    }

    /** Isolated MySQL only; no gateway submission, fiscal issuance or payment. */
    public function testExpiredPackNeedsVerifiedRetirementAndCanReserveOneSuccessor(): void
    {
        Fixture::withRuntime(function (): void {
            $db=TestDatabase::fresh(); $service=new SharedRecipientPaymentIntentService();
            $snapshot=Fixture::packSnapshot();
            $snapshot['payment']['amount']='140.00';
            foreach($snapshot['items'] as &$item) {
                foreach(['A_PAGAR','TOTAL','IMPORT_BASE'] as $field) $item['inscription'][$field]='70.00';
            }
            unset($item);
            $input=Fixture::request($service,$db,'PACK',$snapshot,[751,752],'140.00','12345678Z','expired-pack');
            $input['expires_at']=gmdate('Y-m-d H:i:s',time()+8);
            $first=$service->create($db,$input,$snapshot);
            $raw=$db->query('SELECT SNAPSHOT_JSON FROM redsys_payment_intent')->fetchColumn();
            while(gmdate('Y-m-d H:i:s') <= $input['expires_at']) usleep(100000);
            $status=new \Prisma\Sif\Service\SharedRecipientPaymentStatusService();
            $read=fn()=>$status->status($db,$first['ds_order'],960,$first['uuid_intent'],'PACK');
            Assert::same('REVIEW',$read()['status']);
            Assert::same('REVIEW',$service->create($db,$input,$snapshot)['status']);
            Assert::throws(SifException::class,fn()=>Fixture::request($service,$db,'PACK',$snapshot,[751,752],'140.00','12345678Z','premature'),409);
            $retirement=new \Prisma\Sif\Service\VerifiedSharedIntentRetirementService();
            $proof=['ds_order'=>$first['ds_order'],'bank_verified_unpaid'=>true,'bank_final_closed'=>true,
                'evidence_sha256'=>str_repeat('a',64),'bank_reference'=>'ISOLATED-TEST-PROOF',
                'verified_at'=>gmdate('Y-m-d H:i:s')];
            Assert::throws(SifException::class,fn()=>$retirement->retire($db,array_replace($proof,['bank_final_closed'=>false]),'isolated-test',true),422);
            Assert::same(true,$retirement->retire($db,$proof,'isolated-test')['eligible']);
            Assert::same('PENDING',$db->query('SELECT STATUS FROM redsys_payment_intent')->fetchColumn());
            Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM redsys_verified_intent_retirement')->fetchColumn());
            Assert::same(true,$retirement->retire($db,$proof,'isolated-test',true)['retired']);
            $readResult=$read();
            Assert::same('CANCELLED',$readResult['status']);
            Assert::same(true,$readResult['retry_verified']);
            Assert::same('REVIEW',$service->create($db,$input,$snapshot)['status']);
            $nextInput=Fixture::request($service,$db,'PACK',$snapshot,[751,752],'140.00','12345678Z','successor-pack');
            $next=$service->create($db,$nextInput,$snapshot);
            Assert::same(false,$first['ds_order']===$next['ds_order']);
            Assert::same($first['uuid_operation'],$next['uuid_operation']);
            Assert::same('PENDING',$next['status']);
            Assert::same('140.00',$next['expected_amount']);
            Assert::same($next['ds_order'],$service->create($db,$nextInput,$snapshot)['ds_order']);
            Assert::same(2,(int)$db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
            Assert::same(2,(int)$db->query('SELECT COUNT(*) FROM shared_recipient_payment_request')->fetchColumn());
            Assert::same($raw,$db->query("SELECT SNAPSHOT_JSON FROM redsys_payment_intent WHERE STATUS='CANCELLED'")->fetchColumn());
            foreach(['payment_transaction','factura','redsys_notifications','redsys_callback_queue','payment_external_receipt_claim'] as $table)
                Assert::same(0,(int)$db->query('SELECT COUNT(*) FROM '.$table)->fetchColumn());
        });
    }

    public function testOldGenericWriterCannotAcceptTheNewProtocol(): void
    {
        Fixture::withRuntime(function (): void {
            $db = TestDatabase::fresh();
            $generic = new RedsysPaymentIntentService(
                new \Prisma\Sif\Repository\RedsysPaymentIntentRepository(),
                new \Prisma\Sif\Domain\UuidGenerator()
            );
            Assert::throws(SifException::class, fn() => $generic->create($db, [
                'snapshot' => ['recipient_scoped_protocol' => 'UC088_V1'],
            ]), 409);
            $service = new SharedRecipientPaymentIntentService();
            putenv('SIF_UC088_RECIPIENT_PAYMENTS_ENABLED=0');
            Assert::throws(SifException::class, fn() => $service->preview($db,
                ['source_type' => 'GRUP', 'idpag' => 950], Fixture::groupSnapshot()), 409);
            foreach (['commercial_operation', 'redsys_payment_intent', 'shared_recipient_payment_request'] as $table) {
                Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn());
            }
        });
    }
}
