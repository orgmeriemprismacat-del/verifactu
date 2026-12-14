<?php
declare(strict_types=1);
require_once __DIR__ . '/IntranetPendingNoticeOutboxPolicy.php';

/**
 * Compose ONE restricted DEV QA SMTP envelope without creating any transport.
 * Reuses the original student message for the Secretariat resguard (as did
 * the legacy code), identifying the copy clearly inside the QA message.
 * No real recipients or reply-to addresses are ever placed in SMTP headers.
 */
final class IntranetPendingNoticeQaEnvelope
{
    public static function build(
        array $draft,
        string $audience,
        string $idempotencyKey,
        string $qaMailbox,
        string $expectedRecipientSha256
    ): array {
        if (!in_array($audience, ['STUDENT','SECRETARIA'], true)
            || preg_match('/^[a-f0-9]{64}$/D', $idempotencyKey) !== 1
            || preg_match('/^[a-f0-9]{64}$/D', $expectedRecipientSha256) !== 1
            || !filter_var($qaMailbox, FILTER_VALIDATE_EMAIL)
            || $qaMailbox !== trim($qaMailbox)
            || strpbrk($qaMailbox, "\r\n\0") !== false) {
            throw new RuntimeException('INTRA_QA_ENVELOPE_IDENTITY_INVALID',422);
        }
        // Recheck the identity at the last possible moment before transport.
        // A direct transport invocation must NEVER bypass the outbox's
        // payment and recipient decision from the read-only WEB projection.
        $plan = IntranetPendingNoticeOutboxPolicy::plan($draft);
        if (!hash_equals($idempotencyKey, $plan['idempotency_key'])
            || !hash_equals($expectedRecipientSha256, $plan['recipient_sha256'])
            || $plan['student_status'] !== 'QUEUED'
            || ($draft['mail_ready'] ?? null) !== true
            || ($draft['payment']['status'] ?? null) !== 'COVERED'
            || ($draft['payment']['requires_staff_review'] ?? null) !== false
            || ($draft['payment']['append_payment_instructions'] ?? null) !== false) {
            throw new RuntimeException('INTRA_QA_ENVELOPE_SCOPE_CHANGED',409);
        }
        $original = $draft['recipient'];
        $secretariaAddress = 'resguard.secretaria@prisma.cat';
        $intended = $audience === 'STUDENT' ? $original : $secretariaAddress;
        // The legacy student's Reply-To was the actual Secretaria SMTP
        // account returned by getAuthSMTP_Secretaria(), NOT the resguard
        // mailbox. That sender address has not been verified in DEV yet.
        $intendedReply = $audience === 'SECRETARIA'
            ? $original
            : 'compte de Secretaria (pendent de verificar)';
        // Never accept a QA mailbox identical to either original recipient.
        if (strcasecmp($qaMailbox, $original) === 0
            || strcasecmp($qaMailbox, $secretariaAddress) === 0) {
            throw new RuntimeException('INTRA_QA_ENVELOPE_REAL_RECIPIENT_DENIED',503);
        }

        $subject = $draft['subject'] ?? null;
        $html = $draft['body_html'] ?? null;
        $plain = $draft['body_text'] ?? null;
        if (!is_string($subject) || trim($subject) === ''
            || strlen($subject) > 450 || strpbrk($subject, "\r\n\0") !== false
            || !is_string($html) || $html === '' || strlen($html) > 30000
            || !is_string($plain) || $plain === '' || strlen($plain) > 30000) {
            throw new RuntimeException('INTRA_QA_ENVELOPE_MESSAGE_INVALID',422);
        }
        $esc = static fn(string $value): string =>
            htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $copyNote = $audience === 'SECRETARIA'
            ? '<p><strong>Resguard intern: còpia del mateix avís acadèmic de l’alumne.</strong></p>'
            : '';
        $copyText = $audience === 'SECRETARIA'
            ? "RESGUARD INTERN: còpia del mateix avís acadèmic de l'alumne.\n"
            : '';
        $banner = '<p><strong>SIMULACIÓ DEV. NO ENVIAT ALS DESTINATARIS ORIGINALS.</strong></p>'
            . '<p>Destinatari previst: ' . $esc($intended) . '</p>'
            . '<p>Resposta original prevista: ' . $esc($intendedReply) . '</p>';

        return [
            'to'=>$qaMailbox,
            'reply_to'=>$qaMailbox,
            'subject'=>'[INTRA DEV QA · ' . $audience . '] ' . $subject,
            'html'=>$banner . $copyNote . $html,
            'text'=>"SIMULACIÓ DEV. DESTINATARI ORIGINAL: " . $intended
                . "\nRESPOSTA ORIGINAL PREVISTA: "
                . $intendedReply
                . "\n" . $copyText . "\n" . $plain,
            'message_id'=>'<' . hash('sha256',
                'INTRA|COURSE_PENDING_QA|' . $idempotencyKey . '|' . $audience)
                . '@prisma.cat>',
            'audience'=>$audience,
            'is_real_delivery'=>false,
        ];
    }
}
