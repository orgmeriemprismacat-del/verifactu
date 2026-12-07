# UC-112/44 · Congelació CURS: imports, pagador i àlies immutables abans del TPV

> **NOVA VIGÈNCIA — 17/10/2026:** la PR #1096 incorpora ara la comprovació de rang exacte 1..PHP_INT_MAX i dels tipus `int|string` a `CourseIntentSnapshotValidator` i `CoursePaymentCommercialStager`. **SUPERADA PER** [UC-112/45](45-identificadors-sense-saturacio-2026-10-17.md) només la designació de blobs anteriors com a «actuals» i els comptadors 41/25/5: són proves executades de versions anteriors, **no** PASS de les noves versions. Evidència nova: **60.028 PASS de mètodes PHP exactes**, 22 comprovacions estàtiques; els runners complets actualitzats (49 i 30 exemples), Node de 6 fixtures i suite 32 subprocessos **NO EXECUTATS** en aquests blobs. `main` i entorns inalterats.

> **REVALIDACIÓ DE CONCURRÈNCIA DE BRANQUES · 17/10/2026:** `main@ac3558285aa6c37c4125fd9b18f0358f644b980f` (+57 commits respecte del tall `8b7efc6d...`, 32 paths modificats) no canvia cap dels 13 paths de la PR #1096. El punt principal de regressió dels serveis CURS continua sobre blobs de la branca; **no** es declara implementat en main, ni es realitza rebase/merge. `main` recent incorpora canvis UC-106/107 que continuen en els seus fronts.
>
> **RESULTAT VIGENT · 17/10/2026 (SUPERADA PER aquesta actualització la fotografia de 36 casos inferior):** el validador CURS incorpora també `payment.IDPAG` juntament amb `payment.idpag` com a camps opcionals que, si coexisteixen, han de coincidir amb l'`IDPAG` de la inscripció. Blobs exactes: `CourseIntentSnapshotValidator.php@dc6d5dd9e461c590d6e7907d9e4fce13f62f3a59`, runner `run-uc112-course-frozen-nondiscount-no-db.php@5369b37b4bb8a52cf2e8da8f3d90d0b586e829e9`. **PHP 8.4.24 EXECUTAT: 41/41 casos PASS i 10.100/10.100 cèntims PASS, exit 0.** Preparador comercial sense alteració posterior: **25/25 + 10.100/10.100 PASS**, exit 0, PDO sintètic sense consultes davant entrades denegades. **Node 22.16.0** sobre font exacta `uc112-pre-tpv-frozen-snapshot-contract.cjs@6f3d965ac5d13da1326fe1bb76a139cc8c549407`: `node --check` PASS i `--self-test` **5/5 PASS**. Evidència de SHA i stdout: [2026-10-17-native-41-25-and-node5-verified.json](../../05-proves-i-evidencies/UC-112/2026-10-17-native-41-25-and-node5-verified.json).
>
> **SUPERADA PER aquest resultat:** el recompte de 36/36, el blob de validador `1779d293...` i el Node anterior; se'n conserva l'històric. La suite global de **32 processos** i el Node `probe()` sobre checkout complet romanen **NO EXECUTATS**; les proves d'entorn, DB, banc, AEAT i hosting segueixen ajornades. **PR #1096 DRAFT, cap merge ni deploy; UC-115 PAUSADA / UC-112 global PARCIAL.**


**Data:** 17/10/2026. **Estat:** canvis de codi implementats en PR #1096 **DRAFT, NO MERGED**; dos runners PHP natives **EXECUTATS i PASS** sobre classes completes i fitxers byte-idèntics a GitHub. La UC-112 global continua **PARCIAL / NO-GO d'entorn i places**.

## Governs i baselines

