# UC-090 · Expedient comercial de descompte aprovat després de cobrar (26/10/2026)

**Treball en PR #1295, DRAFT / NO-GO.** Afegeix una peça nova sense modificar productors UC-116, classificació fiscal UC-074 ni serveis UC-028/029/105. Decisió vigent `DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01` registrada en aquesta PR.

## Forat que resol parcialment

`discount_documentary_projection` de UC-116 només acredita una revisió documental projectable **abans** d'intent o factura; `DiscountEvidenceCommercialProjectionService` rebutja els casos facturats o ja cobrats. No s'ha de reutilitzar com si concedís automàticament un descompte després d'un cobrament. La UC-090 requereix un expedient separat, vinculat a una font comercial aprovada i al pagament real, que inicialment quedi **pendent de revisió fiscal**.

## Codi additiu escrit

- `sif/src/Service/LateDiscountPostpaymentApprovalJournal.php`: `record()` necessita transacció SIF del caller. Reconsulta amb `FOR UPDATE` que `UUID_PAYMENT` és un `CHARGE/CONFIRMED`. El lector de concessió s'injecta com a callback **de confiança, del servidor i amb evidència bloquejada**; no existeix encara cap endpoint que li proporcioni dades. Requereix vincle d'ID_INSC/IDPAG/UUID_PAYMENT, aprovació cronològicament posterior al cobrament, permís de l'actor, elegibilitat, acumulació i retroactivitat explícitament comprovades pel productor, abans/després congelats en **cèntims enters**, norma, motiu codificat, versions, empremta d'oferta i evidència privada.
- `sif/database/migrations/2026_10_26_000090_uc090_postpay_commercial_approval.sql`: proposta **NO EXECUTADA** de journal immutable amb referència i hash privat, unicitats `APPROVAL_ID`, `REQUEST_ID`, `SOURCE_REF`, FK al CHARGE, CHECK de reducció i estat només `PENDING_FISCAL_REVIEW`. Sense bytes del document ni dades personals sensibles al registre.
- `sif/tests/Unit/LateDiscountPostpaymentApprovalJournalFakePdoTest.php`: tests del contracte, snapshots i replay amb PDO simulat.

Una segona petició idèntica retorna `reused=true`; les diferències d'import, prova, versió o font s'han de rebutjar. La unicitat SQL ha de protegir també de curses que el doble PDO no pot reproduir. L'única escriptura nova és l'expedient comercial, **no** una emissió de factura, rectificació, devolució ni saldo. El retorn del servei força `fiscal_effect_authorized=false` i `financial_effect_authorized=false`; no emet enllaços, outbox ni correus.

## Contracte encara sense consumidor operatiu

La font `readLockedApproval` haurà de néixer d'un flux autentificat de Secretaria/gestió que estableixi realment la concessió *després de cobrar* (no el formulari del navegador ni el projector prepagament UC-116). Ha de bloquejar un expedient comercial durable propi i confirmar snapshot, autoritat, data, regla de retroactivitat i compatibilitat. Cal reconciliar després la relació WEB-SIF inter-BD, factura immutable, versions i diners abans de definir cap superàvit **liquidable**. Una proposta de descompte no és una prova de pagador legítim; aquest component **no** verifica titular de compte, targeta ni representant d'empresa.

L'adaptador futur que proveeixi `LateDiscountChoiceJournal` ha de confirmar UC-074, el pagador/representant i el superàvit real. En un cas de 100 € cobrats i 80 € de nou preu, l'expedient desa només la **reducció candidata** de 20 €; si s'han cobrat 50 €, no hi ha cap devolució per aquests 20 € sinó deute pendent de 30 €, subjecte a conciliació. Aquest journal no calcula devolucions automàtiques en cap dels dos casos.

## Estat i límits

