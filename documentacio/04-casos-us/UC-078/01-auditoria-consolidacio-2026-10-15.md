> **Reauditoria vigent 16/10/2026:** [main@ac7ca979, recorregut, procedència, dependències i proves](02-reauditoria-main-2026-10-16.md). **PARCIAL / NO-GO.** #928 té 6/6 proves de custòdia PASS; #977 té 8/8 PASS locals, però continua en branca i amb dependència del manifest #976/#967. #876/#921/#923 obertes. [SHA i evidència](../../05-proves-i-evidencies/UC-078/2026-10-16-reauditoria.json). No s'ha fet merge ni desplegament.
>
> **SUPERADA PER aquesta reauditoria** la qualificació anterior del runner com a no executat; els talls històrics següents es conserven. PDF/QR del 14/10 és evidència històrica separada, no verificació nova del hosting.

# UC-078 · Auditoria selectiva de generació i custòdia documental — 15/10/2026

## 1. Tall i autoritat de la informació

- **GitHub `main` revisat:** `6f72def5b5b638e0582733a174190da7717bd9c6`. Referència del codi i els documents d'aquest tall, **no** identificador de producció desplegada.
- **Normes:** `AGENTS.md`; `00-control/01-governanca/registre-decisions.md`; `PROTOCOL-DECISIONS-2026-10-11.md`; decisions `DEC-DOC-PDF-2026-10-12-01`, `DEC-DOC-RETRY-2026-10-12-01` i `DEC-DOC-2026-10-12-01`.
- **Fitxa UC:** `documentacio-pendent-validacio/06-fitxes-funcionals/uc-078.md` (blob `39c69d1724e93c6a61b5b2cfce49a66718e2f2c0`); esborrany històric de 10.661 bytes, no dossier canònic ni acreditació d'execució.
- **PR precedents:** #579 i #582 **fusionades** (aïllament PDF i documentació pendent); #517/#518/#523 són fonts històriques sense fusió directa íntegra; #519 integra només auditoria documental. No confondre les PR font amb l'estat actual de `main`.
- **PR en curs adjacent:** #876 **oberta**, toca `sif/src/Service/PrivateDocumentStore.php` i la regressió de lectura de zero bytes. Aquest lot **no** edita ni substitueix el fitxer de #876; el test propi i la seva revisió s'han de verificar després de la integració d'aquell front.

## 2. Recorregut de PDF comprovat en codi (no E2E)

1. **Entrada:** les operacions que entren al servei fiscal canònic `sif/src/Service/InvoiceService.php` creen o reutilitzen la factura. `withPdfJob()` encua un `document_job` de tipus `PDF` via `DocumentJobRepository::ensurePending()` dins de la transacció fiscal; `InvoiceBeforePaymentService`/UC-004 reutilitza l'estat i l'adaptador `InvoiceBeforePaymentDocumentQueueService` si cal. Els canals WEB/INTRA només són productors autoritzats d'aquestes operacions; no se n'acredita un cutover general per l'existència del servei.
2. **Persistència:** `factura`, `factura_registres` amb ALTA i hash, `fiscal_queue` i `document_job` idempotent per UUID/tipus/versió. L'error d'encuament d'una nova emissió provoca rollback de la transacció fiscal, no una factura incompleta publicada.
3. **Consumidor operatiu:** `sif/scripts/run-document-worker.php` (CLI) crea `VerifactuFiscalPdfRenderer`, `PrivateDocumentWriter` i `FiscalDocumentJobProcessor(documentTypeFilter: 'PDF')`. El repositori aplica el filtre també a claim, recuperació de leases i incidències terminals. La presència de jobs `QR` i `XML` no els fa processar per aquest worker.
4. **Font de render:** `InvoiceDocumentSnapshotRepository::loadFrozen()` rellegeix `factura_registres.PAYLOAD_JSON`, comprova `HASH_FACT` i congruència de la identitat/rectificació amb `factura`. `VerifactuFiscalPdfRenderer` genera PDF a partir del snapshot fiscal, calculant URL AEAT i PNG QR M integrat, no a partir de dades actualitzades del receptor o de l'emissor. F1/rectificatives i camps fiscals segueixen els seus propis gates de validació.
5. **Custòdia:** clau privada `factures/<uuid>/pdf/<hash-versio>-<uuid-job>.pdf` relativa a `SIF_DOCUMENT_ROOT` (configuració privada); es comproven bytes no buits, límit de mida, no-symlinks i path dins l'arrel. Publicació amb hard link sense substituir fitxer. `DocumentRepository::registerDocument()` desa `factura_documents.PATH_FITXER`, `TIPUS`, `HASH_FITXER`, `ESTAT=READY`. `DocumentJobRepository::complete()` fixa `STORAGE_KEY`, `OUTPUT_HASH`, `FACTURA_DOCUMENT_ID`, `STATUS=COMPLETED` dins transacció SQL.
6. **Lectura:** `POST /api/documents/download.php` autentica petició interna HMAC, resol l'abast de lectura, `InvoiceDocumentAccessService` verifica rol i relacions, carrega document autoritzat i comprova bytes/hash a `PrivateDocumentStore`; audita ALLOWED/DENIED/FAILED a `fiscal_document_access`. El PDF de navegadors/intranet necessita el client/proxy autoritzat, no l'accés directe a la custòdia.
7. **Notificació:** aquest worker no crea directament un correu de factura a `notification_outbox`. La comunicació al destinatari és un consumidor separat i no es declara acreditada amb aquesta auditoria. Els errors terminals sí obren una incidència `errors_verifactu` amb journal via `IncidentRepository`.

