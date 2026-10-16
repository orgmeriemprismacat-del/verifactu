# UC-014 · Comprar un curs ordinari amb Redsys — fitxa vigent de revalidació

**Tall verificat:** `main@a3f576f8cd0b55eb55b566a14543aaab14440860` · 2026-10-09.  
**Estat:** DOCUMENTAT (revalidació parcial); IMPLEMENTAT al repositori per a SIF i pont candidat; PROVAT històricament en commits anteriors; **NO VERIFICAT** a runtime ni desplegament; millores P1 pendents.  
**Abast:** CURS ordinari (pagament complet/fraccionat); USOC, JASOM/Alumne PrisMa, PACK, GRUP, REGAL i facturació manual són dependències/variants separades. No barrejar-les en aquest tancament.

> Aquest document és la nova referència de revalidació, no una còpia ni una certificació global de la fitxa històrica v1.5. Les fitxes i UML preservats es mantenen a `documentacio-pendent-validacio/`. La ruta `UC-001/` citada a la petició genèrica és d'una altra UC: la destinació de la present auditoria és `UC-014/`.

## 1. Definició funcional

- **Actor iniciador:** alumne/comprador a la web o des d'un enllaç de pagament; el navegador no té autoritat fiscal ni per certificar el resultat Redsys.
- **Actors tècnics:** web/ecommerce, pont a `pay.prisma.cat`, API SIF autenticada amb rol `PAYMENT_CHANNEL`, Redsys, callback SIF, cua/worker, serveis de factura/cobrament, sincronització de la inscripció i productor de notificació. L'autorització de la petició interna es pot comprovar a `sif/public/api/redsys/course-intent.php:45-60`; l'autenticació de la pantalla web i la seva identitat *no* es donen per verificades en producció.
- **Precondicions FINAL:** inscripció existent i unívoca per IDPAG; curs/edició vigents; saldo `A_PAGAR - PAGAMENT` positiu; pagament parcial només si `FRACCIONAT=1`; identitat, token/permís i import revalidats al servidor; ordre, entorn i secrets Redsys vàlids; fase de cutover coherent.
- **Entrada:** identificador d'inscripció/pagament, import sol·licitat limitat pel pendent, context comercial rellegit de BD i configuració de terminal. **No acceptar** la descripció/preu/estat fiscal del POST com a veritat autoritativa.
- **Postcondició d'èxit SIF:** intent i traça `DS_ORDER`; notificació Redsys validada; job processat; factura existent o emesa segons contracte fiscal, `CHARGE`, atribució `EXTERNAL_ALLOCATION` a la inscripció, projecció llegada i outbox. `CONFIRMED` en retorn requereix job `PROCESSED` amb `UUID_FACTURA` i `UUID_PAYMENT` (`RedsysCoursePaymentStatusService.php:62-77`).
- **Postcondició d'error:** cap `CHARGE` a partir només del navegador, d'un intent pendent o d'una notificació no validada; errors i contradiccions requereixen reintent idempotent o revisió/incidència, sense doble efecte.
- **Garantia fiscal:** el SIF és l'única autoritat de numeració/registre quan aquest circuit estigui activat; `original/` i el fallback llegat no es poden donar per desplegament FINAL.

## 2. Flux per pantalla, acció i procés

