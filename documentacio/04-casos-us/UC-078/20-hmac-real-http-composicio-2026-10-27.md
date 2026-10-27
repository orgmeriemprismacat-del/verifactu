# UC-078/20 — HTTP signat real i regressió conjunta amb UC-080 (27/10/2026)

> **VIGENT per a la instantània de QA fixada.** Substitueix el còmput local anterior de 250/250 del [dossier 19](19-composicio-qa-tres-pr-2026-10-27.md), sense eliminar-ne l'històric ni interpretar les execucions d'altres PR com a fetes ara. **Aquesta branca és només de proves**: cap merge, FTP, desplegament, DDL, base de dades real, flags, SMTP ni AEAT.

## 1. Fonts i propietaris

**Main:** `85f5205795b3e4051810d6a3d2fc499ae1733cfb`. El gate executat representa una composició selectiva de:

- [UC-078 PR #1362](https://github.com/orgmeriemprismacat-del/verifactu/pull/1362) `d41ad866322e40b9d7fab9b84ded91bcd5953b18`: `ResolvedDocumentAuthorizationPolicy.php@e621acd99ff446c56468b4180df55cc8ecbebcd7` (PDF-only, coincidència de factura/document i precedència fail-closed de scopes).
- [UC-080 PR #1363](https://github.com/orgmeriemprismacat-del/verifactu/pull/1363) `ece05fb427379afc3014e7cc4872d64239510f25`: servei documental, `FiscalDocumentAccessRepository`, `InternalApiRequestRepository`, endpoint `download.php@1ae94a0698c8d1cfe714922bdb13e73b270d8cd0`, HMAC i auditories (inclou la millora del runner de rollback).
- [QA original PR #1288](https://github.com/orgmeriemprismacat-del/verifactu/pull/1288) `cf83a7342489aebb0f5b21fe64afca345a5ce0a9`: onze fitxers de QA preservats, sense rebase ni port competidor.
- Els consumidors, readers i contractes ja integrats a `main` es mantenen sense sobrescriure'ls amb `original/` o `codi-drive/`.

La UC-080 pot seguir avançant en paral·lel; els commits posteriors al HEAD indicat **no formen part d'aquesta execució**. Un nou runner propietari UC-080 de 91 casos signats que aquell front ha afegit després requereix validació/composició pròpia i no està inclòs en els 327 controls actuals.

## 2. Nou codi de QA publicat

**Runner:** `sif/tests/run-uc078-uc080-real-hmac-http-no-db.php@1bb44560ea82bb95c9c7fa7ca4b300040b98b145`, exclusiu de la branca `qa/uc078-uc080-1288-composed-20261027`. El test s'ha escrit i executat localment, s'ha publicat i s'ha comprovat que el seu blob Git és **byte-idèntic**.

És una prova transversal del **POST real** en HTTP 1.1 a `127.0.0.1`, amb `InternalApiAuthenticator@23b43d84`, `InternalInvoiceScopeResolver@9b684ed9`, `DocumentDownloadId@cf176e66`, política `e621acd9`, `InvoiceDocumentAccessService@bb7b6d22`, lector privat `903738a2` i repositoris d'auditoria `cff17f5b` i `413ec87f` reals. Només `ConnectionFactory/PDO/PDOStatement` són adaptadors sintètics amb log temporal de claims i auditories; la fixture local de `InvoiceReadRepository` reprodueix dos mètodes de `main` però **no n'és el fitxer complet**. Secrets HMAC nous i sintètics, PDF fictici, cap dada real.

**Proves del runner: 43/43 PASS, exit code 0**, incloent:

- 405 i 413 sense consulta SQL/claim ni auditoria fictícia;
- HMAC vàlid `200`, PDF SHA-256 i bytes exactes, `no-store`, registre d'un claim i un `ALLOWED`;
- replay del mateix `REQUEST_ID` `409` (sense segon claim) i signatura alterada `401` sense confiar en actors/IDs no signats;
- JSON/ID incorrectes `422` amb raó d'auditoria transversal, rol `MINIMAL` i XML/QR/BIN rebutjats `403`;
- `CREATED` `503`, hash alterat `409`, document inexistent `404`;
- fallades de claim, d'auditoria fiscal i d'auditoria transversal que **mai** retornen un PDF ni revelen SQL/secrets.

**Gate actualitzat:** `sif/tests/run-uc078-uc080-composition-gate.sh@8735386fd6b890930d30dc7238b146529840f020` incorpora aquest runner i el runner propietari `run-uc080-real-hmac-no-db.php@d842ca727cd3567c14e62a8d83a0657e5721a7de`. No modifica ni substitueix els workflows de #1288/#1363.

## 3. Proves executades i reproducció

Ordre reproduïda amb PHP CLI **8.4.24**, en un subconjunt d'arxius amb SHA de producció comprovats:

```bash
bash sif/tests/run-uc078-uc080-composition-gate.sh --php-only
```

**Resultat 327/327 PASS, 0 FAIL** (12 runners PHP: 250 comprovacions anteriors, 43 del nou HTTP HMAC transversal i 34 del nou runner propietari UC-080). `php -l` sobre els 29 PHP rellevants del subconjunt: **29/29 PASS**. [Evidència JSON i fitxers exactes](../../05-proves-i-evidencies/UC-078/2026-10-27-http-hmac-real-compose-327.json).

Les **40 comprovacions estàtiques** de QA #1288 continuen acreditades en un tall anterior, executades en V8 sobre fonts GitHub; **no són Node natiu executat avui**, ni s'han d'afegir a les 327 assertions PHP. El runner propietari UC-080 afegit posteriorment (91 tests) té evidència al seu propi front i **no s'ha reexecutat en aquest snapshot**.

## 4. Estat, límits i bloquejos

| Porta | Estat al SHA documentat |
| --- | --- |
| Fonts de les tres PR, propietat i SHA reconciliats sense fitxers de runtime competidors | **PASS estàtic / instantània QA** |
| Polítiques PDF-only, propietat UUID, scopes; HMAC real, replay, endpoint real, custòdia i auditoria amb PDO fals | **PASS natiu PHP local 327/327** |
| PHP lint del subconjunt | **PASS 29/29** |
| Suite PHP/Node nativa sobre **checkout privat complet** (inclou els 18 runners originals QA #1288 i mutacions Node) | **NO EXECUTAT** |
| MySQL 8 real, commit/autocommit/concurrència, SSL/config, permisos físics de hosting, HMAC amb credencials d'entorn | **NO EXECUTAT** |
| PDF real amb QR llegit òpticament, notificacions SMTP i AEAT | **NO EXECUTAT** |
| Simulació de crash físic PDF #696 | **AJORNADA EXPRESSAMENT** |

GitHub Actions ha reportat runs fallits amb jobs sense passos executats i logs 404; no són un FAIL reproduït del PHP. Sense MySQL/PDO real o un checkout complet verificable, **NO es declara GO de release, no es fa merge ni es pot afirmar UC-078 completada en entorn**.

**DOCUMENTAT / IMPLEMENTAT EN BRANCA QA / PROVAT LOCALMENT: SÍ. INTEGRAT EN MAIN / VERIFICAT EN HOSTING / DESPLEGAT: NO.**
