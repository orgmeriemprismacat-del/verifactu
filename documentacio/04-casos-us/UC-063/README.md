# UC-063 — Crear intenció Redsys des de l'ecommerce

## Dossier documental canònic — revisió del 29/10/2026

**Estat del paquet:** DOCUMENTACIÓ PREPARADA EN PR #1411, **NO INTEGRADA a `main`**. SHA de codi auditat: `6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. El nucli de creació d'intencions és a main; les proves d'entorn i la integració de les UC dependents són un estat separat, **no** són PASS.

1. **[27 · Fitxa funcional, auditoria, traçabilitat i set diagrames UML vigents](27-auditoria-documental-uml-sif-2026-10-29.md)** — funció, actors, fluxos, alternatives, errors, dependències, estat documental i decisions de compliment indirecte.
2. **[28 · Contractes tècnics, API, BD, estats i recuperació](28-contractes-tecnics-estats-i-dades-2026-10-29.md)** — components, rutes, 4xx/5xx, controls de seguretat, SQL/migracions i transaccions.
3. **[29 · Matriu T01–T20, evidències i pla de QA](29-matriu-acceptacio-tracabilitat-2026-10-29.md)** — requisit → document/diagrama → codi → prova → estat, sense atribuir execució nova al main auditat.

**Prevalença:** per llegir l'estat verificat d'octubre 29, utilitzar aquests tres documents. `01-fitxa-inventari-tracabilitat.md`, `02-uml-actual-final.md` i `03-proves-i-riscos.md` conserven el tall **històric del 09/10**, amb avís `SUPERADA PARCIALMENT`; els dossiers datats 12–26 i les evidències antigues preserven procedència, no substitueixen la matriu vigent. Reutilitzar la documentació fiscal i d'arquitectura global, sense duplicar-la per UC.

**Tancament documental:** 15/15 apartats funcionals tenen especificació i traçabilitat escrita; 7/7 diagrames seleccionats estan versionats en la PR. No equival a 15 tests PASS ni a certificació fiscal, renderitzat automatitzat, MySQL E2E, deploy o GO. **Fusió només després de revisió**, no automàtica.

## Estat canònic postmerge · 18/10/2026

