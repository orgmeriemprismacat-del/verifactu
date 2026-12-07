# UC-090 — Auditoria selectiva i consolidació d'un preview de diferència, 24/10/2026

**Estat al tall inicial d'aquest dossier:** desenvolupament UC-090 PENDENT; en aquell moment només hi havia un helper de càlcul segur. **SUPERADA PARCIALMENT PER** [continuació d'implementació del 24/10](02-continuacio-conciliacio-eleccio-2026-10-24.md) pel que fa a la quantitat de components en branca. La UC completa continua sense wiring, NO-GO per cobrament, fiscalitat, notificacions i desplegament.
**Main revisat:** 62755589d449ea8ba2ce49a43f37bf2987e4bd74 (arbre afe6797798249234698bcf44f61077af77222dbc).
**AGENTS.md blob:** 8ece6077a291e927a528219a3fc70a4564fadaef.
**Fonts:** registre canònic de decisions, protocol DEC-GOV-2026-10-11-01, DEC-GOV-UC-DEV-2026-10-16-01, README del repositori i de SIF/Intranet, fitxa històrica UC-090 (blob 7bc7a953f29a18b67e0e57e440b769dd410a14a6), UML històric UC-090 (blob cea51f9c9e1f22ab358523a5657d206d3cf0c9bb), UC-116 i UC-019. No s'han promogut automàticament fitxes o UML històrics.

## Abast i contracte vigent que NO es pot relaxar

Resoldre un descompte sol·licitat/validat després de comprar requereix conservar sol·licitud, elegibilitat, evidència, regla/versió, actor, data de compra i data de validació; rellegir snapshot comercial original per línia, matrícula, intents Redsys, factures/rectificatives, pagaments, assignacions i receptor/pagador; calcular una diferència en cèntims exactes; classificar el resultat fiscal per UC-074 i l'econòmic per UC-028/029/105 quan correspongui. Cap descompte aprovat constitueix automàticament un pagament REFUND, una nova factura ni un canvi sobre una factura immutable. Dades sensibles de justificants mai dins el snapshot fiscal.

Variants a diferenciar: abans de la factura/intenció, DS_ORDER pendent sense cobrament, factura emesa no cobrada, factura emesa amb cobrament (incloses diverses fraccions), PACK/GRUP amb components i pagadors diferents. La línia comercial congelada i ID_INSC, no el seu ordinal/reordenació, determinen la quota. Per cada petició: REQUEST_ID, correlació, permisos/abast, idempotència de payload, versions/locks i journal REQUESTED/terminal recuperable. Si una dependència falla, aturar sense fer fallback al writer legacy. Comunicacions exclusivament postcommit i amb recipient verificat.

**Límit essencial:** l'UML històric conté hipòtesis de disseny, no és una autorització per triar unilateralment el tractament fiscal ni les regles d'acumulació. Les variants d'escenaris necessiten confirmació comercial/fiscal on no estigui resolta a decisions vigents; PENDENT VALIDACIÓ FISCAL per UC-090.

## Traçat real al tall main

1. WEB/checkout genera inscripció/oferta/intenció en serveis de les UC de compra; les polítiques de promocions temporals i snapshots congelats tenen fronts propis. No s'ha identificat cap productor que invoqui una comanda de descompte tardà UC-090.
2. Intranet: alumnes-validar-descomptes.php implementa vista acotada UC-019 i consulta metadades UC-116; el POST ajax/alumnes/sendMsgValidatCurosDescomptes.php és USOC-only, autoritzat/CSRF i no aplica genèricament un descompte tardà. El JS històric no acredita la seva connexió real per UC-090.
3. SIF: DiscountEvidenceResolutionService aprova/rebutja evidència UC-116 i desa el treball de projecció. DiscountEvidenceCommercialProjectionService limita l'acció a UC116_DOC NON_BILLABLE sense intenció/factura; rebutja casos facturats/pagats i exigeix conciliació separada. El repositori DiscountValidationRepository emmagatzema/consulta registres, no orquestra UC-090.
4. La factura inicial pot congelar el descompte amb InvoiceDiscountLineSplitter/InvoiceRepository. OperationalEventRepository pot annexar events genèrics però no una comanda idempotent de descompte tardà; ManualRectificationService, RectificationCommandService, ManualRefundActionService, CreditBalanceService i payment_action_event són mecanismes existents, **no** un classificador UC-090 connectat als consumidors.
5. En absència d'orquestrador UC-090, no hi ha un recorregut terminal verificat que persisteixi simultàniament la decisió comercial, la classificació fiscal, les assignacions/sortides econòmiques, els documents i les notificacions. NO marcar implementat.

