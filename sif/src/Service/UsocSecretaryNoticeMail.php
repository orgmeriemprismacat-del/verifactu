<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

/** Fresh WEB content, guarded recipient and student-bound PAY access for either delivery. */
final class UsocSecretaryNoticeMail
{
    private \Closure $issueToken;

    public function __construct(?callable $issueToken = null)
    {
        $this->issueToken = $issueToken === null
            ? \Closure::fromCallable([UsocSecretaryPaymentAccessService::class, 'issueToken'])
            : \Closure::fromCallable($issueToken);
    }

    public function compose(\PDO $web, array $source, array $smtp): array
    {
        $payload = $source['payload'];
        $row = $source['row'];
        $context = (new DiscountValidationEnrollmentMailContext())->load($web, $payload['inscription_id']);
        if (($context['id_insc'] ?? null) !== $payload['inscription_id']
            || (string) ($context['course_code'] ?? '') !== (string) ($row['CURS'] ?? '')
            || (int) ($context['discount_status'] ?? -1) !== $payload['desired_valid_desc']
            || (int) ($context['discount_type'] ?? -1) !== (int) ($row['TIPUS_DESC'] ?? -2)
            || !hash_equals($source['student_recipient_hash'], hash('sha256', strtolower(trim(
                (string) ($context['student_email'] ?? '')
            ))))) {
            throw SifException::conflict('USOC mail content no longer matches the validated enrollment');
        }
        $offer = $source['denial_offer'];
        $studentAmount = $offer !== null ? $offer['student_amount']
            : ($payload['payment_model'] === 'ENTITY_FINANCING'
                ? ($source['context']['usoc_approved_terms']['student_amount'] ?? null)
                : ($row['A_PAGAR'] ?? null));
        try {
            $studentCents = DecimalAmount::cents($studentAmount);
            $registeredCents = DecimalAmount::cents($row['A_PAGAR'] ?? null);
        } catch (\InvalidArgumentException $error) {
            throw SifException::conflict('USOC notice requires exact authorized student amount');
        }
        if ($studentCents <= 0 || $studentCents !== $registeredCents
            || ($context['amount_cents'] ?? null) !== $registeredCents) {
            throw SifException::conflict('USOC notice amount differs from its frozen commercial offer');
        }
        $paymentUrl = null;
        $novicePending = ($context['novice_status'] ?? null) !== null
            && (int) $context['novice_status'] === 0;
        if (!$novicePending && $studentCents > (int) ($context['paid_cents'] ?? 0)) {
            $accessModel = $offer === null ? $payload['payment_model']
                : UsocSecretaryDenialOffer::accessModel($offer);
            $token = ($this->issueToken)($payload['inscription_id'], $payload['idpag'],
                $accessModel, $source['student_recipient_hash'], $payload['request_id']);
            if (!is_string($token) || preg_match('/^usoc2\.[A-Za-z0-9_-]+$/D', $token) !== 1) {
                throw SifException::conflict('USOC secure enrollment token has an invalid format');
            }
            $paymentUrl = (match(getenv('SIF_ENV')) {
                'development'=>'https://pay-dev.prisma.cat/pagament/',
                'preproduction'=>'https://pay-pre.prisma.cat/pagament/',
                'production'=>'https://pay.prisma.cat/pagament/',
                default=>throw SifException::forbidden('Unrecognized PAY environment'),
            }) . $token;
        }
        $message = (new DiscountValidationEnrollmentMailComposer())->compose($context, [
            'channel' => 'USOC',
            'decision' => $payload['desired_valid_desc'] === 1 ? 'APPROVED' : 'REJECTED',
            'recipient_type' => $source['notice']['RECIPIENT_TYPE'],
            'secretary_sender_email' => (string) ($smtp['from_email'] ?? ''),
            'secretary_recipient_email' => UsocSecretaryNotificationPlan::SECRETARY_RECIPIENT,
            'payment_url' => $paymentUrl,
            'original_discount_type' => 4,
            'payment_model' => $payload['payment_model'],
            'student_amount_cents' => $studentCents,
        ]);
        if (!hash_equals((string) $source['notice']['RECIPIENT_HASH'],
            hash('sha256', strtolower(trim((string) ($message['to'] ?? '')))))) {
            throw SifException::conflict('USOC composed message recipient differs from its delivery plan');
        }
        return $message;
    }
}

