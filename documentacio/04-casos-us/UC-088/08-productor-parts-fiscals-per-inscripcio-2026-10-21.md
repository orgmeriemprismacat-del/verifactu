# UC-088/08 — Productor pur de parties fiscals per inscripció seleccionada (21/10/2026)

**Decisió vigent:** `DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01`. Un IDPAG pot comprendre més d'una compra, però **cada cobrament** correspon a **un sol receptor fiscal** confirmat al checkout. Dades fiscals i pagador declarat són diferents, no es poden deduir de l'alumne ni del titular de la targeta.

**Base de la promoció:** `main@e831b3544c0802efbe96eec27be4b3f73d692acb`. **Front propietari:** [#856](https://github.com/orgmeriemprismacat-del/verifactu/pull/856), exclusivament tres fitxers nous de codi i proves, sense copiar la versió fiscal obsoleta de la PR.

## Implementació i dades

Nova classe pura `sif/src/Service/PackRecipientCommercialPartyPreparation.php`. El mètode `prepare($uuidOperation,$idpag,$payment,$commercialLines)` rep una **projecció congelada** d'un cobrament particular retornada per `PackRecipientScopedPaymentConsentPolicy::bind` i la **família completa de línies comercials llegides des del SIF sota locks**. Aquest és un contracte d'entrada del caller: la classe no crea ni demostra per si mateixa un lock o dret fiscal.

Verifica integritat SHA-256 del candidat congelat (control de coherència, **no autenticació**), NIF 9 ASCII del receptor igual a `billing.nif`, nom XML 1.0 segur fins a 120 Unicode, correu i procedència del pagador declarada `PAY_CHECKOUT_DECLARED`. Contrasta:
- `UUID_OPERATION` i `IDPAG` canònics, 2..500 inscripcions i `UUID_LINE` únics, IDs positius i `source_type=INSCRIPCIO` explícit.
- Els membres de **tota la família comercial** amb `full_pack_scope.inscription_ids`, sense eliminar ni afegir inscripcions.
- La selecció ordenada i única de `recipient_payment_scope.inscription_ids`, sempre dins de la família.
- Per a cada línia seleccionada, l'import exacte dels cèntims de `allocations`, el seu `UUID_LINE` i el topall `pending_amount` de la línia SIF; cap import pot superar el pendent, utilitzar una altra línia o duplicar una matrícula. La suma ha de ser l'import de la fracció confirmada.

Retorna **comandes pures**, ordenades, per a associar només les matrícules seleccionades a un `PARTY_ROLE=BILLING_RECIPIENT` eventual, amb `party_key='fiscal-inscription-nif:' + sha256(NIF)` (diferent del `legacy-nif-sha256` del PAYER), receptor, empremta de scope i la llista d'`unselected_inscriptions` **intacta**. No assigna un receptor fiscal a compres pendents: l'usuari el podrà confirmar en el pagament que els correspongui.

**NO S'HA AFEGIT CAP ESCRIPTOR.** El model de BD ja disposa de `commercial_operation_party` i `commercial_operation_line.PARTICIPANT_PARTY_KEY`; no s'ha creat cap DDL ni s'ha actualitzat cap fila. Aquest productor **no és una acreditació del dret legal** a la factura, una prova de pagament ni un permís de modificar parties després d'emetre.

## Seqüència obligatòria abans de connectar-lo

1. Un controlador autenticat SIF ha de tornar a llegir sota la seva transacció les dades comercials completes, fer validació del receptor legal segons el servei/categoria i el consentiment PAY per aquella fracció, i comprovar que no hi hagi intents bancaris/invoices anteriors incompatibles.
2. Només una nova capa transaccional fiscalment autoritzada podrà inserir `BILLING_RECIPIENT` per a les matrícules seleccionades i enllaçar-les a les línies corresponents **sense reescriure el PAYER històric**. Per a les altres matrícules no es poden inventar dades: han de conservar estat pendent.
3. Cal adaptar la lectura de primera fracció de #1205/#1206, que avui pressuposa **tota la família amb `BILLING_RECIPIENT`**. Aquest supòsit no és compatible amb confirmar el destinatari en cada pagament. El lector de successives fraccions ha de conciliar cobraments, factures, dret fiscal i saldo, amb locks i replays.
4. Un escriptor propi ha de crear `DS_ORDER`/intent per receptor, amb `UUID_PAYMENT` propi, atomicitat de cobertura i idempotència. Prohibit reconnectar el planner obsolet d'1 CHARGE/N receptors.
5. Proves de MySQL8 amb dues connexions, Redsys sandbox, callbacks/replays, PDF/AEAT/SMTP, HTTP HMAC i E2E per poder canviar l'estat NO-GO.

## Proves

`sif/tests/run-uc088-pack-recipient-commercial-party-preparation-no-db.php`: runner PHP pur preparat. Inclou una fracció que només paga matrícula 702 per receptor A i manté 701/703 pendents; una altra fracció 703 per B; negatives de hash, scope/IDPAG/NIF, import manipulat, pagador fals, duplicats, saldo menor, línia estranya i membre absent. Tests de corrupció amb SHA recalculat per verificar invariants de negoci i no només la comprovació SHA.

`sif/tests/run-uc088-pack-recipient-commercial-party-preparation-static.cjs`: **31/31 comprovacions estàtiques PASS** en V8 aïllat sobre sis blobs del propietari i `FiscalTextXmlGuard` canònic de main. **PHP natiu amb checkout complet, SQL, HTTP, Redsys, fiscal, AEAT i entorns NO EXECUTATS/ajornats**. No s'activa cap flag ni es fan desplegaments, transferències, cobraments o migracions.

**Estat:** productor de comandes fiscals per matrícula **IMPLEMENTAT, NO CONNECTAT NI VERIFICAT EN ENTORN**. UC088/UC087 global continua **PARCIAL / NO-GO**.


## Addenda 21/10/2026: net contractual ≠ cobrament parcial

Cada línia SIF seleccionada ha de proporcionar **dos imports exactes** diferents: `commercial_net_amount` (el `NET_AMOUNT` comercial immutable de tota la matrícula) i `pending_amount` (saldo disponible verificat al ledger SIF). El productor exigeix `0 <= pending_amount <= commercial_net_amount`; no accepta inferències a partir de l'import que arribi del navegador.

La sortida canònica ja **no** utilitza `commands[].net_amount` per descriure una fracció: utilitza `commands[].commercial_net_amount` i `commands[].receipt_allocation`. El futur escriptor de parties NO POT reescriure `commercial_operation_line.NET_AMOUNT` amb `receipt_allocation`; haurà de conservar el preu net i registrar l'assignació de pagament a les taules econòmiques sota locks. Exemple verificat sintèticament: matrícula 702 amb net comercial **0,40 €**, saldo pendent **0,20 €** i cobrament **0,20 €**. És un pagament parcial, no una nova línia comercial de 0,20 €.

Les proves negatives han afegit `commercial_net_amount` absent/no canònic i `pending_amount` superior al net comercial. El runner de contractes estàtics passa **36/36** en V8 aïllat, contra el codi propi GitHub; **no són proves PHP natives ni una conciliació MySQL real**. Estat NO-GO de cobrament i d'activació intacte.


## Addenda 21/10/2026 — import del rebut dins la comanda fiscal

El resultat pur de `PackRecipientCommercialPartyPreparation::prepare` exposa ara **`receipt_amount`** explícit, copiat del `recipient_payment_scope.receipt_amount` ja comparat amb les assignacions de la fracció. Això és diferent de `commercial_net_amount`: el primer és el cobrament concret i el segon és el preu comercial immutable d'una matrícula. Cap consumidor pot reemplaçar el preu de la matrícula per l'import cobrat.

El test PHP pur propietari comprova aquest camp en l'exemple de **0,20 EUR de rebut contra 0,40 EUR de net comercial**. El test de contracte JS de la classe passa **37/37 comprovacions estàtiques** al conjunt de fonts actuals de `main` + front #856. Les proves PHP/MySQL natives no s'han executat.
