<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\UsocFinancingCaseRepository;
use Prisma\Sif\Repository\PaymentActionEventWriter;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;

final class UsocEntityPaymentService
{
    public function __construct(
        private UsocFinancingCaseRepository $cases,
        private ManualPaymentService $manualPayments,
        private UsocCaseReconciler $reconciler,
        private ?PaymentActionEventWriter $paymentEvents = null,
        private ?NovicePromotionUsocPostcommit $novicePostcommit = null
    ) {
    }

    /** Authenticated existing invoice entry. Keep the original payment and
     * reconciliation commits under the same CUR010 edition exclusion.
     * No inference of payer, amount or debt eligibility from WEB. */
    public function registerFencedEntityInvoice(
        \PDO $sifDb, \PDO $web, string $uuidInvoice, array $input,
        array $auditContext, PaymentActionAttempt $attempt, ?callable $beforeCommit = null
    ): array {
        $case=$this->cases->findByEntityInvoice($sifDb,$uuidInvoice);
        if ($case===null) throw SifException::conflict('Invoice is not linked to a USOC financing case');
        $scope=self::entityScope($case);
        return CourseCancellationIngressFence::withExistingDebt($sifDb,$web,$scope['id'],$scope['idpag'],
            fn()=> $this->registerAudited($sifDb,$uuidInvoice,$input,$auditContext,$attempt,$scope,$beforeCommit));
    }

    private static function entityScope(array $case):array
    {
        $scope=['case'=>(string)($case['UUID_CASE']??''),'invoice'=>(string)($case['UUID_ENTITY_INVOICE']??''),
            'id'=>(int)($case['ID_INSC']??0),'idpag'=>(int)($case['IDPAG']??0)];
        if ($scope['case']===''||$scope['invoice']===''||$scope['id']<1||$scope['idpag']<1)
            throw SifException::conflict('USOC original entity payment scope unavailable');
        return $scope;
    }

    /** An adapter may start the audit attempt before validating its role/input. */
    public function registerByEntityInvoiceUuid(
        \PDO $sifDb,
        string $uuidEntityInvoice,
        array $input,
        ?array $auditContext = null,
        ?PaymentActionAttempt $attempt = null
    ): array {
        if ($auditContext !== null) {
            return $this->registerAudited($sifDb, $uuidEntityInvoice, $input, $auditContext, $attempt);
        }
        if ($attempt !== null) {
            throw SifException::validation('USOC payment audit attempt requires its context');
        }
        $uuidEntityInvoice = trim($uuidEntityInvoice);
        if ($uuidEntityInvoice === '') {
            throw SifException::validation('Missing USOC entity invoice UUID');
        }

        // Enforce the same exact-money contract for CLI/internal callers as
        // for the intranet proxy, before looking up or registering a payment.
        $amount = $input['amount'] ?? $input['import'] ?? $input['pagament'] ?? null;
        if (!is_string($amount) && !is_int($amount)) {
            throw SifException::validation('Invalid USOC entity payment amount: exact cents required');
        }
        try {
            $cents = DecimalAmount::cents($amount);
        } catch (\InvalidArgumentException) {
            throw SifException::validation('Invalid USOC entity payment amount: exact cents required');
        }
        if ($cents <= 0) {
            throw SifException::validation('Invalid USOC entity payment amount');
        }
        $input['amount'] = DecimalAmount::format($cents);

        $case = $this->cases->findByEntityInvoice($sifDb, $uuidEntityInvoice, true);
        if ($case === null) {
            throw SifException::conflict('Invoice is not linked to a USOC financing case');
        }

        $payment = $this->manualPayments->registerByUuid($sifDb, $uuidEntityInvoice, $input);

        try {
            $reconciled = $this->reconciler->reconcile(
                $sifDb,
                (int) $case['ID_INSC'],
                (int) $case['IDPAG']
            );
        } catch (\Throwable $exception) {
            $payment['reconciliation_pending'] = true;
            $payment['reconciliation_error'] = $exception->getMessage();

            return $payment;
        }

        $payment['reconciliation_pending'] = false;
        $payment['usoc_case'] = $reconciled;

        return $this->afterCommittedEntityPayment($sifDb, $payment);
    }

    private function registerAudited(
        \PDO $db, string $uuidInvoice, array $input, array $context, ?PaymentActionAttempt $attempt, ?array $frozenScope=null, ?callable $beforeCommit=null
    ): array
    {
        $events = $this->paymentEvents ?? new PaymentActionEventRepository(new UuidGenerator());
        $gateway = new PaymentActionGateway($db, new TransactionRunner($db), $events);
        $case = null;
        $attempt ??= $gateway->begin(array_merge($context, ['action' => 'CREATE', 'reason_code' => 'UC086_USOC_ENTITY']));
        $payment = $gateway->runStarted($attempt,
            function (\PDO $db) use ($uuidInvoice, $input, &$case, $frozenScope, $beforeCommit): array {
                $uuidInvoice = trim($uuidInvoice);
                if ($uuidInvoice === '') { throw SifException::validation('Missing USOC entity invoice UUID'); }
                $case = $this->cases->findByEntityInvoice($db, $uuidInvoice, true);
                if ($case === null) { throw SifException::conflict('Invoice is not linked to a USOC financing case'); }
                if ($frozenScope!==null && self::entityScope($case)!==$frozenScope)
                    throw SifException::conflict('USOC original entity payment binding changed');
                $registered=$this->manualPayments->registerByUuidInTransaction($db, $uuidInvoice, $input);
                // The caller's durable receipt ACK shares the money commit;
                // reconciliation and notifications remain postcommit phases.
                if($beforeCommit!==null)$beforeCommit($db,$registered,$case);
                return $registered;
            });
        // Payment is committed. Reconciliation is a distinct audited phase;
        // its failure cannot roll back or repeat the already confirmed charge.
        try {
            $reconciled = $gateway->run(array_merge($context, [
                'action' => 'RECONCILE', 'reason_code' => 'UC086_USOC_RECONCILE',
                'uuid_payment' => $payment['uuid_payment'],
            ]), fn (\PDO $db): array => $this->reconciler->reconcile(
                $db, (int) $case['ID_INSC'], (int) $case['IDPAG']
            ));
            $payment['reconciliation_pending'] = false;
            $payment['usoc_case'] = $reconciled;
        } catch (\Throwable $exception) {
            $payment['reconciliation_pending'] = true;
            $payment['reconciliation_error'] = $exception->getMessage();
        }
        return $this->afterCommittedEntityPayment($db, $payment);
    }

    private function afterCommittedEntityPayment(\PDO $db, array $payment): array
    {
        if (($payment['reconciliation_pending'] ?? true) !== false || $this->novicePostcommit === null) {
            return $payment;
        }
        return $payment + $this->novicePostcommit->afterCommit($db, $payment['usoc_case'] ?? []);
    }
}
