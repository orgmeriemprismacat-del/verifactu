# UC-002 — Camps textuals de rebut sense coerció (20/10/2026)

**Límit:** canvi tècnic únicament a la branca propietària [#903](https://github.com/orgmeriemprismacat-del/verifactu/pull/903). Main consultat `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`. Candidat d'origen `aed04cd87757bae7cbc715e2e5622848656d0750`. No canvia DEC-IDEMP, DEC-FRAC ni cap regla fiscal; `original/` i `codi-drive/` no es modifiquen.

## Defecte i canvi de codi

Els dos constructors de payload manual `SifPaymentWorkspace::buildPaymentPayload()` i `::buildInitialPayment()` convertien `reference`, `bank`, `notes` i (en el primer) `correlation_id` amb `trim((string) $input[...])`. Un JSON de tipus array (o un número/booleà) no és una identitat de rebut textual vàlida, però la conversió d'array a string genera `"Array"`, susceptible de convertir-se en referència econòmica. La validació posterior SIF ja no veuria el tipus JSON original.

`intranet/Uc002PaymentInputFields.php::extract()` exigeix explícitament `string` per a cada camp present; qualsevol altre tipus és 422, abans de construir el payload o registrar diners. Manté la semàntica anterior de `trim()`, d'ometre els camps absents/buits i de validar banc/referència obligatòria i longitud dins `assertManualReceiptMetadata()`. El mateix helper s'utilitza en ambdós constructors i al guard de metadades. La clau idempotent `command_id`, l'import en cèntims, la data, l'assignació a factura, la traça, el HMAC i els workers no canvien.

**Rutes:** 503 incondicional de pantalla/AJAX abans del nou codi; GET mutadors antics 410. #929 conserva l'atribució fraccionada, #1167 el modal, #969 notificació CURS i #946 WEB/journal; no se'n copia cap implementació.

## Fitxers i proves

- **Adaptat:** `intranet/SifPaymentWorkspace.php`, `intranet/tests/run-uc002-tombstones.sh` i `documentacio/04-casos-us/UC-002/README.md`.
- **Nous:** `intranet/Uc002PaymentInputFields.php`, `intranet/tests/uc002-input-fields-test.php` i aquest dossier.

**PASS local PHP 8.4.24:** 36 casos del nou test sobre la classe pura amb fixture d'enllaç (3 de normalització, 32 negatives i 1 inspecció de cablejat sintètic); 2 lints. La lectura posterior del codi GitHub comprova els blocs reals i blobs byte a byte. **NO EXECUTAT:** totes les proves PHP del checkout complet sobre la classe canònica, MySQL/InnoDB, HTTP autenticat, navegador, SMTP/AEAT, CI fiable o PRE/PROD; cap 503 eliminat ni flag activada.

```bash
php -l intranet/Uc002PaymentInputFields.php
php -l intranet/SifPaymentWorkspace.php
php intranet/tests/uc002-input-fields-test.php
bash intranet/tests/run-uc002-tombstones.sh
```

**SUPERADA PARCIALMENT** la coerció silenciosa de tipus JSON en metadades manuals; els dossiers històrics es preserven. **UC-002 global: PARCIAL / NO-GO**, sense merge, desplegament, FTP, migració, notificació, factura o CHARGE.
