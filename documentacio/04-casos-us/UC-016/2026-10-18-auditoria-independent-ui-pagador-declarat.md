# UC-016 — Reauditoria independent i adaptació de la UI del pagador declarat (18/10/2026)

**Tall immutable:** `main@2d5d100555bb26e1e9e84a96ce5d5136bb31c919`, arbre `431b6652aded7f5d8eea57815c1fddebeee7170e`.
**Regles:** `AGENTS.md@8ece6077a291e927a528219a3fc70a4564fadaef`; `DECISIONS-FRACCIONAMENT-2026-10-11.md@1138901b8c50c0509c0cb8d7f348af2787dd7a06`; `DECISIO-PACK-GRUP-COBERTURA-2026-10-12.md@fa144e984a33cd97891aab008c14c14bb55c5bb7`; registre i protocol DEC-GOV consultats.
**Límit:** GRUP ordinari UC-016 i només dependències pròpies de WEB → PAY → SIF. No UC-016A/B, ni alta/baixa, ni nou executor PACK, ni canvi fiscal. Cap merge, FTP, DDL, activació de flags, cobrament, correu real o desplegament.

## Regla aplicable; antecedents

- `DEC-INT-PACK-GRUP-2026-10-12-01` i `DEC-FRAC-2026-10-11-01..06`: un únic CHARGE real per rebut; zero, una o N factures legítimes segons cobertura; N assignacions en cèntims exactes. FACTURA ÚNICA OBLIGATÒRIA PER IDPAG de la PR #240 **SUPERADA PER** la decisió de cobertura del 12/10. Receptor fiscal i pagador declarat no equivalen a titular bancari dels fons.
- Multireceptor amb fiscalitat no resolta: fail-closed/REVIEW; **PENDENT VALIDACIÓ FISCAL**. No confondre diversos alumnes amb diversos destinataris fiscals.
- `UC-016/01-fitxa-tracabilitat-2026-10-09.md@a6f8259fb1c4bb7d689a67a8027bc5e5bc8fa3dd` és històric en les afirmacions de factura única i primer callback que emet tota la factura. La correcció és propietat de #858 i #976, ara també proposada a #1099: no editar-lo competitivament ni reescriure l'històric.

## Recorrer el codi canònic, fallades i recuperació

1. `web/pagina_pagament_grup_automatic.php` i `web/js1619773569/mostrarPagamentGrupAutomatic.min.js` sol·liciten via AJAX la vista; `web/ajax/mostrar_pagina_pagament_grup_automatic.php` comprova el token gp2 o V1 durant el drenatge limitat per allowlist i el `IDPAG`; la vista `PagamentGrupAutomatic.php` llegeix les inscripcions G, responsable, `A_PAGAR` i pagat, no ha de reinventar el descompte comercial ni donar autoritat al HTML.
2. `web/pagina_confirmar_facturacio_grup.php` revalida token, `GroupBillingScopeReader` i `GroupBillingConfirmation` abans de PAY; el pagador es **declara**, no es verifica com a titular real de la targeta. `web/pagina_efectuar_pagament_grup_automatic.php` comprova POST, host/origen, import i callback; `SifRedsysGroupIntentClient` signa la creació o reús de l'intent GRUP (`DS_ORDER`, `SOURCE_ID=IDPAG:n|PAID_BEFORE:cèntims`, EUR, snapshot) a SIF. Absència de flag, identitat, confirmació o preflight coherent: NO obrir banc.
3. Redsys notifica a `sif/public/api/redsys/callback.php`; `redsys_notifications`, `redsys_payment_intent` i worker/cua SIF en validen signatura i estat, i `RedsysGroupInvoiceService`/`SharedReceiptWorkerBridge` han de coordinar `commercial_operation`, `factura`/línies, `payment_transaction` CHARGE, `payment_allocation`, `operation_line_invoice_link`, traça de fons i `fact_rels` sense dobles assentaments. La connexió de cobertures mixtes i diferents receptors no queda acreditada per una classe sola.
4. Postcommit: projecció WEB/legacy idempotent; error de projecció, replay o cua INCIDENT es concilia sobre **el mateix DS_ORDER**; no s'emet una altra factura o CHARGE per reparar-lo. `GroupPaymentNotificationService` produeix outbox `GROUP_RECEIPT_CONFIRMED`; el consumer privat ha de revalidar ledger, responsable i correu congelat; `RECEIPT_ONLY` sense factures d'alumnes adjuntes. Fallada o destinació dubtosa: espera/REVIEW, no SMTP inventat.
5. Redsys OK/KO només navega. `PayGroupReturnContext` conserva selector `groupview` privat, `web/ajax/consultar_estat_pagament_grup.php` → `PayGroupStatusClient` → `/api/redsys/group-status.php` de SIF amb HMAC i lectura de cua/CHARGE/assignacions. CONFIRMED només per rebut verificat; PDF/QR NOT_CHECKED; sessió vençuda, HTTP no disponible o dades contradictòries: mostra estat prudent i contacte amb secretaria, **mai segon pagament**.
6. `web/realitzaPagamentGrupAutomatic.php` és drenatge V1 signat cap a REVIEW, no via autoritzada d'escriptura fiscal. No restaurar `original`/`codi-drive`.

