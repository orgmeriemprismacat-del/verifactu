<?php
// The INTRANET owns its private, pinned PHPMailer runtime. No global legacy aliases.
require_once dirname(__DIR__) . '/private/vendor/phpmailer/src/Exception.php';
require_once dirname(__DIR__) . '/private/vendor/phpmailer/src/SMTP.php';
require_once dirname(__DIR__) . '/private/vendor/phpmailer/src/PHPMailer.php';
