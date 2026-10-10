# UC-002 / UC-006 — Custòdia i traçabilitat íntegra dels diners de PrisMa

**Tall documental:** 10/10/2026. **Abast:** cobrament fins a destinació final, amb reconstrucció del pagador real i sense duplicar ingressos.  
**Estat:** especificació concreta + detector read-only en aquesta PR. **NO** és un certificat de completitud real. Aquesta PR NO duplica les migracions/execucions de #215 (UC-002) i #217 (UC-006).

## 1. Principi que hem de garantir

**Cada entrada real de diners ha de tenir un identificador d'origen immutable i un destí explícit; cada euro aplicat/traspassat/retornat ha de conservar la relació amb un import d'origen preexistent.** També han de quedar les quantitats encara sense assignar o pendent de conciliació. Mai inventar `CHARGE` per una compensació interna.

Distingir tres registres lògics diferents:

1. **Tresoreria real:** `payment_transaction` (CHARGE, REFUND), identitat del banc/Redsys/transferència, import brut i referència externa, amb deduplicació `payment_external_receipt_claim` quan correspongui. Una ordre de devolució **no és** una devolució efectivament confirmada. El registre SIF per si sol no acredita la confirmació del banc.
2. **Destinació fiscal/contractual:** `payment_allocation` vincula el moviment a factura(s); `factura_linia`, `fact_rels` i origen comercial indiquen curs, inscripció i receptor. Factura rectificativa canvia la **contraprestació/document**, NO moviment bancari.
3. **Custòdia per inscripció:** `enrollment_fund_movement` registra `EXTERNAL_ALLOCATION`, `INTERNAL_TRANSFER`, `REFUND_EXIT`, `CREDIT_CREATE`, `COMPENSATION_ALLOCATION`, `NON_RETURN_EXIT`, `REVERSAL`. `credit_balance` conserva el passiu/crèdit intern. La **procedència entre moviments** s'ha dissenyat a #217 a `enrollment_fund_movement_provenance` (`UUID_MOVEMENT`, `UUID_SOURCE_MOVEMENT`, `IMPORT`, `CONSUMES`), i **ara consta a `main` amb el mateix contingut del repositori de la PR #217**. Això no acredita que la migració estigui aplicada a cap servidor concret.

**No es crea una nova taula general de diners**: la provenance de #217 ja consta al codi de `main`; #215 segueix pendent de revisió/integració selectiva. No donar per aplicades migracions a cap BD sense comprovació.

## 2. Exemple de recorregut que ha de poder reconstruir la consulta

Exemple sintètic d'un pagament **210 €**, 1 única entrada externa `CHARGE #P1`:

| Pas | Taula | Tipus i relacions | Import | Interpretació |
| --- | --- | --- | --- | --- |
| 1 | `payment_transaction` | `P1`, `CHARGE`, Redsys/transferència confirmat externament | +210 | **Un** cobrament real |
| 2 | `payment_allocation` | `P1 → F1 del pack` | 210 | Atribució a factura; **no nou cobrament** |
| 3 | `enrollment_fund_movement` | `P1 → ID_INSC A` | +120 | Assigna part a curs A |
| 4 | `enrollment_fund_movement` | `P1 → ID_INSC B` | +90 | Assigna part a curs B; 120+90=210 |
| 5 | `enrollment_fund_movement` + provenance #217 | `A → C`, origen A/P1 | 50 | Traspàs intern, **0 € bancaris nous** |
| 6 | `payment_transaction` + `REFUND_EXIT` + provenance | `A/P1 → refund R1` | 40 | **Sortida externa** única, amb prova bancària |
| 7 | `credit_balance` + `CREDIT_CREATE` + provenance | `A/P1 → crèdit CR1` | 30 | Dret intern a usar després, **sense sortida de banc** |
| 8 | `COMPENSATION_ALLOCATION` + `credit_balance` | `CR1 → nova inscripció D` | 30 | Aplicació del mateix diner, **sense ingrés duplicat** |

Al final A = 0 de fons pendents d'assignació (120−50−40−30); B = 90 i C = 50 continuen comptabilitzats en el seu estat corresponent, sense suposar automàticament que són reemborsables. D té 30 de crèdit aplicat: **no són 30 € addicionals ingressats**. La disponibilitat comptable i el dret legal a devolució no són el mateix.

