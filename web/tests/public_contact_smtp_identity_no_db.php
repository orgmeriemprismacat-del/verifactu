<?php
declare(strict_types=1);

// Compatibility entry point for the Contacte per-message SMTP test.
// The new transport uses params and MailSMTPComvive instead of native Mail.php.
require __DIR__ . '/public_contact_mail_identity_no_db.php';
