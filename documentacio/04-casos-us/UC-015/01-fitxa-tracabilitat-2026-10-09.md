# UC-015 · Fitxa funcional i traçabilitat de compra de pack

<!-- functional-review-139:2026-10-16 -->
> **Revisió funcional parcial 16/10/2026 · UC-015.** El pack conserva múltiples inscripcions i un rebut compartit; no equival a multiplicar el cobrament bancari per les línies. Les invitacions i el cutover WEB tenen dependències obertes.
> [Contrast, UML, fonts i criteri específic](revisio-funcional-2026-10-16.md). Tall `5693958af0e6f79311f35b75797d9f0b5db231cd`; no certifica totes les afirmacions de la fitxa ni proves/producció. Els estats antics es conserven com a antecedents del seu tall.
<!-- /functional-review-139 -->

> **Nota d'integració 10/10/2026:** document recuperat de la PR #392. L'estat i els SHA de codi descriuen el tall de revisió indicat, no una revalidació del desplegament ni dels canvis funcionals posteriors a `main`. No s'han executat proves MySQL/Redsys.\n\n> **Addenda 10/10/2026:** el consumidor de preproducció de PK-A10 es corregeix a la [PR #413](https://github.com/orgmeriemprismacat-del/verifactu/pull/413), sense duplicar el worker compartit de la [PR #340](https://github.com/orgmeriemprismacat-del/verifactu/pull/340). Les referències originals a «només #216» descriuen el tall del 09/10, **no** la candidatura actual. Cal validació MySQL/E2E i revalidació de `main`. 


**Revisió 09/10/2026** · Baseline `main@a3f576f8cd0b55eb55b566a14543aaab14440860`. Estat documental **AUDITAT ESTÀTICAMENT / NO CERTIFICAT**, producció **NO VERIFICADA**. Llegir conjuntament amb [auditoria](00-auditoria-represa-2026-10-09.md) i [UML](02-uml-pagines-actual-final-2026-10-09.md). La fitxa v1.18 de `documentacio-pendent-validacio/06-fitxes-funcionals/uc-015.md` és històrica.

## 1. Identificació, objectiu, actors i límits

- **UC:** 015 «Comprar pack». **Objectiu:** donar d'alta N≥2 inscripcions de cursos vinculades a un pack, fixar descompte, ordre i imports comercialment justificables i cobrar-los mitjançant Redsys/SIF, generant una única traça fiscal i cobrament coherent amb les atribucions individuals.
- **Actor primari:** comprador/alumne a la web pública (sense autenticació de portal). **Actors secundaris:** Redsys; procés SIF autoritzat per HMAC/credencials de servei; operador d'intranet per excepcions de cobrament/fraccionament; worker; receptor de notificacions.
- **Canals:** web/ecommerce; `pay.prisma.cat` (còpia de contrast de checkout); SIF emissor i processament asíncron; intranet de gestió només quan correspongui una excepció. No s'ha acreditat quin SHA hi ha en producció.
- **Fora d'abast d'aquesta PR documental:** operació real de Redsys, activació de `gp2`, migracions, despliegue, correcció de factures ja emeses, SMTP real o copiar executables a `web/`.

## 2. Precondicions i regles de negoci

1. Pack comercial publicat i components disponibles; servidor comprova finestres/estats d'inscripció de totes les edicions. El client no té autoritat sobre els preus, descompte, nombre de línies ni curs d'origen.
2. Alta pública només `POST`: `PublicWebMutationAuthorization::assertSameOriginAjax()`, comprovació complementària `Sec-Fetch-Site`, `requestId` UUID v4 i fingerprint de payload. Aquesta frontera same-origin **no és autenticació** ni garanteix per si mateixa defensa completa contra qualsevol client HTTP.
3. Replays equivalents: reutilitzar el resultat; mateixa clau amb payload diferent → conflicte. Bloqueig nombrat de petició + reserva IDPAG i transacció de N inscripcions. No multiplicar files per doble clic o reintent de xarxa.
4. Congelar imports de cada curs i descompte explícits en `OBSERVACIONS`: `PACK`, `PACK_ORDINAL`, `PACK_BASE`, `PACK_DISCOUNT`, `PACK_DISCOUNT_PCT`, `PACK_TOTAL`, `RID` i `RH1`. La suma de totals en cèntims ha de quadrar exactament amb el PACK. Ordre comercial v1 del codi documentat: `c.DATAI, p.ID_CURS`; no derivar ordre de `A_PAGAR`.
5. El canal públic no tramita fraccionament nou: `FRACCIONAT=0`; les excepcions/històrics es tracten per gestió/intranet, no per reescriptura silenciosa del checkout.
6. `PackPaymentGate` exigeix N≥2 files `TIPUS_INSC='P'` vinculades al mateix `IDPAG`, snapshot coherent, ordinal consecutiu, document del titular igual al NIF comercial persistent i import pendent compatible. L'absència/divergència acaba en error tancat.
7. Checkout dels dos canals: el backend calcula el snapshot, crea intenció SIF idempotent `SOURCE_TYPE=PACK` i valida `uuid_intent, idpag, source_type/id, expected_amount, currency=EUR, terminal, status=PENDING, ds_order` de resposta **abans** dels camps de comerç Redsys.
8. SIF és el propietari de `DS_ORDER` canònic, factura, pagament, ledger per inscripció i outbox. Callback rebut/deduplicat i worker no han de duplicar factura/pagament, especialment amb notificacions repetides o tardanes. No considerar el redirect del navegador una confirmació fiscal.
9. No modificar una factura immutable després de l'emissió; les correccions s'han de tramitar amb el procediment fiscal de rectificatives aplicable. La prova AEAT/fiscal és una dependència transversal i continua pendent de verificació real.

