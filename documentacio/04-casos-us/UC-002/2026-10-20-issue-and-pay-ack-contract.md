# UC-002 — Acusament fiscal complet d'ISSUE_AND_PAY (20/10/2026)

**Branca propietària #903**, sobre main `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`. Canvi de codi acotat; cap canvi a `InvoiceService`, REGALA, fraccions #929 o notificacions. Sense merge, flags, BD, FTP, SMTP, AEAT ni desplegament.

## Defecte i regla consolidada

El controlador `intranet/ajax/alumnes/efectuarPagament.php` utilitzava el resultat general `SifPaymentCommandResult::execute()` per a `ISSUE_AND_PAY`. El contracte general reconeix un CHARGE confirmat amb `uuid_payment`, `idempotency_reused`, HTTP 2xx i `ok=true`, però **no requereix `uuid_factura`**. En una resposta incompleta podia eliminar l'esborrany de sessió i informar `INVOICE_ISSUED_WITH_INITIAL_PAYMENT` sense identitat fiscal retornada. La classe SIF `InvoiceService` retorna normalment ambdós UUID quan hi ha pagament inicial.

S'afegeix a `SifPaymentCommandResult::execute()` un paràmetre opcional `requireInvoice=false`, que preserva el contracte de cobrament ordinari. Només `ISSUE_AND_PAY` el crida amb `true`: exigeix `uuid_factura` string UUID vàlid i `uuid_payment` vàlid abans d'acreditar confirmació. Si falta, resulta `PAYMENT_RESULT_UNCONFIRMED`, `mutation_performed=null`, `recovery_required=true` i HTTP 502; **no s'esborra l'esborrany, no es repeteix la petició fiscal, no es declara rollback**. L'operador haurà de rellegir el SIF per reconciliar la mateixa clau de comanda abans de decidir qualsevol altra acció. No s'inventa un UUID ni una nova ordre de Redsys.

`ISSUE_AND_PAY` segueix darrere del 503 incondicional, exigeix draft servidor i el gate UC-023 per fraccions; cap activació. `REGISTER_PAYMENT` i `APPLY_CREDIT` preserven la seva semàntica de resultat i relectura. La correcció és una garantia de recuperació, no una política fiscal nova.

## Fitxers i validació

- Adaptats: `intranet/SifPaymentCommandResult.php`, `intranet/ajax/alumnes/efectuarPagament.php`, `intranet/tests/run-uc002-tombstones.sh` i l'índex d'aquesta UC.
- Nou: `intranet/tests/uc002-invoice-payment-ack-test.php` i aquest dossier.
- **PASS PHP local 8.4.24:** 2 lints i 13/13 proves pures/fixture d'ordre del controlador. El test sobre fixture no substitueix validació de l'endpoint complet. Després de publicar cal contrastar els blobs remots i executar la suite completa; sense això, marcar **NO EXECUTAT** la regressió de checkout.
- **NO EXECUTAT:** MySQL8, HTTP real HMAC/sessió, navegador, fiscal, SMTP i PRE/PROD.

```bash
php -l intranet/SifPaymentCommandResult.php
php -l intranet/ajax/alumnes/efectuarPagament.php
php intranet/tests/uc002-invoice-payment-ack-test.php
bash intranet/tests/run-uc002-tombstones.sh
```

**SUPERADA PARCIALMENT:** emissió declarada confirmada amb resposta fiscal incompleta. Cap dels altres bloquejos de desenvolupament, integració o proves d'entorn queda superat; UC-002 global **PARCIAL/NO-GO**.
