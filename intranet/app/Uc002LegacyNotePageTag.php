<?php
declare(strict_types=1);

/**
 * Optional editor capability for UC-002 textual notes, never monetary fields.
 * Requires both independent feature flags and real current payment edit ACL.
 * No part of the read-only UC116 enrollment search grants this write capability.
 */
final class Uc002LegacyNotePageTag
{
    public static function render(): string
    {
        if (getenv('SIF_UC002_LEGACY_MODAL_READ_ENABLED') !== '1'
            || getenv('SIF_UC002_NOTE_MODAL_EDITOR_ENABLED') !== '1') {
            return '';
        }
        // Only explicit harnesses may render the tag from CLI. Normal CLI
        // checks cannot accidentally issue session-bound editor capabilities.
        if (PHP_SAPI === 'cli' && getenv('SIF_UC002_TEST_NOTE_TAG') !== '1') {
            return '';
        }
        require_once dirname(__DIR__) . '/Uc002PaymentAccess.php';
        require_once dirname(__DIR__) . '/IntranetMutationCsrf.php';
        try {
            Uc002PaymentAccess::open(true);
            $csrf = IntranetMutationCsrf::token(Uc002PaymentAccess::CSRF_SCOPE);
            if (!is_string($csrf) || preg_match('/^[a-f0-9]{64}$/D', $csrf) !== 1) {
                return '';
            }
        } catch (Throwable) {
            // Do not mint or expose edit CSRF on a public/read-only page.
            return '';
        }
        return '<meta name="csrf-token-uc002-notes" content="'
            . htmlspecialchars($csrf, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . '">' . "\n"
            . '<script defer src="/intranet-dev/js/uc002-legacy-note-editor.js?ver=uc002-notes-v1"></script>';
    }
}
