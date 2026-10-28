# UC-031 — Evidència de la reauditoria de 28/10/2026

Main revisat: **ebc252d5fbe687741405b14262c1feddb821b272**. Arbre: **60d4e64bfb154c302c0308201e93bf0f9b494949**. Les fonts canòniques executades s'han verificat per blob Git abans de les proves. El diagnòstic UC-031 és nou en aquest lot; el codi productiu continua essent el del tall indicat.

**Resultat: 199 comprovacions positives de bateries existents; diagnòstic nou 3 PASS / 2 FAIL / 1 OBSERVATION. La UC no queda tancada.** Els dos FAIL són F-01 i F-03 del [dossier](../../../04-casos-us/UC-031/02-auditoria-proves-i-dependencies-2026-10-28.md). El PASS del bloqueig FIFO acredita la protecció, no una recuperació completa.

## Entorn i límits

- PHP CLI natiu 8.3.6, extensions PDO SQLite, DOM/XML i mbstring; SQLite exclusivament en memòria. Els dobles eliminen FOR UPDATE i simulen els advisory locks: no acrediten concurrència o durabilitat MySQL.
- JavaScript real executat amb Node i dobles DOM/fetch. Les 24 comprovacions JavaScript no són una prova en Chromium.
- La prova HTTP d'entrada comuna inicia PHP a loopback i usa autenticació i SIF sintètics. El servidor temporal s'ha aturat en acabar.
- Les sessions PHP fan servir un directori temporal privat. Les dades fiscals, rols i causes dels tests són sintètics i no autoritzen operacions reals.
- NO EXECUTAT: navegador Chromium real, MySQL real/locks/crash recovery, SIF remot, HMAC/TLS entre servidors, login/RBAC del hosting, AEAT TEST, PDF/QR/SMTP reals, migracions, activacions i desplegament. Es preserven els ajornaments #1309/#712.
- El runtime temporal i els dobles de BD no es promocionen. No s'han consultat ni copiat credencials d'entorn.

## Resultats executats

| Runner o classe | PASS | FAIL | Evidència |
|---|---:|---:|---|
| FiscalSubsanationWorkflowTest | 22 | 0 | [Log](uc076-workflow.log) |
| sif/tests/run-uc076-offline.php | 36 | 0 | [Log](uc076-offline.log); 34 runtime sense BD + 2 estàtics |
| intranet/tests/test-uc076-subsanation-workflow.php | 38 | 0 | [Log](test-uc076-subsanation-workflow.php.log) |
| intranet/tests/test-uc076-subsanation-access.php | 19 | 0 | [Log](test-uc076-subsanation-access.php.log) |
| intranet/tests/test-uc076-invoice-selection.php | 26 | 0 | [Log](test-uc076-invoice-selection.php.log) |
| intranet/tests/test-uc076-session-durability.php | 7 | 0 | [Log](test-uc076-session-durability.php.log) |
| intranet/tests/test-uc076-entrypoint-gates.php | 7 | 0 | [Log](test-uc076-entrypoint-gates.php.log) |
| intranet/tests/test-uc076-subsanation-browser.cjs | 13 | 0 | [Log](test-uc076-subsanation-browser.cjs.log), dobles DOM/fetch |
| intranet/tests/test-uc076-invoice-selection-browser.cjs | 11 | 0 | [Log](test-uc076-invoice-selection-browser.cjs.log), dobles DOM/fetch |
| intranet/tests/test-uc076-common-entry-http.py | 20 | 0 | [Log](test-uc076-common-entry-http.py.log), loopback/dobles |
| sif/tests/run-uc031-composition-diagnostic.php | 3 | 2 | [JSON](uc031-composition.json); 1 observació addicional, exit 1 |

