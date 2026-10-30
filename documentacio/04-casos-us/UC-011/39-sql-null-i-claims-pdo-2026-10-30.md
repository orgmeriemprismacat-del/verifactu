# UC-011 · 39 — SQL NULL-safe, claims ERRMODE_SILENT i validació de paquets privats

**Data:** 30/10/2026. **Propietari UC:** PR #870. **Integració del preflight:** PR #1432 sobre #1410. **Estat:** implementació en branques DRAFT; **NO-GO per importació fiscal, desplegament o merge**.

## Canvis tècnics comprovables

1. `HistoricalInvoiceLegacyCoveragePreflight.php` protegeix els camps susceptibles de `NULL` en les relacions d'origen, la classificació de les R, el seu mode/motiu, l'estat/canal de la factura i les claus del claim. SQL de MySQL de tres valors no pot transformar un `NULL` en fals 'zero incidències'. Les claus `SOURCE_TYPE` i `IDEMPOTENCY_KEY` del claim es comparen amb `CAST(... AS BINARY)` per evitar equivalències de col·lació.
2. **Owner #870:** preflight blob Git `4940b1a2cb303bee4cba3ddddd9443bda546af8a`. **Integració C23 #1432 (posterior):** transport de lectures adaptat al helper canònic de #1410, blob `0cfa371cbddd9b76a66a3215b01df2c5203a9cda`; els 15 predicats SQL i la decisió `readyForControlledImport()` continuen **byte-idèntics**. Helper copiat amb el mateix blob de #1410: `d9b20a665972abf0f0ba0b160d9c262ec3226887`. Cap DDL ni ledger alterat.
3. **Owner #870:** `run-uc011-coverage-inspect-fake-pdo.php` amb 35 casos definits (23 previs + 12 fragments), blob `f1e757e56d1a04c75dab5c996145b805a7ea1d6a`. **Integració C23 #1432:** 36 casos definits (35 + rebuig de `00` a `COUNT`); blob `66f0c8e859eb3e716ca7938abc85f79d54172dee`, amb prepared COUNT i lectura de ledger associatiu. També incorpora el runner de lectura silenciosa C23 adaptat a les R/línies, blob `786a7dfe234b99f7dd7b41d85613b359fca224d1`. **No s'han executat aquests runners complets en checkout coherent ni MySQL8**; les assercions de fragments SQL no són prova d'execució de les consultes.
4. `HistoricalInvoiceLegacyCoverageRepository.php` de #870 comprova `PDOStatement::errorCode() === '00000'` després d'inserir o consultar claims. Mai interpreta `fetch() === false` amb SQLSTATE fallit com a absent, ni `execute() === true` amb error silenciós com a inserció vàlida. Blob Git `dac5141b9deb7890f04706b1e02225edd2c6acb1`.
5. Nou runner versionat `sif/tests/run-uc011-claims-sqlstate-no-db.php` amb **16/16 PASS, exit 0**, PHP 8.4.24 en local; reproduït amb els **blobs Git exactes** del repositori, de `SifException` i de `autoload.php`, i PDO **simulat** (no MySQL). Verifica retorns 503/422, prepare/execute false, EOF legítim, SQLSTATE HY000/null/excepció i fila de consulta invàlida. Blob del test `9e06008caa65ca04d77d0dc99674f6ce7bec88fd`. El runner antic `run-uc011-pdo-false-returns-no-db.php` passa de 16 a 20 casos definits, però **encara no reexecutats íntegrament** en la branca.

## Confrontació dels dos paquets privats congelats

S'han llegit dos ZIPs **fora de Git i de DocumentRoot**, sense bolcar identificadors. SHA-256 dels fitxers privats:
- Llista classificada final: `276371a6628308a5de6e53cba4256aa46a2990dec04e95bca1559c3fabde5fef`
- Fonts de revisió R/dates: `22c40e1ed12ff8418677ab138343397d0f4dac8069fd9c0f4e77533ad90f1aa5`.

**11/11 grups de comprovació de coherència local PASS**: hashes del ZIP i membres, compatibilitat byte a byte dels CSV R/dates, unicitat d'orígens, imports iguals del CHARGE assignat i factura, cap atribució individual acreditada, 17 àlies existents sense factura nova, dates en REVIEW_ONLY_NO_UPDATE i cap autorització d'importació. Resultat: **293 R** (275 candidates mono, 17 multi, 1 emissor absent; 311 slots, un UUID absent), **121 A-SL excloses**, **81 A no-SL** pendents (64 recents/17 antigues), **49 CHARGE** SIF existents amb assignació a factura però sense prova externa de banc/origen d'alumne, **17 àlies** i **5 dates**; 1 coincidència només per número no és identitat.

La comprovació **no revalida en aquesta passada els bytes dels dumps originals GESTIO/SIF**, ni els documents originals, la prova bancària ni la fotografia actual del servidor. Els dos ZIP contenen dades tècniques privades: **mai publicar-los al repositori**. Evidència agregada a `documentacio/05-proves-i-evidencies/UC-011/2026-10-30-hardening-claims-i-worklists-sanititzat.json`.

## Criteri de sortida — no autoritzar execució encara

**Tècnic pendent:** executar els 35 casos fake PDO de #870 i els 36 de la integració #1432, el runner de 20 casos, el runner silenciós C23 qualificat, els runners de recuperació #1432, restauració i prova MySQL8 de #1410, l'estat físic i ledger actuals, recàlcul de snapshot conjunt i postflights. La simulació de 63.977 claims en SQLite RAM del dossier 38 **no és** un backfill real.

**Material/fiscal pendent:** validar i custodiar una per una les 293 R i 81 A no-SL, mantenir excloses les 121 SL, verificar imports/documentació bancària i beneficiari de les 49 assignacions, resoldre les cinc dates i preservar els 17 àlies. No emetre ni duplicar factures, ni generar CHARGE, saldos, compensacions ni documents antics inferits.

**Aplicació autoritzada:** 0 DDL/DML a DEV/PRE/PROD, 0 importacions i 0 AEAT/FTP/merge/desplegament; només modificacions de codi i proves en les branques DRAFT.
