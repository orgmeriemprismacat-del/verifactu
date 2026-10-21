# UC-044 · Continuació: PHP V2 real, UUID SIF heretat i recuperació aïllada (21/10/2026)

> **Vista vigent d'aquest lot, després del dossier 05.** Només modifica el mantenidor documental `WEB.fact_rels` i les proves de la PR propietària [#930](https://github.com/orgmeriemprismacat-del/verifactu/pull/930). **SUPERADA PER aquesta addenda** l'afirmació de 05 que cap PHP de política V2 s'ha executat: ara hi ha 11 PASS PHP natius sobre bytes Git exactes. El recompte històric 9/9 resta com a evidència del seu SHA; no substitueix els 43 casos del store pendents.

## 1. SHA, abast i governança

- Repositori: `orgmeriemprismacat-del/verifactu`. Branca propietària: `audit/uc044-fact-rels-readonly-20261015`, PR #930 **OPEN/DRAFT**.
- `main` revisat: `bf492db536817dd200d075a8308df656cd75fb84`. Merge base històric de #930: `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`. Aquesta branca **no** és el main actual.
- Governança: `AGENTS.md` main blob `8ece6077a291e927a528219a3fc70a4564fadaef`, protocol `DEC-GOV-2026-10-11-01` a `00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md` blob `cbaed7b42c4f4134b3d9ecce75b8af2ecc1c63da`. Contracte de grup↔document WEB blob `70acd2c83f01c71502e7bf79c6e4b9082e73fef8`; no modifica la semàntica fiscal ni autoritza un nou flux.
- Dependències intactes entre l'ancestre de #930 i main: `InvoiceReadRepository`, `WebSifInvoiceBridgePlanner`, `WebInvoiceRelationWriter`, `SifDatabaseCredentialBoundary`, `SifInternalIncidentClient`, ACL intranet i repositoris d'auditoria. `InvoiceRepository` i `InternalApiAuthenticator` han avançat en main: **no s'han sobreescrit**. #838 MERGED; #946, #997, #918 i #992 segueixen en branca; #876 CLOSED no merged al tall. Cap implementació competidora.
- No es modifiquen `original/`, `codi-drive/`, escriptura fiscal, fons, AEAT, documents, notificacions, decisions aprovades, secrets ni dades reals.

## 2. Correcció real reproduïda: UUID de factura llegida en majúscules

La política anterior `FactRelationMaintenancePolicy::plan` cridava `self::uuid($invoice['UUID_FACTURA'])` directament. A la BD SIF, l'identificador d'un document llegat pot arribar amb lletres hexadecimals en majúscules; `MARK_REVIEW` llavors retornava `UC044_UUID_INVALID` (422), tot i que la consulta WEB i el writer estan preparats per a UUID hexadecimals normalitzats. **Reproducció sintètica amb la classe PHP exacta anterior:** `ERROR UC044_UUID_INVALID status 422`, sense cap MySQL real.

**Solució a #930:** commit `117dde7837e87c9b33f8bdd0a8420e4946fc5e38`. Es normalitza a minúscules la *identitat persistent SIF de confiança* abans de la validació estricta; la relació `RECTIFICATIVA` de la mateixa factura es compara després de normalitzar. No relaxa `FactRelationMaintenancePolicy::uuid` per a entrades del client ni canvia el contracte de mapping. Si falta o és invàlida la UUID, continua fallant tancat. `MARK_REVIEW` conserva la quarantena fins i tot amb dades d'origen incompletes; `VERIFY_LINK` i `REPAIR_GROUP` segueixen exigint font/línia/àmbit SIF demostrats.

Regressions: commit `83660d49202f305dfbce9f170f90dbc4da4c9fd8`, dos casos al runner de política:
- `uppercase_legacy_sif_document_can_be_quarantined`
- `uppercase_rectification_direct_link_is_recognized`

La reproducció amb el nou blob retorna `MARK_REVIEW_OK`. **No hi ha afirmació que la BD real contingui UUID amb majúscules**: és una garantia de compatibilitat de lectura.

## 3. Recuperació de navegador per actor *i* destinació PAY

Abans, `sessionStorage` utilitzava només `sha256(actor_id)` com a prefix de la comanda pendent; si una mateixa intranet canvia de destinació PAY de manera controlada, podia reutilitzar al navegador una ordre corresponent a un altre entorn.

Ara `SifFactRelationAccess::storageScopeHash` calcula un digest SHA-256 de l'actor autenticat, l'entorn servidor `SIF_ENV`/`PRISMA_ENV` i el `SIF_UC044_API_URL` privat (commits `6b9569e47769700c2b742dd8260a0486a028be7f`, `7e2ffc2044dcda39048a1210e71f4db7896e2f1b`, `fa5754b4bd8a1baedd68c8f6c10df5b3577b6bcd`). **Només el hash arriba a HTML**, no els valors de configuració. La signatura/allowlist d'entorn HMAC canònica continua sent la frontera real del servidor. Test nou `pending_storage_isolated_by_actor_environment_and_api_url`, commit `a05fded042b971fe8e86081c5ab70283cb23e304`.

**Compatibilitat operativa:** aquest canvi crea una clau de navegador diferent de l'anterior. No es recuperen automàticament comandes pendents amb la clau V1 no particionada, perquè fer-ho podria barrejar entorns. Abans d'una eventual activació cal comprovar si hi hagué intents V1 activats manualment i drenar-los amb procediment segur. Sense prova de l'estat físic, no declarar absència d'intents pendents.

