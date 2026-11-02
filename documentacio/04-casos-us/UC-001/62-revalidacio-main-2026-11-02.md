> **RESULTAT COMPLEMENTARI DEL MATEIX 02/11/2026:** [63 · comprovació real de sintaxi i render de Mermaid](63-evidencia-render-mermaid-2026-11-02.md) documenta **9/9 parser PASS + 9/9 SVG render PASS** sobre les tres fonts `52`, `56`, `58`. Qualsevol línia posterior de la fotografia inicial d'aquest document que digui «render Mermaid NO EXECUTAT» es considera **superada** pel resultat posterior de 63, i no s'ha de llegir com a estat actual. El contrast semàntic amb BD real i l'E2E continuen pendents.

> **REVALIDACIÓ INCREMENTAL POSTERIOR DEL 02/11/2026:** `main` ha avançat de `dd9fb575890413e0dae155faa0a2c60c76aef890` fins a **`0654d87f1fc8b04aba96ddbe10086393998ee27f`**. El compare directe entre aquests SHA informa de **47 commits i 32 fitxers** (la resposta no està truncada); el conjunt modificat se centra en la capa pública WEB, el document de decisió de capçalera compartida i `sif/config/pay-domain-deployment.json`. **No hi figura cap modificació** dels fitxers d'emissió `sif/src/Service/InvoiceService.php`, `sif/public/api/factures/issue.php`, repositoris fiscal/AEAT, tests UC-001 o SQL de SIF en aquest delta concret. Aquesta és una observació de **comparació entre dos talls**, no una validació de compatibilitat WEB↔PAY/INTRANET ni un test de hosting. La PR #1414 segueix basada en el tall antic i ha quedat **205 commits per darrere** de `main` en aquesta revisió. No s'ha fet merge ni rebase automàtic.
>
> **Correcció UML important al nou HEAD de la PR:** [58](58-arquitectura-tecnica-i-operacio-2026-10-29.md) diferencia ara **reutilització** de **nova emissió**, sense inventar una segona ALTA/cua. [63](63-evidencia-render-mermaid-2026-11-02.md) registra el parser del nou blob i separa el seu render SVG pendent de la prova històrica del bloc anterior. La prova de Mermaid 9/9 del 02/11 és una evidència **versionada, no transferible automàticament** al diagrama 58 nou.

# UC-001 · Revalidació del dossier sobre el nou main (02/11/2026)

