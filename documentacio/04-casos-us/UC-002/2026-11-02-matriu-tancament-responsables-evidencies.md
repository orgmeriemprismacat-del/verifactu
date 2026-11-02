# UC-002 — Matriu de tancament, responsables i evidències exigides

**Tall verificat:** `main@0654d87f1fc8b04aba96ddbe10086393998ee27f`, 02/11/2026, 10:02 UTC. **Branca:** `docs/auditoria-uc002-2026-10-29`, [PR #1420](https://github.com/orgmeriemprismacat-del/verifactu/pull/1420). **Abast:** registre documental de control; no és una ordre de desplegament ni d'executar proves ajornades. **No s'ha executat cap prova funcional, SQL, HTTP ni SMTP en aquesta revisió.**

## 1. Criteri de completitud i semàntica d'estats

Les etapes `DOCUMENTAT`, `IMPLEMENTAT`, `PROVAT`, `VERIFICAT` i `DESPLEGAT` són **independents**, conforme a `AGENTS.md`. Una PR mergeable no acredita cap de les quatre últimes. Els percentatges de l'[auditoria del 29/10](2026-10-29-auditoria-documental-main.md) es refereixen estrictament al **main anterior**: l'antic `1/9=11,1 %` no és cobertura del codi ni percentatge global actual.

En aquest dossier, `PRESENT` significa fitxer/bloc i enllaç comprovats a Git; `PREPARAT` significa documentació en PR #1420; `PENDENT` exigeix prova/decisió; `NO-GO` prohibeix afirmar acceptació funcional. `N/A` evita exigir a una simple assignació de cobrament la reemissió de factura/registre AEAT.

## 2. Porta de tancament concreta (12 controls)

| ID | Domini i propietari funcional/tècnic | Evidència mínima per donar-lo per verificat | Estat del tall | Referència |
| --- | --- | --- | --- | --- |
| G-01 | **Governança** · direcció/projecte i responsables UC-002/023/047/058 | DEC conjunta aprovada, estats de PR i SHA de main coincidents, sense confondre integració parcial amb release | **DOCUMENTAT; PR #1420 DRAFT**, cap fusió ni acceptació global | [Auditoria](2026-10-29-auditoria-documental-main.md), [DEC conjunta](../../../00-control/01-governanca/DEC-UC002-023-047-058-INTEGRACIO-CONJUNTA-2026-10-24-01.md) |
| G-02 | **Consulta alumne i modal** · Intranet / UC-002 | HTTP read-only amb matrícula resolta des de SIF, rol i CSRF; factura compartida sense filtració; GET monetaris antics 410 | **503 vigent; NO-GO** | [Consulta i notes](2026-10-29-consulta-modal-notes-save-send.md), #1239 |
| G-03 | **Cobrament ordinari** · SIF / UC-002 | F1/A `ISSUED`, rebut original, locks, import exacte, origen fiscal, idempotència, replay coherent; dos processos MySQL8 | **Codi a main, pilot OFF; prova pendent** | [Fitxa funcional](2026-10-29-fitxa-funcional-vigent.md), [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239) |
| G-04 | **Primera F1 i fraccions** · UC-023 / emissor fiscal SIF | Revisió bancària i aprovació fiscal persistides; una sola factura i un CHARGE atòmics; ACK i recuperació originals | **Endpoint 503; acceptació pendent** | [Conciliació transversal](2026-10-29-contrastos-transversals-i-procedencia.md), UC-023 |
| G-05 | **Projecció WEB i resum** · UC-047 / WEB | SIF COMMIT abans de WEB, journal `VERIFIED`, writer segregat, recuperació `UUID_PAYMENT` sense segon CHARGE | **Codi a main sota flags OFF; MySQL/HTTP pendents** | [Contractes API](2026-10-29-contractes-api-i-arquitectura.md), [UC-047](../UC-047/README.md) |
| G-06 | **Avís de rebut** · UC-058 / servei notificacions | Un outbox idempotent d'un rebut confirmat, resum UC-047 validat, plantilla/recipient, SMTP simulat i conciliació d'ACK | **Codi integrat, flags OFF; SMTP/E2E pendents** | [UC-058](../UC-058/2026-10-27-integracio-main-verificada.md) |
| G-07 | **Notes i SAVE_SEND d'acord** · Intranet / #1237 | Dos destinataris obligatoris validats al servidor, `getauthSecretaria()`, plantilla i reintents aprovats; notes `SAVE` sense diners, no confondre outbox amb SMTP | **SAVE_SEND 403 sota 503; decisions restants pendents** | [Modal i SAVE_SEND](2026-10-29-consulta-modal-notes-save-send.md), [#1237](https://github.com/orgmeriemprismacat-del/verifactu/issues/1237) |
| G-08 | **Esquema i migració** · front de migracions WEB/SIF | `information_schema` real, índexs/constraints/BD/privilegis, DDL notes aplicada només amb autorització i efecte observat | **Fitxer DDL versionat; aplicació NO VERIFICADA** | [Persistència i preflight](2026-10-29-persistencia-migracions-preflight.md) |
| G-09 | **Bateria d'acceptació** · QA i integradors UC-002/023/047/058 | 13 PHP + 11 Node amb resultat i SHA, MySQL8, dues sessions, HTTP HMAC/ACL/CSRF, navegador, perduda ACK, rollback i rerun | **24/24 fonts presents i invariants; 24/24 execució conjunta NO ACREDITADA** | [Matriu de proves i SHA](2026-10-29-matriu-proves-i-evidencies.md), [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239) |
| G-10 | **Entorns Intranet DEV/PRE** · deploy/operació i Intranet | Per instal·lació: URL final, rewriting Apache, asset base, cookies, ACL `apartats.URL`, BD correcta, destí SIF i barreres 503/410 | **Topologia aprovada; verificació de hosting pendent** | [Revalidació 02/11](2026-11-02-revalidacio-main-entorns-i-gates.md) |
| G-11 | **Compliment SIF global** · responsable fiscal i mantenidor de versió SIF | Modalitat efectiva, registres fiscals de la versió, traçabilitat i custòdia, declaració responsable **global** aprovada i lligada a versió | **No acreditat en aquesta UC; pendent SIF global** | [Matriu fiscal](2026-10-29-traçabilitat-fiscal-sif-verifactu.md) |
| G-12 | **Revisió de PR documental i publicació** · responsable documental/projecte | Branch actualitzada amb main; diff exclusivament documental; enllaços resolts; sense assertions falses; revisió humana/autorització específica de merge | **PR DRAFT; revisió humana i merge a main pendents** | [PR #1420](https://github.com/orgmeriemprismacat-del/verifactu/pull/1420) |

**No extrapolar estats:** G-02 a G-11 no es poden marcar PASS només per G-12, ni al revés. El control de rutes absolutes sota `/intranet-dev/` i `/intranet-pre/` és una **necessitat de comprovació**, no una fallada confirmada. `SIF_UC002_ORDINARY_CORE_ENABLED=OFF` tampoc desactiva totes les operacions de l'API SIF compartida: [F-15b](2026-10-29-matriu-proves-i-evidencies.md) exigeix comprovació diferenciada del perímetre.

## 3. Rastre de cada aprovació i defecte

Cada execució posterior ha de quedar associada a **un ID G-xx**, el responsable/rol que aprova, SHA de codi i scripts, data i entorn, referència a issue o PR, entrades sintètiques, acció efectivament executada, resultat tipificat `PASS/FAIL/BLOCKED/NOT_RUN`, evidència (log/hash/screenshot no sensible), incidència i rerun. Sense aquests camps, el cas segueix `PENDENT/NO ACREDITAT`.

Els resultats dels subfluxos de primera F1 pertanyen als serveis fiscals i UC-023; els de resum a UC-047, els de notificació de rebut a UC-058, i els de la comunicació d'acord a la Intranet. **Referenciar-ne els dossiers**, no duplicar SQL, UML, ADR o declaracions del SIF global dins d'UC-002.

## 4. Regles per fer merge de #1420 separades del GO funcional

**Potencia documentalment la revisió de #1420:** confirmar que `main` segueix igual o sincronitzar només aquesta branca, comprovar els 12 gates (estatus, no executar-los), inspeccionar que el diff Git només toca `documentacio/04-casos-us/UC-002/` i que els enllaços resolen. Si és aprovat, fer el merge documental amb ordre explícita de la responsable. **Un merge de documents no retira el 503 ni habilita diners o correus**.

**No activar o certificar UC-002 global** fins a acceptació conjunta de UC-002/023/047/058 amb evidències G-02..G-11 i decisió operativa; el mateix passa per `SAVE_SEND`. Proves o DDL reals no s'executen com a conseqüència d'aquest document.

**Veredicte:** `DOCUMENTACIÓ PREPARADA PER REVISIÓ` en PR #1420; `IMPLEMENTACIÓ PARCIAL AMB GATES TANCATS`; `PROVES E2E/VERIFICACIÓ D'ENTORN/DESPLEGAMENT NO ACREDITATS`.