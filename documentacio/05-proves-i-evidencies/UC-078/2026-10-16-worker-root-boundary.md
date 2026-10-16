# UC-078 · Gate de custòdia privada al worker PDF — 16/10/2026

**Tall base:** `main@16e9b300680c1b1f8705ab7a26aabe5f6165d6f8`.
**Canvi acotat:** worker documental PDF, sense modificar emissió fiscal, registres AEAT, XML/QR independents ni repositoris de documents.
**Estat:** desenvolupat i provat localment amb filesystem sintètic; pendent integració i verificació al hosting. Cap merge, desplegament, BD ni flag.

## Regla vigent i motiu

`SIF_DOCUMENT_ROOT` ha d'apuntar a custòdia **fora** del DocumentRoot HTTP físic. La regla ja existeix al `VerifactuDocumentRuntimeVerifier::assertStorageIsPrivate()` i a les PR integrades #205, #493 i #498. El preflight documental és separat: `sif/scripts/run-document-worker.php` fins ara exigia una arrel no buida però no comprovava el límit públic abans de `ConnectionFactory::make()` ni de reclamar jobs. Una configuració errònia, si arribés a producció, podria escriure PDFs sota `public/` quan no s'ha executat el gate opcional. Això és un defecte preventiu de frontera, **no una constatació que el hosting actual sigui insegur**.

L'enduriment afegeix `PrivateDocumentRootGuard::assertOutsidePublic()` just després de llegir l'arrel i abans de connexió/worker. Utilitza `realpath()` dels dos directoris per detectar rutes relatives resoltes i symlinks, rebutja arrel pública exacta i descendents amb error 409, i falla tancat si no es poden resoldre els directoris. Una arrel privada germana de `public/`, com `private/documents`, continua permesa. No canvia el format de la ruta física, ni reubica documents, ni executa canvis en configurar el hosting.

**Límit:** aquesta comprovació usa el `sif/public/` del desplegament i no substitueix la verificació de virtual hosts, `Alias`, symlinks accessibles des d'HTTP, permisos, ACL i rutes reals al servidor. La protecció dels ancestres interns del storage és una correcció separada de la #928; no s'hi interfereix.

## Recorregut i fitxers

- `sif/scripts/run-document-worker.php`: abans de `ConnectionFactory::make()`, valida custòdia privada; segueix fent servir exclusivament `documentTypeFilter: 'PDF'`.
- `sif/src/Service/PrivateDocumentRootGuard.php`: guard pur, sense DB/HTTP, que reutilitza la política de privacitat ja aprovada.
- `sif/tests/run-uc078-worker-root-boundary-pure.php`: proves en directoris sintètics temporals i comprovació estructural d'ordre al worker. No fa cap emissió.
- No es toquen `PrivateDocumentWriter` (#928), `PrivateDocumentStore` (#876), `DocumentRepository` (#921), descàrrega HTTP (#923), ni `original/`/`codi-drive/`.

## Evidència separada

**PHP 8.4.24 CLI, Linux, prova executada en còpia local del canvi exacte:**

- `php -l` del guard, runner i worker: **PASS**.
- `php sif/tests/run-uc078-worker-root-boundary-pure.php`: **8 PASS / 0 FAIL**. Fixtures: arrel germana privada i prefix-similar permesos; arrel HTTP exacta i descendent rebutjats (409); arrels inexistents bloquejades; symlink cap a `public` rebutjat (409); guard anterior a connexió/processor.
- **Control negatiu:** substituïda només la font del worker per l'original de `main` (SHA de blob Git `e9ca0e4c96c34e260fcd93ae628aae2b47030eb5`): **7 PASS / 1 FAIL esperat**, perquè manca la crida preventiva abans de DB. Cap operació fiscal al control negatiu.
- El runner comprova el contracte de rutes i l'ordre del codi. **NO EXECUTAT:** worker contra MySQL, processament PDF en hosting, descàrrega HMAC/ACL, concurrent filesystem ni proves de crash #696 (ajornades explícitament). L'evidència PDF/QR local de 14/10 es conserva separadament a `documentacio/05-proves-i-evidencies/2026-10-14-pdf-worker-sql-e2e.json` i no valida automàticament aquesta nova branca.

## Coordinació i portes

- **#928:** symlinks durant `mkdir` dins de `PrivateDocumentWriter`; manté la propietat del fix i dossier `documentacio/04-casos-us/UC-078/`. Cal coordinar el registre d'aquesta nova garantia quan es conciliï la branca.
- **#876:** validació de lectura de bytes buits; **#921:** registre de metadades de bytes buits; **#923:** identificadors HTTP estrictes. Totes en branca al tall. No declarar-les integrades.
- **#696:** crash/recovery amb TEST exclusiva continua ajornat fins a entorns DEV/TEST complets i autorització expressa.
- **XML/QR independents:** mantenir decisió i implementació separades. `Aeat/XmlCodec` codifica XML AEAT, no Facturae; worker existent restringit a PDF.

**Criteri d'integració:** revalidar base HEAD i proves pures, comprovar que el destí `SIF_DOCUMENT_ROOT` real és físicament privat i que el manifest de publicació inclou la nova classe abans d'activar el worker. No executar migracions ni desplegar amb aquesta PR.


## Bloqueig de paquet PAY-DEV — detectat després de la publicació

La confecció de PAY-DEV és **allowlist**, no descoberta automàtica de fitxers: `sif/scripts/build-pay-dev-overlay.cjs` comprova que tots els `sif/src/**/*.php` consten a `sif/config/pay-domain-deployment.json`; el test `sif/tests/ftp-uc014-release-manifest.test.cjs` exigeix també aquesta cobertura. A `main@16e9b300`, la llista inclou `scripts/run-document-worker.php` però **NO** inclou la classe nova `src/Service/PrivateDocumentRootGuard.php`. Comprovació estàtica del JSON: **FAIL esperat / NO-GO empaquetat** fins a declarar-la.

El manifest compartit es troba modificat a les **PR obertes #976 i #967**. Per evitar una tercera implementació competidora sobre el mateix fitxer, aquesta PR no el modifica. Cal reconciliar les addicions d'aquests fronts i incorporar explícitament `src/Service/PrivateDocumentRootGuard.php` al manifest en un canvi coordinat **abans de fer merge o preparar cap paquet FTP**; repetir llavors els tests estàtics i validar que el fitxer físic es distribueix fora de `public/`. Els PASS de la prova pura no anul·len aquesta dependència.

El `ReleaseManifestBuilder` genèric recorre l'arbre SIF, però això no equival a publicar el fitxer mitjançant el paquet PAY-DEV allowlist. No s'ha generat ni pujat cap paquet en aquesta auditoria.