**Errors/recuperació objectiu:** denegació rol/scope/CSRF -> 401/403, cap efecte; justificació o snapshot incoherent -> 409/422; conflicte de versió/replay contradictori -> 409 i incidència correlacionada; DB/lock/worker/AEAT/SMTP no disponible -> no executar via legacy, reintentar només fase pendent sobre journal durador; enviament de correu no crea nova operació; no repetir rectificativa ni sortida externa. Són criteris de prova, no comportament E2E acreditat a main.

## Inventari i comparació de procedència

| Path / peça | Blob/main o origen consultat | Estat UC-090 i acció |
| --- | --- | --- |
| sif/src/Repository/DiscountValidationRepository.php | main 3d542df687dd55359582a85f4c74cc24624bba8f | Ja consolidat com a repositori; no executa UC-090 |
| sif/src/Repository/OperationalEventRepository.php | main 9e9ff9d94460d7b4d4a14b7711f13301d292d5d0 | Ja consolidat; writer genèric, no idempotència de negoci UC-090 |
| sif/src/Service/DiscountEvidenceResolutionService.php | main 34ca55dafa8a8ef7634ad05c66ddc31c5465857a | Ja consolidat UC-116, no reutilitzar com a correcció de factura |
| sif/src/Service/DiscountEvidenceCommercialProjectionService.php | main existent, limita a UC116_DOC NON_BILLABLE | Ja consolidat com a projecció específica, casos facturats rebutjats |
| intranet/alumnes-validar-descomptes.php | main 1900b9801d88c295479b19845ce5a57050544d61; codi-drive 7921d95529; original 07cabc76ad | Adaptat i propietat UC-019/UC-116; no copiar pàgina antiga |
| intranet/ajax/alumnes/sendMsgValidatCurosDescomptes.php | main dc336e976dd7391b85f88baaf2eb6c17d139d064; codi-drive a8ff0df378; original 69258e6048 | Substituït per endpoint USOC segur; NO restaurar sessió/deserialització, mysqli o SMTP legacy |
| intranet/js/alumnes-validar-descomptes.js | main 42e4823e544496cfb873edffc9143ac1da3ea516; codi-drive dce06c04c5; original 4788bb3693 | Pendent de determinar el consumidor UC-090; no fusionar codi històric |
| codi-drive/intranet-actual/LegacyDiscountValidationLookup.php | origen d101b978d93a3ccccfdd64799635c8c51fbb5b37 | Substituït com a via nova: lookup directe legacy sense reconciliació SIF; no promocionar |
| sif/src/Service/LateDiscountLineDeltaPreview.php | NO existia a main; candidat blob 12a798f87844277bba31bf39495b0bf177b8e8e8 | **Nou, només a aquesta branca**; preview aritmètic sense efectes |
| sif/tests/Unit/LateDiscountLineDeltaPreviewPureTest.php | NO existia a main; candidat blob 2ae8cea7e6b2150d2514878e3ef2c9531e47c5d3 | **Nou, només a aquesta branca**; proves pures |
| LateDiscountDecisionService + endpoint/gateway + journal específic | No localitzat a main ni com a PR UC-090 | **Absent per UC-090**; pendent implementació i contracte |

**Diferent de l'origen no implica incorrecte.** Main aporta seguretat, perímetre UC-116/UC-019, intents i fiscalitat que els orígens no acrediten. original/ i codi-drive/ no s'han modificat.

## Frontera de PRs / no duplicar

- #1098, UC-116: components documentals, intranet, projecció i permisos; només branca, no promoure/editar els seus paths amb implementació competidora.
- #1292, UC-020 i variants: preus/promocions; #978 conserva el front del snapshot temporal. No substituir calculadors/flags ni congelació de preus.
- #1291, UC-091: trams de grup; #1099 i #1290 UC-016: pagador, grup i facturació; no implementar rebaixa per trams des d'UC-090.
- #1130 Intranet general i #1167/#1218 UC-002: editor/modal i mutadors GET; no reobrir vies antigues.
- #1225 UC-087: receptor fiscal; #1235 UC-023: cobrament manual; #1261 UC-058: comunicació de rebut; rutes consumidores, sense redissenyar-les aquí.
- No s'ha identificat PR/branch pròpia UC-090 a la cerca de PR, issues i branches del tall. Pot haver-hi feina amb altre nom: confirmar propietat abans d'integrar la comanda completa.