- **main revisat:** `e61fb18b00840cf59219fb6d20077e73304e186c` (després del merge #1077, la recuperació bancària selectiva és integrada a main).
- **Branca propietària d'aquest lot:** `audit/uc112-postmerge-snapshot-closure-20261017`, PR [#1096](https://github.com/orgmeriemprismacat-del/verifactu/pull/1096), sense merge, DDL, dades, flags, SSH, FTP o deploy.
- **Instruccions:** `AGENTS.md`, registre canònic de decisions `registre-decisions.md`, `PROTOCOL-DECISIONS-2026-10-11.md`, `DECISIONS-FRACCIONAMENT-2026-10-11.md`, `DEC-UC112-RENEWAL-2026-10-16-01`.
- **Històric:** UC-112/42 acredita recuperació bancària integrada per #1077; UC-112/43 documenta procedència, ruta i primera correcció dels totals no descomptats. Aquest dossier **SUPERADA PER** les xifres provisionals dels runners de 16/25 casos, però **no** anul·la les decisions ni les limitacions d'entorn.

## Recorregut observat

1. WEB/PAY exigeix confirmació servidor de facturació i preflight de curs abans de preparar Redsys. L'entrada SIF especialitzada rellegeix la inscripció per `IDPAG` amb `LegacyCourseSnapshotRepository`.
2. `RedsysCoursePaymentIntentService` determina saldo pendent de l'operació i contrasta liquidació comercial/fiscal, amb separació de fraccions. `CoursePaymentCommercialStager::stage` congela `PRICE_SNAPSHOT_JSON`, `TAX_SNAPSHOT_JSON`, referències i participants; ara té una defensa pròpia *abans del primer SELECT/INSERT* encara que un consumidor futur oblidi el preflight.
3. `CourseIntentSnapshotValidator::validate` verifica la font CURS, `inscription.IDPAG`, `payment.idpag` quan hi figura, identitat dels camps duplicats `ID/id` i `IDPAG/idpag`, i que `payment.amount/IMPORT/import` siguin monetàriament equivalents quan coexisteixen. Els totals i fraccions no descomptats es validen amb cèntims exactes; el camí de descompte existent es conserva.
4. `RedsysPaymentIntentService` desa el snapshot immutabilitzat i no reutilitza un `DS_ORDER` si divergeixen els termes o hi ha custòdia bancària; callback signat, cua, worker, factura, PDF i outbox són efectes separats. Els controls de recuperació bancària i retirada verified de #1077 no es toquen.

## Codi adaptat i blobs Git de la PR

| Ruta | Blob Git revisat | Estat |
| --- | --- | --- |
| `sif/src/Service/CourseIntentSnapshotValidator.php` | `1779d2936d772c760b6ee8d31d1b9d11695366a2` | **Adaptat, en branca**. Prohibeix incoherències entre `ID`/ `id`, `IDPAG`/ `idpag`, `payment.idpag` i `amount`/ `IMPORT`/ `import`, conservant omissions històriques. |
| `sif/src/Service/CoursePaymentCommercialStager.php` | `9bc2860895bc3f5ec25032a45c29b94073ee4a7c` | **Adaptat, en branca**. Defensa de saldo immutable `0 < rebut <= total - pagat` i font IDPAG/ID coherent **abans de SQL**. |
| `sif/tests/run-uc112-course-frozen-nondiscount-no-db.php` | `3a1ade31de98e7734c61241b76baf95e8a2aa7ea` | **Prova nova en branca i executada**. |
| `sif/tests/run-uc112-course-staging-balance-no-db.php` | `952a0cbacd263329c5e315801af61e7682a76a4e` | **Prova nova en branca i executada**; PDO sintètic registra accés il·lícit abans de rebutjar. |
| `sif/tests/run-uc112-selective-offline.php` | consultable a #1096 | **Adaptat**: 32 subprocessos (12 lint, 14 tests, 6 proves de zones horàries), **no executat complet**. |
| `sif/tests/uc112-pre-tpv-frozen-snapshot-contract.cjs` | consultable a #1096 | **Adaptat**: proves estàtiques read-only, separades de les suites PHP natives. |

No s'ha promocionat directament cap arxiu d'`original/` ni `codi-drive/`. Els seus scripts Redsys antics són material de contrast, no font fiscal executiva. Les quatre peces bancàries de #1077 i el manifest PAY estan **ja consolidats en main**; no s'ha barrejat F-01 #856, F-03 #852 ni GRUP propietari #976.

## Proves locals reals — PHP 8.4.24

S'han reconstruït els **fitxers complets** dels dos serveis i runners, més `DecimalAmount.php`, `SifException.php` i `autoload.php`, amb SHA Git idèntics als de la branca; *no* són còpies simplificades o fragments de mètodes. S'han executat al contenidor local aïllat, amb dades sintètiques; els fitxers de dependència han coincidit amb els blobs de GitHub.

| Prova | Casos de contracte | Matriu monetària | Sortida | Resultat |
| --- | ---: | ---: | --- | --- |
| `run-uc112-course-frozen-nondiscount-no-db.php` | **36/36** | **10.100/10.100** | exit 0 | **PASS** |
| `run-uc112-course-staging-balance-no-db.php` | **25/25** | **10.100/10.100** | exit 0 | **PASS** |

- `php -l` dels dos serveis, dos runners i les tres dependències: **PASS**.
- PDO sintètic del test de `stage()`: **0 crides a prepare()** en els rebutjos de saldo, IDPAG i àlies.
- Contraprova anterior (blob del validador `a458ba0...`, runner de 27 casos): **19 PASS / 8 FAIL**, exit 1. Amb els guards de propietat actuals desapareixen aquests 8 FAIL; la prova publicada ha crescut a 36 casos.
- Evidència amb els SHA-256 de stdout i SHA Git de tots els fitxers: [2026-10-17-native-two-cur-services-36-25-pass.json](../../05-proves-i-evidencies/UC-112/2026-10-17-native-two-cur-services-36-25-pass.json).
- Inspecció estructural independent sobre fonts GitHub, **40/40 PASS** en 17 fitxers del lot bancari/CURS, però és **revisió estàtica** i no s'ha d'atribuir a la suite Node ni a MySQL.

## Delimitació i bloquejos reals

- La reserva de places i la congelació homogènia de `CAPACITY_SNAPSHOT_JSON` no s'han implementat: els **sis stagers** revisats guarden `capacity_snapshot_json = null`. **UC-115 PAUSADA**; no s'inventa política ni s'activa flag.
- És necessari executar més endavant la suite global de 32 processos sobre checkout complet, però **els dos runners propis CURS sí han estat executats** byte a byte; no s'ha provat positivament el `stage()` persistent real amb un MySQL 8 d'entorn.
- **NO EXECUTAT / ajornat expressament:** concurrència MySQL 8 de dues sessions, Redsys/càrrec bancari, HTTP HMAC integral, worker/CHARGE/F1, documents PDF/QR, SMTP/AEAT, migracions i estat real de DEV/TEST/PRE/PROD. GitHub Actions no funciona i no es fa servir com a gate.
- Exempció E1, multipagador USOC, multireceptor F-01, assumpció escolar F-03, fraccionaments PACK/GRUP i reserva UC-115 mantenen els seus fronts i validacions propis. La nova comprovació d'identitat només implementa el principi ja acordat d'un snapshot comercial coherent.
- Un **codi implementat en PR** no és **integrat a main** ni **desplegat**. No hi ha merge, deploy, activació de flags, diners, factura o canvi d'entorn en aquest tall.

**Conclusió:** s'ha tancat un defecte verificable del snapshot CURS i del preparador comercial, amb regressions PHP natives executades sense l'usuària. **UC-112 global segueix PARCIAL, no GO de places ni d'entorn.**