El registre de rectificativa fiscal que pugui correspondre per A/B/C és una **quarta dimensió**, diferenciada del recorregut de pagaments.

## 3. Invariants obligatòries (acceptació transversal)

| ID | Invariant | Com es verifica |
| --- | --- | --- |
| M-01 | Una entrada bancària/Redsys efectiva ha de tenir identitat externa unívoca i un sol `payment_transaction(CHARGE)` | Comparar extracte/callback autoritatiu + `payment_external_receipt_claim`; callbacks repetits no duplicaran P1 |
| M-02 | La suma `payment_allocation.IMPORT_ASSIGNAT` coincideix amb `payment_transaction.IMPORT` segons el seu tipus | `PaymentPayloadValidator` ja aplica sumes en escriptura; **auditoria read-only** comprova existents |
| M-03 | Si el pagament finança inscripcions, la suma de `EXTERNAL_ALLOCATION` per `UUID_PAYMENT` coincideix amb la part corresponent a inscripcions | `PaymentEnrollmentFundAllocationService` a #215; altres canals s'han d'adaptar |
| M-04 | `REFUND` confirmat té prova externa, `payment_allocation` i una o diverses `REFUND_EXIT` (o assignació pendent formal explícita) fins al seu total | **P0:** `ManualRefundService` si manca `source_enrollment_id` pot crear REFUND sense `REFUND_EXIT` |
| M-05 | Transfer A→B no genera CHARGE; surt A i entra B amb suma neta zero | `INTERNAL_TRANSFER` i `enrollment_fund_movement_provenance` #217; permet A→B→C |
| M-06 | Cada consum `REFUND_EXIT`, `CREDIT_CREATE`, `NON_RETURN_EXIT` i transferència té fonts concretes amb suma d'imports exacta, no repeteix el mateix saldo origen | Grafs `CONSUMES` de #217, sota transacció i locks; no reconstruir fonts amb FIFO posterior inventat |
| M-07 | Crèdit intern es crea consumint dret ja ingressat; aplicació disminueix `credit_balance.IMPORT_DISPONIBLE` i augmenta atribució destí sense nou CHARGE extern | `CreditBalanceService`, `COMPENSATION_ALLOCATION`; titular i compatibilitat amb receptor |
| M-08 | L'empresa/responsable, alumne i USOC mantenen pagador/factura/titular correctes; no compensar comptes de tercers només perquè `ID_INSC` coincideix | UC-013: dos pagadors/dos F1; UC-016 grup; UC-110 amics |
| M-09 | `REVERSAL` no fa DELETE/UPDATE de l'original; s'enllaça a `REVERSES_UUID_MOVEMENT` i no pot provocar saldo negatiu | Proves d'UC-006, cap doble reversió |
| M-10 | Factura rectificativa S/I, anul·lació o subsanació fiscal **no crea automàticament** REFUND/CHARGE/CREDIT | E2E UC-005/074 + UC-006 per escenari |
| M-11 | Devolució bancària iniciada, fallada o pendent **no és** una sortida confirmada; confirmació real a nivell de proveïdor i reintents idempotents | Conciliació externa específica per Redsys/transferència; manca en rutes manuals |
| M-12 | Cap ruta HTTP/CLI/worker/intranet/web pot crear `payment_transaction` sense el writer canònic i la política d'atribució de fons aplicable | Inventari de superfícies + proves de contracte; UC-002 #215, UC-006 #217 |
| M-13 | La reconciliació de l'extracte ha de detectar **diners al banc que no apareixen al SIF**, i moviments del SIF que no tenen comprovant extern | No resoluble consultant només taules SIF; cal import/balance de proveïdor i un estat `UNMATCHED/SUSPENSE` controlat |
| M-14 | Tots els registres tenen actor/canal, motiu, data del moviment, correlació i idempotència; 2 clients simultanis no consumeixen el mateix saldo | `payment_action_event`, `operational_event`, `enrollment_fund_movement`; E2E concurrència |
| M-15 | Liquidacions TPV poden tenir comissions; banc net != import brut de compra, però la diferència ha d'estar conciliada com a despesa/comissió, no com a saldo perdut | Conciliació d'extracte TPV i comptabilitat, pendent model exacte |

