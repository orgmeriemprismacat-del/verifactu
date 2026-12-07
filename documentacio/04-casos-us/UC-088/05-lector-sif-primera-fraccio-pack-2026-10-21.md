# UC-088/05 · Lector SIF sota locks per a la primera fracció PACK (21/10/2026)

**Estat:** IMPLEMENTAT EN BRANCA PROPIETÀRIA #856, NO CONNECTAT AL COBRAMENT; consulta i planificació **sense efectes bancaris ni fiscals**.  
**Base canònica revisada:** `main@bf492db536817dd200d075a8308df656cd75fb84`.  
**Regla vigent:** [DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01](../../../00-control/01-governanca/DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01.md). **1 UUID_PAYMENT / CHARGE = 1 receptor fiscal.** Receptors diferents del mateix IDPAG exigeixen pagaments separats.

## Entrada, persistència i límits del lector

Codi: `sif/src/Repository/PackRecipientLockedUnbilledScopeRepository.php` amb mètode `lockFirstPaymentScope(PDO $db, string $uuidOperation, int $idpag)`.

- Exigeix una transacció SIF ja oberta i UUID/idpag canònics. Bloqueja `commercial_operation` via `FOR UPDATE`, valida exactament `PACK_PAYMENT`, `BILLABLE`, `EUR`, `READY_FOR_PAYMENT`, i origen congelat `IDPAG:n|PACK:n`. **Rebutja** una operació amb factura, intent o pagament preexistents. No obre transacció ni en fa commit.
- Comprova sota locks que **no hi hagi** cap `redsys_payment_intent` PACK pendent o històric ni `redsys_notifications` del mateix IDPAG, **ni cap** `payment_transaction` existent per aquell IDPAG, ni materialitzacions `operation_line_invoice_link` de l'operació, ni cap origen `fact_rels` de PACK. És intencionadament conservador i **no és vàlid per a una segona fracció o una factura preexistent**.
- Llegeix amb `FOR UPDATE` la família completa de 2..500 `commercial_operation_line` i el `commercial_operation_party` associat a cada línia. Exigeix `PARTY_ROLE='BILLING_RECIPIENT'` explícit, `PARTICIPANT_PARTY_KEY = PARTY_KEY`, NIF canònic ASCII de nou caràcters; **mai no dedueix el receptor del PAYER, alumnat ni formulari del navegador**. El stager PACK històric de main encara crea un `PAYER` comú, per tant **aquest lector el rebutja per disseny**, fins a tenir productor de participants fiscals per inscripció autoritzat.
- Verifica `SNAPSHOT_JSON.source_type=INSCRIPCIO` i `source_id` enter canònic, identificador únic per inscripció i `UUID_LINE`, ordinal consecutiu estricte, import `GROSS-DISCOUNT=NET` en cèntims i total de línies igual al contracte comercial. Manté `EXEMPT/E1` com a classificació limitada i no generalitza règims fiscals.
- Per **cada inscripció**, revisa `factura_linia` i `fact_rels` sota locks i falla si existeix una factura o un origen anterior no reconciliat; evita tornar a facturar imports ja materialitzats. No converteix una absència en permís d'emissió: és un lector de **primera fracció sense història prèvia**, no un classificador fiscal universal.
- Solament si passa les comprovacions, construeix files `LOCKED_RECONCILED` a partir de SIF i les lliura al `PackRecipientPaymentSlicePlanner` pur integrat per #1203. L'objecte resultant permet seleccionar quantitats per receptor però **no autoritza cap CHARGE, DS_ORDER, UUID_PAYMENT, factura, AEAT ni PDF**.

## Tests i errors

Nou runner: `sif/tests/run-uc088-pack-first-split-locked-reader-no-db.php` amb PDO/Statement sintètics. Prova dues inscripcions de dos receptors, assignacions separades, import exacte, blocatge SQL `FOR UPDATE` i negatives de pagaments previs, factura existent, fact_rels antics, rol `PAYER`, NIF no canònic, ordinal malformat, operació aliena, duplicats, totals inconsistents i intent encara pendent. Només consulta SELECT; un SQL de mutació fa fallar la PDO sintètica.

**Runner de contracte font:** `sif/tests/run-uc088-locked-first-split-static.cjs`. **20/20 comprovacions estàtiques PASS** executant el codi JavaScript exacte amb tres blobs GitHub del front propietari, en V8 aïllat. No és una execució PHP nativa ni una prova MySQL.

**NO EXECUTAT / AJORNAT:** PHP natiu del checkout complet, MySQL8 real, concurrència i deadlocks, reversió, Redsys, HTTP/HMAC, PDF/QR, XML/AEAT, SMTP, DEV/PRE/PROD. Els runners no acrediten fins que s'executin. No hi ha migracions, flags, canvis sobre dades reals, FTP, pagaments ni desplegament.

## Dependències concretes per tancar realment el cas

1. **Productor de receptors fiscals per inscripció** amb drets i confirmació al checkout, sense substituir `PAYER` històric pel pagador operatiu, amb persistència comercial SIF immutable. Ara és absent; aquest lector falla tancat.
2. **Lector de fraccions posteriors i factures prèvies**, conciliant `payment_allocation`, `enrollment_fund_movement`, propietat econòmica i rectificatives abans de calcular un segon saldo. Aquest adaptador només cobreix la primera fracció neta.
3. **Escriptor d'intent i cobrament per receptor** amb `DS_ORDER` i `UUID_PAYMENT` diferents, locks, reserva/idempotència, notificació, replays i recuperació postcommit. No es pot conectar aquest planificador pur directament a Redsys.
4. Verificacions funcionals i fiscals de #1006/#856, incloent pagadors tercers, tots els cèntims, E2E i efectes d'entorn. La validació de document internacional/tipus 07 segueix separada i OFF.

**Conclusió:** primera peça de lectura SIF implementada com a codi defensiu reaprofitant la base pura; l'executor complet d'UC-088 encara no està implementat. No fusionar #856 en bloc ni habilitar l'antic `planLocked` N receptors/1 CHARGE, retirat per #1200.


## Addenda 21/10/2026 — bloqueig bancari abans d'un CHARGE

S'ha afegit `SELECT ... FROM redsys_payment_intent WHERE IDPAG=? AND SOURCE_TYPE='PACK' ... FOR UPDATE` i `SELECT ... FROM redsys_notifications WHERE IDPAG=? ... FOR UPDATE`, abans de consultar `payment_transaction`. Un intent encara `PENDING` o una notificació signada pendent de conciliació no equivalen a absència de cobrament. El lector de **primera fracció** ha de rebutjar-los amb `409`, en lloc d'autoritzar una altra ordre potencialment duplicada. Les queries es fan sota la transacció externa ja exigida; no es crea cap fila.

El test `run-uc088-pack-first-split-locked-reader-no-db.php` inclou escenaris negatius de `pending PACK intent` i `orphan signed callback`, i espera **11 lectures sota locks** del cas positiu de dues inscripcions. La PDO sintètica rebutja consultes sense `FOR UPDATE` i mutacions SQL encadenades, però **no és una prova MySQL real**. `run-uc088-locked-first-split-static.cjs` aporta **23/23 comprovacions PASS en V8 aïllat sobre blobs GitHub exactes**; PHP natiu i interaccions realment concurrents **NO EXECUTATS / AJORNATS**. Per a segones fraccions, la presència de qualsevol intent o callback exigeix el lector ledger-aware encara pendent, no desbloquejar aquest guard.
