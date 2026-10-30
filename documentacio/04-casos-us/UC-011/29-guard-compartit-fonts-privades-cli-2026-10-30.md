# UC-011 — Guard de fonts privades compartit pels tres CLI fiscals

**30/10/2026 · Canvi de seguretat de codi, sense nova decisió fiscal.** Propietari #870, comparat amb `main@bb95be488c51ab96be01252af434f083fad696b6`, candidat inicial `#870@93d528e37832947597506baa1ce0c2f01a87aa53`. Migració estructural: #1410 (HEAD observat `76061595d66387fed6041427ac7b5bb67ebd7620`), no modificada.

## Defecte reproduït

`process-historical-invoice-migration.php`, `preview-historical-invoice-migration.php` i `uc011-historical-dev-trial.php` comprovaven `realpath` i `is_link` del fitxer final. Però una ruta `/privat/alias_directori/manifest.json` on **el directori pare és un symlink** podia passar el predicat anterior si l'objectiu final era un fitxer privat legítim. La ruta literal d'accés i la seva possible exposició des de DocumentRoot es perdien després de `realpath`. La comprovació d'un sol symlink del fitxer final no és suficient.

## Correcció reutilitzable

`sif/src/Service/HistoricalInvoicePrivateInputGuard.php` és una única classe per a **lectura de fonts**, no un nou importador ni un gate fiscal. Els tres CLI hi criden `readBytes()` **abans de connectar a BD** per obtenir el JSON del fitxer:

- Exigeix ruta absoluta sense segments `.`, `..`, buits o byte NUL.
- Rebutja qualsevol symlink al fitxer **o a qualsevol component pare**.
- Rebutja rutes dins del checkout, `sif/public` o realment resoltes a aquests arbres. No confon un directori privat germà amb el checkout per coincidència parcial de prefix.
- Exigeix fitxer llegible i mida màxima de 8 MiB; llegeix amb límit i torna a contrastar la identitat de l'arxiu (dispositiu/inode), la ruta i la mida després de llegir.
- El CLI directe manté el seu `--confirm=IMPORT_HISTORICAL_ONLY_TO_SIF_DEV`, el DSN `sif_dev`, el guard de claim/ledger i la validació de payload; el JSON d'entrada ha de ser un objecte, no una llista. Ni `--confirm` ni aquesta validació proven l'aprovació fiscal de la factura.
- Preview manté la seva sortida sense NIF/DS_ORDER/paths. DEV trial continua utilitzant el contracte de 1–10 elements i el seu preflight canònic, sense canviar cap query o DDL.
- Els errors es tradueixen als codis existents sense incloure dades personals ni rutes privades.

## Evidència real i pendent

**Executat en PHP 8.4.24:** `run-uc011-private-input-paths-no-db.php` — **22/22 PASS**, tres execucions completes, **66/66 PASS**; `php -l` classe i runner PASS. SHA Git blob exactes (mateixos de les proves): classe `94a97f8c3327d3b36b03c990e9025f2c354d05b4`, runner `f81da779073ced86ca4a1102c85d8ca08bd2614d`, autoloader `90a706911186688d3ef137dddadbd8`.

**Executat en Python amb PHP real i checkout temporal:** `test_uc011_private_input_common_cli.py` — **10/10 PASS** sobre copies byte a byte dels dos scripts candidats (Git blob preview `56be8e3820377270dc169c411f996b48e6ae7552`, directe `529eb12ace74d50a3de92ac9c2479f3544a8370b`), guard real, autoloader i `SifException` reals; configuració i JSON sintètics, sense ConnectionFactory ni cap BD. `php -l` d'aquests dos CLI PASS. Entrada amb symlink en directoris pare al processador retorna 422; una entrada vàlida arriba al servei posterior i falla sense connexió, com està previst al test.

**Versionats però NO EXECUTATS en aquest tall:** actualitzacions de les proves negatives preexistents `test_uc011_direct_cli_negative.py` i `test_uc011_trial_manifest_guard.py`, ara amb el guard/autoloader originals i dues proves noves cadascuna. No s'ha executat el CLI complet de trial DEV ni `php -l` d'aquell fitxer sobre un checkout íntegre: no atribuir-li PASS.

[Acta d'evidència JSON](../../05-proves-i-evidencies/UC-011/2026-10-30-private-input-guard-php-python.json).

## NO-GO de tancament global

Aquest és un tancament **puntual de la vulnerabilitat de rutes**, no la compleció de la UC-011. Els dumps del 28/10 són fonts no transaccionals compartides; hi havia 548 files classificades per revisió, incloses 293 rectificatives R i 202 A, i 0 files de custòdia `factura_documents` al dump. Cal revisió fiscal i documental individual, proves d'integració MySQL8, reconciliació de claims/ledger i migracions canòniques de #1410, prova de permisos i concordança PRE abans de cutover. No s'ha executat cap importació real, DDL, `CHARGE`, AEAT, desplegament o merge; #870 continua DRAFT/no fusionable. No marcar `DESENVOLUPAMENT COMPLET` fins haver reconciliat i verificat el conjunt.
