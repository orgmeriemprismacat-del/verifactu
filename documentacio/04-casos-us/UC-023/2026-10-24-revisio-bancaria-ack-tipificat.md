# UC-023 · ACK de revisió bancària humana tipificat i no monetari

**24/10/2026.** Reforç del consumidor `PassarPagamentsUc023ConsumerAdapter` després de la integració #1270.

## Problema
El consumidor podia acceptar `ok=true` amb un estat HTTP aparentment satisfactori encara que manqués `uuid_review` o el SIF no declarés explícitament els efectes prohibits. Això podia presentar una revisió humana com a registrada sense evidència persistent suficient.

## Correcció
`confirmedReviewAck()` exigeix estrictament:
- `_http_status === 200`, `ok === true`.
- `uuid_review` UUID del ledger SIF vàlid.
- `creates_payment === false`, `creates_invoice === false`, `bank_receipt_verified_by_provider === false`.
- `idempotency_reused` boolean tipat.

Si falta o contradiu qualsevol element, el consumidor torna `REVIEW_REQUIRED` i no afirma un enregistrament confirmat. El resultat positiu assenyala igualment `fiscal_receiver_confirmed=false`, `payment_authorized=false` i `requires_locked_revalidation=true`, perquè la revisió humana no és ni F1 ni CHARGE.

Nou test pur `intranet/tests/uc023-human-bank-review-ack-pure.php` amb ACK positius, replay i errors 503/502/409/camps contradictoris. **No executat** en aquest tall; afegir a l'acceptació conjunta #1239, sense modificar el recompte de 24 suites UC002 per defecte.

**Frontera:** totes les rutes econòmiques/revisió segueixen hard-503, GET legacy 410, flags OFF. No SQL, DDL, cobrament, FTP, SMTP, AEAT ni desplegament.
