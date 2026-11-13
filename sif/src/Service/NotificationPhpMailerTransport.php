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
        foreach (['host', 'username', 'password', 'from_email'] as $name) {
            if (trim((string) ($config[$name] ?? '')) === '') {
                throw new \RuntimeException('SIF SMTP settings incomplete: ' . $name);
            }
        }
        if (!in_array((string) ($config['env'] ?? ''), ['development', 'preproduction', 'production'], true)) {
            throw new \RuntimeException('Real SMTP prohibited outside explicit PAY environments');
        }
        if (($config['env'] ?? '') === 'development') {
            $qa = trim((string) ($config['dev_test_recipient'] ?? ''));
            if (!filter_var($qa, FILTER_VALIDATE_EMAIL) || strpbrk($qa, "\r\n") !== false
                || strtolower($qa) === PaymentResguardCopyPolicy::EMAIL) {
                throw new \RuntimeException('SIF DEV SMTP test recipient is required');
            }
        }
        // Reuse the PAY/SIF-local, existing PHPMailer from current main.
        $src = dirname(__DIR__, 2) . '/vendor/phpmailer/src';
        foreach (['Exception.php', 'PHPMailer.php', 'SMTP.php'] as $file) {
            if (!is_file($src . DIRECTORY_SEPARATOR . $file)) {
                throw new \RuntimeException('Private PHPMailer source is unavailable');
            }
        }
        if (!filter_var($config['from_email'], FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException('Notification SMTP sender is invalid');
        }
        if (!in_array(strtolower((string) ($config['security'] ?? 'tls')), ['tls', 'ssl'], true)) {
            throw new \RuntimeException('Notification SMTP TLS mode is invalid');
        }
        foreach (['Exception.php', 'SMTP.php', 'PHPMailer.php'] as $file) {
            require_once $src . DIRECTORY_SEPARATOR . $file;
        }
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
        $hasMandatoryCopy = array_key_exists('mandatory_internal_bcc', $message);
        if ($hasMandatoryCopy) {
            // A composer or browser cannot use this field to redirect an email
            // to an arbitrary address. This is a fixed internal PrisMa archive.
            PaymentResguardCopyPolicy::assertMandatoryAddress($message['mandatory_internal_bcc']);
        }

        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = (string) $this->config['host'];
        $mail->Port = (int) ($this->config['port'] ?? 587);
        if ($mail->Port < 1 || $mail->Port > 65535) {
            throw new \RuntimeException('Invalid notification SMTP port');
        }
        $mail->SMTPAuth = true;
        $mail->Username = (string) $this->config['username'];
        $mail->Password = (string) $this->config['password'];
        $mail->SMTPSecure = strtolower((string) ($this->config['security'] ?? 'tls')) === 'ssl'
            ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
            : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mail->SMTPAutoTLS = true;
        $mail->Timeout = min(60, max(5, (int) ($this->config['timeout_seconds'] ?? 20)));
        $mail->CharSet = 'UTF-8';
        $mail->setFrom((string) $this->config['from_email'], (string) ($this->config['from_name'] ?? 'PrisMa'));
        $destination = ($this->config['env'] ?? '') === 'development'
            ? (string) $this->config['dev_test_recipient']
            : $recipient;
        $toName = (string)($message['to_name'] ?? '');
        if (strpbrk($toName, "\r\n\0") !== false) {
            throw new \RuntimeException('Invalid notification recipient name');
        }
        $mail->addAddress($destination, ($this->config['env'] ?? '') === 'development' ? '' : $toName);
        if ($hasMandatoryCopy) {
            $archiveCopy = PaymentResguardCopyPolicy::bccForEnvironment(
                $recipient, (string) ($this->config['env'] ?? '')
            );
            if ($archiveCopy !== null) {
                // Same SMTP transaction, not a second mail operation.
                $mail->addBCC($archiveCopy);
            }
        }
        if (($this->config['env'] ?? '') === 'development') {
            if ($hasMandatoryCopy) {
                // DEV must not contact Resguard directly; the QA message
                // documents the BCC that the same envelope will carry in PROD.
                $message['html'] = '<p>Còpia interna BCC prevista: '
                    . htmlspecialchars(PaymentResguardCopyPolicy::EMAIL, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                    . '</p>' . (string) ($message['html'] ?? '');
                $message['text'] = 'Còpia interna BCC prevista: '
                    . PaymentResguardCopyPolicy::EMAIL . "\n" . (string) ($message['text'] ?? '');
            }
            $message['subject'] = '[DEV] ' . (string) ($message['subject'] ?? '');
            $message['html'] = '<p>Simulació DEV. Destinatari previst: '
                . htmlspecialchars($recipient, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                . '</p>' . (string) ($message['html'] ?? '');
            $message['text'] = 'Simulació DEV. Destinatari previst: '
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
            $mail->addReplyTo(($this->config['env'] ?? '') === 'development'
                ? $destination : $replyTo,
                ($this->config['env'] ?? '') === 'development' ? '' : $replyName);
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
            $mail->addStringAttachment(
                (string) $attachment['bytes'],
                (string) $attachment['name'],
                \PHPMailer\PHPMailer\PHPMailer::ENCODING_BASE64,
                'application/pdf'
            );
        }
        if ($mail->send() !== true) {
            throw new \RuntimeException('SMTP did not confirm acceptance');
        }

        return substr($mail->getLastMessageID() ?: $mail->MessageID, 0, 120);
    }
}
