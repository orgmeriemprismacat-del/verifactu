<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/MailConfig.php';

final class MailConfigTestTransport {
    public $Port, $SMTPSecure, $SMTPDebug, $Debugoutput, $AuthType, $SMTPOptions;
    public $Host, $SMTPAuth, $Username, $Password, $Helo, $Sender;
    public int $calls = 0;
    public function isSMTP(): void {}
    public function send(): bool { ++$this->calls; return true; }
}
function mailCheck(bool $valid, string $reason): void {
    if (!$valid) throw new RuntimeException($reason);
}
$m = new MailConfigTestTransport();
mailCheck(MailConfig::configure($m, 'secretaria@formacio.prisma.cat', 'test-only', 'secretaria@formacio.prisma.cat'), 'Comvive config');
mailCheck($m->Host === 'formacio.prisma.cat' && $m->Port === 587 && $m->SMTPSecure === 'tls' && $m->SMTPAuth === true, 'Original permanent policy');
mailCheck($m->Username === 'secretaria@formacio.prisma.cat' && $m->Password === 'test-only', 'Comvive authentication');
mailCheck($m->SMTPOptions['ssl']['verify_peer'] === true && $m->SMTPOptions['ssl']['allow_self_signed'] === false, 'TLS checks');
mailCheck(!MailConfig::configure(new MailConfigTestTransport(), 'secretaria@prisma.cat', '', 'secretaria@prisma.cat'), 'Workspace remains disabled');
mailCheck(!MailConfig::configure(new MailConfigTestTransport(), 'secretaria@formacio.prisma.cat', '', 'secretaria@formacio.prisma.cat'), 'Missing credential');
mailCheck(!MailConfig::configure(new MailConfigTestTransport(), 'secretaria@example.invalid', 'test-only', 'secretaria@example.invalid'), 'Unknown account');
mailCheck(MailConfig::send($m) && $m->calls === 1, 'Fake transport accepted');
echo "Shared mail configuration offline checks passed\n";
