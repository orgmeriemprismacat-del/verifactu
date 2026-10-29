# UC-069 · Paritat de forma JSON dels identificadors UC-004

**Data:** 16/10/2026. **Main contrastat:** `23d37db9ceb5b919fd9349ee1aee0c7cf9de0c0c`. Front propietari: [PR #944](https://github.com/orgmeriemprismacat-del/verifactu/pull/944); no és codi integrat a `main` ni desplegat. Aquesta addenda complementa el [dossier 07](07-continuacio-validacions-v2-i-proves-2026-10-16.md) i conserva els seus resultats històrics. **UC-069 global PARCIAL / NO-GO**.

## Defecte reproduït sobre JSON real

El contracte exigeix `inscription_ids` com a **llista JSON**, no un objecte. La validació prèvia amb `array_is_list()` es feia després de `json_decode($rawBody, true)`, que transforma `{"inscription_ids":{"0":11}}` en una llista PHP aparentment canònica `[11]`. Això elimina la diferència sintàctica original encara que la longitud, els tipus i la selecció es validin posteriorment. Reproduït amb PHP **8.4.24 CLI**; **no s'ha observat cap operació fiscal indeguda**, i els gates de les rutes INTRANET continuen en `503`.

**Regla sense nova decisió comercial:** rebutjar la forma d'objecte abans de normalitzar IDs i abans d'enviar la petició al servei intern. La representació JSON original de la selecció forma part del contracte HTTP que es preserva; no es reclassifica cap destinatari ni es dedueix consentiment.

## Canvis executable publicats a la PR propietària

| Ruta o fitxer | Blob de codi publicat | Efecte |
| --- | --- | --- |
| `intranet/SifUc004IssueRequestValidator.php` | `28060a2b509f5d4c528bed1b82234824ff055259` | Mètode `assertRawJsonSelectionArray($rawBody)` examina el JSON sense convertir objectes en arrays |
| `intranet/ajax/alumnes/sifFacturaAbansPagar.php` | `722ada2ce280e22047377084cbcc00fadb348e8e` | Executa el guard després de sessió/CSRF, abans de la normalització i del transport HMAC; conserva el `503` inicial |
| `sif/src/Service/InvoiceBeforePaymentHttpInputValidator.php` | `9a7f94cb2b1b0ae07e6f220cbd17201a36fbccbf` | Mateixa comprovació a la frontera autenticada SIF |
| `sif/public/api/factures/before-payment.php` | `14f12c371a11cb77b33617edccf523f30bb5e60e` | Aplica guard al cos exacte **després** de validar HMAC i **abans** de reconstruir la selecció |
| `intranet/tests/test-uc069-v2-fiscal-boundary-no-db.php` | `59ed68fe95740b527667a50bbee1811cbafad438` | Regressions d'objecte amb clau `"0"`, objecte amb clau textual i array JSON vàlid |
| `sif/tests/run-uc069-sif-http-consent-no-db.php` | `3a74e24a93dddf5beb4eb83ca8e8f7eb16b00f81` | Mateixes regressions de forma JSON al validador SIF |

**Cap endpoint no s'ha activat; cap còpia `original/` o `codi-drive/` modificada, i cap fitxer propietat de #852, #945, #942, #856 o #871 modificat per aquest defecte.**

## Rutes, errors i reintents

La pantalla `intranet/alumnes-genera-factura-abans-pagar.php`, el proxy i l'adaptador documental continuen retornant `503` com a bloqueig de tall. Quan hi hagi una release autoritzada, el proxy farà `CSRF → json_decode → comprovació d'array JSON real → validador tipat → SifUc004IssueCommand → HMAC`. El receptor SIF farà `autenticació HMAC → json_decode → comprovació de forma JSON → validador tipat → reconstrucció autoritativa i fingerprint`.

El JSON objecte amb claus numèriques retorna **422** abans de qualsevol emissió. La llista real `[11]` segueix passant la comprovació de forma, després subjecta a IDs no duplicats, claus idempotents, rol, dades fiscals i confirmació explícita V2. El canvi no reobre un replay ni altera cobertura financera; la persistència de `billing_profile_history` i `sif_audit_event` continua dins del callback de la transacció segons #944/#852.

## Proves realment executades

[Evidència JSON, hashes i límits](../../05-proves-i-evidencies/UC-069/2026-10-16-json-shape-54-pass.json).

| Execució | Resultat | No acreditat |
| --- | --- | --- |
| `php -n sif/tests/run-uc069-sif-http-consent-no-db.php` | **17 PASS / 0 FAIL** | HTTP/nonce HMAC real |
| `php -n intranet/tests/test-uc069-v2-fiscal-boundary-no-db.php` | **37 PASS / 0 FAIL** | CSRF real, navegador |
| `php -n -l` 13 fitxers PHP selectius, fonts copiades i verificades per Git blob | **13 PASS** | Lint dels endpoints complets |
| Diagnòstic #944 amb classes exactes #945/#942 | **1 PASS focal** | Catàleg país complet AEAT/XSD; només catàleg sintètic ES/FR |
| Revisió de font directa dels dos endpoints, dos validadors i dos `503` | **6 PASS estàtics** | Execució HTTP de les rutes |

**NO EXECUTAT:** suite completa de PHP/CI, MySQL real/locks, HTTP/TLS/CSRF/HMAC amb nonce SQL, Redsys, PDF/QR/XML/AEAT, SMTP, flags o configuració efectiva, DEV/PRE/PROD. La falta de passos a GitHub Actions no és prova d'un FAIL funcional PHP. Cap merge, FTP, dades de negoci, migració o activació.

## Estat i dependències de tancament

Aquest defecte d'entrada queda **corregit en branca i verificat en proves locals**, no integrat a main. Els altres fronts continuen amb propietari propi: [#852](https://github.com/orgmeriemprismacat-del/verifactu/pull/852) client signat i emissor UC004, [#945](https://github.com/orgmeriemprismacat-del/verifactu/pull/945)/[#942](https://github.com/orgmeriemprismacat-del/verifactu/pull/942) recipient/identificació, [#871](https://github.com/orgmeriemprismacat-del/verifactu/pull/871) imports, [#856](https://github.com/orgmeriemprismacat-del/verifactu/pull/856) multireceptor i [#885](https://github.com/orgmeriemprismacat-del/verifactu/pull/885) checkout CURS. Es conserven les decisions `DEC-UC069-CONFIRM-2026-10-16-01` i la relació **SUPERADA PARCIALMENT** amb `DEC-PAY-BILLING-CONFIRM-2026-10-12-01`, sense activar país/IDOtro ni inventar una regla fiscal.

**Tancament UC global:** pendent integració coherent autoritzada, variants encara no implementades per altres fronts i verificacions d'entorn expressament ajornades. L'acabament de l'auditoria o dels runners no canvia aquest estat.