- **IMPLEMENTAT EN BRANCA:** reader transaccional del CHARGE, guard de concessió posterior, journal append-only i proposta de migració.
- **PROVAT LOCALMENT:** `php -l` 2/2; runner PDO simulat 50/50 afirmacions PASS sobre la font local. Detalls i SHA a evidència separada.
- **NO EXECUTAT:** MySQL 8, DDL, locks físics, transaccions concurrents, rols a HTTP, lectura comercial real, fiscal UC-074, pagador, outbox, banca/AEAT, E2E/host.
- **PENDENT D'IMPLEMENTACIÓ:** productor comercial postcobrament amb permisos + prova privada; lligam transaccional del proveïdor de concessió; reconciliació i classificador fiscal; elecció autenticada i executor de devolució/saldo amb outbox i recuperació. També falta integrar els guards de prepagament als owners WEB/PAY.
- **Integració prohibida en aquest lot:** sense merge, desplegament, FTP, flags, DDL executat o moviments econòmics. Hi ha divergència a `registre-decisions.md` entre main i la branca #1295: no sobreescriure main.


## Addenda 26/10 — lectura congelada i verificació de la concessió

També implementat en aquesta PR `sif/src/Service/LateDiscountPostpaymentApprovalEvidenceReader.php`, blob `35f903c8916b3ed87db60f25c4a710401c25358e`: lector **de només lectura** de l'expedient creat pel journal. Necessita transacció SIF del caller, bloqueja amb `FOR UPDATE` la concessió i el `CHARGE/CONFIRMED`, confirma els IDs, `IDPAG`, data posterior al cobrament, imports exactes en cèntims, camp privat i reconstrueix tots els camps de la petjada `SNAPSHOT_HASH`. Divergències, manipulacions, factura/pagament aliens i fonts malformades fallen tancat.

`sif/tests/Unit/LateDiscountPostpaymentApprovalEvidenceReaderFakePdoTest.php`, blob `67a850ed957a990ef852b0bc374953d63553fccb`, prova **44 PASS / 0 FAIL** amb PDO simulat; `php -l` del lector i el test **2 PASS**. Sumant el journal escrit anteriorment, **94 PASS** i **4 lints PASS**, amb hashes comprovats dels quatre PHP. No són proves de transacció real, MySQL8, concurrència ni consumidor final.

**Lector i journal no constitueixen una font d'aprovació per si sols**: manca encara un productor autentificat que comprovi en dades reals la concessió comercial postcobrament. El lector retorna sempre `reconciliation_complete=false`, `available_surplus_cents=null`, `payer_party_key=null` i autoritzacions fiscals/econòmiques `false`. No fer-lo servir com a substitut del criteri fiscal UC074 ni de la validació de pagador bancari.


## Addenda 26/10 — pont únic WEB/IDPAG, pagament SIF i aprovació tardana

`sif/src/Service/LateDiscountPostpaymentGroupEvidenceService.php` (blob `997698ddee25e379a611da4d0cec490333672f29`) connecta, **sense mutacions**, la consulta global WEB+SIF de `LateDiscountPaymentGroupEvidenceService::inspect` i el nou lector d'aprovació `LateDiscountPostpaymentApprovalEvidenceReader::inspect`. Requereix transaccions WEB i SIF gestionades pel caller, reutilitza exactament el mateix `UUID_PAYMENT` a totes les lectures SIF i vincula `ID_INSC`, `IDPAG`, `SOURCE_REF`, `APPROVAL_ID`, snapshots i pagament. `bind()` rebutja evidències contradictòries, imports no enters, hashes no vàlids i qualsevol marca prematura de pagador, conciliació, autorització fiscal o diners.

El postcobrament segueix un recorregut **separat** del projector prepagament UC-116; l'estat resultant és `POSTPAY_COMMERCIAL_APPROVAL_FISCAL_AND_PAYER_REVIEW`. Encara que el grup tingui assignacions completes, el resultat **no** autoritza superàvit ni devolució. El test pur `sif/tests/Unit/LateDiscountPostpaymentGroupBindingPureTest.php` (blob `d938aa395845c48d841895a5f66518fa66a636b1`) ha executat **40 PASS / 0 FAIL i 2 lints PASS** sobre aquests dos blobs exactes. **Total de la continuació: 134 PASS, 6 lints PASS**, sempre en PHP local i amb PDO simulat / tests purs. Sense accés MySQL/WEB/HTTP real.

Resta pendent el productor real d'aprovació postcobrament, la integració autenticada des de Secretaria, la lectura autoritativa inter-BD en estat de commit verificat, pagador bancari i representació acreditats, procediment UC074, superàvit liquidable, elecció del client, sortides monetàries i outbox. **NO-GO / sense merge, DDL o despliegament**.
