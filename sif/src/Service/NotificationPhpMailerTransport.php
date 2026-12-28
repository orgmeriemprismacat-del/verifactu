<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Private-only SMTP adapter. No PHP mail() fallback and no web endpoint.
 * PHPMailer is loaded from PAY/SIF's vendored copy already present on main.
 * In DEV, all mail is redirected to an explicit test inbox, never students.
 */
final class NotificationPhpMailerTransport implements NotificationMailTransportInterface
{
    public function __construct(private array $config)
    {
        if (!self::smtpConfigurationValid($config)) {
            throw new \RuntimeException('SIF SMTP settings incomplete or invalid');
        }
        if (($config['host'] ?? '')==='smtp-relay.gmail.com') {
            $this->config['smtp_auth']=false;
            $this->config['username']=$this->config['password']='';
        }
        if (!in_array((string) ($config['env'] ?? ''), ['development', 'preproduction', 'production'], true)) {
            throw new \RuntimeException('Real SMTP prohibited outside explicit PAY environments');
        }
        if (($config['env'] ?? '') === 'development') {
            $qa = trim((string) ($config['dev_test_recipient'] ?? ''));
            if (!filter_var($qa, FILTER_VALIDATE_EMAIL) || strpbrk($qa, "\r\n") !== false) {
                throw new \RuntimeException('SIF DEV SMTP test recipient is required');
            }
        }
        // Reuse the PAY/SIF-local, existing PHPMailer from current main.
        $src = dirname(__DIR__, 2) . '/vendor/phpmailer/src';
        foreach (['Exception.php', 'PHPMailer.php', 'SMTP.php'] as $file) {
            if (!is_file($src . DIRECTORY_SEPARATOR . $file) || !is_readable($src . DIRECTORY_SEPARATOR . $file)) {
                throw new \RuntimeException('Private PHPMailer source is unavailable');
            }
        }
        if (!filter_var($config['from_email'], FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException('Notification SMTP sender is invalid');
        }
        if (!in_array(strtolower((string) ($config['security'] ?? 'tls')), ['tls', 'ssl'], true)) {
            throw new \RuntimeException('Notification SMTP TLS mode is invalid');
        }
        // The OTP service constructs this transport before reserving the
        // hourly challenge. Missing TLS must fail here, not after a claim.
        if (!in_array('tls', stream_get_transports(), true)) {
            throw new \RuntimeException('Private SMTP TLS unavailable');
        }
        foreach (['Exception.php', 'SMTP.php', 'PHPMailer.php'] as $file) {
            require_once $src . DIRECTORY_SEPARATOR . $file;
        }
        foreach (['Exception', 'SMTP', 'PHPMailer'] as $class) {
            if (!class_exists('PHPMailer\\PHPMailer\\' . $class, false)) {
                throw new \RuntimeException('Private PHPMailer class unavailable');
            }
        }
    }

    /** Readiness only: validates explicit settings without connecting or sending. */
    public static function smtpConfigurationValid(array $config): bool
    {
        $host=trim((string)($config['host']??''));
        $from=(string)($config['from_email']??'');
        $port=(int)($config['port']??587);
        $security=strtolower((string)($config['security']??'tls'));
        if ($host==='' || !filter_var($from,FILTER_VALIDATE_EMAIL) ||
            $port<1 || $port>65535 || !in_array($security,['tls','ssl'],true)) return false;
        if ($host==='smtp-relay.gmail.com') {
            return ($config['smtp_auth']??false)===false && $port===587 && $security==='tls'
                && strtolower(substr(strrchr($from,'@'),1))==='prisma.cat'
                && trim((string)($config['username']??''))===''
                && (string)($config['password']??'')==='';
        }
        return ($config['smtp_auth']??true)===true
            && trim((string)($config['username']??''))!==''
            && trim((string)($config['password']??''))!=='';
    }

    public static function runtimeSmtpConfigurationValid(): bool
    {
        return self::smtpConfigurationValid([
            'host'=>getenv('SIF_SMTP_HOST')?:'', 'from_email'=>getenv('SIF_SMTP_FROM_EMAIL')?:'',
            'port'=>getenv('SIF_SMTP_PORT')?:587, 'security'=>getenv('SIF_SMTP_ENCRYPTION')?:'tls',
            'username'=>getenv('SIF_SMTP_USERNAME')?:'', 'password'=>getenv('SIF_SMTP_PASSWORD')?:'',
        ]);
    }

    /**
     * Dev QA banner belongs inside the original document, not before DOCTYPE.
     * For legacy HTML fragments without a <body> element, prefix the fragment.
     * The receiver is validated by send() before reaching this helper.
     */
    public static function withDevBanner(
        string $html, string $recipient, bool $originalPayment = false
    ): string {
        $label = $originalPayment
            ? 'Prova DEV · destinatari original previst: '
            : 'Simulació DEV. Destinatari previst: ';
        $banner = '<p style="font:15px/1.6 Arial,Helvetica,sans-serif;'
            . 'color:#30343b;margin:0 0 12px 0;">'
            . $label
            . htmlspecialchars($recipient, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . '</p>';
        $body = [];
        if (preg_match('/<body\b[^>]*>/i', $html, $body, PREG_OFFSET_CAPTURE) === 1) {
            $at = $body[0][1] + strlen($body[0][0]);
            return substr($html, 0, $at) . $banner . substr($html, $at);
        }
        return $banner . $html;
    }

    /** Fail closed for the independent REGAL KO archive before SMTP delivery. */
    public static function assertDeniedGiftResguardEnvelope(array $message, string $environment, string $destination): void
    {
        $recipient = (string) ($message['to'] ?? '');
        if (!RedsysDeniedPaymentNoticePolicy::giftEnabled()
            || ($environment === 'production' && !RedsysDeniedPaymentNoticePolicy::giftSmtpAllowed())
            || $environment !== getenv('SIF_ENV')
            || !PaymentResguardCopyPolicy::matchesRecipient($recipient)
            || ($message['attachments'] ?? null) !== []
            || ($message['archive_payment_copy'] ?? null) !== false
            || ($environment === 'development'
                && in_array(strtolower(trim($destination)), [
                    PaymentResguardCopyPolicy::RECIPIENT, 'resguard.gestio@prisma.cat'
                ], true))
            || ($environment !== 'development'
                && !PaymentResguardCopyPolicy::matchesRecipient($destination))) {
            throw new \RuntimeException('Unsafe denied gift resguard envelope');
        }
    }

    /**
     * REGAL fiscal dispatch was audited before transport. Do not silently
     * redirect that audited address or change environment in the adapter.
     * Other templates retain the existing transport behavior.
     */
    public static function assertGiftFiscalDestination(
        array $message, string $messageKey, string $destination,
        string $transportEnv, string $runtimeEnv
    ): void {
        if (!str_starts_with($messageKey, 'UC017|FISCAL|')) {
            return;
        }
        $recipient = $message['to'] ?? null;
        $attachments = $message['attachments'] ?? null;
        if (!preg_match('/^UC017\\|FISCAL\\|[a-f0-9]{64}$/D', $messageKey)
            || !in_array($runtimeEnv, ['development', 'preproduction', 'production'], true)
            || ($runtimeEnv === 'production' && !GiftFiscalDeliveryPolicy::enabled())
            || $transportEnv !== $runtimeEnv
            || !is_string($recipient) || !filter_var($recipient, FILTER_VALIDATE_EMAIL)
            || !filter_var($destination, FILTER_VALIDATE_EMAIL)
            || GiftFiscalDeliveryPolicy::isInternalArchive($destination)
            || !hash_equals(strtolower($recipient), strtolower($destination))
            || ($message['archive_payment_copy'] ?? null) !== false
            || !is_array($attachments) || !array_is_list($attachments) || count($attachments) !== 1
            || !is_array($attachments[0]) || ($attachments[0]['name'] ?? null) !== 'factura.pdf'
            || !is_string($attachments[0]['bytes'] ?? null)) {
            throw new \RuntimeException('REGAL fiscal transport scope mismatch');
        }
    }

    /** Final production-only fence for commercial REGAL; KO and fiscal keep their own policies.
     * Historical purchase provenance is still verified by the generic worker before transport.
     */
    public static function giftReceiptProductionAllowed(
        string $messageKey, string $transportEnv, bool $dedicatedGiftScope
    ): bool {
        $purchase = str_starts_with($messageKey, 'NOTIFY|GIFT_PAYMENT_CONFIRMED|ORDER:');
        $resend = str_starts_with($messageKey, 'UC017|GIFT_CARD_RESEND|');
        $resguard = str_starts_with($messageKey, 'NOTIFY|' . GiftPaymentResguard::CODE . '|ORDER:');
        if (!$purchase && !$resend && !$resguard) return true;
        $runtimeEnv = getenv('SIF_ENV');
        if ($transportEnv !== 'production' && $runtimeEnv !== 'production') return true;
        if ($transportEnv !== 'production' || $runtimeEnv !== 'production') return false;
        if (!$dedicatedGiftScope) {
            return $purchase && PrivatePaymentNotificationWorker::legacyGiftReceiptMode();
        }
        return PrivatePaymentNotificationWorker::giftSmtpReady()
            && (!$resend || getenv('SIF_GIFT_CARD_RECOVERY_ENABLED') === '1');
    }

    public function send(array $message, string $messageKey): string
    {
        $recipient = (string) ($message['to'] ?? '');
        if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException('Invalid resolved notification recipient');
        }
        if ($messageKey === '' || count($message['attachments'] ?? []) > 10) {
            throw new \RuntimeException('Invalid notification message identity or attachments');
        }

        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = (string) $this->config['host'];
        $mail->Port = (int) ($this->config['port'] ?? 587);
        if ($mail->Port < 1 || $mail->Port > 65535) {
            throw new \RuntimeException('Invalid notification SMTP port');
        }
        $mail->SMTPAuth = ($this->config['smtp_auth'] ?? true) !== false;
        $mail->SMTPDebug=0;
        $mail->SMTPOptions=['ssl'=>['verify_peer'=>true,'verify_peer_name'=>true,'allow_self_signed'=>false]];
        if (!$mail->SMTPAuth) {
            $mail->Helo='prisma.cat';
            $mail->Sender=(string)$this->config['from_email'];
        }
        $mail->Username = (string) $this->config['username'];
        $mail->Password = (string) $this->config['password'];
        $mail->SMTPSecure = strtolower((string) ($this->config['security'] ?? 'tls')) === 'ssl'
            ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
            : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mail->SMTPAutoTLS = true;
        $mail->Timeout = min(60, max(5, (int) ($this->config['timeout_seconds'] ?? 20)));
        $mail->CharSet = 'UTF-8';
        if ($mail->setFrom((string) $this->config['from_email'], (string) ($this->config['from_name'] ?? 'PrisMa')) !== true) {
            throw new \RuntimeException('Notification SMTP sender could not be prepared');
        }
        $destination = ($this->config['env'] ?? '') === 'development'
            ? (string) $this->config['dev_test_recipient']
            : $recipient;
        $isGiftArchive = static fn(string $address): bool => in_array(
            strtolower(trim($address)), [PaymentResguardCopyPolicy::RECIPIENT, 'resguard.gestio@prisma.cat'], true
        );
        $giftResguard = str_starts_with($messageKey, 'NOTIFY|' . GiftPaymentResguard::CODE . '|ORDER:');
        $giftDenied = str_starts_with($messageKey, 'NOTIFY|REDSYS_DENIED|' . RedsysDeniedPaymentNoticePolicy::GIFT_RESGUARD . '|ORDER:')
            || str_starts_with($messageKey, 'NOTIFY|REDSYS_DENIED|' . RedsysDeniedPaymentNoticePolicy::GIFT_BUYER . '|ORDER:');
        if ($giftDenied && (!RedsysDeniedPaymentNoticePolicy::giftEnabled()
            || ($this->config['env'] ?? '') !== getenv('SIF_ENV')
            || (getenv('SIF_ENV') === 'production' && !RedsysDeniedPaymentNoticePolicy::giftSmtpAllowed())
            || ($message['attachments'] ?? null) !== []
            || ($message['archive_payment_copy'] ?? null) !== false)) {
            throw new \RuntimeException('Denied gift SMTP context unavailable');
        }
        if (str_starts_with($messageKey, 'NOTIFY|REDSYS_DENIED|' . RedsysDeniedPaymentNoticePolicy::GIFT_RESGUARD . '|ORDER:')) {
            self::assertDeniedGiftResguardEnvelope($message, (string) ($this->config['env'] ?? ''), $destination);
        }
        $giftCard = str_starts_with($messageKey, 'NOTIFY|GIFT_PAYMENT_CONFIRMED|ORDER:')
            || str_starts_with($messageKey, 'UC017|GIFT_CARD_RESEND|')
            || str_starts_with($messageKey, 'NOTIFY|REDSYS_DENIED|' . RedsysDeniedPaymentNoticePolicy::GIFT_BUYER . '|ORDER:');
        if ($giftResguard && (!GiftPaymentResguard::smtpAllowed()
            || ($this->config['env'] ?? '') !== getenv('SIF_ENV')
            || !PaymentResguardCopyPolicy::matchesRecipient($recipient)
            || ($message['attachments'] ?? null) !== []
            || ($message['archive_payment_copy'] ?? null) !== false
            || (($this->config['env'] ?? '') === 'development'
                && $isGiftArchive($destination)))) {
            throw new \RuntimeException('Unsafe gift resguard envelope');
        }
        if ($giftCard && (($message['archive_payment_copy'] ?? false) !== false
            || $isGiftArchive($recipient)
            || $isGiftArchive($destination))) {
            throw new \RuntimeException('Gift card cannot be delivered to payment archive');
        }
        self::assertGiftFiscalDestination(
            $message, $messageKey, $destination,
            (string) $this->config['env'], (string) getenv('SIF_ENV')
        );
        $giftFiscal = str_starts_with($messageKey, 'UC017|FISCAL|');
        $toName = (string)($message['to_name'] ?? '');
        if (strpbrk($toName, "\r\n\0") !== false) {
            throw new \RuntimeException('Invalid notification recipient name');
        }
        $addressAdded = $mail->addAddress($destination, ($this->config['env'] ?? '') === 'development' ? '' : $toName);
        if ($addressAdded !== true) {
            throw new \RuntimeException('Notification SMTP recipient could not be prepared');
        }

        // The exact same SMTP message (including its PDF attachments) is
        // archived through BCC for a confirmed PACK/GRUP or recipient-scoped
        // receipt. No secondary worker, no competing outbox or second SEND.
        // Do not BCC internal/legacy notices, gifts or free-form messages.
        $archivePayment = $message['archive_payment_copy'] ?? false;
        if (!is_bool($archivePayment)) {
            throw new \RuntimeException('Payment archive copy flag malformed');
        }
        $archive = PaymentResguardCopyPolicy::address(
            (string) ($this->config['env'] ?? ''), $archivePayment
        );
        if ($archive !== null
            && !PaymentResguardCopyPolicy::matchesRecipient($destination)
            && $mail->addBCC($archive, 'Resguard Gestió PrisMa') !== true) {
            throw new \RuntimeException('Payment resguard SMTP BCC could not be prepared');
        }
        $bannerMode = $message['dev_qa_banner'] ?? null;
        if ($bannerMode !== null && $bannerMode !== 'ORIGINAL_PAYMENT') {
            throw new \RuntimeException('Unknown DEV mail banner mode');
        }
        if (($this->config['env'] ?? '') === 'development') {
            $message['subject'] = '[DEV] ' . (string) ($message['subject'] ?? '');
            // A banner before <!doctype html> is invalid HTML and mail
            // clients may split the message and its corporate signature.
            // Place it INSIDE <body>, preserving a single document.
            $originalPayment = $bannerMode === 'ORIGINAL_PAYMENT';
            $message['html'] = self::withDevBanner(
                (string) ($message['html'] ?? ''), $recipient, $originalPayment
            );
            $message['text'] = ($originalPayment
                ? 'Prova DEV · destinatari original previst: '
                : 'Simulació DEV. Destinatari previst: ')
                . $recipient . "\n" . (string) ($message['text'] ?? '');
        }
        // Composers may select the original per-recipient Reply-To. A staff
        // copy replies to the student; the student's notice to Secretariat.
        // DEV still redirects both headers to the same explicit QA mailbox.
        $replyTo = trim((string) ($message['reply_to'] ?? $this->config['reply_to'] ?? ''));
        $replyName = (string)($message['reply_to_name'] ?? '');
        if (strpbrk($replyName, "\r\n\0") !== false || strpbrk($replyTo, "\r\n\0") !== false) {
            throw new \RuntimeException('Invalid notification reply-to');
        }
        if ($replyTo !== '') {
            if (!filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
                throw new \RuntimeException('Invalid SIF SMTP reply-to');
            }
            if ($mail->addReplyTo(($this->config['env'] ?? '') === 'development'
                ? $destination : $replyTo,
                ($this->config['env'] ?? '') === 'development' ? '' : $replyName) !== true) {
                throw new \RuntimeException('Notification SMTP reply-to could not be prepared');
            }
        }
        $mail->Subject = (string) ($message['subject'] ?? '');
        $mail->Body = (string) ($message['html'] ?? '');
        $mail->AltBody = (string) ($message['text'] ?? '');
        $mail->isHTML(true);
        $domain = substr(strrchr((string) $this->config['from_email'], '@'), 1);
        // Stable Message-ID helps a human reconcile a timeout/crash. Standard
        // SMTP does NOT promise deduplication based on this header.
        $mail->MessageID = '<' . hash('sha256', $messageKey) . '@' . $domain . '>';
        foreach ($message['attachments'] ?? [] as $attachment) {
            $attachmentAdded = $mail->addStringAttachment(
                (string) $attachment['bytes'],
                (string) $attachment['name'],
                \PHPMailer\PHPMailer\PHPMailer::ENCODING_BASE64,
                'application/pdf'
            );
            if ($attachmentAdded !== true) {
                throw new \RuntimeException('Notification SMTP attachment could not be prepared');
            }
        }
        if ($giftFiscal) {
            // Last gate before SMTP, after durable dispatch evidence and MIME construction.
            // A disabled policy or changed QA address must not deliver even in DEV/PRE.
            if (!GiftFiscalDeliveryPolicy::enabled()
                || ($this->config['env'] ?? '') !== getenv('SIF_ENV')
                || (getenv('SIF_ENV') === 'development'
                    && !hash_equals(strtolower(trim((string)getenv('SIF_DEV_SMTP_TEST_RECIPIENT'))), strtolower($destination)))) {
                throw new \RuntimeException('REGAL fiscal SMTP authorization changed before transport');
            }
            $to = $mail->getToAddresses();
            if (count($to) !== 1 || !hash_equals(strtolower($destination), strtolower((string) $to[0][0]))
                || $mail->getCcAddresses() !== [] || $mail->getBccAddresses() !== []) {
                throw new \RuntimeException('REGAL fiscal SMTP envelope changed');
            }
        }
        if (!self::giftReceiptProductionAllowed($messageKey, (string) ($this->config['env'] ?? ''),
            ($this->config['gift_receipt_scope'] ?? false) === true)) {
            throw new \RuntimeException('REGAL production SMTP context unavailable');
        }
        if ($mail->send() !== true) {
            throw new \RuntimeException('SMTP did not confirm acceptance');
        }

        $providerRef = $mail->getLastMessageID() ?: $mail->MessageID;
        // The delivery ledger retains the explicit QA/real-envelope distinction.
        // SMTP acceptance is not evidence that a human received/read the mail.
        if ($giftResguard) {
            $providerRef = (($this->config['env'] ?? '') === 'development'
                ? 'QA:' : 'RESGUARD:') . $providerRef;
        }
        return substr($providerRef, 0, 120);
    }
}
