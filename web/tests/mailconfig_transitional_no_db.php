<?php
declare(strict_types=1);
// No DB, DNS or SMTP: the same pure configuration is used by WEB and PAY.
require_once __DIR__ . '/../app/MailConfig.php';
use Prisma\Mail\MailConfig;
// In PAY, both independently deployed copies can be loaded in one request.
$native = dirname(__DIR__, 2) . '/sif/src/Service/MailConfig.php';
$mirror = dirname(__DIR__, 2) . '/sif/private/checkout-release/MailConfig.php';
if (is_file($native) && is_file($mirror)) { require_once $native; require_once $mirror; }
#[AllowDynamicProperties]
class ConfigMailer {
    public $SMTPOptions;
    public function isSMTP(): void {}
}
function verify(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException($label);
}
$relay = MailConfig::parameterProfile('secretaria@prisma.cat||Secretaria', 'autentificacioInscripcio');
verify($relay === ['secretaria@prisma.cat','','Secretaria'], 'Workspace password optional');
verify(MailConfig::parameterProfile('secretaria@prisma.cat|obsolete|Secretaria', 'autentificacioInscripcio') === $relay, 'stale secret not used');
$copy = MailConfig::parameterProfile('inscripcions@formacio.prisma.cat|fake|Formacio', 'autentificacioInscripcioCopiaInscripcionsFormacio');
verify($copy !== null, 'Comvive profile accepted');
verify(MailConfig::parameterProfile('inscripcions@formacio.prisma.cat||Formacio','autentificacioInscripcioCopiaInscripcionsFormacio') === null, 'Comvive requires credential');
verify(MailConfig::parameterProfile('secretaria@prisma.cat||Secretaria','autentificacioInscripcioCopiaInscripcionsFormacio') === null, 'copy domain checked');
verify(MailConfig::normalizeSmtpProfile('external@example.test|x|Invalid') === null, 'external SMTP refused');
verify(MailConfig::normalizeSmtpProfile("secretaria@prisma.cat||Secretaria\n") === null, 'header injection refused');
foreach (['autentificacioPagament','autentificacioSecretaria','autentificacioInscripcio'] as $key) {
    verify(MailConfig::parameterProfile('secretaria@prisma.cat||Secretaria', $key) !== null, 'dated profile '.$key);
}
$mail = new ConfigMailer();
MailConfig::configure($mail, $relay[0], 'stale', 'gestio@prisma.cat', 'redirect');
verify($mail->Host===MailConfig::WORKSPACE_HOST && $mail->Port===587 && $mail->SMTPSecure==='tls'
    && !$mail->SMTPAuth && $mail->Username==='' && $mail->Password==='' && $mail->Sender==='gestio@prisma.cat'
    && $mail->Helo==='prisma.cat' && $mail->SMTPDebug===0 && $mail->SMTPOptions['ssl']['verify_peer'], 'Workspace relay');
$mail = new ConfigMailer();
MailConfig::configure($mail, $copy[0], $copy[1], 'resguard.secretaria@formacio.prisma.cat', 'redirect');
verify($mail->Host===MailConfig::COMVIVE_HOST && $mail->SMTPAuth && $mail->Password==='fake'
    && $mail->Sender===$copy[0], 'Comvive authentication and envelope');
$mail = new ConfigMailer();
MailConfig::configure($mail, $relay[0], 'stale', 'secretaria@prisma.cat', 'sink');
verify($mail->Host==='127.0.0.1' && $mail->Port===1025 && !$mail->SMTPAuth && $mail->Username==='' && $mail->Password==='', 'DEV sink');
try {
    MailConfig::settings($relay[0], '', 'inscripcions@formacio.prisma.cat');
    throw new LogicException('cross-domain sender accepted');
} catch (RuntimeException $e) { verify($e->getMessage()==='SMTP_PROFILE_INVALID', 'safe refusal'); }
$settings = MailConfig::corporateSettings(['host'=>'prisma.cat','username'=>$relay[0],'password'=>'old','from_email'=>$relay[0]]);
verify($settings['host']===MailConfig::WORKSPACE_HOST && $settings['password']==='' && !$settings['smtp_auth'], 'PAY explicit legacy profile corrected');
verify(MailConfig::corporateSettings(['host'=>'smtp.example.test','from_email'=>'test@example.test'])['host']==='smtp.example.test','noncorporate explicit transport unchanged');
echo "PASS centralized WEB/PAY MailConfig providers, profiles, envelope and DEV sink (no SMTP)\n";
