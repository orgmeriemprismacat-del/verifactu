# UC-080 — HMAC real, anti-replay i auditoria confirmada (continuació 27/10/2026)

**Estat:** implementació i prova a [PR #1363](https://github.com/orgmeriemprismacat-del/verifactu/pull/1363), **OPEN/DRAFT, no integrat a `main` ni desplegat**. Referència base `main@85f5205795b3e4051810d6a3d2fc499ae1733cfb`.

## Per què calia aquest increment

La regressió anterior `run-uc080-unresolved-attempt-http-no-db.php` exercia el PHP de l'endpoint real sobre HTTP local i el writer `SifAuditEventRepository` real, però **substituïa `InternalApiAuthenticator` i `ConnectionFactory` per dobles de prova**. Els seus 87/87 PASS no demostraven que les capçaleres, el cos, el temps, els rols i la signatura HMAC estiguessin relacionats correctament amb el registre anti-replay.

El nou runner `sif/tests/run-uc080-real-hmac-no-db.php` manté com a **classes de producció reals**:
- `InternalApiAuthenticator.php@23b43d847d8781e746d6571bc7c6f7dc31424ada` (main, no modificat ni copiat d'una altra PR);
- `InternalApiRequestRepository.php@aa0e7fa5eb06cf5733ffa373081449f532b6b586` (fix en #1363);
- `UuidGenerator`, `SifException` i l'autoloader SIF canònics.

Només es simula `PDO/PDOStatement`, amb SQL limitat a l'INSERT autoritzat a `internal_api_request`, sense MySQL ni xarxa. Utilitza clau i secret **totalment sintètics, no reutilitzables en cap entorn**. Aquest runner comprova l'autenticador/claim com a peça real, no un mock que sempre concedeix l'actor.

## Matriu de proves local

`php sif/tests/run-uc080-real-hmac-no-db.php` — **34/34 PASS**, PHP 8.4.24 CLI, blob del runner `d842ca727cd3567c14e62a8d83a0657e5721a7de` idèntic al publicat, amb els serveis anteriors exactes.

- Positiu: signatura HMAC-SHA256 del tuple mètode + ruta + timestamp + request-id + actor + rols normalitzats + SHA-256 dels bytes del cos; identitat autenticada i claim de `REQUEST_ID` únic.
- Negatius: replay del mateix identificador, cos alterat, ruta alterada, clau diferent, rol canviat, actor canviat, UUID de petició invàlid, actor UTF-8 invàlid, rols absents, signatura malformada i timestamp caducat.
- Persistència: `prepare=false`, `execute=false`, transacció preexistent i transacció implícita iniciada després d'INSERT **mai concedeixen identitat**. Duplicat en SQLSTATE `23000` rebutja 409.

**Limitació important:** la verificació HMAC és real però es crida directament des del PHP de prova, no des d'una petició HTTP end-to-end amb MySQL. La regressió HTTP separada continua simulant autenticació; els dos resultats **no** s'han de sumar com si fossin una sola integració HTTP/MySQL.

## Correcció de la prova de rollback

La versió anterior de `sif/tests/run-uc080-unresolved-attempt-http-no-db.php@26bf2194cceb114ac58d0f33865aec56cfca0436` feia un `INSERT` de prova a un fitxer JSON i el **comptava com a persistent fins i tot quan simulava que la transacció era implícita i reversible**. Això era un error de fidelitat del test, no una fallada observada a MySQL.

S'ha substituït pel blob `d3d4b1db863a7ddb514441001dcf58628bb19a3d`: quan la fixture indica una transacció implícita, `execute=true` és provisional però **no** es publica cap fila com a confirmada, i la resposta 503 es comprova sense inventar auditoria durable. Runner reexecutat amb **87/87 PASS, 0 FAIL**.

## Resultat conjunt d'aquesta continuació (no recompte d'E2E)

| Runner sense BD real | Comprovacions reexecutades |
| --- | ---: |
| `run-uc080-real-hmac-no-db.php` | **34/34 PASS** |
| `run-uc080-unresolved-attempt-http-no-db.php` (HTTP 127.0.0.1, autenticador simulat) | **87/87 PASS** |
| `run-uc080-document-access-no-db.php` | **17/17 PASS** |
| `run-uc080-hmac-claim-no-db.php` | **19/19 PASS** |
| `run-uc080-http-errors-no-db.php` | **15/15 PASS** |
| **Total d'asserts locals, en cinc suites separades** | **172 PASS / 0 FAIL** |

`php -l` també PASS sobre els nous scripts i les fonts PHP necessàries. Els resultats s'han obtingut en un **subconjunt local de fitxers del repositori amb hashes de blob Git contrastats**, no sobre un clon complet ni amb credencials del hosting.

## Propietat, decisions i pendents

S'aplica la decisió acordada [DEC-UC080-AUDITORIA-SENSE-FACTURA-2026-10-27-01](../../../00-control/01-governanca/DEC-UC080-AUDITORIA-SENSE-FACTURA-2026-10-27-01.md) ja registrada en la PR: `sif_audit_event` per denegacions sense factura, cap UUID fiscal inventat i cap confiança en identitat anterior a HMAC. Aquest increment **no altera el protocol ni les regles de seguretat canòniques**, sinó que n'afegeix proves.

**PR #1362 de UC-078** continua propietària de l'autorització PDF-only, correspondència factura/document i scopes. **No es fusiona ni es presumeix integrada**. Tampoc es dupliquen els canvis a `InternalApiAuthenticator` de les PR UC-069 encara obertes. El punt d'accés extern per alumne, receptor d'empresa i representant manté requeriments propis d'identitat i autorització: no s'obre ni s'activa un endpoint nou.

**NO EXECUTAT:** prova HMAC+PDO MySQL a HTTP real, concurrència de claims amb lock real, ACL d'empresa/grup, navegadors i entorn PAY-DEV/TEST. La CI de GitHub encara s'ha de comprovar per passos reals; un run amb `steps=[]` no executa PHP. Crash físic del PDF #696 expressament ajornat. Cap merge, FTP, DDL, migració, flag, AEAT o SMTP.
