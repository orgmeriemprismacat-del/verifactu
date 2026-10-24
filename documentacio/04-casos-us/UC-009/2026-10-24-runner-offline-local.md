# UC-009 — Comprovació executable local sense GitHub Actions (24/10/2026)

**Branca:** `integration/uc009-main-sync-20261024` · **PR:** #1297 (DRAFT; no merge).

## Objectiu i ordre segur

GitHub Actions no està assignant runners. Les comprovacions natives de la UC-009 ja existien, però només estaven agrupades al workflow. Aquesta entrada única és un **orquestrador**, no un worker AEAT nou ni una implementació duplicada.

Des de l'arrel d'un **checkout complet** de la mateixa branca:

```sh
php sif/scripts/run-uc009-offline.php --list
php sif/scripts/run-uc009-offline.php
```

Necessita PHP CLI amb `proc_open`, Node.js i les extensions que exigeixen els tests originals. Té un allowlist immutable de **23 comprovacions**: inventari/procedència, barreres 503 i PROD OFF, lint dels guards, contractes PHP purs amb excepció SIF real i FakePDO, proves estàtiques de la Intranet i tests Node dels manifests PAY/WEB. Cada procés retorna un codi; si en falla un, el conjunt acaba amb exit 1. Si no hi ha checkout complet, el resultat és FAIL/INFRA, no PASS.

**No executa** `run-uc009-tests.php` perquè aquest demana MySQL i inicialitza BD de test; tampoc executa scripts de worker, SOAP, migracions, FTP, flags, SMTP, HTTP ni AEAT. No permet flags arbitraris ni comandes aportades per l'operador. No és substitut del test MySQL 8, de la concurrència `FOR UPDATE`, de l'autenticació real del panell, mTLS/AEAT TEST, PRE o producció.

## Evidència i límits d'aquesta publicació

- CODIFICAT: orquestrador dins de la candidata #1297, sense modificar els serveis fiscals.
- PENDENT DE PROVA: executar les 23 comprovacions sobre **un checkout complet del HEAD resultant** amb PHP/Node. Les execucions de blobs aïllats anteriors no certifiquen el HEAD global.
- PENDENT DE VALIDACIÓ D'ENTORN: MySQL 8, doble worker, HMAC/CSRF/RBAC amb sessions reals, SOAP/mTLS AEAT TEST i instal·lació/FTP.
- PENDENT DE DECISIÓ: `PROP-UC054-QUEUE-HEAD-2026-10-18-01`; #723 i #732 continuen en els seus fronts.

**Cap canvi de política fiscal.** Panell i bridge HTTP 503, PRODUCCIÓ OFF, sense merge, DDL, FTP, SOAP, flags ni desbloqueig d'operació.

## Ampliació de cobertura executable (24/10, mateixa PR)

El runner inclou ara **23 comprovacions**: les 18 anteriors, més quatre suites ja existents que no necessiten MySQL ni AEAT real (`run-uc009-evidence-pure.php` per XML/evidències i hashes, `run-uc009-ledger-pure.php` per ledger/destí/release, `run-uc009-release-gate-pure.php` per tancament de release i `intranet/tests/run-uc009-client-boundary-pure.php` per URL/HMAC client segur), i la sintaxi de `intranet/js/sif-registres-aeat.js` amb `node --check`. Cap dels cinc passos no executa un worker ni contacta l'AEAT.

**Evidència local, amb orquestrador byte-idèntic al publicat:** PHP 8.4.24 `php -l` PASS; `--list` mostra 23/23 ordres; checkout **sintètic** amb 23 fitxers substituïts per stubs: **23/23 processos PASS, exit 0**. Amb `run-uc009-evidence-pure.php` substituït temporalment per `exit(42)`: **22/23 PASS, 1 FAIL, exit global 1**. S'ha restaurat el stub després de la prova. Els 23 PASS del fixture **no són les 23 suites reals**.

**Encara no executat:** les 23 comprovacions amb el checkout real complet de la PR, MySQL 8/concurrència, HTTP d'entorn, secrets/CSRF/HMAC/RBAC reals, AEAT TEST, preproducció i desplegament. GitHub Actions continua sense runners fiables. Sense rebase, merge, DDL, FTP, flags, SOAP ni obertura del 503.

## Alineació addicional del workflow (24/10)

El workflow existent `.github/workflows/uc009-integration-offline.yml` incorpora expressament el path del runner local com a trigger, `php -l` del mateix runner i les tres suites pures d'evidència, ledger i gate de producció que encara no executava. El contracte d'Intranet ja tenia `run-uc009-client-boundary-pure.php` i `node --check` del JS. **És només codi de workflow revisat de forma estàtica; no s'han executat jobs d'Actions ni totes les suites en checkout complet.**

## Cobertura del trigger de guards (24/10)

`AeatLatestSubmissionAttemptGuard.php` i `AeatReconciliationRecordGuard.php` consten ara explícitament a `on.pull_request.paths`. Això evita que un canvi al guard d'últim intent quedi fora del workflow, sense donar cap resultat de CI per acreditat. El workflow només executar-se quan GitHub assigni runner; fins llavors, usar el runner local en un checkout complet.
