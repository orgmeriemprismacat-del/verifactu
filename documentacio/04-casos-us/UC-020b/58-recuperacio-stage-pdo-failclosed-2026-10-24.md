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

## Complement del mateix tall: error també a SQLSTATE

El lector `one()` ja distingia `fetch(false)` amb SQLSTATE correcte, però la consulta `PDOStatement::errorCode()` també pot llençar `PDOException`. Ara aquesta excepció es normalitza a **503 neutre** sense exposar el contingut de la consulta o dades de matrícula. Blobs finals:
- `UC020bPendingStageRecovery.php@af5660f7406c51138d21a5a14854d6022d772c60`.
- `uc020b_pending_stage_recovery_fakepdo.php@742e99b836c1349f0082734952020288f983ddf3`: 8 regressions de `fetch(false)`/`PDOException` en quatre fases més la regressió de `errorCode()` amb excepció.
- `uc020b_recovery_pdo_failclosed_source.test.cjs@932e505cd0f107713f6310c20b7d7546072f6f90`.

**Reexecució estructural d'aquest HEAD: 16/16 PASS V8**, amb imports Node simulats i els tres blobs exactes de GitHub. Els 14/14 del primer fragment eren d'un SHA anterior. Encara **NO EXECUTAT** el runner PHP FakePDO actualitzat, MySQL físic ni el CLI complet a DEV, i no s'han activat flags.

## Compleció de consultes PDO (24/10, revisió posterior)

També s'han normalitzat explícitament les excepcions de `prepare()`, `bindValue()` i `execute()` en les quatre consultes del recuperador. Això evita que els missatges privats de `PDOException` siguin retornats o tractats com una dada absent. L'API del recuperador continua intacta i és només de lectura.

**Blobs vigents de #973:** `web/inc/UC020bPendingStageRecovery.php@66aff94ef1c80742e47ee277dbd1593b6d463034`, FakePDO `web/tests/uc020b_pending_stage_recovery_fakepdo.php@e5ef429b271b4da85467fd42e69bf4f1985055b3`, contracte `web/tests/uc020b_recovery_pdo_failclosed_source.test.cjs@a7c902fb31833acde86930c505c38516254879c8`.

**Prova executada més recent:** **20/20 PASS estructural V8**, amb imports Node simulats i contingut exacte recuperat de GitHub; cobreix també les noves fallades sintètiques de `prepare` i `execute`. Els totals previs 14 i 16 s'han produït sobre SHA anteriors i **no s'han de sumar** al nou resultat. El FakePDO PHP està versionat, però **encara NO executat nativament** amb aquest HEAD. No hi ha evidència de MySQL real, HTTP, Redsys ni de validació fiscal.

## Barreres de cobrament existents, verificades separadament

A `main@175bb506144a2b13223f310a83e5a79e8eb4536f`, `web/inc/JasomNovicePaymentGate.php@8375e7e815315ef9458c09de512f4141af242c64` ja rebutja TIPUS 5–8 si `VALID_DESC` no és exactament 1. `sif/src/Service/RedsysCoursePaymentIntentService.php@35ea0315d280cae98f4d9508b5e96d2bfe982f9a` també comprova aprovació documental i procedeix amb `DiscountEvidenceCheckoutProvenanceGuard.php@c250a0e6420c35afbb72ba3b3013b9a955ef006a`, repetint la comprovació de procedència sota bloqueig abans d'estadiar la intenció. El guard web i el de provenance tenen el mateix SHA al front #973; el gran servei Redsys de #973 és **ancestral, no un delta propi de la PR**, i no es pot traslladar en bloc sobre main.

La PR #996, anterior propietària d'un bloqueig UC-116, figura **CLOSED / NO MERGED**, però les barreres ja són visibles en main per altres integracions. No duplicar o fusionar #996. No concloure amb això que el *payment fence* cobreixi tots els canals (intranet, portal, workers, etc.) ni que el provider privat de confirmació estigui configurat. La factorització `SensitiveDiscountProjectionServiceFactory.php@67f14c1ae5ad22b1fc1c6af5155cd92298fa7c9f` segueix requerint explícitament `payment_fence` i no disposa de fallback permissiu.

Nou contracte de no-regressió `sif/tests/uc020b_payment_fence_existing_guards_contract.test.cjs@78c2151a3813368ab304ed2bd2180d3a0595f466`: **11/11 PASS V8 estructural**, amb set blobs reals de #973 i imports Node simulats. **No** verifica payment fence real intercanal ni executa PHP. Continuïtat de decisió a [#1304](https://github.com/orgmeriemprismacat-del/verifactu/issues/1304).