## 4. Escenaris PrisMa amb proves específiques

| UC / situació | Prova imprescindible |
| --- | --- |
| 014 curs normal Redsys | 1 CHARGE + 1 F1 + 1 assignació línia/inscripció + 1 lot origen; callbacks duplicats 0 ingressos nous |
| 015 pack de 2 cursos | 1 CHARGE, 1 F1 amb 2 línies, 2 `EXTERNAL_ALLOCATION`; suma línies = cobrament |
| 016 grup/empresa | 1 F1 amb N participants i 1+ cobraments; cadascuna de les línies/quotes atribuïdes correctament, cap pagament personal fictici |
| 002 cobrament de factura anterior | 1 CHARGE sobre F1 existent, sense segona F1; multi-inscripció inequívoca; casos ambigus a REVIEW |
| 004 factura abans de pagar | 1 F1 i 0 CHARGE fins rebre diners; quan arriben, mateix UUID_FACTURA i `EXTERNAL_ALLOCATION` |
| 006 devolució | `REFUND` efectiu i `REFUND_EXIT` amb mateix UUID_PAYMENT; import no supera fons i prova bancària |
| 026/071 canvi A→B→C | cada `INTERNAL_TRANSFER` amb arestes `CONSUMES` fins al CHARGE origen, 0 ingressos duplicats |
| 027/072 baixa sense retorn | `NON_RETURN_EXIT` si s'acorda consum del dret, amb motiu; no inventar REFUND |
| 029/029a saldo i compensació | `CREDIT_CREATE` + `credit_balance` + `COMPENSATION_ALLOCATION`; propietari vàlid i sense CHARGE bancari |
| 013 USOC | 1 CHARGE alumne + 0/N ingressos reals entitat segons estat; **factures separades** i devolucions per pagador |
| 017/018 regal | 1 CHARGE comprador + 1 factura original; bescanvi 0 noves entrades bancàries; rastrejar valor del dret quan canvia el beneficiari |
| 104/105 excés/repartiment | ingrés duplicat real: REFUND separat sense R automàtica; redistribució de pagament: no crear CHARGE fictici |
| 012 morositat | Deute reclamat, no refund ni R3 automàtica; si entra un cobrament tardà, vincular-lo a l'obligació real existent |

## 5. Diferències demostrades entre main i PR pendents

**Ja a main:** `PaymentPayloadValidator` obliga la suma `allocations=payment amount` en escriptura; `payment_transaction`, `payment_allocation`, `enrollment_fund_movement`, `credit_balance`, `operational_event`. `CourseEnrollmentFundAllocationService` i `PackEnrollmentFundAllocationService` emeten `EXTERNAL_ALLOCATION`. `ManualRefundService` només emet `REFUND_EXIT` quan rep `source_enrollment_id`. El ledger agregat registra `INTERNAL_TRANSFER` i sortides i **ja conserva el vincle `CONSUMES` entre lots a `main`**, subjecte a comprovació de migració i integritat en cada entorn. El selector FIFO pot escollir fonts de factura aliena.

**PR #215 DRAFT:** reforça UC-002 i `PaymentEnrollmentFundAllocationService`: atribució per `ID_INSC` o denegació dels cobraments amb orígens ambigus, sense duplicar F1. Proves/preflight/evidència pendent d'entorn.

**PR #217 TANCADA:** la migració `enrollment_fund_movement_provenance` i l'implementació `CONSUMES` de `EnrollmentFundMovementRepository` **ja són a `main`** i són idèntiques als fitxers de la branca #217 (verificat 10/10). No duplicar-les. Altres peces de la PR #217 s'han de comparar individualment abans de donar-les per integrades.

**Buits residuals transversals:** entrades/retorns de canals no migrats, prova externa Redsys/banc, USOC `source_enrollment_id` en devolució, grups i empreses, saldo/custòdia de regals i subvencions, extracte bancari vs SIF, titularitat, backfill històric fiable i consulta d'origen de diners a intranet.

## 6. Implementació de diagnòstic en aquesta PR — no altera dades