## 3. Fallades i recuperació

- **Abans del commit fiscal:** la manca de job PDF atòmic desfà l'emissió; reintentar amb la mateixa clau idempotent no duplica la factura.
- **Després del commit, abans del registre documental:** si el renderer, el filesystem o el registre SQL fallen, el worker posa `RETRY` amb backoff i, en exhaurir intents, `ERROR` més incidència. La factura i el hash fiscal no es refan.
- **Caiguda després de publicar el fitxer:** es recuperen els mateixos bytes físics verificats, amb comprovació mínima de capçalera/EOF PDF. Si el fitxer existeix però divergeix, és un conflicte tancat; no es re-renderitza ni es sobreescriu. Recuperació especial de lease final caducada sense nou intent ni nou render.
- **Jobs PDF absents antics:** `sif/scripts/recover-missing-pdf-jobs.php` és `DRY_RUN` per defecte; el mode `--apply --confirm-env` requereix autorització separada i validació de la BD. No s'ha executat en aquesta auditoria.
- **Document descarregat:** permisos, arrel HTTP/privada, bytes i SHA-256 s'han de tornar a verificar. #876 manté en un altre front el rebuig explícit de document de zero bytes.
- **Incidència nova corregida UC078-FS-01:** `PrivateDocumentWriter::writeVerified()` feia `mkdir(..., recursive=true)` **abans** de `assertNoSymlinkedAncestors()`. Amb `factures/alias -> factures/actual`, `factures/alias/nou/x.pdf` creava inesperadament `factures/actual/nou` abans de fallar amb 403. El canvi comprova els ancestres **abans i després** del `mkdir`, preservant la segona comprovació i la publicació immutable. No altera els arxius ja custodiats.

## 4. Matriu de procedència i classificació

| Fitxer / responsable | Comparació i estat al tall | Acció |
| --- | --- | --- |
| `sif/src/Service/InvoiceService.php` + `Repository/DocumentJobRepository.php` | **Ja consolidats a main**: outbox PDF i filtre documental; no proven per si sols canal E2E | Preservats |
| `sif/scripts/run-document-worker.php`, `Service/FiscalDocumentJobProcessor.php`, `Service/VerifactuFiscalPdfRenderer.php`, `Repository/InvoiceDocumentSnapshotRepository.php` | **Ja consolidats a main per PDF**; PDF inclou el QR PNG fiscal, però encara cal prova òptica final | Preservats |
| `sif/src/Service/PrivateDocumentWriter.php` | **Adaptat en aquesta branca** sobre blob `a9f70c6dddeac8a7e0541936f9f83c9aabf2b6ff`; protegida creació de directoris abans del guard | Correcció selectiva |
| `sif/tests/Integration/PrivateDocumentWriterTest.php` i `sif/tests/run-uc078-private-custody-pure.php` | **Adaptat / nou**: regressió de cap mutació de directoris quan es rebutja symlink, executable sense MySQL | Prova de lot |
| `sif/src/Service/PrivateDocumentStore.php` | **Pendent de PR #876**: zero bytes i prova de lectura, no integrada a main al tall | Sense PR competidora |
| `sif/public/api/documents/download.php` + `Service/InvoiceDocumentAccessService.php` | **Ja consolidats a main** com a frontera HMAC i descàrrega autoritzada | No confondre amb verificació d'entorn |
| `sif/src/Aeat/XmlCodec.php` | **Ja consolidat per transport XML AEAT**; **no** és un worker de document `XML` per a `factura_documents` | No reutilitzar indegudament |
| Worker específic `document_job=XML` / `QR` i renderitzador de factura XML amb esquema i política aprovats | **No localitzat a les entrades i serveis comprovats**; completar inventari abans de classificar com a absència global definitiva | Pendent de determinar/decisió de format |
| `codi-drive/pay-prisma-cat-canvis-verifactu/` (41 entrades recursives al tall) | **Sense homòleg directe** de generador/custòdia fiscal; conté adaptadors de pagament, no substitueix el SIF | Cap promoció necessària |
| `original/intranet/ajax/alumnes/descarregaFactura.php` | **Substituït com a autoritat de nova factura SIF**: genera factura per codi legacy/sessió, sense custòdia immutable específica d'UC078 | Conservar immutabilitat històrica; no portar al nucli |
| `documentacio-pendent-validacio/06-fitxes-funcionals/uc-078.md` | **Històric / pendent revalidació**: fitxa genèrica, no es pot promocionar íntegra | Enllaç conservat, dossier parcial nou |

