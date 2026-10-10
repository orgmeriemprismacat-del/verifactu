# UC-013 — Reconciliació real de repositori, 09/10/2026

> **Integració documental 10/10/2026 (origen PR #387):** aquest document conserva el tall inspeccionat de `main` i els SHAs històrics. No acredita paritat de producció, execució de tests ni integració dels canvis funcionals UC-013 pendents.\n\n**Objecte:** doble facturació i finançament USOC; extensió de baixa i canvi de curs. **Estat: AUDITORIA PARCIAL CONTRASTADA / NO-GO INTEGRACIÓ EXECUTABLE.**

## 0. Font de veritat i concurrència

- Base GitHub comprovada: main@a3f576f8cd0b55eb55b566a14543aaab14440860, 09/10/2026. No representa producció.
- Historial a `documentacio-pendent-validacio/06-fitxes-funcionals/uc-013.md` (blob 16ecaa63ed632f1d090c5cdbbcb99bf8a9e3889a), auditoria històrica (blob eff2345a1439add39a53690409a94e2aca290b85) i activitats (blob eb7d7549b0c3bb2353c1cd4a797f27c17bfe0c82). Preservar; no promocionar automàticament.
- PR #152: head d8ba9f9074f1a88c26a3503b889d071191be1a0d; comparada avui amb main: ahead 46, behind 2389, NO mergeable.
- PR #223: head 493f911e424b1fb9bf1a50e1233b20a59a1cfdb7; comparada avui amb main: ahead 157, behind 307, NO mergeable.
- Les PR #109 i #120 s'indiquen substituïdes en la seva descripció; no importar-les.
- Documentació de #223 al seu HEAD deixa rastre de PASS de comprovació estàtica i fracàs de runners Actions sense steps. No és prova PHP/MySQL ni test E2E real del SHA actual.
- Treball paral·lel: UC-006 PR #217/#303 i UC-001/005/007, Redsys i altres PR poden tocar endpoints legacy, Intranet.php, factura, fons i config SIF. Qualsevol adaptació executable exigeix revisió dels consumidors i nova comparació contra main.
- Aquesta branca només conté evidència documental específica de la UC-013. **No modifica** original/, sif/, codi-drive/ ni carpetes d'aplicació. No hi ha cap desplegament.

## 1. Quatre perspectives (no intercanviables)

| Àmbit | ORIGINAL | PRODUCCIÓ ACTUAL | DESENVOLUPAT verificat a Git | FINAL objectiu |
|---|---|---|---|---|
| Sol·licitud USOC | `original/web/pagina_inscripcio_afiliats.php` blob 187ee8bdf0a9641f7167846bb6b739570fd441ad | **NO VERIFICAT** | `codi-drive/web-actual/ajax/enviarInscripcioAfiliat.php` blob 73ea0d64f81a03718d6f49a9b5b7feeac8361fc4 | Sol·licitud traçada, validació afiliació separada i idempotència |
| Gestió afiliació | `original/intranet/alumnes-validar-descomptes.php` blob 07cabc76adcbd05ad0d17e142d56441d5ac8ebe4 | **NO VERIFICAT** | còpies intranet amb POST+CSRF i decisió SIF durable | No concedir el dret sense validació autoritzada, transició rastrejable |
| Factura alumne | Font original específica pendent d'inventari exhaustiu | **NO VERIFICAT** | `sif/src/Service/RedsysUsocInvoiceService.php` blob c7d981eeaac44e5a55aa4f285f2be849029d6f98 | Import alumne exclusiu, Redsys validat, checkpoint |
| Factura entitat | Pendent d'inventari original | **NO VERIFICAT** | `sif/src/Service/UsocEntityInvoiceService.php` blob 6e3594543b6db0ada7a6350d6e4ecec1c320da68 | Factura fiscal separada sense cobrament fictici |
| Conciliació | Pendent | **NO VERIFICAT** | `sif/src/Service/UsocCaseReconciler.php` blob c323ea043ebb9d86136f1a797f423574c96870a1 | Només FINANCING_RECONCILED si les dues parts estiguin realment cobertes |
| Baixa USOC | Legacy per inventariar | **NO VERIFICAT** | `sif/src/Service/UsocCancellationExecutionService.php` blob 455a6fb96c6f151abe0ac83639af4adfb5d30246 | Efectes fiscals i econòmics independents per pagador |
| Canvi curs USOC | Legacy per inventariar | **NO VERIFICAT** | No integrat a main. Candidat #223 inclou executor, checkpoints, migracions | Handoff acadèmic durable abans d'efectes fiscals, idempotència i compensacions |

## 2. Troballes directes sobre main

**A. El SIF d'alumne i entitat existeix, però no equival a finançament tancat.**
- `RedsysUsocInvoiceService::issueFromIntentSnapshot()` a L43+ fa factura alumne, registra cas pendent i torna entity_invoice_pending; no emet ni cobra l'entitat.
- `UsocEntityInvoiceService::issueEntityFromExplicitInput()` a L30+ comprova expedient, identitat i factura alumne, emet la factura de l'entitat i deixa payment_registered=false.
- `UsocEntityPaymentService::registerByEntityInvoiceUuid()` a L17+ registra cobrament propi i invoca reconciliació. La comprovació no és un ingrés bancari real sense evidència d'operació.
- `UsocCaseReconciler::reconcile()` L15-65 consulta les dues factures; estats de sortida: PENDING_ENTITY_INVOICE, ENTITY_INVOICED, ENTITY_PARTIAL, FINANCING_RECONCILED o REVIEW_REQUIRED segons dades.

**B. Punt de risc monetari de main: conversions float.** `UsocCaseReconciler::invoiceState()` L68+ i `sameMoney()` L85+ fan number_format((float) ...). `UsocEntityInvoiceService::positiveMoney()` L149+ fa (float). PR #223 incorpora DecimalAmount i cèntims enters per evitar comparacions aproximades, però s'ha de reconciliar i provar sense importar canvis transversals a cegues.

**C. El canvi de curs executiu NO és a main.** `sif/database/migrations/2026_10_02_000032_add_usoc_lifecycle_execution.sql` blob 1039d7c58c11b0fa0fcb8927e998338c961a1045 restringeix OPERATION a CANCELLATION i STATE a REQUESTED/COMPLETED/REVIEW_REQUIRED. #223 proposa migració 000033 per ampliar OPERATION, migració 2026_10_08_000001 per singularitzar COURSE_CHANGE actiu i serveis especialitzats per preparar, vincular, executar i fer handoff. **El workflow documentat de #223 no prova que la migració s'hagi aplicat ni que els serveis funcionin en MySQL real.**

**D. Entrades/seguretat del desenvolupat existent.** `codi-drive/intranet-actual/ajax/alumnes/usocFinancament.php` blob a5cf948502f6d6dc0aa82924dde8b91ea1e4be41: POST, same-origin, CSRF, permís abans de mutar. `sif/public/api/usoc/manage.php` blob c7624f4ca33ce97e489e05ec9a6222cc18215e8b: POST i autenticació interna HMAC via context (revisar claus i rols d'entorn). `codi-drive/intranet-actual/ajax/alumnes/sendMsgValidatCurosDescomptes.php` blob a8ff0df3782e5e2cf53400cc48f9c044804427af: POST, CSRF, rol, requestId; invoca validació en dues fases quan TIPUS_DESC=4. **Els secrets, permisos desplegats i same-origin real de PRE/PROD no s'han verificat.**

**E. Superfície web encara per corregir:** la còpia `codi-drive/web-actual/ajax/enviarInscripcioAfiliat.php` conté entrada de dades de sol·licitud via $_GET a les primeres línies. Cal verificar ruta publicada, consumidors, proteccions, CSRF i transacció abans de traslladar-la a web/; no traspassar el fitxer sencer ni afirmar vulnerabilitat explotable sense prova.

## 3. Inventari de destinació i decisió

| Candidat | Decisió avui | Justificació |
|---|---|---|
| original/web i original/intranet | **CONSERVAR SENSE CANVIS** | Evidència històrica, no PROD |
| sif/ (serveis USOC integrats a main) | **CONSERVAR IN SITU** | Nucli compartit implementat |
| codi-drive/web-actual/ajax/enviarInscripcioAfiliat.php | **PENDENT** | GET, includes, destinataris, SQL i segurització no validades |
| codi-drive/intranet-actual/** | **PENDENT SELECTIU** | La branca #223 modifica còpies, no la superfície canònica intranet/; mapar tots els consumidors primer |
| PR #223 serveis COURSE_CHANGE + migracions | **CANDIDAT NO INTEGRAT** | 307 commits darrere main, CI actual sense execució; migració i altres UC solapades |
| PR #152 | **NO IMPORTAR EN BLOC** | 2389 commits darrere main, duplicats i dependències transversals |
| documentacio-pendent-validacio/ | **CONSERVAR** | Fonts històriques intactes |
| documentacio/04-casos-us/UC-013/ | **CREAR AUDITORIA PARCIAL VIGENT** | Evidències amb estat explícit; no declarar entregada |

## 4. Bloquejos abans de canvi executable/merge

1. Reconciliar semànticament #223 respecte main recent, fitxer a fitxer i contra PR compartides, especialment UC-006, UC-005, UC-002 i UC-019.
2. Corregir i executar amb MySQL les migracions COURSE_CHANGE, guard únic, handoff, reserva destí, recuperació de fallades parcials i fons per pagador.
3. CI runnable al SHA final: no comptar els jobs no assignats a runner com a PASS.
4. Preflight runtime SIF+intranet, comparador de configuració HMAC, flags i rols, E2E navegador PRE i evidències.
5. Decisions comercials/fiscals: alumne=0, entitat=0, 20% públic vs 25% històric, EXEMPT/E1, excessos de fons.
6. Producció: no hi ha hashes/versions evidenciats; qualsevol atribut «desplegat» és **NO VERIFICAT**.

**Llegenda d'aquesta peça:** DOCUMENTAT parcial / IMPLEMENTAT a main (doble factura, conciliació, baixa) / PROVAT en SHA actual **NO** / VERIFICAT: lectura estàtica dels fitxers i blobs indicats / DESPLEGAT **NO VERIFICAT** / PENDENT: integració de canvi de curs i proves.

Enllaços de control: [PR #223](https://github.com/orgmeriemprismacat-del/verifactu/pull/223), [PR #152](https://github.com/orgmeriemprismacat-del/verifactu/pull/152). Revalidar main/heads abans de qualsevol següent commit funcional.