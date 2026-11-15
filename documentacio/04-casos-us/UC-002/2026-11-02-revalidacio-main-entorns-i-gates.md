# UC-002 — Revalidació de main, entorns Intranet DEV/PRE i gates pendents (02/11/2026)

> **ACTUALITZACIÓ POSTERIOR AL CONTRAST (02/11): CONCILIACIÓ EXECUTADA A LA BRANCA.** El `main@dd9fb575890413e0dae155faa0a2c60c76aef890` ja s'ha incorporat a `docs/auditoria-uc002-2026-10-29` amb commit de merge **`dbfd8b2f754c0a621d79dee707aea6ffabdb054c`** (pares: capçalera anterior de la branca `2001fad14d40423a928a210d58ef0ac582ea68f9` i main `dd9fb575...`). El diff posterior a la conciliació era **behind=0, ahead=35, 11 fitxers documentals**, sense canvis funcionals. La informació d'«158 commits pendents», «branca divergent» i «conciliació prèvia al merge» dels apartats següents és **FOTOGRAFIA PRECONCILIACIÓ**, no el bloqueig actual. **No s'ha fusionat la PR #1420 a main**, ni s'han retirat els 503/410/403 o activat flags, entorns, SQL o SMTP. Encara cal revisió documental, comprovació de URLs/ACL i acceptació funcional ajornada a #1239.


> **ESTAT: CONTRAST ESTÀTIC DOCUMENTAL, no implementació ni cutover.** Aquest document és una **nova fotografia** respecte de l'auditoria del 29/10 i no esborra el seu SHA de referència. **No s'han executat SQL, PHP/Node, proves HTTP, SMTP, AEAT ni FTP.** La fotografia inicial va precedir el merge **de main cap a la branca documental** descrit a l'actualització posterior; no s'ha fusionat la PR cap a main. Les assertions de GitHub només acrediten el que s'ha llegit del repositori.

## 1. Canvi de base i estat de la PR