## 3. Flux principal desenvolupat (no certificat a producció)

1. `PK-A01` L'usuari visita llista/detall del pack (`pagina_packs.php`/`pagina_pack.php` i JS corresponent): consulta descripció, components, oferta/preus visibles.
2. `PK-A02` Obre el formulari `pagina_inscripcio_pack.php`, aporta identitat, contacte i dades de matrícula; JS genera i conserva `requestId`.
3. `PK-A03` JS crida via POST `ajax/enviarInscripcioPack.php`: backend valida origen, UUID, pack, edicions, imports i disponibilitat; reserva IDPAG.
4. `PK-A04` En una transacció insereix una fila `inscripcions` per component, snapshot/ordinal i hash per replay; commit només si la suma quadra. Si error: rollback, alliberar locks i fallar tancat.
5. `PK-A04b` Confirmació d'alta: token `PackConfirmationToken v2` i correu de confirmació N components; existència de codi no acredita lliurament real. Distingir aquesta confirmació de la del cobrament.
6. `PK-A04c` Enllaç persistent de pagament `/pagaments/`: el **main desenvolupat** encara no inclou tota la migració de navegador `gp2`. La PR #271 és candidata condicionada a compatibilitat d'enllaços antics i caducitat. No marcar activada.
7. `PK-A05` Carrega `pagina_pagament_grup_automatic.php` i consulta dades per AJAX; el titular inicia checkout i envia `idPag`/identitat al backend.
8. `PK-A06` `pagina_efectuar_pagament_grup_automatic.php` → `PackPaymentGate::assertCanPrepare` → `SifPaymentIntentClient::create` → resposta validada → paràmetres Redsys amb `DS_ORDER` SIF. Dues còpies de checkout requereixen comprovació de paritat.
9. `PK-A07` Redsys notifica resultat signat (frontera SIF), es registra callback i s'encua. Les fallades s'han de reintentar/elevar a incidència amb controls d'unicitat.
10. `PK-A08` Worker fiscal/econòmic processa el callback, factura/payment/ledger/outbox; sync legacy després de SIF i sense efectes dobles. **No s'ha executat E2E real en aquest tall**.
11. `PK-A09` Confirmació de cobrament/correu i consulta d'estat; verificar que la pàgina d'èxit no certifica pagament abans de les dades persistides.
12. `PK-A10` Operador: conciliació, pagament parcial excepcional, incidències, reintents i comprovacions QA, condicionats a permisos i auditories d'altres UC.

## 4. Alternatives, errors, recuperació i postcondicions

