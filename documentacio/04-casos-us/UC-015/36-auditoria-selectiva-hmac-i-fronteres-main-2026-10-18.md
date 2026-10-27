# UC-015 — Auditoria selectiva de main i frontera HMAC (18/10/2026)

> **Vigència 18/10/2026 — SUPERADA PARCIALMENT PER [dossier 37](37-repartiment-exacte-i-notificacions-postcommit-2026-10-18.md):** aquest dossier 36 és el tall inicial només de HMAC i auditoria; posteriorment, **en la mateixa PR #1138** s'ha adaptat el writer d'alta PACK, s'han afegit càlculs en cèntims i el tractament dels avisos postcommit. Els tres SMTP interns de recuperació abans d'INSERT són expressament obligatoris (DEC-IDPAG) i es conserven. Les xifres de cobertura, canvis i pendents del lot executable actual són al dossier 37. Aquest avís no supera els bloquejos F-01, #1099 ni les proves d'entorn.

**Àmbit:** només Comprar PACK i els punts WEB → PAY → SIF → Redsys → conciliació que consumeix. **NO-GO** E2E/operatiu. Documentació revalidada selectivament, no una certificació de desplegament. No s'ha fet merge, DDL, FTP, activació de flags ni cobrament.

## SHA i fonts

- Tall inicial `main@8d22428c69ede6741a7ce582ea337619f1e5ade6`; refresc arran de commits concurrents `main@3c5a869d487c6e66fc980ccf50a9700239af5a7f`. Els canvis entre talls no afecten la classe auditada, `web/PackCheckoutToken.php@5a59f3bab1e3f325b950d902dab311ed635de0f5`.
- Consultats `AGENTS.md@8ece6077a291e927a528219a3fc70a4564fadaef`, registre de decisions, protocol, `web/README.md`, `sif/README.md`, topologia d'entorns, fitxa v1.18, dossier UC-015 i UML previs, així com PR relacionades.
- Decisions aplicables **sense reinterpretació:** [DEC-FRAC-2026-10-11-01..06](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md); [DEC-INT-PACK-GRUP-2026-10-12-01](../../../00-control/01-governanca/DECISIO-PACK-GRUP-COBERTURA-2026-10-12.md); IDPAG persistent, UC-107, UC-112. La factura única per a qualsevol PACK/GRUP de l'antiga #240 està **SUPERADA PER** DEC-INT-PACK-GRUP.
- Implementació **en branca, NO main:** [#1006](https://github.com/orgmeriemprismacat-del/verifactu/pull/1006) `c3110fd765cde45e94e69dc89c88db987eaab5d7` (DRAFT); [#1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099) `7a8f2bd7a20a9fcb057b74171da52605b2d9f0a5` (DRAFT, sincronitzada amb el segon tall de main); [#856](https://github.com/orgmeriemprismacat-del/verifactu/pull/856) `622a653e53f15e000f0f438577165c8aa4d9c9ab` (guard F-01/pack); #1051 (límits GRUP). HEADs documentats només per aquest tall; no suposar estabilitat davant altres fronts.

## Recorregut real de main i fallades

1. **Alta WEB:** `web/pagina_inscripcio_pack.php` i JS → `web/ajax/enviarInscripcioPack.php`: POST, REQUEST_ID i fingerprint, locks d'intent i de components acadèmics UC-107, revalidació d'edicions/preus, reserva d'IDPAG WEB, N files d'`inscripcions` P amb ordre PACK i rebut durable. Conflicte, MyISAM, duplicat o escriptura incerta: bloqueig/replay/conciliació, no segona matrícula automàtica. El resultat MySQL real no està verificat.
2. **Enllaç i comunicació:** token v2 de **confirmació d'alta** separat del token gp2 de **pagament**; `PackConfirmationToken` no substitueix `GroupedPaymentAccessToken`. Correu amb ruta PAY del mateix entorn, token en fragment, consumidor privat JS → POST/cookie → `web/ajax/mostrar_pagina_pagament_grup_automatic.php`, validació gp2 i caducitat. V1 després del cutover requereix allowlist SHA-256 + data; un V1 històric no adquireix autenticació criptogràfica per estar dins d'un fragment. Token erroni: 400; fallada del servei: resposta controlada.
3. **PAY:** `web/PagamentGrupAutomatic.php`/`PackPaymentGate.php` rellegeixen IDPAG, participants, imports en cèntims, descomptes i abast; `web/pagina_confirmar_facturacio_pack.php` conserva receptor fiscal i pagador declarat com a conceptes diferents, amb HMAC/CSRF/nonce/lligam d'abast quan el flag OFF-per-defecte és configurat. `web/pagina_efectuar_pagament_grup_automatic.php` prepara l'intent abans de construir paràmetres Redsys. Import i destinatari del navegador no són autoritat. Les correccions de sessions paral·leles, admissió i retorn són de #1006/#1099, no pas main.
4. **SIF:** `RedsysPackPaymentIntentService` congela DS_ORDER/IDPAG/snapshot i `PackPaymentCommercialStager` persisteix operació, línies i destinatari. Redsys envia callback verificat a cua/worker UC-003. `RedsysPackInvoiceService` → `SharedReceiptWorkerBridge` → `InvoiceService` classifiquen factures prèvies i part nova: un sol CHARGE confirmat per rebut, N `payment_allocation`/lots de fons, emissió F1 només del romanent quan cal legalment, outbox transaccional `PackPaymentNotificationService`; la projecció a WEB `SharedReceiptLegacyProjectionService` és **postcommit** i reintentable. Callback duplicat/replay no pot crear CHARGE ni F1 duplicats. La classe existent no prova que tot el circuit hagi passat una E2E.
5. **Retorn/recuperació:** a main el retorn genèric OK/KO de Redsys no té encara la vista privada específica PACK. #1099/#1006 aporten `web/respostaPagamentPack.php`, `PayPackReturnContext.php`, `PayPackStatusClient.php`, `web/ajax/consultar_estat_pagament_pack.php`, `sif/public/api/redsys/pack-status.php`; són candidats **NO integrats**. La consulta signada del SIF ha de distingir PENDING/PROCESSING/CONFIRMED/REVIEW i contractes incongruents. Un «OK» de navegador no acredita factura/cobrament, ni habilita un nou intent automàtic.
6. **F-01 receptors múltiples:** `SharedReceiptWorkerBridge` crida `SharedSingleRecipientWorkerBoundary::assertSupported`. `PackMultiRecipientReceiptPartitionPlanner` i `PackMultiRecipientAtomicResultGuard` són preparadors/verificadors, **no l'executor real de N F1 + 1 CHARGE**. Receptor mixt, falta de prova de titularitat i històric no reconciliat ⇒ REVIEW i fail-closed; no restaurar el callback fiscal legacy. La falta d'executor no suprimeix comercialment el dret al fraccionament; continua pendent de validació fiscal i d'implementació coordinada amb #856.

### Seqüència implementada, parcial, en main

```mermaid
sequenceDiagram
    actor Comprador
    participant W as WEB inscripció PACK
    participant P as PAY checkout
    participant S as SIF intenció
    participant R as Redsys
    participant F as SIF worker fiscal
    participant L as WEB projecció
    Comprador->>W: POST REQUEST_ID i components
    W->>W: locks UC107, IDPAG, N inscripcions
    W-->>Comprador: enllaç /pagaments/#token
    Comprador->>P: fragment→POST/cookie i confirmació
    P->>P: guard PACK, import i destinatari
    P->>S: intenció signada i congelada
    S-->>P: DS_ORDER verificable
    P->>R: Redsys
    R->>S: callback signat
    S->>F: worker sota locks
    alt receptor únic + evidència completa
        F->>F: F1 només descoberta + CHARGE + outbox
        F->>L: projecció després del commit, reintentable
    else receptor divergent o incomplet
        F-->>S: REVIEW, sense cobrament fictici
    end
```

### Retorn privat només candidat de #1099

```mermaid
flowchart TD
    A[Retorn Redsys] --> B[PAY: view opac de PACK]
    B --> C[PAY consulta autenticada SIF]
    C --> D{Estat comprovable?}
    D -->|CONFIRMED i ledger íntegre| E[Mostra rebut]
    D -->|PENDING/PROCESSING| F[Pendent i reconsulta]
    D -->|REVIEW/ambigüitat| G[No repagar; conciliació]
    D -->|Token/UUID/ordre invàlid| H[Denegar sense exposar dades]
```

## Inventari i procedència selectius

| Canònic / SHA blob | Origen contrastat | Classificació i responsabilitat |
|---|---|---|
| `web/ajax/enviarInscripcioPack.php@2a9199efa57bdeca8ddc9ebe7b03cbd95f59d3e5` | codi-drive WEB `2984d114...`; original `817cf52d...`; byte-idèntic a #954 | **Ja consolidat/adaptat**: locks UC107 i gp2; no restaurar MAX(IDPAG)+1 i token V1 en path. |
| `web/DescompteGrup.php@f92159e04b20d891bf1fbb5f8b6c97a2a698304d`; `web/ajax/mostrar_pagina_pagament_grup_automatic.php@971c6642742a18552ff6e8cf5c7921ab4288bb1f` | Byte-idèntics als equivalents de #954 tancada sense merge | **Ja consolidats**; productor i consumidor vius. |
| `web/Pack.php@21be5926bcaf68bc23712f8df79a9dbcd858a9e5`; `web/InscripcioPack.php@c284326a8d59775164d160f4b88a4c425c82a88d`; `web/pagina_inscripcio_pack.php@994d1245a35452f89fb224ced63785eb8e9deefb` | codi-drive WEB `ce9de4ef...`, `b9d0109c...`, `079460dc...` | **Adaptats**: entorns/rutes i mateix contracte comercial; SHA diferent no implica defecte. |
| `web/PackCheckoutToken.php@5a59f3bab1e3f325b950d902dab311ed635de0f5` | Canònic sense equivalent com a token HMAC en original | **Ja consolidat**; afegim únicament test independent, sense modificar producció. |
| `web/pagina_confirmar_facturacio_pack.php@4d517d68adae86808e430b8ad4b6e66b76f64576` | No existia a codi-drive WEB | **Ja consolidat**; el guard de sessions de #1099 no es duplica. |
| `web/inc/PackPaymentGate.php@22abf17d149eab8152bfb67a3e8b55691ae915fd` i checkout compartit | codi-drive PAY checkout `4cdc1443...`; original `340b05...` | **Adaptat**; millores pendents en **#1099**, no substituir. |
| `sif/src/Service/RedsysPackPaymentIntentService.php@6dd4ecb02d8889fd2ee755cce871e967713dbbe3` i `SharedReceiptWorkerBridge.php@372d83d28ca4d642f71b93898dc75a066ced5b85` | SIF canònic vs original callback `original/web/realitzaPagamentPackAutomatic.php@2663169e...` | **Ja consolidats parcialment** (receptor únic); endureix **#856**; executor multireceptor **absent**. |
| Retorn PACK específic i status API (`respostaPagamentPack.php`, `PayPackReturnContext.php` i servei SIF) | #1006 / #1099 | **Pendent de promoció**; sota propietat activa #1099. |
| `original/web/realitzaPagamentPackAutomatic.php`, `codi-drive/web-actual/realitzaPagamentPackAutomaticProva.php` | Callback fiscal legacy, GET/operacions fiscals locals | **Substituïts/retirats**: no promocionar escriptures obsoletes. |
| SMTP, PDF/QR, servidor, dades WEB/SIF, tokens V1 existents | Sense evidència física nova | **Pendent de determinar en entorn**, no declarar codi absent. |

Manifest a main `sif/config/pay-domain-deployment.json@63ceaac7b7af98a474d58a39c9fb898f425a3ed4`: 956 SIF/124 WEB/673 runtime; candidat #1099 `7d11e0bcc3fd004e3fe70ccf84e201dc295a975b`: 961/124/674. No es confonen manifests de branca amb disponibilitat a hosting.

## Canvi propi, proves i límits

S'afegeix **només** `web/tests/uc015_pack_checkout_hmac_boundary_no_db.php`: 22 comprovacions de token HMAC PACK, expiració, MAC manipulada, IDPAG zero/negatiu, truncament/sintaxi i absència/clau inadequada, amb credencial **sintètica** restaurada en sortir. No toca les rutes o els tests de #1099/#1006/#856 i no fa ni HTTP ni BD.

- **PASS de prova executada:** `php -l` de la classe canònica i del test (PHP CLI 8.4.24); còpia font verificada amb `git hash-object` exactament igual al blob main; `php web/tests/uc015_pack_checkout_hmac_boundary_no_db.php` ⇒ **22 PASS / 0 FAIL**. [Evidència](../../05-proves-i-evidencies/UC-015/2026-10-18-hmac-boundary-main-native.json).
- **Revisió estàtica:** codi, fitxa/UML històrics, procedència, dependències, PR i manifests revisats, sense equiparar-la a prova E2E.
- **NO EXECUTAT (ajornat):** proves natives de l'extensió #1099, CI amb runner, MySQL8 de dues sessions, Redsys TEST/sandbox i callbacks, recuperació UC112, outbox/SMTP, PDF/QR/AEAT, migracions, checks físics DEV/PRE/PROD i desplegament. No es consignen com a FAIL.

**Pendents de codi:** integrar selectivament #1099 quan s'autoritzi, conservant les millores de main; validar retorn per intent i sessions; completar executor multireceptor segons regla fiscal vigent i propietat #856. **Pendents de dades/configuració:** clau HMAC privada, IDPAG sequence i locks InnoDB, BD WEB/SIF aïllades, inventari/TTL/cutoff V1, flags OFF fins a GO específic. **Documentació:** #1099 és propietària de `UC-015/README.md` i els seus dossiers 15..35; actualitzar després de revalidar, mai promocionar sense contrast els UML històrics. La nota antiga de l'UML 02 que deia que fragment gp2 encara no era a main queda **SUPERADA PARCIALMENT PER** aquesta auditoria, no tota la resta d'UML.

**Estat final d'aquest tall:** DOCUMENTAT selectivament; test independent IMPLEMENTAT/PROVAT en branca; funcionalitat UC-015 PARCIAL a main + parts CANDIDATES en PR; multi-receptor NO IMPLEMENTAT com a worker complet; sense verificació d'entorn ni desplegament acreditats. **UC-015 NO ACABADA.**

## Addenda de concurrència posterior a publicar la branca (18/10/2026)

Després del segon tall i de crear aquesta branca, `main` ha avançat a **`6d7e5b1195bd6b6c7a79166f973bcdd3b176fec6`** (+14 commits des de `3c5a869...`). Aquest lot correspon majoritàriament a UC-069 i inclou dependències fiscals compartides (entre altres `sif/src/Aeat/FiscalMapper.php`, `sif/src/Repository/InvoiceRepository.php` i autenticació SIF). **No atribuir a UC-015 cap regressió sense reproducció**, però exigir regressió d'integració de PACK amb aquest nou nucli abans de GO. El blob `web/PackCheckoutToken.php` al nou `main` continua sent `5a59f3bab1e3f325b950d902dab311ed635de0f5`; per tant el test natiu 22/22 no perd la correspondència de font. Les 22 proves NO han estat repetides contra un servidor ni contra les noves dependències fiscals, que ni tan sols intervenen en aquest test pur.

A la mateixa consulta, #1099 continua DRAFT amb head `7a8f2bd7a20a9fcb057b74171da52605b2d9f0a5`, base anterior al nou `main`; GitHub informa `mergeable=false` en aquest instant. Això és un **bloqueig de consolidació a revisar pel seu front**, no una ordre de merge ni una prova automàtica de conflicte en les rutes PACK. La present PR afegeix exclusivament els tres fitxers propis, sense cap coincidència de ruta amb els canvis nous del `main` ni amb els de #1099.
