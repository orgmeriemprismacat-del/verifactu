# UC-020b — recuperació de matrícula pendent: errors PDO no són llistes buides

**Data:** 24/10/2026. **PR propietària:** [#973](https://github.com/orgmeriemprismacat-del/verifactu/pull/973), sense merge, DDL, FTP ni activació de flags.

## Defecte comprovat

El recuperador `web/inc/UC020bPendingStageRecovery.php` llegeix l'estat `web_dev`, prova InnoDB i unicitat de `REQUEST_HASH / ACADEMIC_KEY / ID_INSC`, després presenta matrícules WEB pendents susceptibles de `stage` signat, sense cobrar. `scan()` comprovava el `fetchAll()` de la pàgina principal, però les dues consultes a `information_schema.TABLES/STATISTICS` feien un `foreach($stmt->fetchAll())` sense validar el tipus, i `one()` tractava qualsevol `fetch(false)` com una absència de fila legítima. Amb PDO `ERRMODE_SILENT` o una excepció al llegir no es podia distingir correctament error tècnic de conjunt buit.

## Correcció executiva

- `web/inc/UC020bPendingStageRecovery.php@1710b0e36781e061831936980fccfdd7b650fc66`: helper `readRows(PDOStatement, $failure)` compartit per **pàgina, motors i índexs**, que refusa resultats no-array i captura `PDOException` amb 503 neutre. `one()` normalitza excepcions de `fetch`, i quan rep `false` exigeix SQLSTATE `00000` o `02000`; un error SQLSTATE no es transforma en absència.
- `web/tests/uc020b_pending_stage_recovery_fakepdo.php@90e17781cbc707bd54efe5e893832e4e073d7cc6`: permet injectar tant `fetch(false)` com `PDOException` a cadascuna de les quatre etapes (sessió, taules, índexs, candidats) i exigeix 503, sense haver executat cap UPDATE de matrícula ni stage.
- `web/tests/uc020b_recovery_pdo_failclosed_source.test.cjs@1f2fbcdff60cdc30f8bc3dec84050c15c02356e6`: 14 invariants de codi, injecció sintètica i separació d'estat comercial.

## Evidència i límits

**Executat:** test estàtic **14/14 PASS** sobre tres blobs exactes llegits de GitHub, en V8 amb `node:fs/path/assert` simulats. **NO executat nativament:** el PHP FakePDO nou, `php -l` dels dos fitxers modificats, MySQL/InnoDB real o les dues connexions WEB/SIF. No atribuir a 14/14 una validació de recuperació efectiva.

La recuperació és **DEV-only**, en mode inventari read-only per defecte. La via opcional `--execute` queda OFF fins a flags de l'entorn aprovats i ha de reutilitzar el mateix request hash amb el client HMAC existent, després de revalidar al SIF el rebut immutable i que no hi hagi pagament, factura ni dret acadèmic automàtic. El classificador de SIF de cada case i el payment fence intercanal continuen pendents a [#1304](https://github.com/orgmeriemprismacat-del/verifactu/issues/1304). Aquesta correcció **no introdueix** un worker automàtic, ni desactiva cap barrera, ni aplica la migració.

**Estat:** codi publicat només a #973; cap merge, flags, FTP, DDL, SMTP, Redsys, ni desplegament.