No es classifica cap diferència amb `original/` o `codi-drive/` com a defecte automàtic; tampoc no s'ha inspecionat el desplegament real en aquests directoris.

## 5. Proves i acceptació

| Nivell | Evidència exigida | Estat d'aquest lot |
| --- | --- | --- |
| Reproducció lògica PHP de l'operació vulnerable | `mkdir` segueix un symlink i crea un subdirectori abans que el guard el rebutgi | **PASS de reproducció local de la primitiva PHP**, no execució completa del fitxer del repo |
| Revisió estàtica codi de branca | `assertNoSymlinkedAncestors` abans de `ensureDirectory`, i verificació posterior; test detecta mutació lateral | Pendent registrar resultat sobre commit final |
| Runner pur `php sif/tests/run-uc078-private-custody-pure.php` | Integritat de fitxer, reús immutable, traversal, symlink i no `mkdir` lateral | **NO EXECUTAT** al tall inicial d'aquesta acta; pendent de córrer contra checkout íntegre |
| Suite MySQL `sif/tests/run-tests.php` | PDF PENDING→READY, leases, fallada terminal, caiguda publication/commit, idempotència fiscal | **NO EXECUTAT**; necessita `sif_test*` aïllada; la suite és destructiva i no està autoritzada en cap BD operativa |
| Runtime/PRE | Config arrel privada, permissions/DocumentRoot, engines, identificació fiscal, PDF final QR òptic independent, recuperació de crash, descàrrega HMAC, errors | **NO EXECUTAT / NO-GO** |
| XML/QR independents | Productor de job, dispatcher/renderer específic, semàntica del format, custòdia/replay/descàrrega, comprovacions de contingut | **NO EXECUTAT / NO ACREDITAT** |

### Observació posterior a la publicació de la PR #928

- Head observat: `8d265ed178d402dcf851f91f070fae528d3980ef`, basat en `main@6f72def5b5b638e0582733a174190da7717bd9c6`, amb **5 fitxers** i **0 commits behind** en la comparació publicada.
- GitHub Actions va crear **10 check-runs**, tots amb conclusió `failure` en aproximadament dos segons; els dos jobs inspeccionats (`php-and-sif-tests` i `pure-contracts`) retornaren `steps=[]`. La consulta del log d'un job retornà `BlobNotFound (404)`. **CI INFRAESTRUCTURA BLOQUEJADA / NO HI HA EVIDÈNCIA QUE LES PROVES HAGIN COMENÇAT.** No reinterpretar aquesta observació com a tests PHP fallits, ni com a PASS.
- Revisió estructural programàtica dels cinc blobs publicats: **4/4 comprovacions PASS** (guard de symlink abans i després del mkdir, regressió, runner i traça de decisions). La comprovació no executa el motor PHP.
- `php -l` **PASS** en còpia local del text del nou runner; no acredita `php -l` del `PrivateDocumentWriter.php` o de la classe de test al checkout GitHub.
- El runner de custòdia i la suite MySQL **continuen NO EXECUTATS**. Cal repetir aquestes verificacions sobre el commit que finalment es revisi, no reutilitzar resultats històrics.

## 6. Dependències, decisions i següents portes

1. Decidir l'abast real dels documents independents `XML` i `QR`: l'XML AEAT (`XmlCodec`) es transmet per un canal diferent del PDF i d'una hipotètica factura electrònica (p. ex. Facturae). No generar jobs sense consumidor fiable; no inventar fiscalitat o format.
2. Coordinar #876 abans de provar de cap a cap la descàrrega de zero bytes. La implementació `PrivateDocumentStore` i la prova específica queden explícitament fora d'aquest lot.
3. Inventari físic previ de `document_job.STORAGE_KEY`, `factura_documents.PATH_FITXER/STORAGE_REF` i fitxers `factures/`, `invoices/`, `rectifications/`: **no** moure ni normalitzar rutes privades per inferència.
4. Verificar el DocumentRoot físic PAY i `SIF_DOCUMENT_ROOT` fora d'HTTP, motor PDF/QR en hosting, permisos, mida/hashes, lectura òptica del **PDF final** i espai de restauració.
5. Executar proves MySQL/PHP/HTTP només en entorn aïllat autoritzat. Aquesta branca **no** executa SQL, flags, workers ni enviaments SMTP; tampoc no crea factures reals, fa merge, FTP o desplega.

**Conclusions:** consolidació selectiva de seguretat i documentació; **UC078 no tancada**. Els PASS locals d'una comprovació no autoritzen GO fiscal/operatiu.