## Fonts, classificació i propietari

| Fitxer o capa | SHA/font i comparació | Classificació en aquest tall |
| --- | --- | --- |
| `web/js1619773569/mostrarPagamentGrupAutomatic.min.js` | `original` i `codi-drive/web-actual` `009cea22273c6e8c3cb4b6d2d6c07acf0cc0e5db`; `main` `5142a10b3979fc17b343e695312932acc5d581f2`; aquesta branca `a716b96473d49236e350586bc243f3e2a4724c98` | **ADAPTAT** selectivament, sense recuperar AJAX/legacy obsolets |
| `web/templates/vistes/paginaPagaments/html/inputDNI.php` | `original`, `codi-drive` i `main` `4e9f2ebe08a71f4d7407c58556a7056b0e189e95` | **JA CONSOLIDAT però compartit**; encara diu «alumne/a» al HTML original; la personalització només s'aplica al client GRUP amb token. Una futura adaptació servidor requereix coordinar-se amb el front vista #1078/#1099 |
| `web/PagamentGrupAutomatic.php`, `Template.php`, plantilles compartides | `main` del primer `b872b28974cddc3c6609f8f414ebb28f756a04b1`; #1078 i #1099 alteren vista, no a main | **PENDENT DE PROMOCIÓ** del front propietari, no duplicar |
| `web/inc/GroupBillingScopeReader.php`, `PayGroupReturnContext.php`, `web/pagina_efectuar_pagament_grup_automatic.php` | `main` existeix; #1051 i #1099 tenen deltes no integrats | **JA BASE CONSOLIDADA / ADAPTACIÓ PENDENT** dels propietaris |
| `sif/src/Service/LegacyGroupInvoicePayloadBuilder.php` | `main`, #872 i #976 mateix blob exacte `22727831112120f49338ba61912cb7c153b2a315` | **JA CONSOLIDAT** al codi; no promoure un segon builder |
| `sif/src/Service/RedsysGroupInvoiceService.php` | `main` `e5c82e953be81f22c0935b49037e2d7d4bf6e5e7`; #976 `fd2223195e262d8f11fa9898c3cd211775a0a0df` | **PENDENT DETERMINAR/CONCILIAR** amb #976/#1099, mai assumir que un blob diferent és incorrecte |
| `RedsysGroupPaymentStatusPolicy.php`, `group-status.php`, `PayGroupStatusClient.php` | Main existent; contracte no mutador | **JA CONSOLIDAT** com a lectura del rebut, NO prova E2E |
| `GroupReceiptMailPolicy.php` i relectura del ledger | #1017 i #1099 DRAFT | **PENDENT PROMOCIÓ** del propietari, sense segon compositor |
| `web/realitzaPagamentGrupAutomatic.php` | `main@240bb671b7dc96ccc24c3a86f27506f48fc31796` substitueix històric | **SUBSTITUÏT** el callback fiscal llegat per custòdia REVIEW-only |

## Defecte funcional de vista reparat en aquesta branca