- `sif/src/Service/MoneyTrailCoveragePolicy.php`: calcula amb cèntims i sense arrodoniments la suma de `payment_allocation` i el tipus adequat de `enrollment_fund_movement` per a CHARGE/REFUND/COMPENSATION. Retorna `REVIEW_REQUIRED` quan falta atribució, sense crear falses files. `COMPENSATION` és `INTERNAL_CREDIT_APPLICATION`, **no** un ingrés bancari.
- `sif/tests/Unit/MoneyTrailCoveragePolicyTest.php` i `sif/tests/run-money-trail-pure.php`: 7 vectors de prova de pack, refund sense inscripció, cobrament sense atribució, mismatch, compensació i dades decimals il·legals. Els fitxers estan creats, **sense execució acreditada sobre checkout**.
- `sif/scripts/verify-money-trail-coverage.php`: read-only **només CLI i en `sif_dev`/`sif_test`/`sif_pre`**. No requereix permisos d'escriptura ni exposa endpoint HTTP públic. Admet `--payment=UUID` i `--limit=100` (màxim 500). Si hi ha més pagaments, indica `has_more_unexamined_payments=true`, **mai GO global**; també detecta si la taula de provenance encara no s'ha desplegat i, si hi és, les arestes immediates amb imports incomplets.
- **El camp `external_provider_confirmation_verified=false` és deliberat**: un `payment_transaction.ESTAT=CONFIRMED` no és una conciliació amb el banc.
- Aquesta comprovació **no valida encara recursivament tots els lots**, no compara extractes bancaris i no escriu un backfill presumptiu. Són les següents condicions obligatòries abans de dir «tots els diners localitzables».

**Important per a la desplegadora FTP:** un script CLI en `sif/scripts` no es pot executar directament des d'FTP; si cal verificació sense SSH, cal preparar una ruta de diagnòstic **autenticada, de només lectura, no pública**, dins del panell de gestió SIF, respectant permisos i entorns. No exposar el script via URL.

## 6.1. Revisions P0 de les situacions reals descobertes en el codi

**USOC amb dues factures per `ID_INSC`.** La taula `enrollment_fund_movement` distingeix `UUID_FACTURA` en entrades externes, però `availableAmountForInscription()` retorna un agregat d'entrades/sortides per `ID_INSC`. L'assignador de procedència de la PR #217 `ensureSingleConsumerProvenance()` recorre els lots d'origen del mateix `ID_INSC_DESTI` per antiguitat i import, **sense verificar necessàriament que pertanyin al mateix pagador**. Un total i una cadena `CONSUMES` formalment correctes no demostren que el reemborsament de l'alumne no consumeixi diners d'USOC. El detector actual reporta casos en què una inscripció té `EXTERNAL_ALLOCATION` de factures amb **diferent `BILLING_NIF_CIF`**. El destinatari de la factura **no és necessàriament el titular del banc/pagador**, per tant és només un senyal de revisió, no una prova definitiva. **P0:** contracte de titular de fons per font i consumidor (actor/pagador/finançador) que sobrevisqui als traspassos i que es validi sota lock abans del refund. No afegir simplement `source_enrollment_id` al refund USOC sense això.

**Regals UC-017/018.** `GiftRedemptionService::allocateGiftFunds()` fa `COMPENSATION_ALLOCATION` amb el **`UUID_PAYMENT` de la compra original `CHARGE`**, i `ID_INSC_DESTI` del beneficiari. **No és un `CHARGE` nou** i no té per què correspondre a una `factura_linia` d'aquella inscripció. El detector ha de comptar-lo com a **valor de regal aplicat**, separat de l'atribució externa normal, i exigir prova de `commercial_entitlement` (origin operation, compra confirmada, dret vigent/consumit, receptor comprador i beneficiary) abans de certificar el rastre. La prova pura amb prefix `FUND|GIFT|ENTITLEMENT:` és **només classificació de candidat**, no autorització. S'ha incorporat `gift_value_applied_to_enrollment_unverified` al diagnòstic.

**Doble factura o cobrament fraccionat.** Una suma global igual pot amagar una atribució a la factura equivocada. `MoneyTrailCoveragePolicy` contrasta ara el total **per `UUID_FACTURA`** i detecta `FUND_REFERENCES_OTHER_INVOICE`, `INVOICE_FUND_ALLOCATION_MISMATCH`, `REFUND_WITHOUT_SOURCE_ENROLLMENT`. Un deute pendent i un fons de titular aliè no s'han de netejar compensant-los entre si sense política i autorització.