| Cas | Decisió requerida | Estat comprovat |
|---|---|---|
| GET intenta mutar alta | HTTP 405; POST-only | implementació visible línies 54–58 de l'alta |
| Origen HTTP no permès | HTTP 403/validació servei; no inserció | implementació visible línies 60–73 |
| REQUEST_ID absent/malformat | HTTP 422; no reintentar amb clau contradictòria | visible línies 77–80 |
| Doble clic o retry igual | mateix IDPAG, sense inscripcions duplicades | codi de replay visible 115–192; execució de concurrència NO VERIFICADA |
| REQUEST_ID amb altres dades | error de conflicte; cap canvi parcial | codi visible 184; prova real pendent |
| Pack inactiu / component tancat / import inconsistent | rollback i error; no cobrament, ni factura | codi i suites de frontera identificats; runtime NO VERIFICAT |
| NIF diferent / snapshot incomplet | `PACK_PAYMENT_IDENTITY_MISMATCH` / `PACK_SNAPSHOT_NOT_READY` | `PackPaymentGate` línies 125–162, 232–242 |
| Pack ja parcialment pagat | `PACK_PARTIAL_REQUIRES_RECONCILIATION`, passar a gestió | `PackPaymentGate` línies 254–257 |
| Intent SIF incomplet/divergent | `PACK_INTENT_CONTRACT_MISMATCH`; no paràmetres Redsys | checkout línies 88–109 |
| Resposta Redsys duplicada/tardana | deduplicació, factura/payment únics, incidència si inconsistent | serveis SIF presents; prova de MySQL/cua pendent |
| Enllaç gp2 caducat o antic | rebutjar/reemetre amb política de compatibilitat segura | #271 DRAFT; política de reemissió encara no acceptada |
| Worker sense claim destinatari | no fer fallback a altres ordres ni marcar `PROCESSED` | implementació dirigida només candidata #216 |
| SMTP fallen o entrega tardana | outbox repetible, no desfer pagament ni duplicar enviament | dependència UC-058; NO VERIFICAT |

**Postcondicions d'èxit FINAL:** N registres acadèmics únics; mateix IDPAG; imports i ordre congelats; una intenció Redsys coherent per càrrec idempotent; una factura i pagament corresponents, ledger assignat a inscripcions, outbox persistent, sync legacy comprovada, rastre d'auditoria i evidència del DS_ORDER, sense secrets en URLs/logs.

## 5. Inventari d'interfícies i responsabilitat

| Acció/pantalla | Codi desenvolupat existent a `main` | dades/serveis | Observació |
|---|---|---|---|
| Llista/detall | `codi-drive/web-actual/pagina_packs.php`, `pagina_pack.php`, `Pack.php`, `EdicioPack.php` | `info_pack`, curs/edició/preus | inventari PHP complet i CSS/plantilles encara no tancat |
| Formulari | `codi-drive/web-actual/pagina_inscripcio_pack.php` + `js1619773569/mostrarInscripcioPack.min.js` | requestId, camps alumnes | JS GET de lectura no implica mutació |
| Alta | `codi-drive/web-actual/ajax/enviarInscripcioPack.php` | `inscripcions`, `params`, `info_pack`, catàleg edicions | POST, transacció N línies, RID/RH1 |
| Confirmació d'alta | `inc/PackConfirmationToken.php`, `pagina_confirmacio_grup_automatic.php` + AJAX/JS de confirmació | token, correu | distingir pàgina d'alta vs pagament |
| Pagament persistent | `pagina_pagament_grup_automatic.php`, `ajax/mostrar_pagina_pagament_grup_automatic.php`, JS corresponent | IDPAG/token/cookie | SEC-015-02 pendent cutover |
| Checkout web | `pagina_efectuar_pagament_grup_automatic.php`, `inc/PackPaymentGate.php`, `inc/SifPaymentIntentClient.php` | snapshot/identitat/intenció SIF | validat estàticament |
| Checkout pay | `codi-drive/pay-prisma-cat-canvis-verifactu/pagina_efectuar_pagament_grup_automatic.php` + `inc/PackPaymentGate.php` | mateix contracte de SIF | comprovació de paritat executiva pendent |
| Staging i intenció | `sif/src/Service/PackPaymentCommercialStager.php`, `RedsysPackPaymentIntentService.php` | `CommercialOperationRepository`, `CommercialOperationPartyRepository`, `CommercialOperationLineRepository`, `RedsysPaymentIntentRepository` | SIF ja al lloc canònic; no traslladar |
| Callback i worker | `sif/src/Service/RedsysCallbackWorker.php`, `sif/src/Repository/RedsysCallbackQueueRepository.php` i scripts | cua Redsys, factura/payment i incidències | worker `runOneForDsOrder` només en #216 |
| Validació | `sif/scripts/preflight-redsys-pack.php`, `verify-redsys-pack-preproduction.php`, `verify-redsys-pack-evidence.php` | registres de cobrament/fiscal/ledger/outbox | script --execute de main encara manual |

## 6. Matriu UC → acció → codi → dades → UML → prova → evidència