| ID | Pàgina/acció | Implementació/repositori | Estat de l'evidència |
|---|---|---|---|
| P-CUR-01 | Confirmació d'inscripció, AJAX, camps, tria d'opció | `original/web/pagina_confirmacio_inscripcio_automatic.php`, `original/web/ajax/mostrar_confirmacio_inscripcio_automatic.php`, `PagamentCursAutomatic::mostrarPaginaConfirmacio()` i JS `mostrarConfirmacioInscripcioAutomatic.min.js` | ORIGINAL localitzat; còpia contrast `codi-drive/web-actual/`; runtime NO VERIFICAT |
| P-CUR-02 | Pàgina de pagament/enllaç, pendent, targeta, transferència, fracció | `pagina_pagament_automatic.php`, `ajax/mostrar_pagina_pagament_automatic.php`, `PagamentCursAutomatic::mostrar()`, JS `mostrarPagamentAutomatic.min.js` | ORIGINAL/còpia localitzats; token/enllaç nou només candidat #227 |
| P-CUR-03 | Confirmació de TPV, POST, preparar `DS_ORDER`, Redsys, cancel·lar | `pagina_efectuar_pagament_automatic.php`, `realitzaPagamentAutomatic.php` (callback separat), JS `mostrarEfectuarPagamentAutomatic.js` | ORIGINAL conté MerchantURL amb context a URL (lín. 131 al blob 8f3487a2); còpia contrast té `MerchantData` signat; no inferir desplegament |
| P-CUR-04 | Callback de Redsys i validacions | `original/web/realitzaPagamentAutomatic.php`, còpies `codi-drive/`, `sif/src/Service/RedsysCallbackService.php` | La base ORIGINAL inseria `factures` i feia `UPDATE inscripcions`; SIF fa control/registre de notificació i cua |
| P-CUR-05 | Retorns OK/KO, mostrar estat | `respostaOkPagamentAutomatic.php`, `respostaKoPagamentAutomatic.php`, JS homònims, `RedsysCoursePaymentStatusService::status()` | Retorn SIF autoritatiu implementat en codi; desplegament NO VERIFICAT |
| P-CUR-06 | API intenció, callback, worker, factura, cobrament, sync, notificació | `sif/public/api/redsys/course-intent.php`; `RedsysCoursePaymentIntentService::create()`; `RedsysCallbackService::receiveAuthorizedCallback()`; `RedsysCallbackWorker::runOne()`; `RedsysCourseInvoiceService`; `CourseLegacyPaymentSyncService`; `CoursePaymentNotificationService` | IMPLEMENTAT al `main`; suite disponible, no executada en aquest tall |

**Flux nominal objectiu:** validar al servidor → crear/reutilitzar `commercial_operation` + participant + línia amb clau `UC014|CURS_PAYMENT|ID_INSC|IDPAG|PAID_BEFORE` → crear/reutilitzar intent dins transacció → redirigir a Redsys → validar firma i camps signats → persistir notificació → cua → worker → factura o cobrament sobre factura prèvia segons contracte → `EXTERNAL_ALLOCATION` → projecció llegada → outbox → retorn de consulta `CONFIRMED` només amb dues identitats fiscals/econòmiques.

**Alternatives:** pagament complet, fraccionat, reintent idèntic, intent expirat/no pendent (409 + reconciliació), resposta Redsys KO, callback duplicat, notificació tardana, error de BD, fallada de sync/transport, worker obsolet i DRAIN. Tots aquests camins requereixen proves sobre el SHA final abans d'acceptar-los com a verificats.

## 3. Quatre estats i evidència

| Dimensions | ORIGINAL immutable | ACTUAL PRODUCCIÓ | DESENVOLUPAT al repositori | FINAL |
|---|---|---|---|---|
| Checkout | `original/web/` amb pàgines i AJAX; MerchantURL amb query funcional en versió base | **NO VERIFICAT** (cap manifest desplegament/hash runtime) | `codi-drive/web-actual` i `codi-drive/pay-prisma-cat-canvis-verifactu` contenen candidats; #227 modifica el pont però segueix draft | `web/` únicament amb fitxers realment modificats i provats; token HMAC i validacions servidor; configuració segura |
| Intenció/cobertura | Sense autoritat SIF acreditada per la base llegat | **NO VERIFICAT** | `sif/src/Service/RedsysCoursePaymentIntentService.php:47-220`; `CoursePaymentCommercialStager.php:41-80`; staging de #245 fusionat | Idempotència i concurrència provades amb MySQL real; frontera UC-063 resolta |
| Callback/cua | Facturació i `UPDATE inscripcions` directes al callback (`original/web/realitzaPagamentAutomatic.php:247-310`) | **NO VERIFICAT** | `RedsysCallbackService.php:30-75` crea notificació i job; cua a `RedsysCallbackQueueRepository.php` | Fencing de claim `LOCKED_BY + ATTEMPTS`, revisió de callbacks tardans, cap job incomplet `PROCESSED` |
| Factura/cobrament/sync | Numeració i persistència llegada | **NO VERIFICAT** | `RedsysCourseInvoiceService`, `CourseEnrollmentFundAllocationService`, `CourseLegacyPaymentSyncService`, outbox | Provar factura prèvia UC-004, càrrec únic, acumulació de fraccions, reconciliació fiscal i transport UC-058 |
| Proves | No assumides | **NO VERIFICAT** | `sif/tests/run-uc014-tests.php` i proves d'integració existents; execucions verdes històriques a PR #79/#95/#119 | Tests actuals de main + branca reconciliada, MySQL concurrència, Redsys preproducció, cutover controlat |

