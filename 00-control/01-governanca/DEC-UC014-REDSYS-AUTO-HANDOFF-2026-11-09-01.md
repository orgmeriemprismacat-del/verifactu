# DEC-UC014-REDSYS-AUTO-HANDOFF-2026-11-09-01 — Eliminar la confirmació redundant de pagament CURS

**Data d'aprovació:** 2026-11-09.  
**Aprovació expressa:** la responsable del projecte, en conversa de revisió de la IU de pagament, després de veure `efectPagAuto`: «eliminem la pantalla doncs».  
**Estat de decisió:** ACORDADA.  
**Abast:** UC-014, pagament de CURS pel circuit PAY. Cap canvi fiscal ni autorització de producció.

## Problema

Després de `POST /confirmarFacturacioAuto/`, la persona ja ha revisat l'alumne, el destinatari fiscal, el preu i l'import, i ha premut el botó de confirmació final. Tot seguit `POST /efectPagAuto/` mostrava una segona pantalla «Pagament amb targeta» amb les dades de titular/DNI/import i dos botons: «En un altre moment» i «Confirmo el pagament». Aquesta segona decisió no valida més dades i confon la preparació d'una intenció amb un cobrament efectiu.

## Regla aprovada

1. **Eliminem la pantalla i el segon clic**, però no el processador `efectPagAuto`. La confirmació final de les dades fiscals continua al resum de `confirmarFacturacioAuto/`; no es prescindeix de la revisió ni del seu consentiment.
2. En rebre el POST final, `efectPagAuto` manté `CourseCheckoutPostGuard`, validació de matrícula/descomptes, revocació del vincle, `billing_review_nonce`/CSRF/confirmació de sessió, comprovació de credencials, terminal i passarel·la, creació de la intenció SIF, comparació fiscal, context de retorn i signatura Redsys. **Només després** emet un formulari HTML signat que fa **POST automàtic a Redsys**. No s'envia cap import/DS_ORDER des de dades no revalidades del navegador.
3. Sense JavaScript, o quan no es produeixi la navegació, es mostra un botó accessible «Continuar al pagament segur» que reutilitza el **mateix formulari signat**, no una altra intenció de pagament. Es conserva la política CSP del frontal PAY i la llista de destinacions autoritzades.
4. No es mostren a la pantalla de transport el nom, DNI, email ni resum d'imports; ja s'han revisat abans. No es mostren els botons antics ni es carrega el controlador JS de la segona confirmació.
5. Els errors previs a l'enviament conserven el bloqueig actual: cap redirecció a Redsys si falla l'autorització, el control fiscal, la creació d'intent o la signatura. El retorn del navegador no prova el cobrament: només el callback verificat i el procés SIF poden acreditar-lo.
6. La nova conducta afecta el CURS (incloses fraccions del mateix flux) i **no modifica** les pàgines pròpies de PACK, GRUP, REGAL o TALLER, ni l'emissió de factures, les assignacions o els callbacks.

## Alternatives descartades

- **Mantenir la doble confirmació:** fricció sense aportació addicional.
- **Eliminar completament `efectPagAuto`:** trencaria el controlador autoritatiu, la signatura al servidor i el contracte de POST. Es retira la presentació, no l'endpoint.
- **Redirecció HTTP 302/GET directament al TPV:** no transmet de manera equivalent els camps Redsys signats per POST.
- **Generar la signatura al navegador:** exposaria la clau de comerç i trencaria la frontera de confiança.

## Decisions i traçabilitat

- Complementa `DEC-UC014-REVIEW-2026-11-09-01`: es **manté íntegra** la revisió final fiscal i el pas `CONFIRMED`, se supera únicament l'antiga presentació manual entre `PENDING_PAYMENT` i Redsys.
- Es mantenen `DEC-UC014-PAY-INTENT-2026-10-12`, `DEC-PAY-BILLING-CONFIRM-2026-10-12-01` i `DEC-FRAC-2026-10-11-01..06`.
- Fitxers: `web/public/pagina_efectuar_pagament_automatic.php` i mirall exacte `sif/private/checkout-release/pagina_efectuar_pagament_automatic.php`.
- Prova de contracte: `node web/tests/uc014_redsys_auto_handoff_contract_test.cjs`; regressions existents: `uc014_two_stage_checkout_contract_test.cjs`, `uc014_course_redsys_runtime_alignment_no_db.cjs`, `uc014_payment_head_isolation_no_db_test.php`.

## Estats i riscos

- **DOCUMENTAT:** aquesta decisió i entrada al registre.
- **IMPLEMENTAT:** en branca de treball; només el transport HTML i la IU.
- **PROVAT:** comprovacions estructurals directes abans de PR; l'execució real de Node/PHP s'ha de registrar quan es faci.
- **VERIFICAT:** PENDENT de navegació E2E a PAY-DEV, checkout complet (fraccionat inclòs), CSP, desactivació JS, reintents/duplicats i confirmació SIF de cobrament.
- **DESPLEGAT:** NO. Cal desplegar el mirall privat al `SIF_PAY_WEB_ROOT` corresponent; un merge a GitHub no actualitza Comvive.
- **Risc principal:** no confondre la desaparició del segon clic amb èxit del pagament. Els estats `QUEUED`/pendents i les recuperacions de callback són un problema separat; no canvien amb aquesta decisió.
