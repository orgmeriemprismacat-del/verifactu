<?php
declare(strict_types=1);

/**
 * Real SMTP in DEV is permitted ONLY to one explicitly configured QA inbox.
 * Never uses the legacy MailSMTPComvive constructor, never accepts To/Bcc
 * from browser input, never sends to actual students or Secretariat.
 */
final class IntranetPendingNoticeQaMailTransport
{
    public static function settings(bool $readOnlyPreflight = false): array
    {
        require_once __DIR__ . '/IntranetRuntimeEnvironment.php';
        IntranetRuntimeEnvironment::load();
        if (PHP_SAPI !== 'cli' || getenv('SIF_ENV') !== 'development'
            || (!$readOnlyPreflight && (
                getenv('INTRA_PENDING_NOTICE_QUEUE_ENABLED') !== '1'
                || getenv('INTRA_PENDING_NOTICE_SMTP_QA_ENABLED') !== '1'
            ))) {
            throw new RuntimeException('INTRA_NOTICE_SMTP_QA_DISABLED',503);
        }
        $keys = [
            'smtp_host'=>'INTRA_PENDING_NOTICE_SMTP_HOST',
            'smtp_user'=>'INTRA_PENDING_NOTICE_SMTP_USER',
            'smtp_password'=>'INTRA_PENDING_NOTICE_SMTP_PASSWORD',
            'from'=>'INTRA_PENDING_NOTICE_SMTP_FROM',
            'qa_to'=>'INTRA_PENDING_NOTICE_SMTP_QA_TO',
        ];
        $cfg = [];
        foreach ($keys as $key=>$env) {
            $value = getenv($env);
            if (!is_string($value) || trim($value)==='' || strlen($value)>512
                || strpbrk($value, "\r\n\0") !== false) {
                throw new RuntimeException('INTRA_NOTICE_SMTP_QA_CONFIG_INVALID',503);
            }
            $cfg[$key] = $value;
        }
        $cfg['qa_to'] = strtolower(trim($cfg['qa_to']));
        if (!filter_var($cfg['qa_to'],FILTER_VALIDATE_EMAIL)
            || !filter_var($cfg['from'],FILTER_VALIDATE_EMAIL)
            || !filter_var($cfg['smtp_user'],FILTER_VALIDATE_EMAIL)
            || preg_match('/^[A-Za-z0-9][A-Za-z0-9.-]{0,250}$/D',$cfg['smtp_host'])!==1
            || strcasecmp($cfg['qa_to'],'resguard.secretaria@prisma.cat')===0) {
            throw new RuntimeException('INTRA_NOTICE_SMTP_QA_DESTINATION_UNSAFE',503);
        }
        return $cfg;
    }

    /** Ensure the private mail library exists before claiming any durable job. */
    /**
     * Preflight is NOT an SMTP connection. In explicit dry run it can check
     * private config and installed PHPMailer while both send flags stay OFF.
     * The send() entrypoint always calls preflight() without this bypass.
     */
    public static function preflight(bool $readOnlyPreflight = false): array
    {
        $cfg = self::settings($readOnlyPreflight);
        $autoload = dirname(__DIR__) . '/private/vendor/PHPMailerAutoload.php';
        if (!is_file($autoload) || is_link($autoload)) {
            throw new RuntimeException('INTRA_NOTICE_SMTP_QA_PRIVATE_MAILER_MISSING',503);
        }
        require_once $autoload;
        if (!class_exists('PHPMailer')) {
            throw new RuntimeException('INTRA_NOTICE_SMTP_QA_MAILER_UNAVAILABLE',503);
        }
        return $cfg;
    }

    public static function send(array $draft, string $audience, string $idempotencyKey): void
    {
        $cfg = self::preflight();
        if (!in_array($audience,['STUDENT','SECRETARIA'],true)
            || preg_match('/^[a-f0-9]{64}$/D',$idempotencyKey)!==1
            || ($draft['source'] ?? null)!=='LEGACY_PENDING_COURSE_WEB'
            || ($draft['email_sent'] ?? null)!==false
            || !is_string($draft['body_html'] ?? null)
            || !is_string($draft['body_text'] ?? null)
            || !is_string($draft['subject'] ?? null)
            || !is_string($draft['recipient'] ?? null)
            || strpbrk($draft['subject'], "\r\n\0")!==false
            || strlen($draft['body_html'])>30000
            || strlen($draft['subject'])>490) {
            throw new RuntimeException('INTRA_NOTICE_SMTP_QA_MESSAGE_INVALID',422);
        }
        $intended = $audience==='STUDENT' ? $draft['recipient']
            : 'resguard.secretaria@prisma.cat';
        if (!filter_var($intended,FILTER_VALIDATE_EMAIL)
            || strcasecmp($cfg['qa_to'],$intended)===0) {
            throw new RuntimeException('INTRA_NOTICE_SMTP_QA_RECIPIENT_NOT_ISOLATED',503);
        }
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = $cfg['smtp_host'];
        $mail->Port = 587;
        $mail->SMTPSecure = 'tls';
        $mail->SMTPAuth = true;
        $mail->SMTPAutoTLS = true;
        $mail->Timeout = 20;
        $mail->SMTPDebug = 0;
        $mail->CharSet = 'UTF-8';
        $mail->Username = $cfg['smtp_user'];
        $mail->Password = $cfg['smtp_password'];
        $mail->setFrom($cfg['from'],'PrisMa · QA Intranet');
        // This is the ONLY addAddress call; no CC, BCC or real recipient.
        $mail->addAddress($cfg['qa_to'],'QA PrisMa');
        $mail->addReplyTo($cfg['qa_to'],'QA PrisMa');
        $mail->Subject = '[INTRA DEV QA · ' . $audience . '] ' . $draft['subject'];
        $esc = static fn(string $value):string =>
            htmlspecialchars($value,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8');
        $banner = '<p><strong>SIMULACIÓ DEV, NO ENVIAT AL DESTINATARI ORIGINAL</strong></p>'
            . '<p>Destinatari previst: ' . $esc($intended) . '</p>';
        $mail->isHTML(true);
        $mail->Body = $banner . $draft['body_html'];
        $mail->AltBody = "SIMULACIÓ DEV; destinatari previst: " . $intended
            . "\n\n" . $draft['body_text'];
        // Useful for manual SMTP recovery, NOT a provider deduplication guarantee.
        $mail->MessageID = '<' . hash('sha256',
            'INTRA|COURSE_PENDING_QA|' . $idempotencyKey . '|' . $audience)
            . '@prisma.cat>';
        if ($mail->send()!==true) {
            throw new RuntimeException('INTRA_NOTICE_SMTP_QA_ACCEPTANCE_UNKNOWN',503);
        }
    }
}