**CODI INTEGRAT A `main`; VERIFICACIÓ FINAL D'ENTORN PENDENT; NO DESPLEGAT ACREDITAT.** La [PR #1151](https://github.com/orgmeriemprismacat-del/verifactu/pull/1151) s'ha fusionat expressament autoritzada mitjançant squash al commit [`69f3696fcd0de263e0c15e0880e0a80e51eb2ca5`](https://github.com/orgmeriemprismacat-del/verifactu/commit/69f3696fcd0de263e0c15e0880e0a80e51eb2ca5). Arbre Git final `6a345c22d9ba8ac7419bc8ad3e4d9618403afe35` **idèntic** a l'arbre de la candidatura `7786c7155cefc250c3f8da209e78a45e16e80b28`: 68 blobs dels fronts #852 (41), #996 (10), #1093 (16), #955 (1) i 1 dossier de composició. Les PR d'origen no s'han fusionat individualment, encara que el seu codi està incorporat via #1151.

**Entrades i efectes del circuit:** WEB confirma l'autorització, el pagament pendent i les dades fiscals; el client HMAC prepara una intenció CURS/USOC; l'API `/api/redsys/course-intent.php` acota cos i valida actor/`IDPAG`; el servei comú conserva `DS_ORDER` literal i un snapshot idempotent a `redsys_payment_intent`. El callback signat, el journal, la cua, el worker i la conciliació posterior continuen sota UC-003/051/052; el retorn privat consulta `/api/redsys/course-status.php`. **Cap creació d'intenció significa per si mateixa CHARGE, factura, document, notificació ni inscripció nova.**

**Resultats segregats:** 
- **PASS estructural:** 69 rutes exactes, cap solapament, cap canvi a `original/` o `codi-drive/`, blobs propietaris i lector `RedsysCoursePaymentStatusService@9382c59182d32a516ba325e37f96e893ac961d36` preservats.
- **CI sense proves observables:** la PR i el commit integrat generen `failure` en diversos workflows; els jobs mostrejats tenen `steps=[]` i `runner_name=""`, sense diagnòstic PHP. Exemples: runs `39081743184` (UC-063, tres jobs), `39081743178` (parser genèric) i `39081794423` (SIF MySQL). No equival a FAIL funcional ni a PASS.
- **NO EXECUTAT sobre l'arbre fusionat:** lint PHP complet, 22 casos pre-SQL i suites natives integrades. **Expressament ajornat:** MySQL 8, concurrència real, sandbox Redsys/HMAC, E2E, SMTP, PDF/QR, AEAT, hosting i dades.
- **NO AUTORITZAT/NO FET:** FTP, desplegament, DDL, execució de migracions, canvi de flags o pagaments reals. Incloure scripts SQL versionats a main **no** implica que s'hagin aplicat.
- #976 (UC-016 GRUP) segueix una PR independent no fusionada; el seu lector d'estat té el blob `9382c591...` preservat, però el seu circuit complet continua sota el front propietari.

**SUPERADA PER AQUESTA SECCIÓ, només respecte de l'estat d'integració:** qualsevol capçalera històrica d'aquest README que descriu #852/#996/#1093/#955 com a codi exclusivament en branques. Els SHA, incidències, proves històriques i els límits ambientals es conserven literalment més avall.

---


> **ÍNDEX ACTUALITZAT · 18/10/2026 · TALL `main@bdc13ab8cb4e44711b4cda63e5d4a1a9d74cb653`.** **#852 RECONCILIADA EN BRANCA:** HEAD `4b14f7a7c016f7e52ac2d64016604b11a07f6e65`, 1 commit ahead/0 behind al tall, `mergeable=true`, encara DRAFT i **NO integrada a main**. Auditoria de 51 fitxers: 30 exclusius, 8 idèntics, 11 PHP adaptats sobre main i 2 evidències/tests UC-069 de main preservats (delta final 41 fitxers). Es mantenen `RedsysPaymentIntentService::dsOrder/optionalPositiveInt` estrictes, journal/replay/expiry i guards d'assumpció F-03, sense arrossegar els serveis fiscalment obsolets de la branca. Proves PHP 22+41 casos versionades però **NO EXECUTADES sobre el HEAD nou**: CI `39079862367` i `39079862449` (0 steps, sense runner); revisió de mètodes i blobs **PASS estàtic**, no PHP/E2E. #1093 API/preflight **HEAD `346de7a75d818c5999e2097a3442d1f1d7985c1a`** i #996 parser CURS **HEAD `ad00255b382b47468746385e26e1f59923e79ceb`**, totes dues reconciliades sobre el mateix main, **sense merge**. #976 continua essent un front propietari diferent de GRUP i ha de preservar aquests guards quan es reconcilïi. Aquest encapçalament **SUPERA NOMÉS ELS SHA/ESTATS de capçaleres anteriors**, conserva històric literal i NO-GO, proves MySQL/Redsys/SMTP/PDF/AEAT/hosting ajornades. Cap migració, flag, FTP ni desplegament.
 

> **RECONCILIACIÓ COMPLEMENTÀRIA · 18/10/2026.** Aquesta PR documental s'ha recalculat selectivament sobre `main@6d7e5b1195bd6b6c7a79166f973bcdd3b176fec6`, preservant íntegrament el README anterior en `archive/uc063-955-pre-main-sync-2a1550e-20261018`. Codi #1093 actualitzat al mateix main: `0e4812558d4fb4a16263f097a459a379c584b81b` (16 fitxers, 1 ahead/0 behind al tall), branca històrica `archive/uc063-1093-pre-main-sync-87da240-20261018`; **no integrat**. Parser CURS #996 al mateix main: `c27bf32ce9eff0862ed05e567d0126f7d953caa6`, no integrat. Parser genèric #852 segueix DRAFT i sense conciliació global F-03/UC-069/112; nou runner pre-SQL 22 casos escrit i connectat, lint PASS de blob exacte, execució completa NO EXECUTADA per CI sense runner. Aquest estat **SUPERa únicament** les capçaleres anteriors quant als SHA de base; la traça històrica, NO-GO, l'ajornament MySQL/TPV/E2E, la prohibició de merge/DDL/flags/desplegament es conserven.


> **Continuació 18/10/2026 · dependència #852, sense merge:** parser genèric estricte `RedsysPaymentIntentService.php@1d252956b00a59e2f81a67a6ca8bd25ae4737722` continua propietat de #852, **no present a main**. El runner existent de 41 casos de parsers s'ha complementat amb `sif/tests/run-uc063-generic-create-pre-sql-no-db.php@286d895dc5835982c1ed517495ed9dc5a8532072` (**22 casos preparats de classe completa**, rebutjar 422 abans de qualsevol PDO). Workflow `uc112-generic-null-expiry.yml@f418295484c4fba71f1e2430209dce0babedc6c9` connectat. PHP 8.4.24 `php -l` sobre el blob exacte: **PASS**. Execució dels 22 casos **NO EXECUTADA**: Actions run `39077964720`, PHP 8.2 i 8.4 sense runner ni passos. Doc propietari actualitzat a #852 commit `588fbbf7f7950a873e2e057a037c3fbab932d797`. **#852 no es pot rebasar en bloc** sense reconciliar els serveis F-03/UC-069/112 divergents i els camps SQL additius; cap codi duplicat ni GO d'entorn. Això amplia la cobertura escrita, no substitueix cap prova MySQL/TPV ajornada.


> **Reconciliació selectiva del 18/10/2026 — tall `main@3c5a869d487c6e66fc980ccf50a9700239af5a7f`.** Documentació propietària #955 actualitzada sobre el main vigent preservant tot l'històric literal. La PR de codi #1093 s'ha reconciliat selectivament amb el mateix main al commit `87da240e5544f6c8e9bd6bdeb46a034f6b860ecd` (16 fitxers propis; cap merge a main). La branca anterior de #1093 resta preservada a `archive/uc063-1093-pre-main-reconcile-7a57f8b-20261018`; la versió anterior d'aquest README resta a `archive/uc063-955-before-main-sync-3f24a5f-20261018`. Els cinc commits nous de main afecten UC-003/UC-106 i no solapen els deltes propis UC-063. Correccions de parsers #852 (genèric) i #996 (CURS) **encara en branques propietàries**; #976 (GRUP) pendent de reconciliació sense revertir el lector d'estat de #1019. **No hi ha autorització ni execució de merge, migracions, activació de flags, FTP o desplegament.** Les comprovacions de comparació i presència d'invariants són revisió estàtica; PHP complet, MySQL 8, TPV, worker/E2E i hosting continuen **NO EXECUTATS EN AQUEST TALL**, i s'han de verificar conjuntament més endavant. Aquest encapçalament **SUPERA NOMÉS L'ESTAT DE BASE I INTEGRACIÓ** de les notes anteriors, no el seu historial ni proves per SHA.


> **Actualització de tall, 18/10/2026:** mentre es preparava aquesta revisió, `main` avançà a `8d22428c69ede6741a7ce582ea337619f1e5ade6` (un commit respecte del tall inicial). El delta integrat és de la dependència UC-003: `sif/src/Repository/RedsysNotificationRepository.php` incorpora `DS_ORDER = ? AND BINARY DS_ORDER = BINARY ?` per a la cerca/recuperació 1062 de notificació, amb runner i documentació propis (4 fitxers). **No toca cap dels 16 paths de #1093 ni el README de #955.** Comparació verificada: #1093, 1 ahead/1 behind, i #955, 2 ahead/1 behind abans d'aquesta nota; els canvis són de paths disjunts, però les PR continuen sense merge. La prova 11/11 PASS d'UC-003 consta a la seva evidència original, **no s'ha reexecutat aquí**. El nou `main` no converteix els deltes de #1093/#852/#996 en codi integrat.

## Contrast canònic addicional · 18/10/2026 (main fixat)

**Revisió específica de fitxers i recorregut:** `main@dcc8e9ebe39fe9284de4cdaab741a9121389e89f`, `#1093@7a57f8b6782fd44978035bdae40f77a7661edd43` i `#955@ad4cfceaa3996a25e40794f01bd9fca52eb949df`. És una relectura additiva; **no implica cap merge, DDL, activació, desplegament ni validació d'entorn**. No substitueix els resultats històrics dels altres SHA.

### Procedència real: WEB canònic versus codi-drive i original

Les afirmacions de les fitxes/diagrames del 09/10 que deien que el client CURS només existia a `codi-drive/` **estan SUPERADES PER aquesta relectura de main**. No es pot promocionar la còpia antiga per damunt de la versió actual:

| Funció / font de contrast | Destí canònic i blob a main | Classificació / decisió |
| --- | --- | --- |
| Client signat CURS `codi-drive/pay-prisma-cat-canvis-verifactu/SifRedsysCourseIntentClient.php` (`81b6a19c...`) | `web/SifRedsysCourseIntentClient.php` (`5d448ab6b97cc2a29b5bbb4fba683176072099b6`) | **ADAPTAT / JA CONSOLIDAT**. La versió WEB incorpora comparació literal de `DS_ORDER`, `IDPAG`, `EUR`, import i terminal; preservar-la. |
| Pantalla `codi-drive/.../pagina_efectuar_pagament_automatic.php` (`a3a56208...`), precedent `original/web/...` (`8f3487a2...`) | `web/pagina_efectuar_pagament_automatic.php` (`361cfe89ca969c24c8742a84da45db31609c5d6e`) | **ADAPTADA / JA CONSOLIDADA**. Guard de checkout i facturació abans de crear la intenció; HMAC servidor i context privat de retorn; no restaurar callback/escriptura legacy. |
| Formulari CURS `codi-drive/.../PagamentCursAutomatic.php` (`65523a6b...`) | `web/PagamentCursAutomatic.php` (`36c2a6e15d49f04662fe0ad6d0a76dc847a20364`) | **ADAPTAT / JA CONSOLIDAT**. No copiar l'origen per diferència de bytes. |
| Lector anterior `codi-drive/.../SifRedsysCourseStatusClient.php` (`52f4f207...`) | `web/inc/PayCourseStatusClient.php` (`ff2e36a6e631677ce808e4e848260a8aed09bab0`), context `web/inc/PayCourseReturnContext.php` (`3700c1695a65050cced7ec53770cad2d5863bf30`) | **SUBSTITUÏT al retorn canònic** per consulta HMAC i selector de sessió; no presentar la còpia històrica com a runtime pendent de promoció. |
| Lector SIF de status | `sif/src/Service/RedsysCoursePaymentStatusService.php` (`9382c59182d32a516ba325e37f96e893ac961d36`) | **JA CONSOLIDAT a main** per #1019; #976 ha de mantenir exactament aquest blob quan s'integri. |
| API de creació CURS | `sif/public/api/redsys/course-intent.php` (`2628916530eb4f653702f71daacb7bb95e9dd9d0`) | **PENDENT D'ADAPTACIÓ A MAIN:** #1093 aporta el blob `8e69e167f7a1c452c6b13c8667bc4d9889d587ce`, amb entrada acotada, `IDPAG` canònic abans de llegat, errors 5xx constants. No duplicar en altra branca. |
| Preflight PAY | `sif/scripts/preflight-redsys-course.php` a #1093, blob `5ead4d80eef86203d4a34e58591d70a5310a3d3a` | **PENDENT D'ADAPTACIÓ A MAIN:** custòdia signada, retirada verificada, taules de nom exacte, extensions i configuració. La preparació d'una prova no és una execució d'entorn. |
| Parser genèric `RedsysPaymentIntentService.php` | `sif/src/Service/RedsysPaymentIntentService.php` en main (`9fe759bab50da2eb146896023b79256a31628f10`) | **PENDENT DE PROMOCIÓ PER #852** del blob `1d252956b00a59e2f81a67a6ca8bd25ae4737722`; preservar les dependències d'UC-006/112. |
| Parser CURS `RedsysCoursePaymentIntentService.php` | `sif/src/Service/RedsysCoursePaymentIntentService.php` en main (`7c6a287268362e550a429fd50e189ae34827bb55`) | **PENDENT DE PROMOCIÓ PER #996** del blob `f648618e9255a8a7a27aba44d4fe32b8328ff205`; sense nova implementació competidora. |

### Límits de la comprovació

**Seqüència revisada en fonts:** `web/PagamentCursAutomatic.php` → `web/pagina_efectuar_pagament_automatic.php` → `web/SifRedsysCourseIntentClient.php` → `sif/public/api/redsys/course-intent.php` → `RedsysCoursePaymentIntentService` → `RedsysPaymentIntentService`/`RedsysPaymentIntentRepository` → `redsys_payment_intent`; la consulta privada de retorn passa per `PayCourseReturnContext`, `PayCourseStatusClient` i `/api/redsys/course-status.php`. Callback, journal, cua, worker, conciliació, cobrament, factura, notificació i AEAT són recorreguts posteriors amb dependències pròpies (UC-003/051/052/112), no evidència d'èxit de la UC-063 per si sols. Les variants PACK/GRUP/USOC remeten als seus propietaris; REGAL roman aparcat.

**Revisió estàtica executada en aquesta auditoria:** 30 comprovacions textuals d'invariants presents en els blobs de WEB, status SIF, API/preflight #1093 i parsers #852/#996: **30/30 trobades**. Són comprovacions de presència/contracte, **no proves PHP executades ni verificació funcional**. PHP lint, runners complets, MySQL 8, Redsys sandbox, HTTP/HMAC de servidor, concurrència, E2E, correu/PDF/QR/AEAT i comprovació del hosting: **NO EXECUTATS aquí**, segons verificacions d'entorn expressament ajornades. El fet que les PR estiguin disponibles no és una prova de desplegament.

**Estat d'integració al tall:** #1093 i #955 comparades contra `main@dcc8e9e`: cadascuna 1 commit ahead / 0 behind, cap fusió efectuada. #852, #996 i #976 continuen sota els seus fronts. **No apareix cap justificació per copiar indiscriminadament `codi-drive` ni editar `original`**. Les fitxes UML inicials són històriques i s'han de llegir amb aquesta traça actual; no s'han revalidat com a UML d'entorn productiu.

---


## Estat actual de desenvolupament · 17/10/2026, 21:52 (substitueix la capçalera anterior)

**Tall revisat:** `main@999286dba23351ee60692858e8bd337fc643520b`. **Nucli canònic de creació/reús, callback signat, journal, recuperació bancària i consulta CURS/USOC integrats parcialment a main.** L'entrada HTTP de creació encara té un delta a [#1093](https://github.com/orgmeriemprismacat-del/verifactu/pull/1093) (bootstrap privat, error 5xx constant, límit 64 KiB, autorització abans de legacy i IDPAG canònic); preflight signat/journal/retirement + `mbstring` i OpenSSL en la mateixa PR. **#1093 és DRAFT: no afirmar que aquests deltes estiguin a main.**

**Dependències propietàries obertes:** [#852](https://github.com/orgmeriemprismacat-del/verifactu/pull/852) disposa ara de validació estricta de DS_ORDER literal i IDPAG genèric; [#996](https://github.com/orgmeriemprismacat-del/verifactu/pull/996) endureix el parser `positiveInt` CURS. Les correccions són **EN BRANQUES**, preserven els altres guards escolars/documentals i no constitueixen una integració autoritzada. [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976) té una còpia històrica del lector status: preservar els guards de #1019 ja integrats en la seva futura conciliació.

**Proves separades:** per #1093, PHP local offline de frontera HTTP (15 PASS en versió anterior; 20 casos actuals preparats però no reexecutats), HMAC real amb claim sintètic (16 PASS × 3 zones), detecció de taules 9 PASS amb PDO simulat, i 13 comprovacions estructurals. Per les dues PR propietàries, 41 i 24 casos PHP **sobre reproducció dels mètodes**, amb runners versionats per executar les classes completes quan es disposi d'un checkout; no afirmar-ho com a suite PHP original executada. **NO EXECUTAT:** MySQL8, concurrència, HMAC HTTPS real, Redsys/sandbox, worker/cobrament fiscal, E2E, SMTP/PDF/QR/AEAT, hosting i GitHub Actions sense passos. L'ajornament no és un defecte de codi.

**Estats independents:** DOCUMENTAT=parcial; IMPLEMENTAT A MAIN=nucli i lector status #1019; IMPLEMENTAT EN PR=enduriment #1093/#852/#996; PROVAT=offline parcial; VERIFICAT EN ENTORN=NO; DESPLEGAT=NO. **UC-063 global NO ACABADA fins a integrar el codi propietari després de revisió.** Cap merge o flag autoritzat.

**SUPERADA PER AQUESTA CAPÇALERA (només estat vigent):** la secció següent del 16/10 que encara tracta #993/#998/#1001/#1019 i #994 com a futures, quan ja s'han integrat a main. Conservar-ne tots els SHA, diagnòstics i PASS com a històric del seu tall, sense donar-los vigència automàtica.

---


## Estat vigent · consolidació del 16/10/2026

**Nucli de creació/reús implementat a main; correccions de recuperació en branca. Verificació d'entorn pendent. No declarar UC global acabada.**

Tall de main: `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`. #652/#875/#898/#901/#904 i #984 ja integrades; #960 tancada sense merge propi, **SUPERADA PER #984**. [Contracte del productor i evidència postmerge](16-reconciliacio-producer-redsys-main-2026-10-16.md). No restaurar les versions antigues de les branques.

- **#993**, head revisat `794cd2b13ae07f7a6ec23a81acc8e3b2951d9285`: lector CURS/USOC_ALUMNE amb identitat exacta i caducitat, 50 regressions d'estat. [Cobertura, procedència i límits de la candidata](https://github.com/orgmeriemprismacat-del/verifactu/blob/794cd2b13ae07f7a6ec23a81acc8e3b2951d9285/documentacio/04-casos-us/UC-063/18-cobertura-nucli-i-retorn-usoc-2026-10-16.md). **No integrada**.
- **Provat localment en #993:** 386 comprovacions PHP 8.3.6 i 46 lints; contractes offline, PDO/transport simulats i sessió PHP temporal. No MySQL ni E2E. CI #38894298358 té tres jobs failure sense passos; **CI_BLOCKED**, no FAIL funcional ni PASS remot.
- **Nou pendent real de recuperació:** el lector no consulta la quarantena del journal signat i pot continuar projectant PENDING/CONFIRMED/REJECTED. [Probe i coordinació de fronts a #993](https://github.com/orgmeriemprismacat-del/verifactu/blob/audit/uc063-status-recovery-20261016/documentacio/04-casos-us/UC-063/19-journal-status-i-consolidacio-fronts-2026-10-16.md). Aquesta comprovació **supera** l'afirmació anterior de manca de més buits propis.
- **Solapament que cal consolidar:** #998@`c1b1d7cb2caec8ebe4b254c5df7b079943ca3afc` i #1001@`f1a69c8faeb41b7ee830cb3c80e5322e76f5d81b` també modifiquen `RedsysCoursePaymentStatusService.php`. No fusionar successivament versions completes que perdin USOC/identitat/clock/fallbacks. La renovació verificada de #1001 i la seva decisió només existeixen en branca; no presentar-la com integrada.
- **Fronteres posteriors:** #994 worker/terminal, #962 bridge, #852/#856/#862 casos especials i canals mantenen els seus propietaris. Creació d'intenció no acredita CHARGE, factura, document o entrega.
- **Entorn ajornat:** MySQL 8 dues sessions/col·lació/locks, HMAC servidor, Redsys sandbox/KO/tardà/replay, worker, E2E, SMTP/PDF/QR/AEAT i hosting. Cap execució destructiva ni activació autoritzada per aquest índex.
- **Matrícula persistent** segons DEC-UC106; UC-115 i REGAL continuen pausades. No s'implementa una renovació econòmica automàtica a UC-063.

Aquest canvi actualitza **la mateixa PR #955**, amb un sol path documental. No és una implementació competidora del lector ni una autorització de merge.

**SUPERADA PER aquest estat** la fotografia anterior del README quant a integració de #875/#960 i manca d'execució offline. Es preserven els talls històrics i els seus SHA a continuació; no heretar-ne PASS o diagnòstics sense context.

<details>
<summary>Índex anterior preservat literalment (talls històrics)</summary>

# UC-063 — Crear intenció Redsys des de l'ecommerce

## Estat vigent · 16/10/2026

**IMPLEMENTADA EN CODI MAIN · VERIFICACIÓ FUNCIONAL PENDENT / NO-GO PRE/PROD.**

- **`main@ec5b776ce2a7c9146a2577744c2adc0c705aa092`** — revisat el 16/10/2026. La [PR #875](https://github.com/orgmeriemprismacat-del/verifactu/pull/875) es va **fusionar** el 15/10/2026 a les 23:26:43 UTC (merge `46439fa7fc3927cc236812608a6ee2fd4a27fe32`). Les correccions d'identitat exacta de `DS_ORDER` al callback, recuperació, caducitat genèrica, tests i workflow ja són a `main`. No tornar-les a tractar com a només implementades en branca.
- Ja eren integrades la #652 (col·lisió de clau), la #898 (custòdia signada, lock per ordre i guards), la #901 (CLI) i la #904 (checkout WEB/PAY, inclosa la càrrega prèvia de `CourseRedsysGatewayGuard`).
- **Proves escrites:** 23 mètodes unit d'intencions i 7 de callback, més runner independent de caducitat i suite MySQL de 7 escenaris. L'existència d'aquests tests **no** és prova que s'hagin executat sobre l'últim `main`.
- **CI no acreditada:** el [workflow UC-063 #38813384947](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/38813384947), reintentat el **16/10** (`run_attempt=2`), conclou `failure` amb tres jobs de PHP8.2/PHP8.4/MySQL8.4 sense passos ni runner, logs 404 `BlobNotFound`. **Classificació: no executat observable**, no prova de fallada ni de PASS del PHP. Evidència incorporada al [seguiment d'infraestructura #793](https://github.com/orgmeriemprismacat-del/verifactu/issues/793#issuecomment-6205012922).
- **Pendent de verificar:** executar `php sif/tests/run-uc063-offline.php`, `php sif/tests/run-uc063-expiry-probe.php`, PHP lint i 7 proves MySQL únicament contra `sif_test*` descartable amb opt-in; validar callbacks Redsys HMAC, journal, revocació, replay, worker, compatibilitat de fusos horaris de wrappers i E2E en entorn de prova autoritzat.
- **No desplegat ni activat per aquesta integració.** Cap prova de Redsys real, AEAT, SMTP, PDF, FTP, flags ni facturació productiva no es deriva d'aquest merge.
- **Nova correcció encara en branca:** [PR #960](https://github.com/orgmeriemprismacat-del/verifactu/pull/960) harmonitza el format literal del `DS_ORDER` del productor amb el journal signat, incorpora regressions i repara fixtures antics. **No classificar-la com a integrada a `main`** mentre continuï oberta. La seva validació completa PHP/MySQL continua pendent; no concedeix GO de cobrament.

La fitxa incremental del [15/10](14-reconciliacio-main-i-caducitat-2026-10-15.md) i el [dossier 13 del 14/10](13-auditoria-i-consolidacio-2026-10-14.md) es preserven com a antecedents dels seus SHA; els passatges que diuen «#875 no integrada» o «prova de caducitat vermella» descriuen el tall històric i queden **SUPERATS quant a estat del codi**, no quant a cobertura de proves.

**Límit funcional:** UC-063 registra una intenció de pagament, no factura ni liquida diners. La qualificació del cobrament correspon a UC-003 i als altres recorreguts dependents.

---

**Reauditoria 14/10/2026 · VALIDACIÓ PARCIAL.** Base examinada: `main@78e6878c15b86092f80fc294c69df74a97a77d6c`. La UC no es declara acabada, ni desplegada.

## Lectura vigent

[13 · Auditoria, consolidació, procedència, límits i dependències](13-auditoria-i-consolidacio-2026-10-14.md) és el punt d'entrada del tall actual. Inclou una correcció del consumidor immediat (`DS_ORDER` exacte), 25 tests offline executats i un diagnòstic separat de caducitat genèrica que continua fallant. [Evidència reproduïble](13-evidencia-2026-10-14.json).

**SUPERADA PER el dossier 13, només quant a estat actual, rutes canòniques i recuperació de col·lisions:** la fotografia del 09/10 reproduïda més avall i les afirmacions corresponents de 01/02/03. No usar-les per dir que el client només existeix a `codi-drive/` o que la recuperació `23000/1062` està absent. No es revaliden en bloc totes les interpretacions antigues.

La #652 està fusionada (`3fcc2ce23c20f73dc20a6128d359c41513e5b621`). L'[aprovació condicionada del 12/10](12-aprovacio-integracio-condicionada-ci-2026-10-12.md) i l'[evidència històrica del runner](07-evidencia-runner-11-tests-2026-10-09.md) es conserven; els seus resultats no es traslladen al tall actual. Les proves MySQL/E2E ajornades continuen pendents. L'autorització antiga no autoritza un nou merge.

**Límit funcional:** una intenció no és un cobrament ni una factura. El delta del callback només reforça la correlació amb la intenció; no acredita la liquidació, els fons, el PDF, la projecció WEB o el correu.

## Fotografia històrica del 09/10 — conservada literalment

<details>
<summary>Índex i estat anteriors (no descriuen main actual)</summary>

# UC-063 — Crear intenció Redsys des de l'ecommerce

**Estat: VALIDACIÓ PARCIAL (2026-10-09)** · Base: main 3b50a7b5bbc08c70bb552cd4af3856e1ed1c2078.

Aquest directori conté la documentació vigent d'auditoria contrastada estàticament, no una certificació de producció. Les fonts històriques es conserven sota documentacio-pendent-validacio/.

1. [01 · Fitxa funcional, inventari, 4 estats, traçabilitat i decisions](01-fitxa-inventari-tracabilitat.md)
2. [02 · UML ACTUAL_DESENVOLUPAT i FINAL per pantalla, acció i flux](02-uml-actual-final.md)
3. [03 · Matriu de proves, riscos, CI, PR i acceptació](03-proves-i-riscos.md)

**Revisions pendents abans d'entrega:** fer probes de concurrència MySQL i E2E per canal; confirmar identitats/autorització de les pantalles; reconciliar #227, #240, #211, #267 i verificar paritat preproducció/producció. No hi ha codi nou ni canvis en original/, sif/, codi-drive/ o web/ en aquesta branca.

**Límit funcional:** UC-063 registra o reutilitza una intenció prèvia al TPV; NO registra cobrament/factura. El procés asíncron és responsabilitat d'UC-003 i UC relacionades.

</details>

</details>
