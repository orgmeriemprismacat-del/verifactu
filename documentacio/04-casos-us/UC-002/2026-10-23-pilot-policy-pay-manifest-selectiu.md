# UC-002 — consolidació selectiva de manifest PAY i política de pilot

**Tall 23/10/2026 · main base** `f86554dbe0a27c79f0d792e3180fb30af29a0454`.

## Abast de codi

- `Uc002OrdinaryPilotPolicy.php` limita el pilot al flag `SIF_UC002_ORDINARY_CORE_ENABLED=1`, només `development/test/preproduction`, canal `INTRANET`, mètode `MANUAL/TRANSFERENCIA`, `CHARGE` i la clau original immutable `INTRANET|PAGAMENT|COMMAND:<UUIDv4>`. **No autentica l'operador ni registra diners.** Aquesta classe encara **no és invocada per `main`**; el seu consumidor es prepara a la PR DRAFT #1243.
- `run-uc002-ordinary-pilot-policy-offline.php`: **17/17 casos PHP natius PASS** amb PHP 8.4.24; els dos fitxers de font i test comparteixen exactament els blobs verificats amb `git hash-object` (classe `cebcb549687e02a709bd1f3a91dffee6646d1437`, test `ee54aaad8cfe60abd42bb8f38be7e4fb554cac63`). No MySQL/HTTP ni altres tests d'integració executats.
- `sif/config/pay-domain-deployment.json`: **965 → 981** entrades `sifFiles`, 16 addicions ja existents a main per #1240 més la política nova. Es preserven `webFiles=127` i `webRuntimeFiles=676` exactament; no s'incorpora emissor de primera F1 UC-023 ni es fa FTP/DDL/desplegament. Les dues classes de repositoris i assignació ja eren entrades del manifest de main, no es dupliquen.

## Fronteres

Aquest lot **no** modifica `sif/public/api/payments/register.php`, `PaymentRepository.php`, `PaymentEnrollmentFundAllocationService.php`, `SifPaymentWorkspace.php` ni cap endpoint HTTP. No retira els `503` d'intranet, els `410` legacy ni el `403` de `SAVE_SEND`; `HOLD_POLICY` i tots els flags OFF. **No es declara UC-002 global complet ni funcional a producció.**

La PR #1243 conté el nucli compartit que encara requereix revisió del consumidor actiu i de compatibilitat cross-channel abans de fusió. Les 24 suites, MySQL8, dues sessions, HMAC/HTTP/DOM i la validació conjunta segueixen ajornades a [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239).

**Estats:** DOCUMENTAT i CODI PREPARATORI INTEGRABLE. PROVAT només la política pura PHP i exactitud de blobs. VERIFICAT en entorn: NO. DESPLEGAT: NO. GO: NO.
