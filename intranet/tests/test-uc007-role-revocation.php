<?php

declare(strict_types=1);

/** Unit test with real candidate Usuari.php, no session server or SQL connection. */
final class Text
{
    public function __construct(private string $value) {}
    public function get(): string { return $this->value; }
}

require_once dirname(__DIR__) . '/Usuari.php';
require_once dirname(__DIR__) . '/SifAuthenticatedActor.php';

$passed = 0;
$failed = [];
function checkUc007Role(string $label, bool $value): void
{
    global $passed, $failed;
    if ($value) {
        ++$passed;
    } else {
        $failed[] = $label;
    }
}

$user = new Usuari();
checkUc007Role('default roles absent', $user->getRols() === null);

$user->setRols('FINANCE|ADMIN');
checkUc007Role('legacy setRols seeds roles', $user->getRols() === ['FINANCE', 'ADMIN']);

$user->setRols('FINANCE|SUPPORT');
checkUc007Role('legacy setRols remains additive', $user->getRols() === ['FINANCE', 'ADMIN', 'SUPPORT']);

$user->replaceRols('SUPPORT|STAFF');
checkUc007Role('revoked roles physically removed', $user->getRols() === ['SUPPORT', 'STAFF']);
checkUc007Role('revoked invoice role denied', !$user->tePermisVisualitzacio('FINANCE|ADMIN'));
checkUc007Role('current role permits authorized page', (bool) $user->tePermisVisualitzacio('STAFF'));

$user->replaceRols(' SUPPORT |STAFF|| SUPPORT |');
checkUc007Role('roles de-duplicated, trimmed and blank filtered', $user->getRols() === ['SUPPORT', 'STAFF']);

$user->replaceRols('');
checkUc007Role('all roles revoked empties snapshot', $user->getRols() === []);
checkUc007Role('no role matches after revocation', !$user->tePermisVisualitzacio('STAFF'));

$user->replaceRols('READER');
$user->setUsuari('staff-007');
$serialized = serialize($user);
$restored = unserialize($serialized, ['allowed_classes' => [Usuari::class, Text::class]]);
checkUc007Role('serialization retains refreshed snapshot', $restored instanceof Usuari && $restored->getRols() === ['READER']);

[$actorId, $roles] = SifAuthenticatedActor::fromUser($restored);
checkUc007Role('actor uses current principal', $actorId === 'staff-007');
checkUc007Role('SIF roles use only refreshed grants', $roles === ['READER']);

foreach ($failed as $failure) fwrite(STDERR, 'FAIL: ' . $failure . PHP_EOL);
echo sprintf("UC-007 role revocation: %d passed, %d failed\n", $passed, count($failed));
exit($failed === [] ? 0 : 1);
