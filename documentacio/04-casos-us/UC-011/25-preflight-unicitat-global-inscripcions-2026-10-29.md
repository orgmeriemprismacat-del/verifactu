# UC-011 — Preflight global d'identitat d'inscripció abans de publicar cap lot

**Data:** 29/10/2026. **Font auditable:** `main@bb95be488c51ab96be01252af434f083fad696b6`, `#870@976a80153a9b23a3f06b13d3f1ea3992d6d327d8` abans del canvi. #1410 és propietària de la migració estructural; aquest lot només revisa l'export privat d'UC-011.

## Defecte funcional i risc

El processador indexa les relacions de factura SIF per `INSCRIPCIO/ORIGIN` i l'`ID` de la inscripció original. Una mateixa `ID` repetida en dues files d'alumnes diferents podia produir dues projeccions econòmiques amb la mateixa factura o assignació SIF. La detecció de duplicats dintre d'un sol alumne no cobreix el cas **entre DNI diferents**. A més, detectar un error d'agrupació en una fase tardana podia deixar lots previs ja publicats.

## Implementació

- Classe nova `HistoricalStudentHistorySourcePreflight`, read-only, iterable i sense BD. Recorre **totes** les inscripcions prèvies a l'execució per garantir ID tècnic canònic, únic globalment fins i tot entre alumnes, agrupació contigua segons DNI normalitzat i ID creixent dins el grup, amb el contracte `ORDER BY UPPER(TRIM(DNI)), ID`.
- El preflight també imposa el límit existent de **20.000 inscripcions per alumne** a tot l'export, abans de crear cap lot; així una matrícula excessiva descoberta al final no deixa lots anteriors ja publicats.
- El runner real `rebuild-uc011-student-economic-history.php` obre i recorre el CSV via `csvStream/nextCsv` preexistents, **abans** de `privateDirectory()` i `finishBatch()`. Recalcula `sha256` després d'aquest recorregut per detectar una modificació durant el preflight. El manifest inicial SHA-256 continua obligatori.
- Errors nous `DUPLICATE_SOURCE_ENROLLMENT_ID`, `SOURCE_ENROLLMENT_IDS_NOT_ORDERED`, `INVALID_SOURCE_ENROLLMENT_ID`, `INVALID_SOURCE_ENROLLMENT_ROW`, `EMPTY_SOURCE_ENROLLMENT_EXPORT`: codis sanitaris sense DNI ni ID d'alumne; no s'exposa cap informació privada a la CLI.
- No modifica l'export SQL canònic ni el saldo, la classificació fiscal, el ledger de pagaments o la custòdia de documents.

## Proves exactes

`sif/tests/run-uc011-student-source-preflight-no-db.php` conté **17 proves sintètiques** que han estat executades en PHP CLI 8.4.24: 17 PASS, 0 FAIL, i `php -l` de classe/runner PASS. Inclou generador iterable, duplicat mateix DNI, duplicat DNI diferent, alias `00011/11`, grup de DNI que reapareix, IDs mal ordenats, DNI normalitzat, identitats invàlides aïllades, export buit, ID nul, text invàlid, ID desbordant formats de fila invàlids i frontera de 20.000/20.001 inscripcions d'un mateix alumne.

S'afegeixen cinc regressions al runner integral `sif/tests/run-uc011-student-economic-batch-no-db.php` que obliguen a detectar el duplicat entre DNI, els zeros inicials, el grup que reapareix, el desordre i el límit de 20.000 files **abans de crear el directori de sortida**. Aquestes regressions estan versionades, **no executades sobre el CLI complet**, i no es compten com a PASS. [Evidència](../../05-proves-i-evidencies/UC-011/2026-10-29-student-source-preflight-15-php-checks.json).

## Estat i límits

El preflight detecta errors de consistència del CSV pinned. **No substitueix la congelació física del snapshot** ni protegeix davant d'un operador que modifiqui el fitxer després de comprovar-ne el hash. Cal verificar el suport físic i permisos al hosting. SIF/gestio real, MySQL8, les suites globals i el backfill fiscal segueixen pendents. **No s'autoritza cap migració, fusió, desplegament o manipulació de pagaments reals.**
