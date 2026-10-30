# UC-011 · Dossier 46 — Lectures estructurals UC-010 qualificades i composició C26

**30/10/2026. Estat:** correcció de codi estructural implementada; regressió dels dos mètodes comprovada de forma aïllada; suites completes UC-011 207/207 PASS; **migració fiscal NO-GO**. Propietaris: #1410 estructura/migrador, #870 UC-011 econòmic/fiscal, #1432 preflight integrat.

## Motiu de la continuació

Després de corregir el SQLSTATE dels permisos de triggers i del recuperador de claims (dossier 45), l'auditoria ha localitzat **dos lectors estructurals preexistents** que encara acceptaven un `PDOStatement::fetchAll(PDO::FETCH_ASSOC)` amb files plausibles sense llegir `errorCode()`:

- `Uc010MigrationSafetyGuard::firstBlockRows()`, del primer bloc de migracions UC-010.
- `Uc010GovernancePrefixRecoveryGuard::rows()`, de la recuperació de governança UC-010.

La mateixa condició pot causar un **fals positiu de metadades** si el controlador PDO, en mode silenciós, retorna files però informa després `HY000`, `02000` o un estat no qualificat. No equival a haver observat dades reals corruptes ni a haver executat un DDL defectuós; és un risc de codi identificat.

## Canvi canònic, sense un segon migrador

A la branca propietària #1410 s'ha afegit una comprovació estricta de `$statement->errorCode() === '00000'` **després de fetchAll i abans d'acceptar les files**, en ambdós mètodes. No s'han canviat les consultes, el SQL DDL de l'històric, el ledger, la numeració fiscal, els imports ni els contractes de permisos.

Blobs Git exactes:
- `sif/src/Database/Uc010MigrationSafetyGuard.php`: `7a41ca40ca530dd42641973dd89783066a389e4b`.
- `sif/src/Database/Uc010GovernancePrefixRecoveryGuard.php`: `bb9acf74a4e9d36a0f9ccd54ce2b08980e201fc8`.
- Nova suite de regressió amb dobles PDO i reflexió sobre aquests **dos mètodes reals**, a `sif/tests/run-uc010-structural-row-sqlstate-no-db.php`: `be57d50cab532165f9314d6d5c730236be5bfc5a` (16 casos **definits; encara no executats contra les classes senceres**).

## Resultat local, separat per abast

S'han traslladat únicament els **cossos dels dos mètodes** a un banc PHP offline amb dobles PDO (ni servidor, ni credencials). La comparació de text sense diferències de format amb el codi font de GitHub és exacta:

- `firstBlockRows`: 611 caràcters normalitzats; FNV-1a 32 bits `27e86c04`.
- `rows`: 455 caràcters normalitzats; FNV-1a 32 bits `f8179e3e`.

Vuit situacions per lector: resposta neta, `HY000`, `02000`, SQLSTATE nul, `errorCode()` amb excepció, `prepare` fals, `execute` fals i `fetchAll` amb excepció. **16/16 PASS, 0 errors**. **Limitació clara:** aquesta execució valida els mètodes reproduïts, no els 40–45 KB de les classes completes ni els runners oficials UC-010. La prova amb `ReflectionMethod` versionada a #1410 encara s'ha d'executar dins un checkout complet.

En paral·lel s'han tornat a executar **les cinc suites completes UC-011 que ja eren verdes** contra els blobs locals verificats de les seves classes reals: readiness 32, fake PDO 50, silent read 56, recuperació 56, triggers 13: **207/207 PASS**. Aquest recompte és de UC-011 i no s'ha inflat amb els 16 casos aïllats UC-010.

[Evidència sanititzada amb hashes](../../05-proves-i-evidencies/UC-011/2026-10-30-c26-uc010-row-reader-16-and-uc011-207.json). Els logs i el JSON del banc local es lliuren com a ZIP en aquesta conversa, sense dades personals.

## Integració C26 i límits

La branca #1432 ha incorporat l'últim HEAD #1410 per commit merge amb dos pares `39e071962c7ace39f1f68918635db6601f792e73` i conserva **set fitxers propis de preflight/recuperació/test/documentació**, sense divergència dels propietaris de C26. La PR segueix **DRAFT / fusionable a GitHub / no fusionada a main**.

Queda pendent executar, sobre el **checkout real**: les tres suites estructurals afectades UC-010, la nova suite de 16 casos reflectits i la prova MySQL8 de recuperació UC-011. També resten les revisions fiscals/materials de 293 R, 81 A no-SL, 49 moviments sense atribució individual independent, cinc dates, documents originals i snapshots de destinació actuals; les 121 A-SL continuen excloses.

**Cap BD real ha estat modificada**: zero DDL/DML, cap ledger alterat, cap factura/CHARGE, AEAT, FTP o desplegament. Aquest dossier no autoritza cap importació històrica.