## 4. Evidència nova, distingint execució i inspecció

[Evidència detallada — PHP V2 natiu i V8](../../05-proves-i-evidencies/UC-044/2026-10-21-policy-v2-php-11-pass-storage-scope.log) i [ACL PHP nativa 12 PASS](../../05-proves-i-evidencies/UC-044/2026-10-21-intranet-access-php-12-pass.log).

| Prova | Estat real |
|---|---|
| `run-uc044-policy-smoke-no-db.php` amb política V2 + planner + excepció + autoload, **5 blobs Git exactes reconstruïts/contrastats** | **11 PASS / 0 FAIL, PHP 8.4.24 CLI, exit 0**. No MySQL/HTTP. |
| `php -l` dels 5 fitxers de política/runner i `SifFactRelationAccess.php` | **6 PASS**, sense errors de sintaxi. |
| Probe PHP nativa de `storageScopeHash` amb classe Git exacta | **PASS**: actor, entorn i URL separen hash; mateixa configuració produeix mateixa clau. No és el runner ACL complet. |
| `intranet/tests/uc044-ui-state.test.cjs` sobre JS i pàgina de #930 | **10 PASS / 0 FAIL V8**, amb simulació de DOM/fetch; no navegador HTTP. |
| `sif/tests/run-uc044-maintenance-no-db.php` (43 casos del store/PDO simulat, al dossier 05) | **NO EXECUTAT** en aquesta continuació. |
| `intranet/tests/uc044-access.php` amb sis fitxers PHP exactes (ACL acadèmica simulada pel runner) | **12 PASS / 0 FAIL (PHP 8.4.24 CLI)**. Inclou rols, CSRF, Same Origin, endpoint intern i scope de reintents; no HTTP/BD reals. |
| Lint del conjunt PHP/JS de la PR, `GitHub Actions`, MySQL, GRANT, triggers, concurrència, sessions, HTTP/HMAC/CSRF, browser, PRE/PROD | **NO ACREDITAT** per aquesta evidència, en espera de runner/entorn. |
| Redsys, PDF, AEAT, SMTP, FTP, migracions, flags, dades reals | **NO EXECUTAT**, fora d'aquest mandat. |

## 5. Estat del codi i separació del GO

Per a l'abast **manteniment documental WEB**, es conserva l'orquestració ja codificada: GET intranet → proxy autenticat → API signada → validació SIF/WEB → intent PREPARED → UPDATE acotat amb rebut WEB immutable → finalització auditada SIF → recuperació idempotent sense escriptures fiscals. No s'han identificat després d'aquesta correcció altres fitxers executables propietat d'UC-044 pendents de promoció; els fronts històrics, econòmics i d'emissió queden als seus UC/PR.

**IMPLEMENTAT EN BRANCA** només acredita els fitxers versionats. **PROVAT:** 11 casos de política PHP, 12 casos d'ACL PHP, 10 V8 UI i el probe natiu de scope; no el store complet. **INTEGRAT A MAIN, E2E, ENTORN, DESPLEGAT:** no. La PR #930 ha de continuar DRAFT/NO-GO operatiu fins a l'acceptació separada. Sense merge, FTP, SQL/GRANT, desplegament ni flags.

## 6. Composició publicada sobre `main` sense merge (21/10)

- **Candidata neta:** [`audit/uc044-main-candidate-20261021-bf492db5`](https://github.com/orgmeriemprismacat-del/verifactu/tree/audit/uc044-main-candidate-20261021-bf492db5), commit `7151342cc59f87c4cf4305cf7dd478b14e01b9f9`.
- **Pare únic (no merge):** `main@bf492db536817dd200d075a8308df656cd75fb84`, tree base `9f7c6334efd4333a85a6609c079bf03ae44d2af4`.
- **Procedència:** 36 blobs exactes dels 36 fitxers propis de `#930@a8d6ad17fd0345926a5ddf82e7d70ded8c5021f9`. Comprovacions de trees Git: 36/36 blobs trobats; 0 paths que col·lideixin amb `main`; 0 sobreescriptures d'altres fronts. Comparació publicada: **1 ahead / 0 behind** del main fixat, els 36 paths en estat `added`.
- **Conservació de millores externes:** el commit de composició té només `main` com a pare; `InvoiceRepository` i `InternalApiAuthenticator` actuals provenen de main, no de versions històriques de la PR.
- **No és un merge:** ni main ni la branca propietària #930 s'han reescrit o fusionat. Aquesta és una fotografia additiva per a revisió de codi sobre `main` fixat. Si `main` torna a avançar, cal comparar de nou abans de qualsevol integració autoritzada.

## 7. Verificació nativa addicional — frontera intranet

Amb els **6 blobs Git exactes** del control intranet i les dependències (llistats al [log 12/12](../../05-proves-i-evidencies/UC-044/2026-10-21-intranet-access-php-12-pass.log)), s'ha executat `php intranet/tests/uc044-access.php`: **12 PASS / 0 FAIL**, més `php -l` dels sis fitxers, tots PASS. S'han exercitat permisos de consulta i edició independents, refresc de rols, denegacions, CSRF, Same Origin, selecció d'endpoint intern i scope de reintent per actor/entorn/destinació. El runner només dobla la consulta ACL acadèmica; no ha enviat peticions HTTP ni accedit a bases de dades. **SUPERADA PER aquest resultat** la casella anterior de `uc044-access.php` no executada; es conserva l'històric del tall anterior.
