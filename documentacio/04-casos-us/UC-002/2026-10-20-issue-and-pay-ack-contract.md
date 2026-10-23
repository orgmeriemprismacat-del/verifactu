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


## 23/10/2026 · UC-002/023 — evitar primera fracció encoberta ometent el flag

**Defecte acotat:** Uc023FirstFractionIssueGuard bloquejava les fraccions amb is_installment o INSTALLMENT_PAYMENT explícits, però no contrastava el cobrament amb la F1 nova preparada. Un consumidor podia ometre is_installment i arribar a issueInvoice(payment) amb un cobrament inferior al total de la factura. La factura prèvia legítimament emesa té la seva pròpia ruta de cobrament existent.

**Corregit en branca #903:** quan el draft del servidor acredita no_sif_invoice_confirmed=true, comparar els cèntims exactes de invoice_payload.totals.total i input.amount. Una fracció inferior, import superior, float, absència d'import/total o decimal malformat retorna 409 abans del primer dispatch fiscal. Només una nova F1 amb import exactament coincident segueix el flux genèric. No es modifica la via de cobrament sobre factura existent, ni s'activa el servei privat UC023.

- Guard #903 commit 05c7d3948e0d29f5e79129db818345294a6bfb83; blob 582f9162c54a85716a16937d486e92fe362abe11.
- Regressió #903 commit d93b8683480570ec5f6c1a066f24e45884f98214; blob 828eef5e184b1c0cf31b23c667a6782afa98f078.
- **Proves PHP natives executades en còpia local byte-idèntica:** 20 PASS / 0 FAIL, dos php -l PASS. Casos de totals iguals (decimal/comes), pagament parcial sense bandera, sobrecobrament, decimals malformats, float, totals/inputs absents, negatius, import zero i sis regressions antigues.
- Codi i test promocionats exactament a la candidata #1218 en commit e547e5c644914aaadc748db7b5e55d044e255919.
- **No executat/NO-GO:** controlador HTTP/ACL/CSRF/HMAC, MySQL8/replay, validador fiscal complet, AEAT, E1, navegador, entorns. Els HTTP 503/410 i flags OFF continuen intactes.

Regla font: DEC-FRAC-2026-10-11-01, evitar que una nova factura sense cobertura prèvia superi el cobrament que es pretén acreditar. No s'introdueix una política fiscal nova ni cap escriptor fiscal competidor. El circuit «Passar pagaments» queda exclusivament al seu front #1233.
