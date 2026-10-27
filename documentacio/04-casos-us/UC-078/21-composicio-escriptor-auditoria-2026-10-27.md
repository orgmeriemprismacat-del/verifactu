# UC-078/21 — font conjunta reconciliada amb el writer d'auditoria UC-080 (27/10/2026)

> **HISTÒRIC / SUPERADA PER [dossier 22](22-qa-tipus-projeccions-i-consultes-sql-2026-10-27.md) per a l'estat del codi i les proves actuals:** policy tipada #1362 `4044d82d` i guards SQL #1363 `45ffbc09`/`f3f1336b` es troben ara junts en la branca QA; les set regressions nadiues reexecutades al mateix tall són **131/131 PASS, 18/18 lint PHP**. El `418/418` d'aquest dossier documenta blobs anteriors i **no** es pot considerar PASS del HEAD actual. Les suites completes checkout/Node/MySQL continuen NO EXECUTADES.

> **ESTAT VIGENT D'AQUESTA QA · NO ÉS MERGE NI RELEASE.** [Dossier 20](20-hmac-real-http-composicio-2026-10-27.md) explica la prova de signatura HTTP del tall previ; la seva xifra **327/327** queda **SUPERADA PER les execucions de 418/418 del tall intermedi**. Aquest dossier diferencia explícitament l'últim canvi de font i **NO diu que s'hagin executat 440 casos sobre el nou arbre**. [Evidència actual](../../05-proves-i-evidencies/UC-078/2026-10-27-composicio-escriptor-auditoria-418-mes-22.json).

## 1. Fonts, propietat i integració real

**Main consultada:** `85f5205795b3e4051810d6a3d2fc499ae1733cfb`. Les PRs següents continuen OPEN/DRAFT i NO MAIN:

