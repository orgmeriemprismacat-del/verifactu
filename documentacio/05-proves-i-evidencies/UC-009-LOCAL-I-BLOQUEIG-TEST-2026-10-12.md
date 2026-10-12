# UC-009 — execució local i bloqueig d'enviament AEAT TEST

Data: 2026-10-12. Base Git: `45afc35cbdf081175bd997c9a5b71bddceb3d4d9`, amb canvis locals. **PROVAT LOCALMENT; AEAT TEST REAL PENDENT; NO DESPLEGAT.**

Contracte aplicat: [DEC-AEAT-UC009-2026-10-12-01](../04-casos-us/UC-009/06-decisio-ledger-aeat-release-main-2026-10-12.md). No s'introdueix cap nova regla fiscal ni autorització de producció.

## Execució efectuada

PHP 8.3.35 NTS x64 descarregat del distribuïdor oficial, ZIP verificat amb SHA-256 `25a8e2ac9ff30f1d768d1447c09a600617fa6e6082729f6e95f008b59c91fe45`. MySQL 8.4.10 temporal, exclusivament a `127.0.0.1:43319`, BD nova `sif_test_aeat_qualification`, `SIF_ENV=test`. Les migracions reals s'han aplicat mitjançant `TestDatabase` / `MigrationRunner`; les comprovacions de schema de la suite han passat.

| Runner | Resultat |
|---|---|
| `sif/tests/run-uc009-ledger-pure.php` | 6 PASS, 0 FAIL |
| `sif/tests/run-uc009-release-gate-pure.php` | 12 PASS, 0 FAIL |
| `sif/scripts/test-aeat-protocol.php` | 19 PASS, 0 FAIL; offline |
| `sif/tests/run-uc009-evidence-pure.php` | El runner informa 19 PASS, 0 FAIL; dues proves de symlink no acreditades perquè Windows ha denegat crear-los |
| `sif/tests/run-uc009-tests.php`, primera execució | 39 PASS, 63 FAIL |
| `sif/tests/run-uc009-tests.php`, després de correccions | **102 PASS, 0 FAIL**, exit 0 |

La primera execució ha identificat cometes PHP sense escapar al SQL de `InvoiceRepository::statusProjection()`. S'han escapat els literals `PDF` i `READY`, mantenint el SQL previst. El test estàtic de conciliació rebutjava qualsevol menció de `SoapTransport`, incloses les constants d'endpoint que exigeix el contracte integrat. Ara accepta aquestes constants i rebutja construcció/factory de transport, worker CLI i ordre d'enviament.

La suite final verifica: certificat **sintètic** i contrasenya, XML/XSD, resposta/CSV **de fixture**, evidència immutable, intents STARTED/UNCERTAIN, timeout simulat, fallada de persistència després de resposta, cua REVIEW i absència de reenviament; conciliació positiva i negativa per entorn fiscal, endpoint, release, canal, intent, XML/hash i ancoratge HTTP 200. No hi ha peticions a AEAT.

Logs i manifest de hashes locals: `.codex-temp/aeat-qualification/logs/` (fora de Git). L'execució s'ha fet al workspace compartit amb altres canvis locals; aquesta evidència no qualifica un release immutable. El lint exploratori també ha trobat un error aliè a UC-009 a `sif/tests/Integration/LegacyPrismaStudentCourseChangeBoundaryTest.php:320`; no s'ha corregit ni s'ha declarat PASS de la suite general.

## Bloqueig operatiu real

No s'ha trobat certificat real, configuració privada AEAT ni connexió a BD del hosting en aquest checkout. La responsable confirma accés habitual **només FileZilla i navegador**. `sif/scripts/run-aeat-worker.php` exigeix CLI; `sif/tools/aeat-check.php` és un diagnòstic HTTPS protegit amb token que **no envia ni consulta BD**. No hi ha una ruta web d'enviament equivalent acreditada.

Primer pas disponible amb navegador: comprovar el diagnòstic temporal seguint `sif/config/ENVIRONMENTS.md`, amb PHP a `htdocs/public/aeat-check.php`, token nou a `htdocs/private/config/aeat-check.token` i configuració privada existent. La sortida ha d'acreditar certificat usable, mode TEST i custòdia privada. Retirar PHP i token després. No posar el certificat ni secrets a `public/` ni al repositori.

Per efectuar l'enviament real cal obtenir execució CLI al hosting (terminal, tasca puntual del proveïdor) o implementar i provar un operador web temporal equivalent amb autenticació, guards, selecció controlada de cua i protecció contra repeticions. L'actual diagnòstic no s'ha convertit en una drecera d'enviament.

Quan existeixi aquesta via, seguir [l'expedient d'enviament TEST](../09-evidencies/UC-009/01-prova-real-aeat-preproduccio-2026-10-04.md): preflight complet amb schema/F3, un registre controlat, certificat real, XML privat, resposta/CSV real i verificació del bundle contra ledger. Per TEST: `ENVIRONMENT=preproduction`, endpoint canònic TEST, `RELEASE_ID=NULL`. Per incertesa: REVIEW, conservar l'intent i evidència, usar `reconcile_evidence` només amb prova completa; sense resposta/ancoratge vàlid no convertir a SENT ni reenviar automàticament.

**Pendent:** enviament TEST real, certificat d'entitat verificat al hosting, CSV real, timeout real i fallada posterior a HTTP sobre la via operativa escollida. Cap aprovació ni canvi de PROD.