**Refunds bancaris.** `PaymentRepository::createPayment()` escriu `ESTAT=CONFIRMED` a la inserció; `ManualRefundService` pot fer-ho a partir de camps manuals sense consultar un banc. Per tant, la paraula `CONFIRMED` a SIF només pot llegir-se com a estat del nostre registre de pagament, **no com a evidència externa suficient** de liquidació de devolució. És necessària conciliació independent per proveïdor i una distinció entre ordre sol·licitada / executada / comprovada al banc.

**Abast del verificador:** sense dades d'entorn no hi ha prova E2E. El JSON pot incloure `ok=true` només per verificacions internes acotades; no equival a un certificat que els ingressos i sortides del banc coincideixin amb el SIF. Per a un examen global cal recorrer totes les pàgines/canals i conciliar extractes externs.

## 6.2. Verificació recursiva: de la devolució al cobrament inicial

El lot afegeix `MoneyTrailGraphPolicy` i `MoneyTrailGraphPolicyTest` amb **12 proves** (a més de les 13 de `MoneyTrailCoveragePolicyTest`). El runner pur executa les 25 proves, però no s'ha pogut acreditar encara cap sortida d'execució del checkout actual.

**El comprovador de graf verifica**:
- que cada `INTERNAL_TRANSFER`, `REFUND_EXIT`, `CREDIT_CREATE`, `NON_RETURN_EXIT` estigui cobert per arestes `CONSUMES` amb suma exacta de cèntims;
- que un mateix lot font no financi diverses sortides la suma de les quals supera el valor disponible;
- que la font sigui anterior al consumidor, estiguin en la mateixa moneda, no hi hagi cicles ni s'origini en una inscripció diferent;
- que una `REVERSAL` no dupliqui el consum del moviment revertit;
- que els `REFUND_EXIT` remuntin a fonts `EXTERNAL_ALLOCATION`, i assenyalin `REFUND_CONSUMES_OTHER_INVOICE_FUNDS` quan l'origen facturat és diferent;
- que els traspassos A→B→C es segueixin recursivament fins al lot original, amb casos que requereixen **autorització comercial** encara que la conservació aritmètica sigui perfecta.

Els vectors addicionals inclouen reversions falses (imports alterats, referència inexistent o intent de revertir un cobrament físic), consum de múltiples cobraments del mateix pagador sense prova de titularitat individual, i doble atribució d'un sol CHARGE a curs i regal.

**NO verifica encara:** la identitat bancària del titular, l'autorització legítima d'una reassignació A→B entre factures, les evidències de Redsys o transferència, o que un crèdit/regal hagi estat vàlidament creat i atribuït. El resultat favorable de comprovació de graf és **`GRAPH_AMOUNTS_ONLY`**, mai `PAYMENT_VERIFIED` ni GO.

El diagnòstic CLI llegeix amb límits explícits **fins a 2.000 nodes i 4.000 arestes**; si els supera, marca `provenance_graph_truncated=true` i `ok=false`, no inventa una prova de cobertura global. En absència de la migració `enrollment_fund_movement_provenance` de #217, marca el graf com a no verificat. **No toca dades, crea índexs ni migracions**.

Aquest és només un control de postcondició. El bloqueig complet de titularitat bancària per lots dins de l'ESCRIPTURA transaccional continua obert: el servei rectificatiu `ManualRectificationService` crea una transacció pròpia i no es pot resoldre el problema afegint un `SELECT` previ sense lock i sense política de titularitat. Per als refunds UC-013 amb alumne+entitat, cal un disseny de lock/owner-provenance específic abans d'autoritzar l'operació.

### Correcció en curs del selector de refund (PR específica)

La branca `fix/uc006-refund-provenance-source-invoice-2026-10-10` corregeix un **defecte executable de `main`**: el FIFO de `ensureSingleConsumerProvenance` podia emprar primer un lot d'USOC entitat per a una devolució de la factura de l'alumne dins de la mateixa `ID_INSC`. El nou filtre exigeix en `REFUND_EXIT` una `UUID_FACTURA` i una font **directa** `EXTERNAL_ALLOCATION` de la mateixa factura; en absència de fons directes suficients rebutja, en lloc de consumir un lot d'una altra factura o un transfer no justificat.

