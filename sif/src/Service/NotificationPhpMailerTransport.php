<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Private-only SMTP adapter. No PHP mail() fallback and no web endpoint.
 * PHPMailer is loaded from an explicit, operator-managed directory.
 */
final class NotificationPhpMailerTransport implements NotificationMailTransportInterface
{
    public function __construct(private array $config)
    {
        foreach (['phpmailer_src', 'host', 'username', 'password', 'from_email'] as $name) {
            if (trim((string) ($config[$name] ?? '')) === '') {
                throw new \RuntimeException('Notification SMTP configuration incomplete: ' . $name);
            }
        }
        $src = rtrim((string) $config['phpmailer_src'], '/\\');
        $windowsAbsolute = strlen($src) > 2
            && ctype_alpha($src[0])
            && $src[1] === ':'
            && ($src[2] === '/' || $src[2] === chr(92));
        if (!str_starts_with($src, '/') && !$windowsAbsolute) {
            throw new \RuntimeException('Private PHPMailer path must be absolute');
        }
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
        $mail->addAddress($recipient);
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