| Camp | Resultat consultat el 02/11/2026 |
| --- | --- |
| Baseline de l'auditoria original | `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7` |
| `main` actual consultat | `dd9fb575890413e0dae155faa0a2c60c76aef890`, commit del 02/11/2026 a les 06:28 UTC |
| Comparació de `main` respecte a la branca documental #1420 | `behind=158`, `ahead=31`, `status=diverged` en el moment de la consulta, **abans d'aquesta addenda** |
| PR | [#1420](https://github.com/orgmeriemprismacat-del/verifactu/pull/1420), **OPEN/DRAFT, no merged** |
| Fitxers UC-002 a main | El directori `documentacio/04-casos-us/UC-002/` continua amb **25 fitxers**; els nous documents d'aquesta auditoria segueixen només a la PR |
| Registre de decisions | `00-control/01-governanca/registre-decisions.md` ha passat de blob `55e3cb94f295d8803eefe744e0aef2e68dbb55be` a `6a2b233781b9c5ec644dda2b51d83bdca9ea3dda` (altres fronts i topologia) |

**Regla de fusió:** el SHA de 29/10 continua sent el baseline que sustenta els documents històrics d'aquesta PR. La nova comparació demostra que la branca **ja no està al dia amb main**. Abans de fusionar-la cal una conciliació selectiva contra la branca principal actual, amb revisió dels conflictes i noves verificacions d'índex i enllaços. **No es justifica fer un merge/rebase automàtic en aquesta auditoria**. El recompte de commits és una dada puntual, no una propietat permanent.

## 2. Revalidació per blob de les fonts directes

Els fitxers següents estan **bit a bit iguals** entre el baseline antic i el nou `main`, amb la mateixa identitat Git de blob. Això dona continuïtat a les descripcions de codi dels documents del 29/10, **no** n'acredita el funcionament real a hosting.

| Funció | Fitxer a main | Blob confirmat, sense canvi entre talls |
| --- | --- | --- |
| Entrada monetària signada | `sif/public/api/payments/register.php` | `7841f996a6a3893f3498df3c2d3391d3aa3ee823` |
| Pilot OFF i perímetre | `sif/src/Service/Uc002OrdinaryPilotPolicy.php` | `cebcb549687e02a709bd1f3a91dffee6646d1437` |
| Protecció F1/A | `sif/src/Service/Uc002ManualInvoiceScopeGuard.php` | `f19f36d49b6e402d3cb234d8ce1a4fd024076d43` |
| Projecció WEB posterior a COMMIT | `sif/src/Service/Uc002WebPaymentProjectionRuntime.php` | `a0ccb476e141bf03f0cb005ae0144a6870a88388` |
| Rebut manual UC-058 | `sif/src/Service/Uc002OrdinaryManualReceiptPostcommitRuntime.php` | `8285a47f446a510bb5d1f3686d946c470a77f9e9` |
| Fons d'inscripció | `sif/src/Service/PaymentEnrollmentFundAllocationService.php` | `39dd980d492a57bc8926479348ad3cdd3b60dfd9` |
| Recuperador ordinari | `sif/scripts/recover-uc002-web-payment.php` | `9f6bc43f191acda5aca17156a6b5f8388b1b5866` |
| Recuperador de fraccions UC-023 | `sif/src/Service/Uc023FamilyPostcommitRecovery.php` | `42f931b201304cdae41f777de5f4dfa0691e8ddf` |
| CLI de fraccions UC-023 | `sif/scripts/recover-uc023-web-family.php` | `4496b3a323d286fa274df3f145ca318ddf6f0585` |
| Resum UC-047 | `sif/src/Service/Uc047PostcommitInvoiceSummaryRuntime.php` | `d6121f7fb18fb035ce674ab7d024c9db11d6cc75` |
| Emissor primera F1: endpoint | `sif/public/api/payments/uc023-first-manual-settlement.php` | `66862384727193500812ab58420f0f2f84caff81` |
| Consulta/decisió de pagament | `intranet/SifPaymentWorkspace.php` | `06cf67fb9e5fe1b8a0bd5fdedeacc0d0fa67cfc0` |
| Operador/sessió/rol | `intranet/Uc002PaymentAccess.php` | `50bce05104333edaa67269ccf66c5832f59d9def` |
| Notes WEB | `intranet/Uc002LegacyPaymentNoteRepository.php` | `4b860289cba0d77bd0f9357ba6ce36731a39ff9b` |
| Runner UC-002 | `sif/tests/run-uc002-acceptance-gate.php` | `63201568afc657a837e09c2d8a4642ad15cac00a` |
| DDL WEB notes, només fitxer | `web/database/migrations/2026_10_18_uc002_payment_note_command_outbox.sql` | `d42fd0ab4ad177f47c4afb4883976c47c8c12b20` |

**Barreres igualment presents a main:** `intranet/alumnes-pagaments.php` i `intranet/ajax/alumnes/efectuarPagament.php` fan `503` predispatch; `intranet/ajax/alumnes/uc002ModalConsulta.php` i `uc002ObservacionsPagament.php` també fan `503` i `return` abans del servei; primera F1 UC-023 també `503`. Les rutes antigues de mutació monetària continuen descrites com a `410`. **No hi ha cap autorització nova** per eliminar aquestes barreres ni per obrir flags SIF.

**Precisió important:** els dos controladors del modal i observacions també han estat comparats directament amb el baseline antic en aquesta revisió: els seus blobs són **idèntics** entre el 29/10 i el 02/11. Els canvis de tipologia observats en consultes anteriors no corresponien a una diferència entre aquests dos SHA.

## 3. Runner: 24 suites intactes, no executades en aquesta revisió

El runner SHA `63201568afc657a837e09c2d8a4642ad15cac00a` conserva **13 suites PHP** i **11 suites Node**, i els **24 blobs individuals** enumerats a [matriu de proves del 29/10](2026-10-29-matriu-proves-i-evidencies.md) són **exactament iguals** al nou `main`. S'han contrastat individualment els 24 fitxers. Això és `SOURCE_UNCHANGED=24/24`, no `PASS=24/24`: **no s'ha executat la bateria en aquest control**.

La petició [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239) continua **OPEN** i conserva l'ajornament explícit de MySQL8/dues sessions/HTTP HMAC+CSRF/browser/ACK i del gate conjunt UC-002/023/047/058. No reinterpretar la continuïtat de SHA com a execució, ni fer proves destructives contra DEV/PRE/PROD. `--mysql-test` només és apte per fixture local `sif_test*` amb autorització explícita.

## 4. Nova decisió d'entorns: host compartit, paths diferents

**Enllaços al SHA nou de `main`:** la decisió de 30/10 encara **no existeix a l'arbre de la branca documental antiga**, que està darrere de main. Per això s'enllaça aquí directament al commit auditat `dd9fb575` (no a un path relatiu al HEAD de la PR); la documentació d'entorns també apunta al mateix commit per mostrar la revisió de 30/10 i no la versió anterior de la branca.

La decisió **ACORDADA** [`DEC-ENV-INTRANET-SHARED-HOST-2026-10-30-01`](https://github.com/orgmeriemprismacat-del/verifactu/blob/dd9fb575890413e0dae155faa0a2c60c76aef890/00-control/01-governanca/DEC-ENV-INTRANET-SHARED-HOST-2026-10-30-01.md), blob `f7246dc7e06821fba2689306e49cb1574cac76e0`, i [`sif/config/ENVIRONMENTS.md`](https://github.com/orgmeriemprismacat-del/verifactu/blob/dd9fb575890413e0dae155faa0a2c60c76aef890/sif/config/ENVIRONMENTS.md), actualitzat a blob `87c828ae9582b7b2583996b95fe36ee37fec51fa`, concreten:

| Entorn | URL real de la Intranet | BD Intranet | PAY/SIF |
| --- | --- | --- | --- |
| **DEV** | `https://intranet-pre.prisma.cat/intranet-dev/` | `intra_dev` | `https://pay-dev.prisma.cat` / `sif_dev` |
| **PRE** | `https://intranet-pre.prisma.cat/intranet-pre/` | `intra_pre` | `https://pay-pre.prisma.cat` / `sif_pre` |
| **PROD** | `https://intranet.prisma.cat/` | `intranet_prisma` | `https://pay.prisma.cat` / `factures` |

**No existeix `intranet-dev.prisma.cat`.** Els prefixes `/intranet-dev/` i `/intranet-pre/` identifiquen instal·lacions diferents, no un selector dins una sessió. Els secrets, cookies, sessions, grants i destí SIF/BD s'han de validar **per instal·lació**. Aquesta DEC s'aplica explícitament a UC-008/010 i topologia compartida; no és una aprovació d'activar UC-002.

### 4.1 Contracte de URL UC-002 pendent de resoldre

| Component de UC-002 | Literal al codi actual | Risc a investigar |
| --- | --- | --- |
| `intranet/js/uc002-legacy-modal-consumer.js` | `const endpoint = '/ajax/alumnes/uc002ModalConsulta.php'` | El navegador interpreta un path que comença per `/` des de l'**arrel del host**, no des de `/intranet-dev/` o `/intranet-pre/`. Requereix reescriptura conscient de l'entorn o URL resolta contra la base de la instal·lació. |
| Mateix JS | `const paymentWorkspace = '/alumnes/pagaments/'` | La navegació cap al workspace també salta al path arrel, llevat que servidor/router la reescrigui. |
| `intranet/alumnes-pagaments.php` després del `503` | `/css/alumnes-pagaments.css` i `/js/alumnes-pagaments.js` més scripts UC-023 amb `/js/` | En un futur cutover els assets poden carregar del lloc incorrecte, o bé retornar 404, si el DocumentRoot real no els mapatge per instal·lació. |
| `intranet/Uc002PaymentPageView.php` | Enllaços `/alumnes-compensacio-saldo.php` i `/alumnes-pagaments-compartits.php` | Rutes d'altres UCs poden canviar de base sense conservar el prefix. |
| `intranet/Uc002PaymentAccess.php` | `ROUTE='/alumnes/pagaments/'` | És una clau de política ACL consultada a BD `apartats.URL`, **no necessàriament una URL HTTP**. Comparar la fila exacta d'ACL per entorn; no afegir-hi el prefix automàticament. |

**Resultat:** defecte de compatibilitat *potencial* a contrastar; **no s'ha fet cap petició HTTP ni inspeccionat el rewrite Apache efectiu**. El `503` actual continua sent la frontera funcional. No declarar «404 observat», «fuita de sessió» ni «mescla de BD» sense evidència. Cap canvi de codi, URL, `.htaccess`, sessió o configuració forma part d'aquesta PR documental.

### 4.2 Preflight d'acceptació futur, read-only sempre que sigui possible

1. Per DEV i PRE per separat, documentar DocumentRoot, base URL i regles Apache reals, i comparar l'URL resultant per a cada `fetch`, `href`, `src` del modal/workspace; **no** assumir que `/ajax/` existeixi sota l'host compartit.
2. Amb navegació no autenticada o fixture autoritzat, verificar que les rutes mantinguin `503` al **prefix correcte** i que GET monetaris legacy mantinguin `410`. Una resposta d'una altra instal·lació no és PASS encara que el codi sigui igual.
3. Quan s'autoritzi E2E, validar per instal·lació `session.cookie_path` / identificadors de sessió, same-origin i CSRF, credencials HMAC, `SIF_ENV`, `DB` i permisos. **No reutilitzar cookies, dades o secrets de PRE per provar DEV**.
4. Contrastar `apartats.URL` exacte (política de rol) amb `Uc002PaymentAccess::ROUTE`, però no canviar l'ACL només per fer que una URL sembli coherent.
5. Evitar qualsevol exercici de `CHARGE` o `SAVE_SEND` fora d'un `sif_test*` i WEB fixture autoritzats. Les rutes 503 no s'han de retirar durant el preflight.
6. Registrar resultat amb SHA, URL final, instal·lació, estat esperat, resposta HTTP, font de la reescriptura i issue propietari, sense dades personals ni secrets. El defecte, si es reprodueix, correspon al front Intranet/UI i al gate conjunt #1239.

## 5. Altres dependències i conclusions de release

- La [PR #1420](https://github.com/orgmeriemprismacat-del/verifactu/pull/1420) continua **DRAFT**, no merged. En la **lectura anterior** estava 158 commits darrere de main; aquest pas s'ha **RESOLT després a la branca**, com acredita la nota de capçalera. **Cap relació de prefix nou reescriu el passat del SHA 29/10.**
- [#1218](https://github.com/orgmeriemprismacat-del/verifactu/pull/1218), [#1243](https://github.com/orgmeriemprismacat-del/verifactu/pull/1243), [#1235](https://github.com/orgmeriemprismacat-del/verifactu/pull/1235) i [#1261](https://github.com/orgmeriemprismacat-del/verifactu/pull/1261) continuen **obertes**; #946 i #1331 estan **MERGED**. Ni una PR oberta acredita una funcionalitat absent, ni la presència d'un blob n'acredita la fusió total.
- [#1237](https://github.com/orgmeriemprismacat-del/verifactu/issues/1237) continua **OPEN**: notes `SAVE_SEND` amb dos correus obligatoris (alumne i Secretaria via `getauthSecretaria()`), però autorització HTTP `403` sota `503` i DDL `HOLD_POLICY` no desplegada/acreditada.
- El README històric [d'UC-047](../UC-047/README.md) continua dient que #946 no és a main, tot i estar fusionada; no corregir l'arxiu d'un altre front sense coordinar el seu propietari.
- **No hi ha nova evidència** de BD real, taules de notes aplicades, modalitat SIF efectiva, declaració responsable aprovada, PDF/QR al hosting, SMTP, emissions AEAT ni prova conjunta que substitueixi les reserves de la matriu del 29/10.

**Veredicte a 02/11/2026:**
- **DOCUMENTACIÓ UC-002:** ampliada, traçada i **encara només en PR #1420**, ara amb addenda de revalidació de `main`.
- **CODI UC-002 CONSULTAT:** els blobs crucials i les 24 suites no han canviat; això és continuïtat de font, no comprovació d'entorn.
- **NOVA DEPENDÈNCIA:** base URL i aïllament DEV/PRE de la Intranet compartida, pendent de contrast amb Apache i sessió.
- **GATES OPERATIUS:** `503/410/403`, pilot OFF, acceptació ajornada #1239, SAVE_SEND #1237, entorn no acreditat.
- **CONCILIACIÓ DE BRANCA: REALITZADA**, amb commit `dbfd8b2f754c0a621d79dee707aea6ffabdb054c` i diff només documental. **PR A MAIN: NO FUSIONADA**; encara cal revisió documental, gates funcionals i autorització de publicació; cap GO d'entorn.

Aquest annex no crea una decisió nova: incorpora la **DEC d'entorn ja aprovada** i constata una necessitat de verificació de rutes abans del cutover.