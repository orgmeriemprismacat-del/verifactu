<?php
declare(strict_types=1);

// Backward-compatible alias for prior PR #1512 test entrypoint.
// Contacte no uses SMTP/PHPMailer: its original Mail.php/mb_send_mail
// composition is now tested with a safe in-process delivery stub.
require __DIR__ . '/public_contact_mail_identity_no_db.php';
