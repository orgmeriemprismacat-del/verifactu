<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';
require __DIR__ . '/Support/Uc019DeliveryFixture.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\UsocSecretaryDenialOffer;
use Prisma\Sif\Service\UsocSecretaryNoticeDeliverySource;
use Prisma\Sif\Service\UsocSecretaryNoticeMail;
use Prisma\Sif\Service\UsocSecretaryNotificationPlan;
use Prisma\Sif\Service\UsocSecretaryPaymentAccessService;

putenv('SIF_ENV=development');
putenv('SIF_UC019_SECRETARIA_DEV_ENABLED=1');
putenv('SIF_PAY_WEB_ROOT=' . dirname(__DIR__, 2) . '/web/app');
putenv('SIF_UC019_PAYMENT_HANDOFF_SECRET=' . str_repeat('synthetic-usoc-test-', 4));

$pass = 0;
$assert = static function (bool $ok, string $label) use (&$pass): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $label);
    ++$pass;
};
$reject = static function (callable $run, string $label) use ($assert): void {
    try { $run(); } catch (SifException|RuntimeException $error) { $assert(true, $label); return; }
    throw new LogicException('FAIL accepted ' . $label);
};
$guard = new UsocSecretaryNoticeDeliverySource();
$mail = new UsocSecretaryNoticeMail();
$smtp = ['from_email' => 'secretaria@example.test'];
$messages = [];
foreach (['AFFILIATE_DISCOUNT', 'ENTITY_FINANCING'] as $model) {
    foreach (['approved','denied ordinary','denied AP'] as $outcome) {
        foreach (['ALUMNE','SECRETARIA'] as $role) {
            $decision = $outcome === 'approved' ? 1 : 2;
            $web = new Uc019DeliveryFixture($model, $decision, $role);
            if ($outcome === 'denied AP') {
                $web->row = array_replace($web->row, ['TIPUS_DESC' => 1, 'A_PAGAR' => '75.00']);
                $web->offer = array_replace($web->offer, ['TARGET_TYPE' => 1, 'DISCOUNT_AMOUNT' => '25.00', 'NET_AMOUNT' => '75.00']);
                $offer = (new UsocSecretaryDenialOffer())->validate($web, $web->row);
                $plan = (new UsocSecretaryNotificationPlan())->buildAll(101, 201, $model, 2,
                    $web->row['CORREU'], $web->journal['REQUEST_ID'], $offer)[$role];
                $web->notice['PAYLOAD_JSON'] = json_encode($plan['payload']);
            }
            $source = $guard->load($web, $web, 'fixture');
            $message = $mail->compose($web, $source, $smtp);
            $messages[$model][$outcome][$role] = $message;
            $assert($message['to'] === ($role === 'ALUMNE' ? 'student@example.test' : UsocSecretaryNotificationPlan::SECRETARY_RECIPIENT), 'original intended recipient');
            $assert($message['reply_to'] === ($role === 'ALUMNE' ? $smtp['from_email'] : 'student@example.test'), 'role-specific Reply-To');
            $assert($message['subject'] === 'Inscripció al curs Curs prova', 'original enrollment subject');
            $assert(!str_contains($message['html'], 'simulació') && !str_contains($message['html'], 'DEV /'), 'composer is the original content before QA transport');
            $amount = $outcome === 'denied AP' ? 75 : ($decision === 2 ? 100 : ($model === 'ENTITY_FINANCING' ? 10 : 80));
            $assert(str_contains($message['html'], '<strong>' . $amount . ' euros</strong>'), 'exact student amount for this decision/model');
            foreach (['TEST-ID','600000000','Carrer Prova 1','30 hores'] as $detail) {
                $assert(str_contains($message['html'], $detail), 'original registration detail ' . $detail);
            }
            $assert(str_contains($message['html'], $amount === 100 ? 'Campus Virtual' : 'les teves claus'), 'original course access instructions');
            $assert(preg_match('~https://pay-dev\\.prisma\\.cat/pagament/(usoc2\\.[A-Za-z0-9_-]+)~', $message['html'], $match) === 1, 'secure PAY link rendered');
            $claims = UsocPaymentHandoffToken::verify($match[1]);
            $assert($claims['recipient_hash'] === hash('sha256','student@example.test'), 'receipt and student access both bind the student');
            $assert($claims['id_insc'] === 101 && $claims['idpag'] === 201
                && $claims['request_id'] === $web->journal['REQUEST_ID'], 'token binds committed enrollment decision');
            $expectedModel = $decision === 1 ? $model : ($outcome === 'denied AP' ? 'DENIED_USOC_PRISMA' : 'DENIED_USOC_ORDINARY');
            $assert($claims['model'] === $expectedModel && $claims['expires_at'] - $claims['issued_at'] === 86400, 'access scope and expiry');
            UsocPaymentHandoffToken::assertEnrollment($claims, $web->row);
            $assert(true, 'token passes current WEB enrollment check');
        }
    }
}
$assert(count($messages) === 2 && count($messages['AFFILIATE_DISCOUNT']) === 3, 'twelve real compositions cover both models and all decisions');
foreach ([0,1,2] as $noviceStatus) {
    $web = new Uc019DeliveryFixture('AFFILIATE_DISCOUNT', 1, 'SECRETARIA');
    $web->noviceStatus = $noviceStatus;
    $count = 0;
    $countingMail = new UsocSecretaryNoticeMail(static function (...$args) use (&$count): string {
        ++$count;
        return UsocSecretaryPaymentAccessService::issueToken(...$args);
    });
    $message = $countingMail->compose($web, $guard->load($web, $web, 'fixture'), $smtp);
    $assert(($count === 0) === ($noviceStatus === 0), 'pending novice suppresses token generation');
    $assert(str_contains($message['html'], '/pagament/usoc2.') === ($noviceStatus !== 0), 'pending novice suppresses all PAY links');
    if ($noviceStatus === 0) {
        $assert(str_contains($message['text'], 'De moment no has de fer cap pagament'), 'combined pending validation has correct instructions');
    }
}
$web = new Uc019DeliveryFixture('AFFILIATE_DISCOUNT', 1, 'SECRETARIA');
$source = $guard->load($web, $web, 'fixture');
$web->row['CORREU'] = 'changed@example.test';
$reject(fn () => $mail->compose($web, $source, $smtp), 'fresh context refuses changed student before SMTP');
$reject(fn () => $guard->load($web, $web, 'fixture'), 'secretary receipt refuses changed student binding');
$web = new Uc019DeliveryFixture('ENTITY_FINANCING');
$source = $guard->load($web, $web, 'fixture');
$web->row['A_PAGAR'] = '20.00';
$reject(fn () => $mail->compose($web, $source, $smtp), 'fresh message refuses changed funding share');

echo "UC019 original correspondence, two recipients and student-bound access: {$pass} PASS / 0 FAIL (real composer/token, no SMTP)\n";