El [resum del consumidor](consumer-results.json) conserva ordres, fingerprints, obstacles locals resolts i límits. La [verificació de fonts del nucli](core-source-verification.json) acredita 70 blobs exactes i els hashes dels resultats. L'[inventari consolidat](../../../04-casos-us/UC-031/03-inventari-consolidacio-2026-10-28.json) amplia les dependències estàtiques revisades; no atribueix una execució a cada fitxer només perquè s'hagi llegit o materialitzat.

## Reproducció focal sense entorn remot

Des de l'arrel del repositori, amb els prerequisits locals indicats:

```bash
php sif/tests/run-uc031-composition-diagnostic.php
php sif/tests/run-uc076-offline.php
php intranet/tests/test-uc076-subsanation-workflow.php
php intranet/tests/test-uc076-subsanation-access.php
php intranet/tests/test-uc076-invoice-selection.php
php intranet/tests/test-uc076-session-durability.php
php intranet/tests/test-uc076-entrypoint-gates.php
node intranet/tests/test-uc076-subsanation-browser.cjs
node intranet/tests/test-uc076-invoice-selection-browser.cjs
python3 intranet/tests/test-uc076-common-entry-http.py
```

Les ordres són independents. El diagnòstic retorna exit 1 mentre hi hagi els dos defectes, exit 0 si tots els criteris que comprova passen i exit 2 si falten extensions. No s'ha afegit al discovery general ni s'ha ocultat el seu resultat amb un èxit forçat. La sortida OBSERVATION necessita revisió encara que en el futur els altres controls passin.

Les 22 comprovacions de FiscalSubsanationWorkflowTest s'han invocat mitjançant aquest harness de reflexió, equivalent al patró dels runners focals existents i limitat a aquesta classe:

```bash
php <<'PHP'
<?php
require getcwd() . '/sif/tests/bootstrap.php';
$class = Prisma\Sif\Tests\Unit\FiscalSubsanationWorkflowTest::class;
$instance = new $class();
$pass = $fail = 0;
foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
    if (!str_starts_with($method->name, 'test')) continue;
    try {
        $method->invoke($instance);
        echo 'PASS ' . $method->name . PHP_EOL;
        $pass++;
    } catch (Throwable $error) {
        echo 'FAIL ' . $method->name . ': ' . $error->getMessage() . PHP_EOL;
        $fail++;
    }
}
echo "$pass PASS, $fail FAIL; SQLite only; MySQL locks/HTTP/AEAT/hosting NO EXECUTAT" . PHP_EOL;
exit($fail > 0 ? 1 : 0);
PHP
```

## Revisió estàtica i procedència

La revisió estàtica inclou decisions, rutes, autorització, font congelada, aprovació, writer, persistència, modes/flags AEAT, terminal de cua i recuperació. El resultat del bloqueig real s'ha contrastat amb el codi del repositori; la prova no ha enviat cap registre a AEAT.

S'han comprovat les llistes de fitxers de 192 PR obertes per evitar solapar els paths documentals modificats: [inventari de propietat](open-pr-ownership.json). Els SHA i estats de les PR principals queden a la [fotografia de publicació](pull-request-snapshot.json). Una PR font oberta no equival a funcionalitat absent quan una composició posterior ja n'ha integrat els fitxers.

La sintaxi de la sonda, els enllaços relatius, els JSON, els hashes de font i la preservació dels històrics es recullen a [validation.json](validation.json). Aquesta validació del lot no converteix els FAIL funcionals en PASS.

## Traçabilitat i pendent

El [dossier UC-031](../../../04-casos-us/UC-031/README.md) fixa l'abast i les dependències. La incidència [#1389](https://github.com/orgmeriemprismacat-del/verifactu/issues/1389) publica el traspàs: F-01/F-02 requereixen reconciliar UC-074/076 amb UC-054/077. F-03 i O-01 requereixen també política/classificació i **PENDENT VALIDACIÓ FISCAL**. Els propietaris conserven els seus fronts; aquesta branca aporta diagnòstic i documentació revalidada.
