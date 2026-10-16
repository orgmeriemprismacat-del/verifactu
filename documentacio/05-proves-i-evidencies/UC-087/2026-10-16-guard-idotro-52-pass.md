# UC-087 · Execució de regressió real de la classe d'identificació

**Data:** 16/10/2026. **PHP local:** 8.4.24, Linux. **Sense BD ni serveis externs.**

| Material carregat a PHP | Blob GitHub i local coincident |
| --- | --- |
| `sif/src/Service/FiscalRecipientIdentificationBoundary.php` | `33ebfedaddca438fd23169f72bd800b370953c93` |
| `sif/tests/run-uc087-recipient-no-db.php` | `2c3b1e33fb42076dbdb5411185678f620a18246b` |
| Control negatiu: mateixa classe antiga | `b83f70603bc935ead72e357b34b1b40fb2ab7f5b` |

**Resultats:**
- `php -l` de la classe exacta i del runner exacte: **PASS**.
- Runner `php .../run-uc087-recipient-no-db.php` sobre fitxer de classe exacte: **52 PASS / 0 FAIL**. Inclou els 32 casos històrics i 20 regressions noves, gate internacional ON només en procés sintètic amb `finally` que restaura estat.
- Harness focal separat: **33 PASS, 0 FAIL** amb la classe corregida.
- Mateix harness substituint exactament pel Git blob antic: **21 PASS / 12 FAIL**. Els 12 errors són acceptacions indegudes de NBSP/EM SPACE/NARROW NBSP/MIXED a NIF/IDOtro; la versió corregida ho impedeix.

**Advertiment de dependències:** tot i que **classe i runner** són bytes exactes de la branca #942, les implementacions de `SifException` i `AeatRecipientCountryCatalog` al contenidor de la prova eren **stubs PHP** (422/409 i subset de països ES/FR/DE/PT/GB/QU). És una **prova local de frontera amb auxiliars doblats**, no execució del repositori complet ni comparació real amb XSD íntegre. Les proves compartides del projecte segueixen preparades per a CI amb les classes reals. No convertir un workflow sense passos en PASS.

**Pendent:** runners #945 i #880 ampliats, prova central completa, mbstring/DOM/XML/XSD per HEAD final, MySQL, HTTP/HMAC/TLS, Redsys, PDF/QR, AEAT, SMTP, DEV/PRE/PROD. No s'han aplicat secrets/flags, DDL ni deploy.
