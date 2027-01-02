<?php
declare(strict_types=1);

require_once __DIR__ . '/../PrismaWebLayout.php';
require_once PrismaWebLayout::path('inc/PublicReadOnlyRouteUri.php');

/**
 * Contact form for WEB, with separate delivery authorization. The historical GET email endpoint is deliberately
 * NOT reused: personal data must be posted, CSRF-checked and server-validated.
 * Real recipients are never contacted from development.
 */
final class PublicContactSubmission
{
    public static function available(): bool
    {
        // Contact form remains independently opt-in on every environment.
        if (getenv('WEB_CONTACT_FORM_ENABLED') !== '1') return false;
        if (PublicReadOnlyRouteUri::configuredAudience('WEB_CONTACT_FORM_ENABLED') === 'production') {
            return true;
        }
        if (getenv('SIF_ENV') === 'preproduction') {
            return strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')) === 'web-pre.prisma.cat'
                && getenv('WEB_CONTACT_FORM_ENABLED') === '1';
        }
        return getenv('SIF_ENV') === 'development'
            && strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')) === 'web-dev.prisma.cat'
            && getenv('WEB_CONTACT_FORM_ENABLED') === '1'
            // Native Mail.php/mb_send_mail has no guaranteed local SMTP sink.
            // Only mock or explicit redirect may activate Contacte on DEV.
            && in_array(strtolower(trim((string) getenv('WEB_DEV_SMTP_MODE'))),
                ['mock', 'redirect'], true);
    }

    /** Validate only an exact, bounded set of scalar fields. No HTML accepted. */
    public static function validate(array $post): array
    {
        $fields = ['name', 'email', 'telf', 'message', 'comprovaSpam', 'csrf_token'];
        if (count($post) !== count($fields)
            || array_diff(array_keys($post), $fields) !== []) {
            throw new InvalidArgumentException('WEB_CONTACT_INVALID_REQUEST');
        }
        foreach ($fields as $key) {
            if (!isset($post[$key]) || !is_string($post[$key])) {
                throw new InvalidArgumentException('WEB_CONTACT_INVALID_REQUEST');
            }
        }
        if ($post['comprovaSpam'] !== ''
            || preg_match('/^[a-f0-9]{64}$/D', $post['csrf_token']) !== 1) {
            throw new InvalidArgumentException('WEB_CONTACT_INVALID_REQUEST');
        }
        $name = trim($post['name']);
        $email = strtolower(trim($post['email']));
        $phone = trim($post['telf']);
        $message = trim($post['message']);
        if ($name === '' || strlen($name) > 240 || preg_match('/\A.{1,120}\z/us', $name) !== 1
            || preg_match('/[\x00-\x1f\x7f<>]/u', $name)
            || $email === '' || strlen($email) > 190
            || filter_var($email, FILTER_VALIDATE_EMAIL) === false
            || strpbrk($email, "\r\n\0") !== false
            || strlen($phone) > 30 || !preg_match('/^\+?[0-9 ()\-.]{7,30}$/D', $phone)
            || !preg_match('/^\+?[0-9]{7,15}$/D', preg_replace('/[ ()\-.]/', '', $phone))
            || $message === '' || strlen($message) > 8000
            || preg_match('/\A.{1,4000}\z/us', $message) !== 1
            || str_contains($message, "\0")) {
            throw new InvalidArgumentException('WEB_CONTACT_INVALID_REQUEST');
        }
        return ['name' => $name, 'email' => $email,
            'telf' => $phone, 'message' => $message];
    }

    /**
     * Original Contacte delivery: Mail.php composes each ticket and delegates
     * to PHP mb_send_mail. No SMTP credentials or params lookup.
     *
     * DEV never sends to historical recipients: mock sends nothing, redirect
     * replaces BOTH To and Reply-To with a verified QA mailbox.
     *
     * @param callable|null $delivery Optional offline-only 4-argument PHP
     *        mail transport callback. The public controller never passes it.
     */
    public static function dispatch(array $data, ?callable $delivery = null): string
    {
        if (!self::available()) {
            throw new RuntimeException('WEB_CONTACT_FORM_NOT_READY');
        }
        $development = getenv('SIF_ENV') === 'development';
        $mode = $development ? strtolower(trim((string) getenv('WEB_DEV_SMTP_MODE'))) : 'direct';
        if ($mode === 'mock') return 'MOCK_NOT_SENT';

        // Validation happens before the first mail object is created:
        // missing/invalid QA destination must never send to a real address.
        $qa = trim((string) getenv('WEB_DEV_SMTP_TEST_RECIPIENT'));
        if ($development && !self::safeEmail($qa)) {
            throw new RuntimeException('WEB_CONTACT_MAIL_CONFIGURATION_INVALID');
        }

        require_once PrismaWebLayout::path('Mail.php');
        $ticket = ($development ? 'DEV-' : (getenv('SIF_ENV') === 'production' ? 'PROD-' : 'PRE-')) . gmdate('YmdHis') . '-' . bin2hex(random_bytes(4));
        $messages = self::mailMessages($data, $ticket);

        foreach ($messages as $kind => $message) {
            $mail = new Mail();
            $mail->addSubject(($development ? '[DEV] ' : '') . $message['subject']);
            $mail->addHeaders($message['fromName'], $message['fromEmail'],
                $development ? $qa : $message['replyEmail']);
            $mail->addTo($development ? $qa : $message['toEmail']);
            $qaNotice = $development
                ? '<p><strong>Prova WEB-DEV — destinatari previst:</strong> '
                    . self::esc($message['toEmail']) . '</p>'
                : '';
            $mail->addMissatgeTiquet(
                $qaNotice . $message['pre'],
                $message['html'],
                $message['post']
            );
            if ($mail->sendMessage($delivery) !== true) {
                throw new RuntimeException($kind === 'confirmation'
                    ? 'WEB_CONTACT_ACK_UNAVAILABLE' : 'WEB_CONTACT_MAIL_UNAVAILABLE');
            }
        }
        return $development ? 'TEST_TRANSPORT_ACCEPTED' : 'TRANSPORT_ACCEPTED';
    }