Al `main` auditat, la plantilla compartida diu «NIF/NIE de l'alumne/a» i el JS de GRUP mostrava «Nom i cognoms del titular de la targeta»; aquesta última afirmació presumeix titularitat bancària que la declaració PAY no demostra. El JS també feia `.html().trim()` sobre un selector que pot faltar, amb risc de TypeError abans de mostrar errors. **Correcció selectiva:** al camí GRUP amb `group_checkout_token`, canviar les etiquetes de selector i de camp NIF/CIF/document alternatiu al pagador declarat només per GRUP amb token, tractar textos històrics i nous, i denegar un selector absent/desconegut sense enviar el formulari. Ni augmentar camps bancaris ni permetre pagament per una validació client: SIF continua sent l'autoritat.

Prova afegida: `web/tests/uc016_group_declared_payer_document_ui_no_db.cjs` (asserts de contracte sobre la font canònica); workflow `.github/workflows/uc016-group-declared-payer-ui-no-db.yml`. No cal modificar el manifest: `sif/config/pay-domain-deployment.json@2baaa37e0c4ff285035df63fb8f01d74091ce966` ja inclou el mateix JS WEB; `sif/config/pay-web-routes.php@4e671f343de20709d342178a87134da6e835fca5` també el declara.

## Estat de les PR i dependències al tall

- **MERGED**: #247, #862, #1002, #1032, #1041 i #1045. El seu contingut és a main però no pressuposa desplegament.
- **DRAFT no integrades**: #1078 vista, #1051 checkout/abast, #1017 ledger de correu, #976 consolidació de worker i #1099 integració selectiva PACK/GRUP/release. #872 continua oberta tot i que el builder monetari exacte ja és a main. #858 corregeix la fitxa històrica; #856 té el límit fiscal multireceptor; #1006 PACK comparteix parts i s'ha de reconciliar.
- **Observació estàtica per als propietaris #976/#1099:** `RedsysGroupInvoiceService::amount()` a main encara conté `number_format((float) $notification['IMPORT'], 2, '.', '')`. Afegir una regressió que rebutgi import no canònic (p. ex. 0.005 o cadenes desbordades) a la ruta signada, sense crear aquí una implementació competidora.

## Proves i NO-GO

| Nivell | Resultat al tall |
| --- | --- |
| Revisió estàtica de blobs i rutes, propietaris PR, lectura de codi | **PASS** de comprovacions documentals, no d'execució funcional |
| Node 22 — transcripció aïllada i fidel de `tipusDocumentPagadorGrup`, 3 suites (NIF, document alternatiu, formes invàlides) | **PASS 3/3** local, però no és la suite del repositori sencer |
| `node --check` + nou `node --test` de la font canònica en checkout GitHub, workflow CI | **NO EXECUTAT** al repositori: no hi ha checkout privat disponible a l'entorn local; GitHub Actions [run 39085061140](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/39085061140) apareix `failure`, però el job `117549763951` té **0 passos** i no té logs disponibles: no acredita cap FAIL de codi ni PASS de test |
| PHP, MySQL 8 amb dues connexions, cues/worker, Redsys, navegació real, SMTP/outbox, factura PDF/QR/AEAT, DEV/PRE/PROD | **NO EXECUTAT**; sense flags ni desplegament |

**Pendents posteriors:** conciliar #1099 amb les PR propietàries abans de merge autoritzat; validar imports/receptor/titularitat contra dades WEB i SIF reals; provar replays/fracccions/mixt/0,01 € i outbox; verificar físicament manifests WEB/PAY i sessions same-origin de l'entorn; comprovar drets d'accés i contingut de la vista #1078. L'UC continua PARCIAL / NO-GO i cap informe substitueix aquesta evidència.

**No s'ha creat cap decisió fiscal nova.** Aquesta nota actualitza l'estat verificat sense esborrar fitxes històriques ni declarar un desplegament o fusió inexistent.

---

## Revalidació del 18/10/2026 (continuació)

> **SUPERADA PARCIALMENT** la fotografia inicial d'aquest dossier sobre `main@2d5d1005`: `main` ha avançat 115 commits fins a `ad46034fa540eb50013149d2db46b833623e7eac`. **La regla funcional i els límits d'entorn no canvien.**