## Canvi de codi acotat en aquesta branca

LateDiscountLineDeltaPreview accepta exclusivament línies amb line_ref únic i id_insc positiu, base i descompte abans/després com a strings decimals exactes no negatius. No accepta imports de float, rebaixa superior a la base, doble identitat o augment de preu silenciós. Retorna net anterior/net nou i **candidate_reduction_cents** per component, estat NO_CHANGE o REVIEW_REQUIRED, sempre fiscal_action=UNCLASSIFIED i money_action=NOT_AUTHORIZED. Cap DB, HTTP, email, factura, càrrec, saldo, rectificativa, DDL o flag. **No connectar-ho al checkout** fins a tenir lector autoritatiu, elegibilitat versionada, classificació i comandament transaccional.

### Resultats i verificacions

- Revisió estàtica: aquest auditor ha inspeccionat els fitxers main indicats i les PR relacionades; no equival a validació funcional end-to-end.
- Proves executades localment: PHP 8.4.24; PHP lint del helper **PASS**, PHP lint de la prova **PASS**; sif/tests/Unit/LateDiscountLineDeltaPreviewPureTest.php **21 PASS / 0 FAIL** per imports exactes, components diferents, zero, duplicat, límits, invalidacions i cap efecte autoritzat.
- NO EXECUTAT: tota suite SIF de MySQL 8, HTTP/CSRF/HMAC, permís real, concurrency, Redsys, facturació, rectificativa, AEAT, documents PDF/QR, outbox SMTP, navegació, mapeig d'ID_INSC i línies de factura, DEV/PRE/PROD. GitHub Actions KO anteriorment: no atribuir PASS de CI.
- FAIL funcional de completitud: falta controlador de resolució UC-090 integrat amb elegibilitat i proveïdors de dades, decisions amb requestId, classificació fiscal i consumidors de pagament/credit.

### Matriu de proves pendents

| ID | Escenari | Oracle |
| --- | --- | --- |
| DT-90-01 | PACK reordenat pel preu | Vincular rebaixa a line_ref original i ID_INSC, no a posició actual |
| DT-90-02 | GRUP empresa pagadora, un inscrit elegible | No tornar diners al participant per defecte; preservar un sol CHARGE |
| DT-90-03 | Factura emesa, no cobrada | Rectificació/deute classificats quan pertoqui; zero REFUND |
| DT-90-04 | Factura/grup pagats i múltiples fraccions | Cobertura individual, no duplicació de document ni moviment |
| DT-90-05 | Replay mateix requestId amb imports diferents | Conflicte, zero segon efecte |
| DT-90-06 | Evidència arriba després del callback Redsys | Càrrec/UUID_PAYMENT immutable; operació en revisió, no sobreescriptura |
| DT-90-07 | Promoció caducada/incompatible | Elegibilitat versionada i decisió explícita abans d'efectes |
| DT-90-08 | Fallada DB / projector / SMTP posterior al commit | Recuperació per fase durable, no doble refund o correu |

### Pendent per declarar desenvolupament acabat

1. Decidir i documentar per tipus de descompte la retroactivitat, compatibilitat/acumulació, valor de data de sol·licitud vs aprovació, aplicació amb factura emesa i criteris de reemborsament/saldo, sense inferir aprovacions. Si és qüestió fiscal, PENDENT VALIDACIÓ FISCAL.
2. Implementar nou contracte de comanda UC-090 amb actor/scope/ACL, prova privada, source line estable, requestId+hash de payload i versions, primer preview read-only i confirmació, journal REQUESTED/resultat terminal, recovery after crash i outbox.
3. Rellegir dades autoritatives WEB+SIF: snapshots d'oferta, línies, pagador, invoices, DS_ORDER, payment allocations, refund exits. Bloquejar derivacions del navegador i versions incompatibles.
4. Integrar el classificador fiscal UC-074 i, segons resultat aprovat, el procés de rectificació i els serveis econòmics existents; mai aplicar UPDATE a la factura emesa.
5. Connectar Intranet després dels fronts propietaris, publicar proves unitàries, integració, idempotència, HTTP/role, MySQL8, E2E; activar res només amb autorització posterior.