## 4. Riscos que continuen oberts al tall

1. **P1 / cua compartida:** a `main`, `RedsysCallbackQueueRepository::markProcessed/markRetry/markIncident` comprova `STATUS='PROCESSING'` però NO `LOCKED_BY + ATTEMPTS` (lín. 98-155). Un claim antic pot intentar completar el nou. #227 té candidat de fencing; no està a `main`.
2. **P1 / checkout:** `CourseCheckoutToken`, limitació d'enllaços v1, host i expiració de tokens apareixen a #227, **no** als `web/` definitius de `main`; revisar aïlladament contra els PHP originals i còpies, seguretat i dependències UC-111.
3. **P1 / UC-063:** #293 aporta recuperació de col·lisió `DS_ORDER` i tractament de col·lació; PR draft no fusionada. No reimplementar aquí el servei compartit.
4. **Fiscal:** `CoursePaymentCommercialStager.php:64-69` posa snapshot `EXEMPT/E1`; cal confirmar la base legal i correspondència amb el càlcul fiscal emès per `InvoiceService`, sense modificar-lo per suposició.
5. **Go-live:** cap evidència de transacció Redsys real en preproducció, secrets rotats, mapping entorn, drenatge, desplegament i transport UC-058 en aquest tall.

## 5. Estat de finalització

**DOCUMENTAT:** aquesta fitxa i la matriu/diagrames de la carpeta UC-014.  
**IMPLEMENTAT:** components identificats per ruta i blob SHA; integrats a `main` quan així s'indica.  
**PROVAT:** només proves històriques amb SHA/PR indicats; cap execució nova de PHP/MySQL associada a aquesta branca.  
**VERIFICAT:** presència de fitxers, funcions i semàntica estàtica de la base examinada; no end-to-end.  
**DESPLEGAT:** NO VERIFICAT.  
**PENDENT:** P1 #227, UC-063 #293, proves, acceptació operativa i validació de les còpies abans de portar els fitxers a `web/`.

Llegiu [UML i estats](./02-uml-actual-final.md) i [traçabilitat, fitxers i proves](./03-tracabilitat-proves-i-decisions.md). Històrics: `documentacio-pendent-validacio/06-fitxes-funcionals/uc-014.md` i `documentacio-pendent-validacio/07-uml-integrat/uc-014-*`.


## 6. Actualització de dependència compartida — 10/10/2026

El fencing de cua i el resultat terminal de CURS també s'han reconciliat a la **PR #340 UC-003** (draft, unitats PHP 7/7 PASS, 18 proves MySQL no executades); és la **candidata preferent** i substitueix la necessitat de copiar aquest bloc des de la PR #227. El contracte CURS (incloent factura UC-004 prèvia, `EXTERNAL_ALLOCATION`, worker obsolet i regressions multiproducte) està detallat a [04 · Contracte worker i gates](./04-contracte-worker-redsys-i-gates-2026-10-10.md). Aquesta addenda **no certifica la integració ni modifica l'estat NO-GO**.

## 7. Delta de procedència i canvi de SHA del worker — 10/10/2026

Nou [dossier 05 — procedència de `original/` i HEAD de #340](./05-delta-procedencia-original-worker-2026-10-10.md): s'ha acreditat una modificació històrica a `original/web/realitzaPagamentAutomatic.php` (commit `d8f38d6`, blob actual `16400aaf...`) i el nou blob de la cua a #340 (`b39cbb62...`, HEAD `73f8b956...`). Aquest dossier **actualitza les empremtes**, sense invalidar els informes històrics ni acreditar concurrència, CI, producció o acceptació preproducció. Manteniu `original/` sense tocar i no dupliqueu el worker compartit UC-003.
