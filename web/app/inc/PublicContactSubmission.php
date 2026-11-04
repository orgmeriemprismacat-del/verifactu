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
            // Contacte uses Comvive SMTP; the shared DEV sink is loopback only.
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
     * Two historical ticket messages, now sent over the shared Comvive SMTP
     * transport. In DEV mock no DB or network access occurs; in redirect all
     * SMTP recipients and Reply-To are replaced by QA inside MailSMTPComvive.
     *
     * Both optional callbacks are for offline tests only. The public
     * controller calls dispatch($data) without either callback.
     *
     * @param callable|null $delivery fn(array $message, array $credentials):bool
     * @param callable|null $credentialLoader fn():array
     */
    public static function dispatch(
        array $data,
        ?callable $delivery = null,
        ?callable $credentialLoader = null
    ): string {
        if (!self::available()) {
            throw new RuntimeException('WEB_CONTACT_FORM_NOT_READY');
        }
        $mode = strtolower(trim((string) getenv('WEB_DEV_SMTP_MODE')));
        if ($mode === 'mock') return 'MOCK_NOT_SENT';

        // Validate QA before touching the database or attempting either send.
        if ($mode === 'redirect'
            && !self::safeEmail(trim((string) getenv('WEB_DEV_SMTP_TEST_RECIPIENT')))) {
            throw new RuntimeException('WEB_CONTACT_MAIL_CONFIGURATION_INVALID');
        }

        try {
            $credentials = $credentialLoader !== null
                ? $credentialLoader() : self::smtpCredentials();
        } catch (Throwable $error) {
            throw new RuntimeException('WEB_CONTACT_MAIL_CONFIGURATION_INVALID', 0, $error);
        }
        if (!is_array($credentials)
            || !isset($credentials['username'], $credentials['password'])
            || !is_string($credentials['username'])
            || !is_string($credentials['password'])
            || $credentials['username'] === '' || $credentials['password'] === '') {
            throw new RuntimeException('WEB_CONTACT_MAIL_CONFIGURATION_INVALID');
        }

        $transport = $delivery ?? static function (array $message, array $account): bool {
            require_once PrismaWebLayout::path('Text.php');
            require_once PrismaWebLayout::path('MailSMTPComvive.php');
            $mail = new MailSMTPComvive(
                $account['username'], $account['password'],
                $message['fromName'], $message['fromEmail'],
                $message['replyName'], $message['replyEmail'],
                $message['toName'], $message['toEmail'],
                $message['subject'], $message['body']
            );
            return $mail->enviat() === true;
        };

        $ticket = 'DEV-' . gmdate('YmdHis') . '-' . bin2hex(random_bytes(4));
        foreach (self::mailMessages($data, $ticket) as $kind => $message) {
            // MailSMTPComvive appends the existing Prisma signature.
            // Preserve the legacy Mail::addMissatgeTiquet body wrapper.
            $message['body'] = $message['pre']
                . "<div style='background-color: #e8ecf5; border: 1px solid #D7DEEE; border-radius: 2px; padding: 25px; margin-bottom: 20px'>"
                . $message['html'] . '</div>' . $message['post'];
            try {
                $accepted = $transport($message, $credentials);
            } catch (Throwable $error) {
                throw new RuntimeException($kind === 'confirmation'
                    ? 'WEB_CONTACT_ACK_UNAVAILABLE' : 'WEB_CONTACT_MAIL_UNAVAILABLE', 0, $error);
            }
            if ($accepted !== true) {
                throw new RuntimeException($kind === 'confirmation'
                    ? 'WEB_CONTACT_ACK_UNAVAILABLE' : 'WEB_CONTACT_MAIL_UNAVAILABLE');
            }
        }
        return 'TEST_TRANSPORT_ACCEPTED';
    }

    /** @return array{username:string,password:string} */
    private static function smtpCredentials(): array
    {
        require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
        require_once PrismaWebLayout::path('inc/PublicContactSmtpCredentials.php');
        $connection = new ConnexioBBDDSTMT();
        $connection->connectarBD();
        try {
            return PublicContactSmtpCredentials::read($connection->connexio);
        } finally {
            $connection->desconectarBD();
        }
    }

    /**
     * Historical identities are separate from SMTP authentication.
     * In DEV redirect, the SMTP transport replaces both To and Reply-To with QA.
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
            // Both messages authenticate and send as the confirmed no-reply
            // account. Secretaria receives this notice; the visitor stays
            // Reply-To so staff can answer without spoofing a visitor From.
            'internal' => [
                'fromName' => 'Secretaria PrisMa',
                'fromEmail' => 'no-reply@formacio.prisma.cat',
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
