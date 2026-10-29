# UC-088/10 — Primera fracció amb altres receptors fiscals encara no confirmats (21/10/2026)

**Decisió:** DEC-UC088 (un receptor fiscal per cada pagament; un IDPAG pot agrupar compres). El receptor legal es declara i congela en el pas de facturació de **cada cobrament**, no s'infereix prèviament de l'alumne, del pagador amb targeta o de les altres inscripcions.

## Canvis de codi

**`PackRecipientPaymentSlicePlanner::fromSelectedUnbilledScope($idpag,$completeLockedRows,$recipientKey,$selectedInscriptionIds)`**, fàbrica **pura** que exigeix la família completa de 2..500 línies SIF reconciliades amb cèntims exactes, IDPAG/UUID/inscripció únics i absència de factures prèvies. Només les inscripcions seleccionades poden tenir el receptor `NIF:...` congelat del cobrament; les no seleccionades poden conservar `recipient_key=null` sense que se'ls atribueixi el NIF del `PAYER`. No crea `DS_ORDER`, `UUID_PAYMENT`, cap F1 ni imputació a les matrícules pendents. Conserva `fromReconciledScope` com a contracte històric de tota la família ja identificada.

**`PackRecipientLockedUnbilledScopeRepository::lockSelectedFirstPaymentScope(PDO,...)`**, nova entrada read-only que reutilitza el lector canònic complet sota transacció externa, **SELECT ... FOR UPDATE**, comprovacions d'intent Redsys/notificació/CHARGE/factures/relacions històriques. Exigeix `BILLING_RECIPIENT` explícit i NIF canònic en cada matrícula *seleccionada*. Per a una línia no seleccionada, accepta `PAYER` **sense inferir-ne** el receptor fiscal, o `BILLING_RECIPIENT` ja conegut sense cobrar-la. Rebutja seleccions inexistents, duplicades, receptors incompatibles, NIF no canònics i línies no reconciliades. Només retorna el planificador pur anterior.

L'entrada original `lockFirstPaymentScope()` es conserva amb el comportament històric estricte (**totes** les línies `BILLING_RECIPIENT`); no se n'ha afluixat el contracte ni s'ha connectat cap endpoint o writer bancari. El lector seleccionat no substitueix la conciliació de **segones** fraccions ni de factures preemeses: davant qualsevol història bancària/fiscal, el mode primera fracció continua 409.

## Proves

- `sif/tests/run-uc088-first-split-with-unconfirmed-recipients-no-db.php`: test PHP pur preparat amb selecció 702 del receptor A i 701/703 encara sense receptor, comprovant que no es crea una fracció per B, i negatives de factura anterior, id duplicat, import invàlid, estat no bloquejat i inferència de NIF del pagador.
- `sif/tests/run-uc088-pack-first-split-locked-reader-no-db.php` ampliat amb fake-PDO per a la selecció, rebutjos del lector antic davant PAYER, màtricula seleccionada encara PAYER i qualsevol factura/intent anterior.
- `run-uc088-unconfirmed-member-first-split-static.cjs`: **25/25 PASS** (V8 aïllat, blobs GitHub exactes).
- `run-uc088-selected-first-split-reader-static.cjs`: **29/29 PASS** (V8 aïllat, blobs GitHub exactes).
- **NO EXECUTAT / AJORNAT:** PHP/Node natius en checkout, MySQL8/concurrència/rollback, HTTP HMAC, Redsys sandbox, AEAT/PDF/SMTP i DEV/PRE. Un test estàtic no certifica la transacció.

## Dependència de persistència

`PackRecipientCommercialPartyPreparation` (UC-088/08, PR #1211) ja produeix les comandes pures per a vincular el receptor a les matrícules escollides i deixar les altres sense assignar. Encara **no existeix l'escriptor transaccional fiscalment autoritzat** que apliqui aquestes comandes a `commercial_operation_party` i `commercial_operation_line.PARTICIPANT_PARTY_KEY` després d'acreditar el dret fiscal. És per això que el lector nou pot preparar un cobrament quan aquesta persistència existeixi, però **el checkout mixt encara no es pot activar**.

Cal una reserva de `DS_ORDER` independent, `UUID_PAYMENT` propi, traçabilitat de fraccions en el temps, ledger/replays i proves E2E abans de GO. Els flags `SIF_UC087_IDOTRO_ISSUANCE_ENABLED`, retorn PACK i altres gates continuen OFF; cap càrrec, DDL, migració, FTP ni desplegament.
