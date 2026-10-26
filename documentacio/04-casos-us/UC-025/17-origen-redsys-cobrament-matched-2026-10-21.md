# UC-025 — El cobrament conciliat ha de ser realment Redsys

**Data:** 21/10/2026. **Estat:** implementació candidata dins la PR #916 DRAFT, sense merge ni desplegament.

## Referències i propietat

- `main` revisat: `63f92dfe6c2729b8c673183febbf61f670a03aad`; branca #916 abans del canvi: `f289d8158566bbdffe7e2cf10ea10353f6ae54e7`.
- #927 UC-086 `1753c435c067dd1785e5679d4e4717f8e1a0bbf1` (DRAFT) conserva `reconcile.php`, `TransactionRunner`, `PaymentActionGateway` i `PaymentActionEventRepository`, sense editar-los.
- Contracte real: `RedsysInvoicePayloadBuilder` de `main` produeix `method=REDSYS` i `source_channel=REDSYS`; `ManualCourseInvoicePayloadBuilder` produeix `source_channel=INTRANET` i mètode de transferència per defecte. `TpvReconciliationRepository::findPaymentsByOrder` ja selecciona `METODE` i `SOURCE_CHANNEL`.
- Els CSV històrics continuen sent només evidència diagnòstica, no prova de liquidació bancària.

## Defecte C-025-MATCH-PAYMENT-SOURCE

`TpvReconciliationService::reconcileRow` verificava notificació signada, ordre, moviment, IDPAG, import, estat i cobertura de les assignacions; **no verificava** l'origen del pagament candidat. Una transferència o pagament d'un altre canal que compartís DS_ORDER i coincidís en la resta podia ser classificat `MATCHED` com si correspongués a Redsys.

## Correcció

- Abans de comparar import, estat i assignacions, exigir `METODE=REDSYS` **i** `SOURCE_CHANNEL=REDSYS` en el pagament SIF, sense acceptar absència de valors ni fallback legacy. El contracte canònic ja emet ambdós.
- Divergència: `CONFLICT / SIF_PAYMENT_ORIGIN_NOT_REDSYS / REVIEW_PAYMENT_ORIGIN`, amb `automatic_settlement_allowed=false`. Un administrador haurà de revisar les fonts en els circuits propietaris; cap acció econòmica ni fiscal automàtica.
- `TpvReconciliationContractTest::testNonRedsysPaymentCannotBecomeMatchedByOrderAmountAndIdpag` comprova set escenaris d'origen absent/equivocat i un d'acceptació exacta. Fixture de lectura actualitzat perquè els tests positius mostrin l'origen verificat.
- Manté el control d'IDPAG, imports en cèntims, resultat immutable i replay i les altres millores del HEAD.

## Proves i límits

Cal executar unitat PHP completa i integració MySQL/HTTP quan l'entorn estigui preparat; els PASS de proves aïllades en SHAs anteriors no demostren aquest nou cas. No es canvia cap migració, connector bancari, taula fiscal, classe propietària de #927 o font en `codi-drive/` o `original/`. **SUPERADA PARCIALMENT** la descripció prèvia que ordre + IDPAG + import + assignacions eren suficients per a `MATCHED`; els dossiers previs es conserven.
