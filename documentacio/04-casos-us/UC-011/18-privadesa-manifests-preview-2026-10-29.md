# UC-011 — Privadesa dels manifests i del preview històric (29/10/2026)

**Estat de l'encàrrec:** aplicació tècnica de la frontera de dades privades ja vigent en `AGENTS.md` i les decisions d'UC-011. **No és una autorització nova per importar dades, emetre factures o activar serveis.**

## Defectes reproduïts al codi

1. `uc011-historical-dev-trial.php` rebutjava únicament fitxers inexistents o symlinks, però **podia admetre un manifest de revisió fiscal dins de `sif/public` o del checkout**. Aquest JSON pot contenir receptor, NIF, imports i evidència documental privada.
2. `preview-historical-invoice-migration.php` llegia qualsevol ruta accessible, acceptava arguments addicionals ignorats i escrivia al terminal `payload_file` i el **payload sencer**, incloent-hi `billing`, `issuer`, `relations`, `DS_ORDER` i metadades documentals. També exposava missatges d'excepció no filtrats.

## Canvis implementats a la PR #870

- El CLI `uc011-historical-dev-trial.php` exigeix que el fitxer existeixi, sigui llegible, no sigui symlink, tingui com a màxim **8 MiB**, i estigui fora de `checkout` i `sif/public` segons `realpath()`. Rebutja repeticions de `--manifest`, `--execute-dev` i `--confirm` abans d'obrir les connexions. Conserva `SIF_ENV=development`, destí `sif_dev`, evidència privada i confirmació expressa existents.
- El CLI `preview-historical-invoice-migration.php` aplica la mateixa frontera de fitxer privat i arguments únics; no emet paths o errors amb contingut fiscal. La sortida `payload_summary` és **exclusivament informativa** i no es pot emprar com a payload per importar.
- `HistoricalInvoicePreviewSummary` és un mapper de sortida **allowlist**, no un segon importador. Mostra el número, tipus, data, total, base, recomptes i presència de data de pagament, amb `ready_for_import=false`, `payment_proven=false` i `document_custody_verified=false`. Omet NIF, noms, adreces, correu, conceptes lliures, DS_ORDER, UUID originals, rutes privades i qualsevol camp inesperat.
- `HistoricalInvoiceMigrationPreviewScriptTest`, `HistoricalInvoicePreviewSummaryTest`, `run-uc011-preview-summary-no-db.php` i `test_uc011_trial_manifest_guard.py` queden versionats perquè aquesta frontera no es torni a obrir.

## Proves efectuades localment en aquesta continuació

| Verificació | Resultat | Límits |
|---|---:|---|
| 15 comprovacions de la classe `HistoricalInvoicePreviewSummary` real, amb hash de blob exacte de GitHub `156c58cd68fc8712849a741cf2d5e4f50fb2cd51` | **15/15 PASS** | PHP 8.4.24; cap MySQL |
| 11 comprovacions del script `preview-historical-invoice-migration.php` exacte, Git blob `db580628abcaf264329a9867490c5798dfbf9525` | **11/11 PASS** | PHP 8.4.24, builder **sintètic** només per provar privadesa i CLI; cap MySQL |
| `php -l` de classe i script exactes | **PASS** | No valida l'importador complet |
| `sif/tests/run-uc011-preview-summary-no-db.php` | **14/14 PASS** en execució exacta del runner Git blob `9a56e43a90a6dc856af0a19e314ab8ad74db667c` | Checkout PHP mínim amb classes originals verificades, sense MySQL; els 14 casos se solapen amb els 15 controls independents del resum |
| `HistoricalInvoicePreviewSummaryTest` (CI) | **VERSIONAT, NO EXECUTAT AMB LA SUITE INTEGRAL** | Requereix el checkout complet i el runner de proves habitual |
| `scripts/migration/tests/test_uc011_trial_manifest_guard.py` | **VERSIONAT, NO EXECUTAT COM A FITXER COMPLET** | No s'ha portat el script PHP sencer de trial al checkout local |

**Les 14 proves del runner oficial i les 15 comprovacions independents del resum se solapen:** no sumar-les com a 29 comprovacions distintes. Les 11 proves negatives del CLI són un exercici separat.\n\n**No s'han pujat manifests reals ni dades personals a GitHub.** Les proves empren exclusivament dades fictícies i directori temporal. Les fonts SIF/WEB del servidor no s'han modificat.

## Dependències i NO-GO

- #1410 és propietària de l'estructura de les quatre BD, backfill i ledger via MigrationRunner. **Cap fitxer d'aquesta PR estructural ha estat editat.**
- Les 293 R sense revisió fiscal individual, 495 factures d'origen sense vincle SIF, cinc dates divergents, 49 assignacions econòmiques no acreditades i custòdia d'originals continuen pendents.
- El preview no autoritza importació, no obre flux AEAT, no genera cap CHARGE ni factura fiscal, no concedeix permisos i no canvia hashes.
- **Pendent executar:** checkout GitHub complet amb `mbstring`/`pdo_mysql`, proves MySQL8 en `sif_test*`, control d'errors/concurrència i validació de hosting abans de cap activació o merge.

**Estat de lliurament:** DOCUMENTAT i IMPLEMENTAT a #870, PROVAT parcialment en PHP local com es detalla, DESPLEGAT NO, importació real NO-GO.
