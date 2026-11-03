<?php
declare(strict_types=1);

require_once __DIR__ . '/../PrismaWebLayout.php';

/**
 * Contact form for WEB-DEV. The historical GET email endpoint is deliberately
 * NOT reused: personal data must be posted, CSRF-checked and server-validated.
 * Real recipients are never contacted from development.
 */
final class PublicContactSubmission
{
    public static function available(): bool
    {
        return getenv('SIF_ENV') === 'development'
            && strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')) === 'web-dev.prisma.cat'
            && getenv('WEB_CONTACT_FORM_ENABLED') === '1'
            && in_array(strtolower(trim((string) getenv('WEB_DEV_SMTP_MODE'))),
                ['mock', 'sink', 'redirect'], true);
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
     * No SMTP in mock. Redirect mode sends BOTH legacy notice types to the
     * explicit WEB_DEV_SMTP_TEST_RECIPIENT; sink uses 127.0.0.1:1025 only.
     */
    public static function dispatch(array $data): string
    {
        if (!self::available()) {
            throw new RuntimeException('WEB_CONTACT_FORM_NOT_READY');
        }
        $mode = strtolower(trim((string) getenv('WEB_DEV_SMTP_MODE')));
        if ($mode === 'mock') return 'MOCK_NOT_SENT';

        // Credentials describe the SMTP transport only. From/Reply-To/To
        // belong to each message, just as in the original PrisMa handlers.
        $username = trim((string) getenv('WEB_SMTP_USERNAME'));
        $password = (string) getenv('WEB_SMTP_PASSWORD');
        if ($mode === 'redirect' && ($username === '' || $password === ''
            || !self::safeEmail(trim((string) getenv('WEB_DEV_SMTP_TEST_RECIPIENT'))))) {
            throw new RuntimeException('WEB_CONTACT_MAIL_CONFIGURATION_INVALID');
        }

        require_once PrismaWebLayout::path('Text.php');
        require_once PrismaWebLayout::path('MailSMTPComvive.php');
        $ticket = 'DEV-' . gmdate('YmdHis') . '-' . bin2hex(random_bytes(4));

        // The original contact handler sends a confirmation, then an internal
        // notice. SMTP uses an authorized PrisMa From for the internal notice
        // instead of spoofing the visitor; Reply-To still targets the visitor.
        foreach (self::mailMessages($data, $ticket) as $kind => $message) {
            $mail = new MailSMTPComvive(
                $username, $password,
                $message['fromName'], $message['fromEmail'],
                $message['replyName'], $message['replyEmail'],
                $message['toName'], $message['toEmail'],
                $message['subject'], $message['html']
            );
            if (!$mail->enviat()) {
                throw new RuntimeException($kind === 'confirmation'
                    ? 'WEB_CONTACT_ACK_UNAVAILABLE' : 'WEB_CONTACT_MAIL_UNAVAILABLE');
            }
        }
        return 'TEST_TRANSPORT_ACCEPTED';
    }

    /**
     * Message-specific, reviewable identities. No global SMTP_FROM or
     * CONTACT_TO environment variable controls the From/Reply-To/To fields.
     * The transport in DEV can redirect or sink these same logical messages.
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
            || !preg_match('/^DEV-[0-9]{14}-[a-f0-9]{8}$/D', $ticket)) {
            throw new InvalidArgumentException('WEB_CONTACT_INVALID_MAIL_DATA');
        }

        $subject = '[Consulta contacte WEB-DEV] ' . $ticket;
        $safeName = self::esc($name);
        $safeEmail = self::esc($data['email']);
        $safePhone = self::esc($data['telf']);
        $safeMessage = nl2br(self::esc($data['message']), false);
        $confirmation = '<p>Consulta de prova ' . $ticket . ' rebuda al sistema de proves.</p>'
            . '<p>Resum del missatge:</p><p>' . $safeMessage . '</p>';
        $internal = '<p>Consulta de prova ' . $ticket . '</p>'
            . '<p><strong>Nom:</strong> ' . $safeName . '</p>'
            . '<p><strong>Correu:</strong> ' . $safeEmail . '</p>'
            . '<p><strong>Telèfon:</strong> ' . $safePhone . '</p>'
            . '<p><strong>Missatge:</strong></p><p>' . $safeMessage . '</p>';

        return [
            // Legacy confirmation: no-reply From, Secretaria Reply-To.
            'confirmation' => [
                'fromName' => 'Secretaria PrisMa',
                'fromEmail' => 'no-reply@prisma.cat',
                'replyName' => 'Secretaria PrisMa',
                'replyEmail' => 'secretaria@prisma.cat',
                'toName' => $name,
                'toEmail' => $data['email'],
                'subject' => $subject,
                'html' => $confirmation,
            ],
            // Legacy visitor From is deliberately not reproduced with
            // authenticated SMTP (SPF/DMARC): use visitor only in Reply-To.
            'internal' => [
                'fromName' => 'Secretaria PrisMa',
                'fromEmail' => 'secretaria@prisma.cat',
                'replyName' => $name,
                'replyEmail' => $data['email'],
                'toName' => 'PrisMa Secretaria',
                'toEmail' => 'secretaria@prisma.cat',
                'subject' => $subject,
                'html' => $internal,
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