**Estat:** comprovació **documental per blobs GitHub**, preparada dins la [PR #1414](https://github.com/orgmeriemprismacat-del/verifactu/pull/1414); **NO MERGED**. Aquesta addenda és la referència de vigència més recent per al dossier 51–61. **No substitueix** les fitxes normatives, la validació funcional ni un nou inventari complet de tots els fitxers del repositori. **Sense desplegament, SQL, PHP, proves HTTP/AEAT ni proves en hosting.**

## 1. Bases i divergència real

| Objecte | SHA / resultat verificat |
|---|---|
| Tall documental inicial | `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7` (28–29/10) |
| `main` consultat el 02/11/2026 | `70b0a5a558ba578db980a7b6a59277e11cfc337d` |
| Branca d'aquesta PR | `docs/uc-001-auditoria-2026-10-29`, encara basada en el tall anterior |
| Comparació GitHub del 02/11 | **141 commits behind** / 30 ahead al començament d'aquesta revisió; el delta publicat a la branca continua exclusivament documental |
| PR #1414 | OPEN, DRAFT, merged=false; cap merge ni rebase executat |
| PR #1439 (WEB-DEV public/app/vendor) | **MERGED** a main, merge commit `6f94f4d3d55e8b46e88eaf7026fb39a7cbc403d5` |
| PR #1410 (migracions estructurals i dades no fiscals) | OPEN/DRAFT, merged=false; no atribuir SQL o backfill no integrats a main |

**Limitació del compare GitHub:** la consulta `compare` entre les dues bases retorna 141 commits però la llista de fitxers s'ha limitat als **300 primers** i s'atura dins d'`original/`. No és metodològicament correcte concloure a partir d'aquesta llista que cap fitxer `sif/` o `web/` no ha canviat. Per això aquesta addenda contrasta **per parells de SHA de blob** les fonts específiques de la UC-001; l'absència de canvi d'un blob és certesa sobre aquell fitxer, **no** sobre totes les seves dependències indirectes.

## 2. Fonts de la UC-001 revalidades com a idèntiques entre les dues bases

Les lectures a GitHub del 02/11 han retornat el **mateix blob SHA** en la base antiga i la nova per a aquests fitxers:

| Bloc | Font comprovada | Resultat |
|---|---|---|
| HTTP | `sif/public/api/factures/issue.php` | IDÈNTIC |
| Emissor central | `sif/src/Service/InvoiceService.php` | IDÈNTIC |
| Validació factura | `sif/src/Service/InvoicePayloadValidator.php` | IDÈNTIC |
| Regles d'entrada de l'API | `sif/src/Service/InternalInvoiceIssuePayloadPolicy.php` | IDÈNTIC |
| HMAC i actor | `sif/src/Service/InternalApiAuthenticator.php` | IDÈNTIC |
| Rol autoritzat | `sif/src/Service/InternalInvoiceIssueScopeResolver.php` | IDÈNTIC |
| Hash d'idempotència | `sif/src/Service/PayloadIdempotencyValidator.php` | IDÈNTIC |
| Persistència fiscal | `sif/src/Repository/InvoiceRepository.php` | IDÈNTIC |
| Documents | `sif/src/Repository/DocumentJobRepository.php` | IDÈNTIC |
| Repositori pagaments | `sif/src/Repository/PaymentRepository.php` | IDÈNTIC |
| AEAT | `sif/src/Aeat/FiscalMapper.php` | IDÈNTIC |
| Snapshot fiscal | `sif/src/Aeat/FiscalSnapshotFactory.php` | IDÈNTIC |
| Registre AEAT | `sif/src/Aeat/RegistrationSnapshot.php` | IDÈNTIC |
| Journal UC-086 | `sif/src/Service/PaymentActionAttempt.php` | IDÈNTIC |
| Gateway UC-086 | `sif/src/Service/PaymentActionGateway.php` | IDÈNTIC |
| Runner migracions | `sif/src/Database/MigrationRunner.php` | IDÈNTIC |
| Guard outbox | `sif/src/Database/WebInvoiceRelationOutboxMigrationGuard.php` | IDÈNTIC |
| Legacy INTRANET | `intranet/SifLegacyInvoiceMutationGuard.php` | IDÈNTIC |
| Cutover INTRANET | `intranet/Uc001InvoicePageCutoverGate.php` | IDÈNTIC |
| Test HTTP sintètic | `sif/tests/Integration/InvoiceIssueSignedHttpTest.php` | IDÈNTIC |
| Test de concurrència | `sif/tests/Integration/InvoiceIssueContentionTest.php` | IDÈNTIC |
| Runner de proves UC-001 | `sif/tests/run-uc001-reviewed-tests.php` | IDÈNTIC |
| Runner no-BD UC-001 | `sif/tests/run-uc001-code-complete-no-db.sh` | IDÈNTIC |
| SQL core | `sif/database/migrations/2026_06_02_000001_create_sif_core.sql` | IDÈNTIC |
| SQL control/auditoria | `sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql` | IDÈNTIC |
| SQL fraccionaments | `sif/database/migrations/2026_10_11_000002_add_commercial_course_invoice_coverage.sql` | IDÈNTIC |
| SQL preludi outbox 1 | `sif/database/migrations/2026_10_14_000000_prepare_web_invoice_relation_outbox.sql` | IDÈNTIC |
| SQL preludi outbox 2 | `sif/database/migrations/2026_10_14_000000_prepare_web_invoice_relation_uuid_compat.sql` | IDÈNTIC |
| SQL outbox històric | `sif/database/migrations/2026_10_14_000001_add_web_invoice_relation_outbox.sql` | IDÈNTIC |

**Conclusió acotada:** el comportament descrit per [53–59](53-fitxa-funcional-vigent-2026-10-29.md) del **nucli d'emissió**, els controls comuns d'idempotència, la frontera HTTP principal, els snapshots AEAT i l'ER focal de les taules contrastades **no han canviat per aquests fitxers**. Aquesta frase **no** valida el nou WEB, el conjunt de totes les migracions ni els adaptadors de canals no inspeccionats.

## 3. Canvis reals que obliguen a ampliar l'arquitectura documental

### 3.1 Configuració SIF: INTRANET DEV/PRE deixa de tenir hosts separats

Els blobs **sí canvien** a `sif/config/sif.php` (antic `21c83b79d4e78f3528efea65b050b96cf3510232`, nou `cf5abb0fbb7b6ab3363060f257ac61b65d2fcff9`) i `sif/config/ENVIRONMENTS.md` (antic `fb5967509abdd37b9bb6e362d5d724fcdc63d53e`, nou `87c828ae9582b7b2583996b95fe36ee37fec51fa`).

La diferència concreta de `sif.php` és el fallback de `intranet_base_url`, que passa de l'antic host DEV inexistent / PRE sense subcarpeta als **valors canònics sense barra final** següents (la navegació pública pot representar-los amb `/` final):

| Entorn | Intranet autoritativa | PAY/SIF | Bases |
|---|---|---|---|
| DEV | `https://intranet-pre.prisma.cat/intranet-dev` | `https://pay-dev.prisma.cat` | `intra_dev` + `sif_dev` |
| PRE | `https://intranet-pre.prisma.cat/intranet-pre` | `https://pay-pre.prisma.cat` | `intra_pre` + `sif_pre` |
| PROD | `https://intranet.prisma.cat/` | `https://pay.prisma.cat` | `intranet_prisma` + `factures` |

Font autoritzada: [DEC-ENV-INTRANET-SHARED-HOST-2026-10-30-01](https://github.com/orgmeriemprismacat-del/verifactu/blob/main/00-control/01-governanca/DEC-ENV-INTRANET-SHARED-HOST-2026-10-30-01.md). Les dues instal·lacions de DEV i PRE comparteixen **host** però són **prefixos i configuracions separats**, no un selector de rols dins de la mateixa sessió. **No existeix** `intranet-dev.prisma.cat`. El fet que aquests defaults constin al codi no demostra la separació real de cookies, sessions, bases de dades ni permisos a Apache.

**Implicació UC-001:** els preflights/URL de consulta, retorns de panell, manifestos, sessions i enllaços del seu canal INTRANET han de prendre l'**entorn real i path** del servidor, sense inferir-los del navegador. El SIF continua essent l'autoritat de numeració, i aquesta decisió d'URL **no modifica cap regla fiscal**.

### 3.2 WEB ha passat a public/app/vendor a main, però sense prova de hosting

La [decisió de layout WEB](https://github.com/orgmeriemprismacat-del/verifactu/blob/main/00-control/01-governanca/DEC-WEB-DEV-ARBRE-PUBLIC-PRIVAT-2026-10-30-01.md) i el [registre explícit del merge](https://github.com/orgmeriemprismacat-del/verifactu/blob/main/00-control/01-governanca/EXEC-WEB-DEV-INTEGRACIO-MAIN-2026-10-30-01.md) acrediten que la PR #1439 **sí** ha arribat a `main`. El mapa actual [separació WEB/PAY](https://github.com/orgmeriemprismacat-del/verifactu/blob/main/documentacio/01-arquitectura-i-context/SEPARACIO-WWW-PAY-2026-10-11.md) declara:

- WEB HTTP i assets: `web/public/`, publicat com a DocumentRoot.
- Classes, includes i fluxos privats: `web/app/`.
- Llibreries Dompdf/PHPMailer: `web/vendor/`.
- Checkout PAY/SIF privat: conserva la frontera existent, no s'ha de publicar el seu codi privat dins de `web/public/`.

**Implicació UC-001:** la fitxa [58](58-arquitectura-tecnica-i-operacio-2026-10-29.md) descriu correctament l'autoritat SIF, però les referències antigues al layout WEB es consideren **superades**. La mera presència de `web/public` a main no equival a confirmar CSS, capçalera, formularis, Redsys, HMAC ni FTP real; no atribuir aquesta validació a UC-001. El merge de #1439 és **autoritzat per aquella PR**, no autoritza fusionar aquesta #1414 ni desplegar cap factura.

### 3.3 Migracions transversals continuen sent un altre front

La PR [#1410](https://github.com/orgmeriemprismacat-del/verifactu/pull/1410) es manté OPEN/DRAFT en el tall. Els fitxers de `sif/database/migrations` comprovats a la taula de 2 no han canviat, però **això no equival a revisar 145 migracions ni la reconstrucció de dades WEB/INTRA/SIF/gestio**. Les garanties del [61 — ordre d'outbox](61-ordre-migracions-i-gates-outbox-2026-10-29.md) segueixen vigents **al nivell de codi/versionat inspeccionat**, amb els controls reals pendents a la BD instal·lada.

## 4. Correcció detectada a la descripció HTTP, sense canvi de runtime

La [ruta issue.php](../../../sif/public/api/factures/issue.php) fa `$payload = json_decode($rawBody, true)` i, si no és un array, llança `SifException::validation('Invalid JSON')`, que dóna **HTTP 422**. En canvi, la fallada física de `file_get_contents('php://input')` dóna **HTTP 400**. No utilitza `JsonResponse::fromInput()` per al cos d'aquesta ruta. La [fitxa API 54](54-contracte-api-issue-2026-10-29.md) s'ha precisat per distingir les dues classes d'error. Aquest canvi a la documentació no altera cap contracte del servidor.

### Precisió sobre els gates d'acceptació de la mateixa data

S'han reconstruït les categories executables a [64](64-protocol-acceptacio-sense-ssh-i-evidencies-2026-11-02.md) i els mètodes exactes ja escrits a [65](65-inventari-tests-exacts-i-buits-de-cobertura-2026-11-02.md). El preflight de factura és **CLI** i comprova existència de taules/flags/config, però **no tots els índexs ni el hash del ledger**. El verificador de factura és també **CLI** i només valida un UUID existent a TEST/PRE; reclama `proc_open` per llançar preflight. Les suites de MySQL del repositori són destructives en una BD de proves local `sif_test*`. Aquesta troballa no invalida la compatibilitat de blobs del nucli, però corregeix les expectatives de què es pot certificar només amb FTP.

## 5. Revalidació de gates i estat

| Gate | Estat nou i evidència |
|---|---|
| Nucli emissor / HTTP / guard INTRANET / AEAT | **Blobs comparats i IDÈNTICS** entre les bases indicades; equivalència de codi només dels fitxers enumerats |
| Layout WEB en main | **Merge #1439 confirmat**, però cap comprovació nova dels seus fluxos per aquesta UC |
| Entorns INTRANET | **Decisió/URLs actualitzades**; sessions, MySQL i Apache pendents |
| Migracions compartides | **PR #1410 pendent**; SQL instal·lat i backfill no acreditats |
| Markdown / ER | Correccions dels documents 52, 56, 59; [60](60-validacio-estatica-i-gates-documentals-2026-10-29.md) continua resumint els controls estàtics |
| Render Mermaid | **NO EXECUTAT** amb parser/render del bloc exacte; NO atribuir PASS |
| Tests PHP/MySQL/HTTP/AEAT i host | **NO EXECUTATS** en aquesta revalidació |
| Declaració responsable i release | Documentació global de versió continua pendent de revisió/aprovació segons índex fiscal |
| PR #1414 | **DRAFT, NO MERGED**; la branca no s'ha rebasejat ni fusionat amb `main` automàticament |

## 6. Proper criteri de tancament documental

- Conservar aquest delta com a **addenda de vigència 02/11**, sense reescriure retrospectivament els informes datats 29/10.
- Comprovar tots els adaptadors afectats per #1439 en una auditoria transversal WEB/INTRA/PAY abans d'afirmar E2E o cobertura de fluxos de compra.
- Reconciliar la branca de docs amb el main actual **només mitjançant revisió de conflictes i integració explícitament autoritzada**, perquè la comparació està 141 commits per darrere i hi ha altres fronts treballant al repositori.
- No confondre documents preparats/validació estàtica amb codi provat ni amb entorn desplegat.

**Veredicte 02/11:** la documentació central **és compatible, en els fitxers exactes contrastats, amb el nou main**. L'arquitectura d'entorns i WEB requereix els matisos nous consignats. El paquet continua **PREPARAT EN PR / DOCUMENTACIÓ COMPLETA NO CERTIFICADA**, sense cap GO funcional ni fiscal.