### Configuració i dades d'entorn posteriors

Revisar esquemes sif_dev/sif_test/sif_pre i WEB corresponent, estat real de discount_validation/discount_evidence/work, invoices/payment_allocation, connectors de Secretaria WEB/PAY, permisos de DECIDE vs READ, arrels privades, HMAC, ordre de migracions ja aplicades, i reconciliació amb històric. Només inspeccionar i provar en una campanya autoritzada; aquest canvi no executa migracions ni processa cobraments. PROVES, VERIFICAT i DESPLEGAT són estats independents.

## Addenda 24/10/2026 — decisió expressa sobre cobrament i elecció del client

**DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01 — ACORDADA, només documentada en aquesta PR.** Vegeu [decisió versionada](../../../00-control/01-governanca/DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01.md) i entrada del registre de decisions (en la mateixa branca). **SUPERADA PARCIALMENT** la qüestió pendent d'aquest dossier sobre qui decideix entre devolució i saldo: **ho decideix el client pagador**, no Secretaria de manera unilateral ni una regla per defecte.

El pagament ordinari ha de seguir l'aplicació del descompte sol·licitat prèviament. Si el client sol·licita el descompte posteriorment i PrisMa l'aprova, conciliar l'estat real abans de calcular si queda deute o si hi ha superàvit. Si no s'ha cobrat prou per generar un import a favor, no presentar opcions de retorn/saldo: reduir el deute i tramitar la correcció fiscal si pertoqui.

En cas de superàvit confirmat, **sol·licitar al pagador** una elecció entre devolució i saldo; si no respon, conservar l'import pendent de decisió sense executar cap efecte econòmic. En GRUP/PACK, el participant bonificat pot no ser pagador: cal confirmar-ne la identitat i facultats. La tria no és una transferència, un crèdit generat o un REFUND. Cal un journal durador d'elecció, consentiment, idempotència i revalidació fiscal i econòmica fins al terminal.

**Codi addicional en aquesta PR:** LateDiscountCustomerChoicePolicy::plan() és una barrera de domini **pura**. Només consumeix un superàvit ja verificat per un proveïdor autoritatiu i una elecció ja autenticada per un futur servei; retorna NO_CONFIRMED_SURPLUS, AWAITING_CUSTOMER_CHOICE o CHOICE_RECORDED_PENDING_SETTLEMENT, sempre amb financial_effect_authorized=false. **No** comprova per si mateix la identitat ni el pagament ni desa la tria. Per tant, la UC segueix PENDENT d'orquestrador, read model real, binding de consentiment, classificació fiscal, servei de saldo/devolució, recuperació i notificacions. **No hi ha nou endpoint ni flags activats.**

**Proves locals noves:** PHP 8.4.24; lints del nou helper i de la prova PASS; 18 afirmacions PASS/0 FAIL, amb blobs Git comprovats. [Evidència](../../05-proves-i-evidencies/UC-090/2026-10-24-choice-policy-pure.md). NO EXECUTAT: MySQL, HTTP, rol/pagador real, Redsys, rectificatives, saldo bancari, E2E o desplegament.

**Tall posterior:** el main s'ha mogut de 62755589d449ea8ba2ce49a43f37bf2987e4bd74 a 0393b9b277791c08b3c16e25749151492b6e775a; el diff consultat correspon a altres fronts i no s'ha fet rebase automàtic. Abans de merge, revalidar el HEAD de main i els fitxers afectats per PR simultànies.

## Continuació i procedència posterior — 24/10/2026

**SUPERADA PARCIALMENT** la identificació de 'només un helper' en el tall inicial: aquesta mateixa PR ara inclou LateDiscountCustomerChoicePolicy, LateDiscountSettlementPreview i LateDiscountChoiceJournal, amb DDL preparat no executat. Vegeu el [dossier de continuació](02-continuacio-conciliacio-eleccio-2026-10-24.md) i les [proves locals acotades](../../05-proves-i-evidencies/UC-090/2026-10-24-settlement-journal-offline.md). Tot continua EN BRANCA i la UC funcional completa **NO ESTÀ INTEGRADA**. Es preserven els SHAs històrics dels fitxers antics, sense atribuir els nous blocs al baseline original de `main`.
