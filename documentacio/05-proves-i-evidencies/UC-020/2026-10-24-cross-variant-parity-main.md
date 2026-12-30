# Evidència UC-020/020a/b/c/d — tall main i proves reproduïdes (24/10/2026)

- Baseline GitHub: `main@62755589d449ea8ba2ce49a43f37bf2987e4bd74`.
- Canvis d'aquest lot: **només** un verificador additiu i documentació. Cap codi de #963/#973/#1156/#1162 duplicat ni aplicat.
- Capacitats de prova: PHP CLI **8.4.24**, execució JavaScript amb **V8 i imports Node simulats** dins la revisió de contingut GitHub. **No** és una execució `node` nativa dins el checkout del repositori; **no** és MySQL/HTTP/E2E.

## Comprovació 1 — PHP natiu sobre blobs exactes, AP contra SQL

1. `sif/src/Domain/PrismaStudentDiscountPolicy.php` llegit de main i desat byte per byte: `git hash-object = 23919c1fef8d3241b7a12611864f878bbc67005c`, coincideix amb el blob GitHub.
2. Mateix fitxer de la branca propietària #1162: `git hash-object = a72aceebd29f68f9892ae95603147948897c6713`, coincideix amb el blob GitHub. **No és a main**.
3. `php -l` de tots dos: **PASS**, sense errors de sintaxi.
4. Harness PHP aïllat sobre `PrismaStudentDiscountPolicy::evaluate()` amb set vectors de paritat SQL del frontend WEB; els valors `GENERAT=1`, `GENERAT=2`, `GENERAT=-1`, `GENERAT='false'`, `GENERAT='no'`, `INSC_CURS=NULL + GENERAT=1` i absència normal.

| Vector | Expected SQL WEB | main `23919c1` | #1162 `a72acee` |
| --- | --- | --- | --- |
| `GENERAT=1` | Elegible | PASS | PASS |
| `GENERAT=2` | No | **FAIL (elegible)** | PASS |
| `GENERAT=-1` | No | **FAIL (elegible)** | PASS |
| `GENERAT='false'` | No | **FAIL (elegible)** | PASS |
| `GENERAT='no'` | No | **FAIL (elegible)** | PASS |
| `INSC_CURS=NULL; GENERAT=1` | No | **FAIL (elegible)** | PASS |
| `GENERAT=0` sense altra prova | No | PASS | PASS |

**Total:** main **2 PASS / 5 FAIL**; correcció de #1162 **7 PASS / 0 FAIL**. És prova funcional real de la **policy**, però aïllada; no equival a test `PrismaStudentCourseCheckoutService`, PDO/MySQL ni proves de desplegament. No s'ha escrit cap dada d'entorn.

## Comprovació 2 — verificador cross-variant additiu

Script publicat: `web/tests/uc020_cross_variant_readiness_audit_20261024.cjs` (blob `a89e69ccfafa2a4d07c50be25339725243061b0b`).

- Sintaxi JS via compilació V8 `new Function(source)`: **PASS**.
- Branca `--self-test` amb els imports necessaris simulats: **6/6 PASS** per casos sintètics; prova la classificació de codi bo/mancances, no el PHP.
- Mateix codi del verificador sobre 10 fonts canòniques **obtingudes per SHA exactes** de GitHub `main`, simulant exclusivament `node:fs` i `node:path` amb el contingut llegit. Resultat: **5 PASS / 3 BLOCK**, `source_gate=NO_GO`, `environment_gate=NO_EXECUTAT`.

| Comprovació | Resultat | Deute/propietat |
| --- | --- | --- |
| Paritat AP `GENERAT=1` / NULL WEB↔SIF | **BLOCK** | #1162 |
| Document no enviat per GET en preview | **BLOCK** | #963 |
| Rutes UC-020b de WEB/SIF/Secretaria integrades | **BLOCK** | #973 |
| P05 protegit com a via UC019, no writer documental genèric | PASS | main |
| Preview de codi personal per POST privat | PASS | main |
| Claim acadèmic + doble snapshot vinculats | PASS (estàtic) | #1097 |
| Lector fiscal SIF de prova composta | PASS (estàtic) | #1097 |
| Flags de plantilles DEV inicialment OFF | PASS (només plantilles) | main |

**Aquesta inspecció no executa Node amb `fs` real al checkout.** El comandament natiu `node web/tests/uc020_cross_variant_readiness_audit_20261024.cjs --self-test` queda **NO EXECUTAT EN CHECKOUT** fins que es disposi de la còpia materialitzada del repositori.

## Pendents expressament no executats

PHP/JS suites completes del checkout i CI efectiva; tests MySQL 8/InnoDB i dues sessions amb un schema **destructiu disposable**; HTTP/CSRF/modal/frontend, SOAP Carnet Jove extern, SMTP, Redsys sandbox/KO/recovery, PAY/SIF, factura, PDF/QR/AEAT, migracions i flags efectius en DEV/PRE/PROD.

**Resultat d'aquest lot:** proves reproduïdes i defecte atribuït sense duplicació; documentació/verificador en branca. Sense merge, FTP, DDL, dades productives, activació ni desplegament.
