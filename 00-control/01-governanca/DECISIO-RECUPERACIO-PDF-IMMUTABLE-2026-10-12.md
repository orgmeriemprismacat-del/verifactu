# DEC-DOC-RETRY-2026-10-12-01 — Recuperació del PDF immutable després de caiguda

**Estat de decisió:** ACORDADA PER ENCÀRREC TÈCNIC (12/10/2026); implementada en branca, **proves i integració pendents**.  
**Origen:** encàrrec explícit de triar recuperació per bytes originals verificats o generar bytes deterministes, conservant hash i custòdia immutable.  
**Àmbit:** SIF, worker de documents, custòdia privada, PDF fiscal (també contracte de documents tipats).  
**No modifica:** factura fiscal, cadena AEAT, estat econòmic ni emissió de factures.

## Regla adoptada

1. La clau immutable d'un document continua derivada de **UUID_FACTURA, DOCUMENT_TYPE, GENERATOR_VERSION i UUID_JOB**; els reintents d'un mateix job mantenen la mateixa clau.
2. Després de reclamar el job, es comprova sempre el *snapshot fiscal congelat* amb `InvoiceDocumentSnapshotRepository::loadFrozen()`.
3. **Abans de renderitzar**, el worker intenta llegir el fitxer immutable existent. Si existeix, `PrivateDocumentWriter::readVerifiedIfExists()` restringeix la lectura a l'arrel privada, rebutja enllaços simbòlics tant del fitxer com dels directoris pares (incloses les dreceres dins de l'arrel) i objectes no regulars, limita la mida i comprova estabilitat del SHA-256 i dels bytes en dues lectures. Per als PDF es rebutja també un contingut sense capçalera `%PDF-` i marcador `%%EOF`. El worker comprova una altra vegada la mateixa clau amb `writeVerified()` abans del registre SQL.
4. La recuperació també s'intenta quan una lease PROCESSING expirada ha exhaurit MAX_ATTEMPTS: abans de terminalitzar-la, es pot completar el job **només** si el fitxer físic original existeix i passa totes les verificacions. No s'incrementa ATTEMPTS, no es renderitza de nou i es fa lock SQL de la fila en la mateixa transacció de registre. Si no hi ha fitxer vàlid, es conserva el flux ERROR/incidència sense reobrir el job.
5. Un fitxer existent no s'esborra, reescriu ni regenera. Es registren exactament els **bytes persistits**, el SHA-256 i el path originals, en la mateixa transacció que completa el job. Si hi ha un error de custòdia o estructura, la recuperació falla tancada segons la política de reintents/incidències.
6. Si el fitxer no existeix, es renderitza i publica de la manera habitual, amb hard link atòmic, sense substituir cap fitxer existent. Si una altra execució publica el fitxer mentre el worker renderitza, la col·lisió 409 del contingut es reconcilia tornant a llegir el fitxer immutable guanyador, sense sobreescriure'l. Un error documental no emet una altra factura.
7. L'alternativa de fer la sortida tFPDF determinista modificant la seva metadada `CreationDate=time()` **no s'aplica** a aquesta recuperació: els fitxers existents produïts amb l'engine anterior tenen bytes històrics que cal preservar.

## Risc i límits

- El SHA-256 llegit del fitxer **no és una prova externa de procedència** si un atacant amb accés d'escriptura ha pogut modificar el document abans del registre SQL. La garantia d'aquest mecanisme depèn de la custòdia privada, les ACL i la publicació immutable; no s'ha d'anomenar signatura criptogràfica. Cal verificar permisos, host i controls d'accés en preproducció.
- La comprovació PDF `%PDF-`/`%%EOF` és una *validació estructural mínima*, no una verificació fiscal completa, ni descodificació independent del QR del PDF final (incidència separada).
- Un tall d'energia/FS per sota del sistema de fitxers no és equivalent a una excepció del procés: queden pendents proves físiques de recuperació en l'hosting i garanties de durabilitat del volum.
- XML i QR comparteixen la lectura de bytes immutables; la comprovació estructural específica afegida és del tipus PDF. No extrapolar les proves PDF a altres formats.
- `registerDocument()` no té hash esperat durable *precommit*: si cal una prova d'autenticitat independent fins i tot amb root de custòdia compromesa, cal dissenyar una àncora externa; no simular-la calculant el hash dues vegades.

## Proves incorporades en aquesta branca

- `FiscalDocumentJobProcessorTest::testRealPhpProcessExitsAfterTfpdfPublicationBeforeSqlCommit`: prova de procés PHP real amb `DocumentCrashAfterPublishWorker.php`; crea PDF amb tFPDF i fa `exit(92)` immediatament després del hard link i abans del registre SQL; el procés pare comprova que només queda el fitxer i recupera els mateixos bytes/hash amb un renderer que no es pot invocar. **Prova definida però no executada en aquest entorn**.
- `FiscalDocumentJobProcessorTest::testRecoversRealTfpdfPdfAfterCrashBetweenFilePublicationAndCommit`: render tFPDF real, publicació de fitxer, estat `PROCESSING` caducat i absència de registre de BD per simular caiguda abans de `registerDocument/complete`; recuperació amb **renderer que falla si s'invoca**, SHA i bytes exactes, un únic `factura_documents`, mateix UUID i segon intent.
- `FiscalDocumentJobProcessorTest::testInvalidOrphanPdfIsNotReRenderedOrRegistered`: original amb estructura PDF incompleta -> `RETRY`, cap registre i cap substitució.
- `FiscalDocumentJobProcessorTest::testFinalAttemptCrashWithPublishedPdfDoesNotBecomeTerminalError`: es recupera el document publicat després d'esgotar MAX_ATTEMPTS, sense nova renderització ni increment d'intents, amb el mateix SHA.
- `FiscalDocumentJobProcessorTest::testConcurrentPublicationKeepsWinningImmutableBytes`: cursa de publicació amb dos renders diferents; la clau immutable guanyadora es conserva i es registra amb el SHA del fitxer guanyador.
- `PrivateDocumentWriterTest::testRejectsSymlinkedAncestorWithinPrivateRoot`: rebutja els alias de directori dins de l'arrel privada en sistemes amb symlinks disponibles; a Windows el test salta la fixture si no hi ha suport, sense acreditar una prova Linux/hosting.
- `PrivateDocumentWriterTest::testReadsOnlyAlreadyPublishedVerifiedOriginalBytes`: lectura absent/present i comprovació de bytes/hash originals.

**Execució:** pendents `php -l`, suite d'integració amb MySQL aïllat `sif_test*` i prova d'hosting. `php sif/tests/run-tests.php` és **destructiva a la BD de proves configurada**: executar exclusivament sota `SIF_ENV=test` amb credencials de prova i lock de suite. No hi ha una evidència de PASS en aquest canvi i no s'autoritza PRE/PROD. No confondre jobs d'Actions sense passos amb proves executades.

**Fitxers:** `sif/src/Contract/DocumentStorageWriterInterface.php`, `sif/src/Service/PrivateDocumentWriter.php`, `sif/src/Service/FiscalDocumentJobProcessor.php`, proves del worker i del writer.  
**Traçabilitat:** PR de la branca `fix/pdf-immutable-crash-recovery-20261012`; PR #188 (PDF/QR/custòdia), PR #490 (runtime tFPDF). 
