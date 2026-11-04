<?php

declare(strict_types=1);

/**
 * Additive, opt-in bootstrap for the UC-002 reader in Consulta alumne.
 * The page source is owned by the #1130/#1114 integration fronts.
 * Call this from that page only after cutover review; OFF by default.
 * Presence of a CSRF token never grants economic permission: the POST
 * endpoint must independently refresh session roles and SIF HMAC identity.
 */
final class Uc002LegacyModalPageTag
{
    public static function render(): string
    {
        if (getenv('SIF_UC002_LEGACY_MODAL_READ_ENABLED') !== '1') {
            return '';
        }
        if (PHP_SAPI === 'cli' && getenv('SIF_UC002_TEST_PAGE_TAG') !== '1') {
            return '';
        }
        require_once dirname(__DIR__) . '/IntranetMutationCsrf.php';
        $token = IntranetMutationCsrf::token('uc002_legacy_modal');
        if (!is_string($token) || preg_match('/^[a-f0-9]{64}$/D', $token) !== 1) {
            throw new RuntimeException('UC002 modal CSRF unavailable');
        }
        // Compose #1167's note-only UI only when independent edit ACL and
        // release flags allow minting a dedicated, scoped CSRF token.
        $notesTag = '';
        if (getenv('SIF_UC002_NOTE_MODAL_EDITOR_ENABLED') === '1') {
            require_once dirname(__DIR__) . '/Uc002LegacyNotePageTag.php';
            $notesTag = Uc002LegacyNotePageTag::render();
        }
        return '<meta name="csrf-token-uc002-legacy-modal" content="'
            . htmlspecialchars($token, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . '">' . "\n"
            . '<script defer src="/intranet-dev/js/uc002-legacy-modal-consumer.js?ver=uc002-read-v1"></script>'
            . $notesTag;
    }
}
