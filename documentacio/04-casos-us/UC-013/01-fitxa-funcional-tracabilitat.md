# UC-013 — Fitxa funcional contrastada i traçabilitat inicial (main 09/10/2026)

<!-- functional-review-139:2026-10-16 -->
> **Revisió funcional parcial 16/10/2026 · UC-013.** Les dues fonts de finançament USOC no són un descompte ordinari. Emissió de la factura entitat i cobrament de l'entitat continuen essent fets diferents.
> [Contrast, UML, fonts i criteri específic](revisio-funcional-2026-10-16.md). Tall `5693958af0e6f79311f35b75797d9f0b5db231cd`; no certifica totes les afirmacions de la fitxa ni proves/producció. Els estats antics es conserven com a antecedents del seu tall.
<!-- /functional-review-139 -->

> **Integració documental 10/10/2026 (origen PR #387):** aquest document conserva el tall inspeccionat de `main` i els SHAs històrics. No acredita paritat de producció, execució de tests ni integració dels canvis funcionals UC-013 pendents.\n\n**Cas:** orquestrar la doble facturació i els dos cobraments USOC per inscripció. **Abast acreditat:** lectura de fonts GitHub i contrast amb #223; NO certifica execució/deploy. Vegeu 00-auditoria-reconciliada-2026-10-09.md.

## Actors i límits de responsabilitat
- **Alumne:** presenta inscripció/afiliació i paga només el seu import.
- **Secretaria:** valida/denega afiliació, revisa cas, emet factura entitat, registra ingressos comprovats, tramita incidències.
- **Entitat USOC/FEUSOC:** confirma afiliació i és destinatària/pagadora d'una obligació fiscal separada (la sol·licitud no equival a confirmació ni cobrament).
- **SIF:** guarda factures, pagaments, idempotència, expedient fiscal i estat reconciliat.
- **Redsys:** acredita el cobrament de l'alumne per callback validat.
- **Administració autoritzada:** resol baixes/canvis; cap transferència tàcita entre pagadors.

## Regles funcionals d'acceptació
- Precondicions: ID_INSC + IDPAG inequívocs; TIPUS_DESC=4; VALID_DESC=1 abans d'emissió USOC; import alumne, import entitat, snapshot i facturació correctes; autorització i control d'idempotència.
- Dues factures amb receptor, import i estat de cobrament propis; factura emesa a entitat sense CHARGE fictici.
- FINANCING_RECONCILED només després de conciliar imports i estats de tots dos pagadors; factura entitat pendent/parcial no el tanca.
- Reintent amb mateix requestId/payload equival a reutilització; payload diferent amb mateixa clau exigeix CONFLICT.
- Error de SIF, rol, CSRF, desajust de preus/UUID, migració o handoff obliga resposta fail-closed; sense mutació silenciosa.
- Variant alumne 0/entitat 0 i tractament d'excessos queden PENDENTS de decisió; no suplir-los amb lògica improvisada.

## Pantalles / apartats / controls
1. Web pàgina de descomptes: condicions USOC; revisar diferència percentual pública 20% i 25% històric (origen comercial no resolt).
2. Web formulari afiliats: marca afiliació i curs, dades personals, enviament de sol·licitud. Fonts: codi-drive/web-actual/pagina_inscripcio_afiliats.php, InscripcioCursAfiliat.php i JS minificat. Endpoint d'alta llegit: codi-drive/web-actual/ajax/enviarInscripcioAfiliat.php (blob 73ea0d64; accés GET al principi). No copiar a web/ sense inventari i prova.
3. Intranet /alumnes/validar-descomptes/: pendents, botó SÍ/NO, botó confirmació, POST+CSRF+requestId. Fonts: alumnes-validar-descomptes.php (blob 7921d955), JS (blob dce06c04) i ajax/alumnes/sendMsgValidatCurosDescomptes.php (blob a8ff0df3).
4. Intranet Consulta/Modifica alumne: panell contextual USOC de consulta, reconciliar, emetre factura entitat, registrar cobrament. Font JS codi-drive/intranet-actual/js/alumnes-mostrar-alumne-usoc.js (blob 8d876977). La capacitat de lectura no implica capacitat de gestionar.
5. Pantalla autònoma alumnes-usoc-financament.php (blob b1cf6107): identificació ID_INSC/IDPAG, estat de les dues factures i pagaments, formularis de factura entitat i cobrament. Endpoint ajax/alumnes/usocFinancament.php (blob a5cf9485): POST, same-origin, CSRF i permís al servidor.
6. Modal canvi de curs: revisió del lifecycle guard, previsualització, pricing destí; endpoint realitzarCanviCurs_CanviCurs.php (blob 88525cee). Camí EXECUTABLE SIF COURSE_CHANGE només candidat #223, no a main.
7. Baixa: UsocCancellationExecutionService a main; comprovar HMAC, actor, rectificació i fons per pagador, més E2E.
8. API SIF: sif/public/api/usoc/manage.php (blob c7624f4c), POST intern signat, accions de lectura/validació/facturació/cobrament/conciliació/baixa; la disponibilitat de les accions concretes de canvi de curs correspon a la PR #223, no a main.

## Matriu UC → acció → pàgina/codi → dades → diagrama → prova/estat

| ID | Acció i superfície | PHP/JS o servei verificat a main | Dades / integració | UML en 02 | Prova / evidència |
|---|---|---|---|---|---|
| US13-A01 | Consultar condicions, web | PaginaDescomptesUsoc.php (històric) | preus, TIPUS_DESC | A | prova de percentatge PENDENT |
| US13-A02 | Sol·licitar, formulari web | enviarInscripcioAfiliat.php (còpia) | inscripcions, IDPAG, VALID_DESC | A,B | GET/CSRF/SQL E2E PENDENT |
| US13-A03 | Validar o denegar, intranet | alumnes-validar-descomptes.js → sendMsgValidatCurosDescomptes.php → UsocValidationDecisionService | VALID_DESC; usoc_validation_decision, REQUESTED/COMMITTED/REVIEW_REQUIRED | A,B,C | tests històrics, SHA actual NO PROVAT |
| US13-A04 | Emissió alumne Redsys | RedsysUsocInvoiceService::issueFromIntentSnapshot() | factura alumne, payment, usoc_financing_case | A,B,C | suite històrica, SHA actual NO PROVAT |
| US13-A05 | Consulta cas, intranet / API | alumnes-mostrar-alumne-usoc.js → usocFinancament.php → manage.php | usoc_financing_case, factura | A,B | HTTP E2E NO PROVAT |
| US13-A06 | Emissió entitat, formulari | UsocEntityInvoiceService::issueEntityFromExplicitInput() | factura entitat, fact_rels, usoc_financing_case | A,B,C | prova MySQL actual NO PROVADA |
| US13-A07 | Cobrament real entitat | UsocEntityPaymentService::registerByEntityInvoiceUuid() | payment/allocation, saldo entitat | A,B,C | ingrés i repetició NO PROVATS en entorn |
| US13-A08 | Reconciliar, botó intranet / CLI | UsocCaseReconciler::reconcile() | estat per factures i imports | A,B,C | comparar float/DecimalAmount PENDENT |
| US13-A09 | Baixa, modal intranet | UsocLifecycleGuardService / UsocCancellationExecutionService | usoc_lifecycle_execution, rectificació i refund | A,B,D | regressió i doble pagador pendents actuals |
| US13-A10 | Canviar curs, modal intranet | main: guard + planner; #223: preview/prepare/bind/handoff/executor candidat | matrícula destí, lifecycle, factura, fons, Moodle | A,C,D | migracions, fallades parcials, PRE PENDENT |

*Les columnes d'UML contenen models de REPOSITORI ACTUAL i FINAL CANDIDAT, no evidència de producció. Les referències de fitxers històrics es detallen a 00.*

## Dependències i contractes de frontera

- **UC-019/020:** afiliació, concessió, denegació i protocol durable. Evitar doble implementació de la decisió.
- **UC-003/063:** callback Redsys i intenció pagament alumne.
- **UC-001/002/004/005/007:** emissió, cobraments, consulta i rectificatives; validar ownership i atomisme.
- **UC-006/027:** canvi de curs, baixa, fons i devolucions; PR #217 i #303 no es poden sobreescriure amb el #223.
- **UC-071/074:** comunicacions i representació fiscal / AEAT; no assumir el seu contracte sense revisar.
- **Infra:** configuració SIF, claus HMAC, rol menu/manage, feature flags, connexions legacy web/intranet i preproducció.

## Estats de lliurament

**DOCUMENTAT:** aquesta fitxa és un tall parcial contrastat del main. **IMPLEMENTAT:** codi main de doble factura/entitat/reconciliació/baixa (no valida comportament). **PROVAT:** NO al SHA actual. **VERIFICAT:** estàtic en fragments i fitxers especificats; NO funcionalment. **DESPLEGAT:** NO VERIFICAT. **PENDENT:** revisió completa de cada modal, endpoint, relacions SQL, original complet, exercicis de concurrència, QA/CI, render UML, canvi de curs i decisions fiscals.

**Criteri final d'acceptació:** passar matriu de proves 03 amb run SHA final, migracions MySQL, preflights, traces, E2E PRE i evidència d'operacions separades per pagador. Mai desplegar durant aquesta auditoria.
