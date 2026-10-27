<?php

declare(strict_types=1);

/**
 * UC-118: el mínim comercial de tres participants no depèn del JavaScript.
 *
 * Prova nativa sense MySQL, SMTP, Redsys o migracions: només executa
 * la frontera inicial de DescompteGrup::enviarDades() sobre dades sintètiques.
 *
 * Executar des de l'arrel del repo:
 *   php web/tests/uc118_group_minimum_no_db.php
 */
require_once __DIR__ . '/../DescompteGrup.php';

$reflection = new ReflectionClass(DescompteGrup::class);
$members = $reflection->getProperty('dadesGrup');
$pass = 0;
$fail = 0;

foreach ([0, 1, 2] as $count) {
    $group = $reflection->newInstanceWithoutConstructor();
    $members->setValue($group, array_fill(0, $count, []));
    foreach (['grup', 'centre-escolar'] as $kind) {
        try {
            $group->enviarDades('', '', $kind);
            fwrite(STDERR, "FAIL: $kind with $count participants was accepted\n");
            ++$fail;
        } catch (InvalidArgumentException $error) {
            if ($error->getMessage() === 'GRUP requereix almenys tres participants') {
                ++$pass;
            } else {
                fwrite(STDERR, "FAIL: $kind with $count participants: unexpected validation\n");
                ++$fail;
            }
        } catch (Throwable $error) {
            fwrite(STDERR, "FAIL: $kind with $count participants: unexpected exception\n");
            ++$fail;
        }
    }
    // El resum ignora un recompte GET manipulat i rebutja grups inferiors a 3.
    try {
        $group->mostraResumDades('CURS', 999, 'grup', '', 2026, '10', '');
        fwrite(STDERR, "FAIL: preview with $count participants was accepted\n");
        ++$fail;
    } catch (InvalidArgumentException $error) {
        if ($error->getMessage() === 'GRUP requereix almenys tres participants') {
            ++$pass;
        } else {
            fwrite(STDERR, "FAIL: preview with $count participants: unexpected validation\n");
            ++$fail;
        }
    } catch (Throwable $error) {
        fwrite(STDERR, "FAIL: preview with $count participants: unexpected exception\n");
        ++$fail;
    }
}

// Tres participants passen el control de mínim però, sense trams,
// fallen ABANS d'obrir cap connexió. No se simula una alta reeixida.
$group = $reflection->newInstanceWithoutConstructor();
$members->setValue($group, array_fill(0, 3, []));
$prices = $reflection->getProperty('preus');
$prices->setValue($group, []);
try {
    $group->enviarDades('', '', 'grup');
    fwrite(STDERR, "FAIL: pricing missing for three participants was accepted\n");
    ++$fail;
} catch (RuntimeException $error) {
    if ($error->getMessage() === 'No hi ha un preu GRUP valid per als participants') {
        ++$pass;
    } else {
        fwrite(STDERR, "FAIL: three participants: unexpected pricing error\n");
        ++$fail;
    }
} catch (Throwable $error) {
    fwrite(STDERR, "FAIL: three participants: unexpected exception\n");
    ++$fail;
}
// La composició del grup no es pot ampliar un cop confirmada i no pot
// reutilitzar una proposta anterior en afegir o modificar un membre.
$group = $reflection->newInstanceWithoutConstructor();
$members->setValue($group, []);
$quoteId = $reflection->getProperty('groupQuotedPriceId');
$quoteHash = $reflection->getProperty('groupQuotedSnapshotHash');
$committed = $reflection->getProperty('groupEnrollmentCommitted');
$committed->setValue($group, false);
$quoteId->setValue($group, 15);
$quoteHash->setValue($group, str_repeat('a', 64));
$person = ['Anna', 'Exemple', '12345678Z', '600000000', 'a@example.test',
    'Carrer Exemple', '08000', 'Barcelona', 'docent', 'grau', '', 'DNI', 'ES'];