**Garantia acotada:** és una barrera **per factura**, no encara un contracte de titular bancari/finançador; si una mateixa factura rep diners de tercers, cal prova independent. Transferències A→B→C, crèdits i compensacions necessiten els seus contractes d'autorització, i poden quedar en revisió amb aquest filtre fail-closed. Les proves noves estan escrites però requereixen execució en `sif_test` i regressió transversal, sense deploy.

## 6.3. Protecció executable addicional en el productor #217: PR #550

La [PR #550](https://github.com/orgmeriemprismacat-del/verifactu/pull/550) és una branca apilada sobre #217, **no una segona implementació del ledger**. Corregeix `EnrollmentFundMovementRepository::ensureSingleConsumerProvenance()` dins de la ruta d'escriptura, amb `FOR UPDATE`: els `REFUND_EXIT` només poden consumir directament `EXTERNAL_ALLOCATION` o `COMPENSATION_ALLOCATION` d'aquell **mateix UUID_FACTURA**. També valida les arestes existents en reintents i falla tancat quan l'UUID de factura del refund falta.

Proves afegides al runner UC-006 MySQL:
1. Inscripció 880 amb dues factures i dos cobraments (75 € ALUMNE, 25 € ENTITAT): refund de 10 € ENTITAT ha de seleccionar el lot de la factura de l'entitat, **no** el primer lot del ledger que pertany a l'alumne.
2. Inscripció 880 amb els mateixos fons: refund de 30 € ENTITAT (només 25 € de fons d'entitat) ha de fallar, fent rollback de `payment_transaction`, `REFUND_EXIT` i provenance. El total agregat 100 € d'`ID_INSC` **no autoritza** a consumir 5 € d'alumne.

Aquesta protecció **encara no és una garantia completa**: `UUID_FACTURA` identifica l'origen facturat però no prova qui era el titular real de la transferència/Redsys; els fons provinents de `INTERNAL_TRANSFER` poden tenir altres factures d'origen, de manera que les transferències A→B→C requeriran verificació d'autorització i titularitat de tot el camí; el servei UC-013 actual tampoc passa `source_enrollment_id` al refund i per tant no queda cobert directament per aquest guard fins a la integració. `#550` continua DRAFT/NO-GO mentre no s'executin les proves i no es reconciliï #217 amb main.

## 6.4. Una entrada física no pot finançar dues disponibilitats

Una compra de regal fa `COMPENSATION_ALLOCATION` al bescanviar amb el mateix `UUID_PAYMENT` del `CHARGE` original. Si aquell CHARGE de 100 € apareix simultàniament com a `EXTERNAL_ALLOCATION` de 100 € a un curs i com a `COMPENSATION_ALLOCATION` de regal per 100 €, la BD podria mostrar **200 € de disponibilitat amb 100 € realment cobrats**.

`MoneyTrailCoveragePolicy` marca `ORIGIN_CHARGE_DOUBLE_ALLOCATED_TO_GIFT_AND_ENROLLMENT`; la consulta global del diagnòstic examina `CHARGE` i les assignacions de curs/regal per `UUID_PAYMENT`, inclosos pagaments fora de la mostra dels darrers 100. Si la suma supera el cobrament físic, `ok=false`. Les proves pures de la PR #533 inclouen aquest cas.

**NO-GO encara:** falten autorització efectiva del titular, comprovació externa del CHARGE real, refund extern i prova MySQL del codi desplegat.

## 7. Criteri de no pèrdua de diners

No donar mai per vàlida una baixa, canvi o devolució només perquè les seves quantitats **quadren entre taules del SIF**: un ingrés real no registrat al SIF no surt a cap query interna. La conciliació amb els proveïdors és independent i obligatòria. Registrar les diferències com incidències/revisions fins a resoldre-les.

**No es toca ni es consulta cap base de dades real** en aquesta PR. No canviar `factures` (PROD), `intranet_prisma` ni `gestio` sense migració i GO verificat.