| Propietària | Head exacte d'aquest tall | Fitxers únics de PR |
| --- | --- | ---: |
| [#1362 UC-078](https://github.com/orgmeriemprismacat-del/verifactu/pull/1362) | `d41ad866322e40b9d7fab9b84ded91bcd5953b18` | 12 |
| [#1363 UC-080](https://github.com/orgmeriemprismacat-del/verifactu/pull/1363) | `4225405e45ca444dcdf29e8a7986da661b9a7a0c` | 27 |
| [#1288 QA composta](https://github.com/orgmeriemprismacat-del/verifactu/pull/1288) | `cf83a7342489aebb0f5b21fe64afca345a5ce0a9` | 11 |

Són **50 paths únics de tres propietaris, zero col·lisions**; tots 50 existeixen a la branca `qa/uc078-uc080-1288-composed-20261027`, més scripts/dossiers/evidències exclusius de QA. La #1288 original segueix 428 commits per darrere del main consultat: s'importen **blobs exactes**, no es rebaseja la història ni es promou una branca antiga completa. Els fitxers originals de #1362, #1363 i #1288 no s'han editat en les seves PR.

**Nova font funcional de #1363, no creada a la QA:** `sif/src/Repository/SifAuditEventRepository.php@cca82bdd98446bf54a005ee8e1d1217145fab189` canvia el `main@413ec87fa534d139ed7a7ad024f9032e510c7ba2`. La vulnerabilitat de contracte consistia a retornar un UUID d'auditoria falsament reeixit quan `PDOStatement::execute()` retornava `false`. Ara `prepare=false` i `execute=false` retornen `SifException 503`, sense fabricar un registre. La nova regressió propietària és `sif/tests/run-uc080-sif-audit-writer-no-db.php@dbd3c7b77decc792d3c6e5bdf60791a5aab6da07`. **No** hem duplicat la implementació del writer a UC-078.

## 2. Gate implementat i autocontrol de cobertura

**Script QA:** `sif/tests/run-uc078-uc080-composition-gate.sh@0d3fa8d6cd0538e4057e12dadd9ac7a6fb332dd7`.

```bash
# Només quan hi ha tots els fitxers de producció necessaris per al subconjunt PHP
bash sif/tests/run-uc078-uc080-composition-gate.sh --php-only

# En un checkout COMPLET del snapshot, PHP + 18 suites originals QA i Node 22
bash sif/tests/run-uc078-uc080-composition-gate.sh --full
```

El mode PHP programa els runners UC-078 de formats PDF-only, UUID i scopes, el reader privat #1288, les regressions documentals UC-080, el **nou writer (22 casos)**, el HMAC real, l'HTTP signat real i la prova transversal pròpia UC-078/080. El mode complet hi afegeix els **18 scripts PHP exactes del workflow de #1288**, comprovats amb lint abans d'executar-los; també els seus tres scripts Node amb `node --check`, i l'autocontrol nou `sif/tests/uc078-uc080-gate-coverage.test.cjs@abb91687c61df252f3025af79276e8df7318d405`.

Aquest autocontrol verifica els 18 paths únics del workflow propietari, les tres suites Node, els set runners propis UC-080 inclòs l'escriptor, l'absència d'ordres destructives i `set -euo pipefail`: **11/11 PASS en V8 amb FS de només lectura amb blobs GitHub**, **NO** Node natiu. Els scripts exactes del QA propietari havien donat **40/40 controls estàtics, 6/6 mutacions negatives i 1/1 manifest** en el mateix mètode V8; **no** presentar-ho com a checkout complet executat.

## 3. Proves reals separades per SHA

| Execució | Font exercitada | Resultat |
| --- | --- | --- |
| Gate PHP local anterior | Política #1362, servei/auditories #1363 abans del nou writer, 13 runners | **418/418 PASS**, PHP 8.4.24; **tall històric pre-writer** |
| `php -l` PHP local anterior | Còpia parcial anterior | **32/32 PASS**, tall històric |
| **Nova regressió del writer UC-080** | **Writer `cca82bdd` + runner `dbd3c7b7`**, autoload/excepció/UUID canònics idèntics als SHA Git | **22/22 PASS**, PHP 8.4.24, mateixa data, PDO fals |
| `php -l` de la reconstrucció focal nova | 5 classes/runners exactes | **5/5 PASS** |
| Contraste d'inventari i gate | 50/50 paths propietaris presents, 0 col·lisions; control de gate en V8 | **PASS estàtic / 11/11 V8** |
| **Nou gate de 14 runners sobre conjunt actualitzat** | Totes les dependències del nou writer + resta de PHP | **NO EXECUTAT complet després de l'últim canvi** |
| **18 runners #1288 + Node natiu en checkout complet** | Snapshot conjunt actual | **NO EXECUTAT** |

**Interpretació correcta:** `418 + 22 = 440` és una suma de dos talls diferents. **No publicar “440/440 PASS de la composició actual”** sense reexecutar tots els runners sota el mateix blob de writer. La reconstrucció local s'ha reinicialitzat entre talls; no és una fallada de tests, però impedeix atribuir-ne la suma al mateix checkout.

## 4. Què falta i NO-GO

- Fer checkout complet privat del snapshot **sense merge**, executar `--full` (PHP propietari, HMAC/HTTP i Node natiu) i recollir logs/exit codes per SRC SHA. GitHub Actions ha mostrat `failure` amb `steps=[]` i logs inaccessibles: no és prova PHP funcional.
- Executar MySQL 8 real amb dades de prova exclusives per validar `PDO::ERRMODE_SILENT`, commit/autocommit i errors d'auditoria, antipirateria HMAC/replay i concurrència. No usar BD operativa ni migracions sense autorització.
- Validar `SIF_DOCUMENT_ROOT` fora del DocumentRoot HTTP, permisos del hosting, consumidor INTRANET→PAY signat, drets de receptor fiscal/alumne/empresa i disponibilitat READY/ARCHIVED. Aquest gate sintètic no demostra que el hosting respongui.
- Llegir òpticament el QR del PDF **fiscal final**, no un PNG intermedi. SMTP/AEAT i prova de crash físic PDF #696 **NO EXECUTATS / AJORNATS**.
- Estat documentat: **IMPLEMENTAT EN BRANQUES, QA LOCAL ACOTADA, NO INTEGRAT A MAIN, NO VERIFICAT EN ENTORN, NO DESPLEGAT.** **NO-GO** de merge, FTP, DDL, flags o publicació fiscal sense autorització expressa.