    /**
     * Message-specific historical identities, independent of the PHP
     * sendmail transport. In DEV, Reply-To and To are always redirected to QA.
     *
     * @param array{name:string,email:string,telf:string,message:string} $data
     * @return array<string, array<string, string>>
     */
    public static function mailMessages(array $data, string $ticket): array
    {
        foreach (['name', 'email', 'telf', 'message'] as $field) {
            if (!isset($data[$field]) || !is_string($data[$field])) {
                throw new InvalidArgumentException('WEB_CONTACT_INVALID_MAIL_DATA');
            }
        }
        $name = trim($data['name']);
        if ($name === '' || strlen($name) > 240
            || preg_match('/\A.{1,120}\z/us', $name) !== 1
            || preg_match('/[\x00-\x1f\x7f<>]/u', $name) !== 0
            || !self::safeEmail($data['email'])
            || !preg_match('/^(?:DEV|PRE|PROD)-[0-9]{14}-[a-f0-9]{8}$/D', $ticket)) {
            throw new InvalidArgumentException('WEB_CONTACT_INVALID_MAIL_DATA');
        }

        $subject = '[Consulta enviada] Tiquet núm. ' . $ticket;
        $safeName = self::esc($name);
        $safeEmail = self::esc($data['email']);
        $safePhone = self::esc($data['telf']);
        $safeMessage = nl2br(self::esc($data['message']), false);
        $confirmation = $safeMessage;
        $internal = '<p><strong>Nom:</strong> ' . $safeName . '</p>'
            . '<p><strong>Adreça electrònica:</strong> ' . $safeEmail . '</p>'
            . '<p><strong>Telèfon:</strong> ' . $safePhone . '</p>'
            . '<p><strong>Missatge:</strong></p><p>' . $safeMessage . '</p>';
        $confirmationPre = '<p>Nou tiquet (' . $ticket . ') enviat correctament.</p>'
            . '<p>La teva consulta:</p>';
        $confirmationPost = '<p>En 24-48 hores laborables ens posarem en contacte '
            . 'amb tu a través d’aquest correu electrònic.</p>'
            . '<p>Gràcies per contactar amb PrisMa.</p>';
        $internalPre = '<p>Nou tiquet (' . $ticket . ') rebut correctament.</p>';

        return [
            // Legacy confirmation: no-reply From, Secretaria Reply-To.
            'confirmation' => [
                'fromName' => 'Secretaria PrisMa',
                'fromEmail' => 'no-reply@formacio.prisma.cat',
                'replyName' => 'Secretaria PrisMa',
                'replyEmail' => 'secretaria@prisma.cat',
                'toName' => $name,
                'toEmail' => $data['email'],
                'subject' => $subject,
                'pre' => $confirmationPre,
                'html' => $confirmation,
                'post' => $confirmationPost,
            ],
            // Avoid spoofing the visitor's external domain. Keep their
            // address as the logical Reply-To outside DEV.
            'internal' => [
                'fromName' => 'Secretaria PrisMa',
                'fromEmail' => 'secretaria@prisma.cat',
                'replyName' => $name,
                'replyEmail' => $data['email'],
                'toName' => 'PrisMa Secretaria',
                'toEmail' => 'secretaria@prisma.cat',
                'subject' => $subject,
                'pre' => $internalPre,
                'html' => $internal,
                'post' => '',
            ],
        ];
    }

    private static function safeEmail(string $email): bool
    {
        return $email !== '' && strlen($email) <= 190
            && filter_var($email, FILTER_VALIDATE_EMAIL) !== false
            && strpbrk($email, "\r\n\0") === false;
    }

    private static function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