$group->afegirDadesAlumne(...$person);
if (count($members->getValue($group)) === 1
    && $quoteId->getValue($group) === null
    && $quoteHash->getValue($group) === null) {
    ++$pass;
} else {
    ++$fail;
    fwrite(STDERR, "FAIL: adding participant must invalidate quoted offer\n");
}
try {
    $duplicate = $person;
    $duplicate[2] = ' 12345678z ';
    $group->afegirDadesAlumne(...$duplicate);
    ++$fail;
    fwrite(STDERR, "FAIL: duplicate DNI within group accepted\n");
} catch (DomainException $error) {
    if ($error->getMessage() === 'UC118_GROUP_DUPLICATE_MEMBER'
        && count($members->getValue($group)) === 1) ++$pass;
    else ++$fail;
}
try {
    $missing = $person;
    $missing[2] = ' ';
    $group->afegirDadesAlumne(...$missing);
    ++$fail;
    fwrite(STDERR, "FAIL: empty member document accepted\n");
} catch (InvalidArgumentException $error) {
    if ($error->getMessage() === 'UC118_GROUP_MEMBER_DOCUMENT_REQUIRED') ++$pass;
    else ++$fail;
}
$committed->setValue($group, true);
try {
    $second = $person;
    $second[2] = '87654321X';
    $group->afegirDadesAlumne(...$second);
    ++$fail;
    fwrite(STDERR, "FAIL: already committed group accepted another member\n");
} catch (DomainException $error) {
    if ($error->getMessage() === 'UC118_GROUP_ENROLLMENT_ALREADY_COMMITTED'
        && count($members->getValue($group)) === 1) ++$pass;
    else ++$fail;
}
$committed->setValue($group, false);
$fp = $reflection->getMethod('groupQuoteFingerprint');
$previous = $fp->invoke($group);
$members->setValue($group, array_merge($members->getValue($group), [['Nova', 'Persona', '87654321X']]));
if ($previous !== $fp->invoke($group)) ++$pass;
else {
    ++$fail;
    fwrite(STDERR, "FAIL: changed group composition did not change quote fingerprint\n");
}
// UC118/UC107 cap new WEB group enrollment at 500 members; UC091's pure pricing helper has a broader theoretical range.
// Check the boundary without any database or browser.
$group = $reflection->newInstanceWithoutConstructor();
$members->setValue($group, array_fill(0, 499, []));
$group->afegirDadesAlumne(...$person);
if (count($members->getValue($group)) === 500) ++$pass;
else {
    ++$fail;
    fwrite(STDERR, "FAIL: member 500 was unexpectedly rejected\n");
}
try {
    $newMember = $person;
    $newMember[2] = '87654321X';
    $group->afegirDadesAlumne(...$newMember);
    ++$fail;
    fwrite(STDERR, "FAIL: 501st member was added to session\n");
} catch (InvalidArgumentException $error) {
    if ($error->getMessage() === 'UC118_GROUP_MEMBER_LIMIT_EXCEEDED'
        && count($members->getValue($group)) === 500) ++$pass;
    else ++$fail;
}
$members->setValue($group, array_fill(0, 501, []));
foreach (['enviarDades', 'mostraResumDades'] as $operation) {
    try {
        if ($operation === 'enviarDades') $group->enviarDades('', '', 'grup');
        else $group->mostraResumDades('CURS', 501, 'grup', '', 2026, '10', '');
        ++$fail;
        fwrite(STDERR, "FAIL: oversize academic group accepted by $operation\n");
    } catch (InvalidArgumentException $error) {
        if ($error->getMessage() === 'UC118_GROUP_MEMBER_LIMIT_EXCEEDED') ++$pass;
        else ++$fail;
    }
}

echo "UC-118 group minimum: $pass PASS, $fail FAIL (no DB/SMTP/TPV)\n";
exit($fail === 0 ? 0 : 1);
