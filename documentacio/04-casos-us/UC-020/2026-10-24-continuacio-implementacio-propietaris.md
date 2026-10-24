# UC-020/020a–d — continuació executable en fronts propietaris (24/10/2026)

**Tall** `main@62755589d449ea8ba2ce49a43f37bf2987e4bd74`, sense merge. Aquest document és un índex d'implementacions **publicades a les PR propietàries**, no una promoció duplicada dels seus fitxers ni un certificat E2E.

## Desenvolupament publicat en aquest pas

### #963 — UC020a, preview identificatiu amb POST

- Branca `fix/uc020-ap-fallback-preview-20261016`.
- `web/ajax/calcularPreu.php` blob `783f1ecc973e46a83a5578f93ea26fb9bf6a7066`: POST amb `$_POST`, política no-cache i referrer privat; GET llegat temporalment acceptat. Conserve els controls de fallada 503 establerts.
- `web/js1619773569/mostrarInscripcions.min.js` blob `b97002a9f29517ee120c0de14da9273975af2beb`: petició de preu mantinguda envia `doc` al body POST, no a la URL.
- Test d'endpoint PHP `uc020_preview_error_http_503_offline.php` blob `967f0f6b412baef51d1d1fa56689be9f9f8e6b78`: **60 escenaris preparats, NO EXECUTATS nativament** en aquest pas.
- Prova estructural `uc020_preview_post_privacy_contract_test.cjs` blob `5b15da0c5733d0b43ea32680e556e123c15124ec`: **10/10 PASS V8** amb `fs/path/assert` simulats sobre blobs exactes de GitHub.
- [Dossier propi](https://github.com/orgmeriemprismacat-del/verifactu/blob/fix/uc020-ap-fallback-preview-20261016/documentacio/04-casos-us/UC-020/2026-10-24-preview-post-compat-legacy-get.md).
- **Barrera important:** no promocionar literalment el JS de #963 sobre `main`: branca amb ancestry antiga i #973 comparteix consumidor. Cal recompondre els canvis mínims del client amb la font main del dia, inventariar consumidors GET i validar HTTP abans de retirar compatibilitat.

### #973 — UC020b, reconfirmació PDO sense falses denegacions

- Branca `audit/uc020b-sensitive-invoice-projection-20261016`.
- `sif/src/Service/SensitiveDiscountProjectionReconfirmation.php` blob `af2760b85ea53838cd3a383a074db6dcc7a110e3`: `execute=false` en lectura/UPDATE i `fetchAll=false` -> `SifException::unavailable` (503), sense convertir fallades en CAS 409 o manca de dret.
- FakePDO amb regressió explícita de 503+rollback `run-uc020b-projection-reconfirmation-fakepdo.php` blob `1694ea08322a30c96b0b803c45505d84f2ae18e4`: **NO EXECUTAT nativament** en aquest pas.
- Prova estructural additiva `uc020b_reconfirmation_pdo_failclosed_source.test.cjs` blob `5e7a50f42f5bc6a47ca44f8734d4d20e3e84eb86`: **9/9 PASS V8** amb dependències Node simulades i codi PHP exacte de GitHub.
- [Dossier propi](https://github.com/orgmeriemprismacat-del/verifactu/blob/audit/uc020b-sensitive-invoice-projection-20261016/documentacio/04-casos-us/UC-020b/49-reconfirmacio-pdo-false-failclosed-2026-10-24.md).
- **Barrera funcional:** política/categories d'elegibilitat 5–8, permisos, retenció de justificants, proveïdor privat de consentiment i tanca de cobrament transversal continuen pendents. No activar endpoint ni migracions. La feina executada és codi segur parcial de 020b, no completar el cas d'ús.

## Codi ja a main i codi que encara no hi és

- UC020a #1013 integrada: nucli CJ/AP i guard POST de checkout, amb #963 complementari encara en branca.
- UC020c/d #1097 integrada: ACUM1 sobre net, ACUM0 substitució, tipus 15 condicionat, claim i snapshots WEB/lector fiscal SIF. No recuperar en bloc #978/#1052 ni reobrir contractes ja resolts.
- AP SIF #1162 encara en branca (`ab24e5f562f67dbe6c013a5274e5ac973a4ee37c`), amb paritat SQL `GENERAT=1` i controls de pagament/DB; historial WEB #1156 encara en branca (`40fe71871cedb464420f401a070f0c220a5cabc1`). El desajust AP a main continua existint mentre no s'integrin.
- UC020b #973 encara DRAFT (codi de pantalla i operació pendents de validació funcional/fiscal i reconciliació amb main).
- 020c/#1089 i d/#1137 contenen proves/UML addicionals en branca; revalidar selectivament els deltes per SHA, no donar-los per integrats.

## Proves pendents i tancament de codi

La consolidació de desenvolupament de les cinc variants exigeix revisió selectiva sobre `main` vigent, resoldre els conflictes de consumidor #963/#973, aclarir les decisions pendents 020b i aplicar només les peces propietàries necessàries. **No confondre-ho amb proves d'entorn ajornades**, que són MySQL/InnoDB dues sessions, grants/DDL, HTTP/CSRF, SOAP extern, SMTP sink, Redsys sandbox, PAY/SIF, fiscal/PDF/QR/AEAT i DEV/PRE.

**No s'ha fet merge, DDL, FTP, activació de flags, desplegament ni prova amb dades personals reals.**
