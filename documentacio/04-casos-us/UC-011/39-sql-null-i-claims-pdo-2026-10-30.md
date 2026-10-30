# UC-011 · 39 — SQL NULL-safe, claims ERRMODE_SILENT i validació de paquets privats

**Data:** 30/10/2026. **Propietari UC:** PR #870. **Integració del preflight:** PR #1432 sobre #1410. **Estat:** implementació en branques DRAFT; **NO-GO per importació fiscal, desplegament o merge**.

## Canvis tècnics comprovables

1. `HistoricalInvoiceLegacyCoveragePreflight.php` protegeix els camps susceptibles de `NULL` en les relacions d'origen, la classificació de les R, el seu mode/motiu, l'estat/canal de la factura i les claus del claim. SQL de MySQL de tres valors no pot transformar un `NULL` en fals 'zero incidències'. Les claus `SOURCE_TYPE` i `IDEMPOTENCY_KEY` del claim es comparen amb `CAST(... AS BINARY)` per evitar equivalències de col·lació.
2. **Mateixa classe i blob Git** en #870 i #1432: `4940b1a2cb303bee4cba3ddddd9443bda546af8a`. Cap SQL canònic, DDL, hash/registre del ledger ni `MigrationRunner` alterat.
3. `run-uc011-coverage-inspect-fake-pdo.php` afegeix **12 comprovacions textuals** a les 23 prèvies: **35 casos definits**, blob `f1e757e56d1a04c75dab5c996145b805a7ea1d6a` en les dues branques. **No s'ha executat aquest runner complet en un checkout coherent ni MySQL8**; les 12 noves assercions de fragments SQL no són proves d'execució de la consulta.
4. `HistoricalInvoiceLegacyCoverageRepository.php` de #870 comprova `PDOStatement::errorCode() === '00000'` després d'inserir o consultar claims. Mai interpreta `fetch() === false` amb SQLSTATE fallit com a absent, ni `execute() === true` amb error silenciós com a inserció vàlida. Blob Git `dac5141b9deb7890f04706b1e02225edd2c6acb1`.
5. Nou runner versionat `sif/tests/run-uc011-claims-sqlstate-no-db.php` amb **16/16 PASS, exit 0**, PHP 8.4.24 en local; reproduït amb els **blobs Git exactes** del repositori, de `SifException` i de `autoload.php`, i PDO **simulat** (no MySQL). Verifica retorns 503/422, prepare/execute false, EOF legítim, SQLSTATE HY000/null/excepció i fila de consulta invàlida. Blob del test `9e06008caa65ca04d77d0dc99674f6ce7bec88fd`. El runner antic `run-uc011-pdo-false-returns-no-db.php` passa de 16 a 20 casos definits, però **encara no reexecutats íntegrament** en la branca.

## Confrontació dels dos paquets privats congelats

S'han llegit dos ZIPs **fora de Git i de DocumentRoot**, sense bolcar identificadors. SHA-256 dels fitxers privats:
- Llista classificada final: `276371a6628308a5de6e53cba4256aa46a2990dec04e95bca1559c3fabde5fef`
- Fonts de revisió R/dates: `22c40e1ed12ff8418677ab138343397d0f4dac8069fd9c0f4e77533ad90f1aa5`.

**11/11 grups de comprovació de coherència local PASS**: hashes del ZIP i membres, compatibilitat byte a byte dels CSV R/dates, unicitat d'orígens, imports iguals del CHARGE assignat i factura, cap atribució individual acreditada, 17 àlies existents sense factura nova, dates en REVIEW_ONLY_NO_UPDATE i cap autorització d'importació. Resultat: **293 R** (275 candidates mono, 17 multi, 1 emissor absent; 311 slots, un UUID absent), **121 A-SL excloses**, **81 A no-SL** pendents (64 recents/17 antigues), **49 CHARGE** SIF existents amb assignació a factura però sense prova externa de banc/origen d'alumne, **17 àlies** i **5 dates**; 1 coincidència només per número no és identitat.

La comprovació **no revalida en aquesta passada els bytes dels dumps originals GESTIO/SIF**, ni els documents originals, la prova bancària ni la fotografia actual del servidor. Els dos ZIP contenen dades tècniques privades: **mai publicar-los al repositori**. Evidència agregada a `documentacio/05-proves-i-evidencies/UC-011/2026-10-30-hardening-claims-i-worklists-sanititzat.json`.

## Criteri de sortida — no autoritzar execució encara

**Tècnic pendent:** executar les 35 comprovacions de fake PDO en el checkout exacte, el runner de 20 casos, els runners de recuperació #1432, la restauració i prova MySQL8 de #1410, l'estat físic i ledger actuals, recàlcul de snapshot conjunt i postflights. La simulació de 63.977 claims en SQLite RAM del dossier 38 **no és** un backfill real.

**Material/fiscal pendent:** validar i custodiar una per una les 293 R i 81 A no-SL, mantenir excloses les 121 SL, verificar imports/documentació bancària i beneficiari de les 49 assignacions, resoldre les cinc dates i preservar els 17 àlies. No emetre ni duplicar factures, ni generar CHARGE, saldos, compensacions ni documents antics inferits.

**Aplicació autoritzada:** 0 DDL/DML a DEV/PRE/PROD, 0 importacions i 0 AEAT/FTP/merge/desplegament; només modificacions de codi i proves en les branques DRAFT.
