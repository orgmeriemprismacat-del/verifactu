# UC-080 — Consultes SQL documentals fail-closed, sense 404 ni ACL ficticis

**Data:** 27/10/2026. **Tall de `main`:** `85f5205795b3e4051810d6a3d2fc499ae1733cfb`. **Branca de treball:** `audit/uc080-access-failclosed-20261027` ([PR #1363](https://github.com/orgmeriemprismacat-del/verifactu/pull/1363), DRAFT). **No està integrat a main ni desplegat.**

## Defectes i reproducció abans de corregir

**A. Consulta de metadades documentals:** `DocumentAccessRepository.php@e9e958148620bfd04ac9ddbdb8b4c84b98ddbd8c` utilitzava `$stmt = prepare(...); $stmt->execute(...); fetch(...)` sense comprovar els retorns. Una fallada `prepare=false` provocava un `Error` PHP en lloc d'un error tipificat 503. Una fallada `execute=false` podia ser tractada com una absència o consultar un resultat no vàlid, perquè la comprovació no existia.

**Prova de baseline:** sobre el blob exacte de main i `Uc080FakePDO/Statement`, `prepare=false` → **FAIL esperat / exit 255** per crida a `execute()` sobre `false`. Aïllant el cas `execute=false`, la prova esperava 503 però no es rebutjava (**FAIL esperat / exit 255**). El double pot retornar una fila antiga expressament per demostrar el risc de no verificar `execute`; **no afirmem que MySQL real torni files antigues**.

**B. Control de factura i relacions:** el servei de descàrrega carregava `InvoiceReadRepository::findByUuid()/findRelations()`, que assumeixen SQL exitós. Amb PDO en mode silenciós una falla del SELECT podria ser confosa amb factura absent (fals 403) o conjunt de relacions buit. La versió anterior del servei `InvoiceDocumentAccessService.php@bb7b6d220841dfe3f349304e77dba3832124927f` no impedia `PDO::ERRMODE_SILENT`; una prova amb aquest blob falla com a baseline (no rebutja 503).

## Implementació publicada en branca

- `sif/src/Repository/DocumentAccessRepository.php@45ffbc09e0d3c5e518c1aa51fa06996f7fbc1834`: exigir `prepare !== false` i `execute([...]) === true` abans de fer `fetch`. Si SQL falla, llança `SifException::unavailable('Document lookup failed')`, **503**. Si SQL és correcte i no hi ha cap document, manté **404** via `InvoiceDocumentAccessService`. Ni permisos ni SQL de la consulta no canvien.
- `sif/src/Service/InvoiceDocumentAccessService.php@f3f1336b53dc20e07c6dce94b9486878f5b4deba`: exigeix `PDO::ATTR_ERRMODE === PDO::ERRMODE_EXCEPTION` abans de consultar el document, factura i relacions, perquè el lector compartit d'`InvoiceReadRepository` tingui semàntica d'error fiable. Conserva els guards pre/post `inTransaction()` que impedeixen lliurar bytes amb un journal reversible.
- `sif/tests/run-uc080-document-access-no-db.php@930169dc8ce0b6c29b33d7a7baeaee72bac1a394`: regressió directa amb PDO fake per a `prepare=false`, `execute=false`, PDO silenciós, 404 real i absència d'auditoria fiscal fabricada.
- `.github/workflows/uc080-document-access.yml@562eacd20f6deca9a23e016c488405c216050393`: afegit `php -l` al lector documental; el workflow ja incloïa el runner.

**Scope:** no s'ha reescrit `InvoiceReadRepository` perquè és un lector compartit per moltes UC. En lloc d'introduir canvis potencialment competidors a tots els seus mètodes, la frontera UC-080 exigeix PDO estricte abans de cridar-lo. `ConnectionFactory::make()` ja estableix `ERRMODE_EXCEPTION` a les connexions normals. El `SifAuditEventRepository` manté el guard additiu implementat a la mateixa PR.

## Resultats reexecutats amb PHP 8.4.24

| Runner executat en subconjunt Git exacte | PASS | FAIL |
| --- | ---: | ---: |
| `run-uc080-document-access-no-db.php` | **23** | 0 |
| `run-uc080-hmac-claim-no-db.php` | 19 | 0 |
| `run-uc080-http-errors-no-db.php` | 15 | 0 |
| `run-uc080-real-hmac-no-db.php` | 34 | 0 |
| `run-uc080-sif-audit-writer-no-db.php` | 22 | 0 |
| `run-uc080-signed-denial-http-no-db.php` | 91 | 0 |
| `run-uc080-unresolved-attempt-http-no-db.php` | 87 | 0 |
| **TOTAL de set suites locals separades** | **291** | **0** |

**Lint:** 25/25 fitxers PHP del subconjunt local verificador, PASS. Els 3 blobs PHP editats i les seves còpies locals tenen SHA de Git idèntics: `45ffbc09`, `f3f1336b`, `930169dc`. [Evidència amb comparació baseline vs fix i SHA](../../05-proves-i-evidencies/UC-080/2026-10-27-silent-document-lookup-and-strict-pdo.json).

**Limitacions:** el subconjunt local substitueix només els dos mètodes necessaris d'`InvoiceReadRepository` per a una prova fake PDO; **no és** un checkout complet ni una execució MySQL/SQLite real. Els tests HTTP són locals a `127.0.0.1`, no sobre el hosting. No declarar MySQL, rollback físic, QR òptic, navegador o CI com a PASS si no s'han executat.

## Compatibilitat revalidada amb la política UC-078 actual (sense integrar-la)

La PR #1362 ha avançat mentre es treballava aquest lot. S'ha llegit al HEAD `690a33ea313c9cb64645524cfaa2aabf298b6ce6` i s'ha extret el blob exacte de política PDF-only/UUID/projecció `ResolvedDocumentAuthorizationPolicy.php@4044d82d5f908e7110de404be353c1b9c7ea6cdc`. Superposat **només en una còpia temporal local** al lector/servei UC-080 actual: `run-uc080-document-access-no-db.php` **23/23 PASS**; després restaurat el blob de política de `main@6a98804ccda22444475253631369e042809510ea`, SHA verificat. **No s'ha modificat cap de les dues branques per aquesta prova ni s'ha fet un checkout Git combinat**. Aquests 23 controls de compatibilitat són addicionals i no se sumen als 291 PASS de les set suites originals.

## Fonts, propietat i pendents

El lector de documents i servei estan editats **només a PR #1363**, no a main. S'han revalidat les PR obertes directament relacionades (UC-078 #1362, QA #1288, UC-049 #1188 i integracions UC-069) sense solapament de fitxers amb aquests dos canvis. El contracte aprovat `DEC-UC080-AUDITORIA-SENSE-FACTURA-2026-10-27-01` continua vigent: les denegacions sense UUID real s'enregistren a `sif_audit_event` on SQL és possible, no a cap factura inventada. **No es modifica la decisió fiscal de format** `DEC-UC078-FORMATS-2026-10-16-01`, que pertany a [#1362](https://github.com/orgmeriemprismacat-del/verifactu/pull/1362) encara DRAFT.

**Pendent posterior a autorització:** checkout complet, MySQL 8 i PDO exception mode, actor/claims signats i ACL reals, integració #1362, fitxers PDF/QR i permís de custòdia, front de portals externs, així com regressió dels consumidors compartits després de fusionar. Les proves de crash físic #696 continuen ajornades. No s'ha fet merge, FTP, desplegament, activació de flags, DDL/migracions, correu SMTP ni registre AEAT.

**Estats independents:** DOCUMENTAT/IMPLEMENTAT: sí, a la PR; PROVAT: 291 PASS locals sense BD real; VERIFICAT EN ENTORN/DESPLEGAT: **NO**.
