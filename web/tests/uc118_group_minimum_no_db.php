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
echo "UC-118 group minimum: $pass PASS, $fail FAIL (no DB/SMTP/TPV)\n";
exit($fail === 0 ? 0 : 1);