- La [PR #1163](https://github.com/orgmeriemprismacat-del/verifactu/pull/1163) s'ha reconciliat per **rebase selectiu**, sense merge, contra aquest nou `main`: commit de rebase `c260daf62e9f9b62634e8993f6ba8d5254ee3749`, **1 ahead / 0 behind** en el tall inicial. Es preserva l'antic HEAD `5a20cacd0e007b386f48f634aecfd2d83f56b6fc` a `backup/uc016-ui-before-main-sync-20261018-5a20cacd`. La branca ha continuat rebent proves/documentació; contrastar el HEAD just abans d'integrar.
- El JS original de `main` continua a `5142a10b3979fc17b343e695312932acc5d581f2` després d'aquests 115 commits, i el manifest PAY actual `sif/config/pay-domain-deployment.json@cb9ebd762c54d9fe8ab5ed67f104870d9acdeff7` inclou aquest JS. Cap canvi propi al manifest ni competició amb #1099/#976.
- **Defecte de presentació addicional confirmat** a `web/PagamentGrupAutomatic.php@b872b28974cddc3c6609f8f414ebb28f756a04b1`: el servidor encara genera el `label` «Nom i cognoms del titular de la targeta», tot i que el checkout `GroupBillingConfirmation` congela només un **pagador declarat**. #1078 i #1099 són propietaris d'aquest PHP; no se'ls edita. La PR #1163 adapta **només el label visible via JS quan hi ha `group_checkout_token`**; es manté el camp i la semàntica antiga de PACK/altres vistes. La propietat real de la targeta i dels fons segueix **sense verificar** per aquest camp.
- Nous blobs finals del lot UI: `web/js1619773569/mostrarPagamentGrupAutomatic.min.js@8f25a472f8c068541e34b9dd75a96c79c425613e` i `web/tests/uc016_group_declared_payer_document_ui_no_db.cjs@c261e1a490c56f7263dc7a49bfbfd435ce7388d6`.
- **PROVES REALMENT EXECUTADES**: càrrega del runner exacte amb motor V8 i emulació limitada dels mòduls Node `fs/path/assert/test/vm`, llegint el contingut Git exacte de la font: **10 suites PASS / 0 FAIL**, amb dues suites que executen el bloc real de reetiquetatge contra un adaptador mínim de DOM ($) per demostrar 4 canvis amb token GRUP i 0 sense token; i sintaxi de les dues fonts verificades per V8. Evidència immutabilitzada: [resultats](../../05-proves-i-evidencies/UC-016/2026-10-18-declared-payer-ui-v8.json). **NO equival a haver executat `node --test` natiu, ni un navegador real**; el workflow publicat queda per provar.
- El workflow anterior de la PR #1163 ([run 39085061140](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/39085061140)) apareix `failure` però job amb 0 passos; no atribuir un FAIL a les assertions ni un PASS a la CI.
- **Codi monetari no cobert per aquest lot:** `sif/src/Service/RedsysGroupInvoiceService.php@e5c82e953be81f22c0935b49037e2d7d4bf6e5e7` de main i `@fd2223195e262d8f11fa9898c3cd211775a0a0df` de #976 conserven `number_format((float) $notification['IMPORT'], 2, '.', '')`. La prova/correcció correspon als fronts #976/#1051/#1099; **no crear un segon worker ni un segon canvi a aquest fitxer**. Preservar la política monetària DEC-SIF i rebutjar subcèntims, exponents o flotants a l'entrada fiscal autoritativa, si la ruta exacta ho exigeix.
- **NO-GO UC-016 global**: abans de completar, coordinar les branques #976/#1099/#1051/#1078/#1017/#856, confirmar fiscalitat i provar fluxos reals MySQL8, doble worker, callbacks, fracccions, retorn, settlement, SMTP, AEAT i entorns. Sense merge, desplegament, migració ni flags en aquest treball.


- **Nova governança documental integrada a main**: `DEC-DOC-QUATRE-AMBITS-2026-10-17-01@50e93a7f9c55f3035924b980c3e524b62cc0bbe2` distingeix producte, compliment fiscal, desenvolupament i control, però **no ordena traslladar ni reclassificar dossiers durant integracions concurrents**. Aquest dossier és evidència de desenvolupament/control del UC-016; cap fitxa històrica ni UML s'ha promocionat per l'efecte d'aquest canvi organitzatiu. Tall documental posterior: `main@ae658a01e82964281ab362dd01c89dd441b589c4`.