Referències als diagrames `D1–D9` definits a [UML](02-uml-pagines-actual-final-2026-10-09.md). Els fitxers de test es comproven per presència en llistat de `sif/tests/run-uc015-tests.php` o en PR; **cap test s'ha executat en aquest tall**.

| Acció | Pàgina / mètode | Dades / dependència | Diagrama | Proves candidates (NO EXECUTADES) | Estat |
|---|---|---|---|---|---|
| PK-A01 | `pagina_packs.php` / `pagina_pack.php` | catàleg, oferta | D1,D2 | navegador catàleg i preu | documental parcial |
| PK-A02 | `pagina_inscripcio_pack.php`, JS requestId | formulario navegador | D1,D3 | `PackPublicEnrollmentBoundaryTest` | implementat, no provat aquí |
| PK-A03 | `ajax/enviarInscripcioPack.php`: POST/origen/hash | `inscripcions`, connexió DB | D3,D6 | `PackEnrollmentTransportBoundaryTest`, `PublicWebMutationAuthorizationTest` | implementat, no provat aquí |
| PK-A04 | `beginTransaction`, INSERT N, `PACK_ORDINAL` | `inscripcions`, catàleg preus | D3,D6 | `PackEnrollmentAtomicityBoundaryTest`, `PackEnrollmentIdempotencyBoundaryTest`, `PackComponentAvailabilityBoundaryTest` | implementat, concurrència no verificada |
| PK-A04b | `PackConfirmationToken`, HTML correu | SMTP | D4,D7 | `PackConfirmationTokenBoundaryTest`, `PackMultiCourseCommunicationBoundaryTest` | codi visible, delivery no verificat |
| PK-A04c | `/pagaments/`, AJAX, `gp2` candidat | token/cookie/canvi d'URL | D4,D7 | `GroupedPaymentAccessTokenBoundaryTest`, navegador Chrome/Firefox | main incomplet / #271 DRAFT |
| PK-A05 | `pagina_pagament_grup_automatic.php` | consulta legacy | D4,D7 | `PackPaymentPrivacyBoundaryTest` | no certificat |
| PK-A06 | `PackPaymentGate::assertCanPrepare` + `SifPaymentIntentClient::create` | `inscripcions`→SIF/intent | D2,D5,D8 | `PackCheckoutBoundaryTest`, `PackPaymentGateTest`, `RedsysPaymentIntentTest` | implementat main |
| PK-A07 | notificació Redsys, cua | `redsys_notifications`, `redsys_callback_queue` (validar esquema concret) | D5,D9 | `RedsysPackWorkerEndToEndTest` | codi present / E2E no verificat |
| PK-A08 | `RedsysCallbackWorker::runOne`, staging/ledger/outbox | repositoris SIF + sync legacy | D2,D5,D9 | `RedsysPackInvoiceServiceTest`, `RedsysPackEvidenceVerifierTest` | incomplet acceptació dirigida |
| PK-A09 | confirmació i notificació final | registre cobrament, outbox, UC-058 | D5,D9 | SMTP real + callback dup | NO VERIFICAT |
| PK-A10 | scripts preflight/evidència, intranet excepcional | entorn i logs, conciliació | D8,D9 | `RedsysPackPreproductionBoundaryTest`, `RedsysPackPreproductionScriptTest` | script main no simula worker |

## 7. Criteris de finalització i registre de proves

- **Implementació:** targeta PR petita si cal extreure worker dirigit de #216, o cutover navegador de #271; no substituir canals compartits a cegues.
- **Proves en `sif_test*`:** sintaxi PHP, unitàries, límits, transacció/rollback, doble requestId, import compensat, N=2/N>2, DS_ORDER replay, callback dup/tardà, worker claim per ordre, ledger/outbox exactament una vegada, sync.
- **Preproducció:** prova navegador real, Redsys test signat, cua i worker real, verificació de dades i evidència pseudonimitzada; SMTP complet; enllaç legacy i reemissió gp2.
- **Desplegament:** només amb autorització separada, SHA de fitxers instal·lats, hostname i configuració cutover verificables.
- **Aquest tall:** inspecció estàtica GitHub de codi i PR, **zero proves PHP/MySQL executades**; GitHub Actions no presumpte. No es declara «UC completada».

**Coordinació:** dependències UC-003 i UC-063 (Redsys/cua/DS_ORDER), UC-006 (conciliació), UC-001 (emissió SIF), UC-058 (outbox/notificacions), UC-016 (frontera PACK/GRUP). Els canvis de components compartits requereixen revisió d'aquestes UC abans de merge.