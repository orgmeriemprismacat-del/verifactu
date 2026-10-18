# UC-078/12 — Integració selectiva PDF amb QR, custòdia i paritat UC-087 (18/10/2026)

> **ESTAT: IMPLEMENTAT EN BRANCA D'INTEGRACIÓ, NO `main` NI DESPLEGAT.** Les sis classes/scripts del propietari #928 s'han promocionat amb els mateixos blobs Git sobre `main@1c505ade36545099fe0d16251016ed2ef7b9fa7f`. #876 (lectura privada), #921 (metadades) i #923 (parser/endpoint de descàrrega) són **dependències OPEN/DRAFT NO FUSIONADES**. No es dona per complet el circuit de PDF/descàrrega ni per passada la prova òptica de QR final. Sense merge automàtic de PR alienes, FTP, SQL, migracions, flags, AEAT o servidor.

## 1. Decisió vigent, procedència i abast

- **Decisió expressament aprovada:** `DEC-UC078-FORMATS-2026-10-16-01`, copiada byte a byte de #928 (`649e301a66b654441ccfb0fedf39519c268a69d9`) i inscrita selectivament al `registre-decisions.md` de la candidata. El destinatari rep **PDF amb QR incorporat**. L'XML és la comunicació dels registres AEAT; no s'ha aprovat Facturae/XML lliurable ni PNG QR descarregable de forma autònoma.
- **Propietari i HEAD exacte:** [#928](https://github.com/orgmeriemprismacat-del/verifactu/pull/928) `506f6d25b92eb65c5e8e3961ee47e883cdc7b0d7`, DRAFT/OPEN en el tall. La resta de fitxers d'aquesta PR, dossiers històrics i evidències continuen a la font. No es canvia la branca propietària, `original/`, `codi-drive/`, workers d'altres UCs, `.htaccess` ni manifest de PAY.
- **Compatibilitat Git:** els sis fitxers executables del lot estaven a main amb el **mateix blob** que al punt de branca #928 `6f72def5b5b638e0582733a174190da7717bd9c6`. S'han promocionat sense sobrescriure cap evolució posterior de main. Els sis ja estaven declarats a `sif/config/pay-domain-deployment.json` de main (#1166), i el lot no afegeix cap PHP runtime nou.

| Fitxer executable SIF | Main prelot | Blob exacte #928 integrat a candidata | Efecte |
| --- | --- | --- | --- |
| `scripts/run-document-worker.php` | `e9ca0e4c96c34e260fcd93ae628aae2b47030eb5` | `adfe7bc0c9a3c5ee45669ccd6a675ce41ec72b89` | Exigeix root de custòdia privat fora del DocumentRoot abans de tocar SQL |
| `src/Service/FiscalDocumentJobProcessor.php` | `1f059a4f54b39eb20972697118bd25a3bc1f0a04` | `9092da23fe326c2b617ee11e9736799e6a4df0f8` | Rebuig d'EOF PDF no terminal a la recuperació |
| `src/Service/InvoiceDocumentAccessService.php` | `c8a81f2afa767af7e929b62eacb5a3687337d76a` | `b9d7641ffa1d684f978fcf8c7671eff0b80acba7` | Només documents READY/ARCHIVED, mai CREATED |
| `src/Service/InvoicePdfJobRecoveryService.php` | `a545497c65add093bbdd61763c1868702420666d` | `46774a52d9d5a74fcbcc30c660a80d59a524050f` | Revalida elegibilitat de la factura amb bloqueig de fila `FOR UPDATE` |
| `src/Service/PrivateDocumentWriter.php` | `a9f70c6dddeac8a7e0541936f9f83c9aabf2b6ff` | `7f5711613403ccf59fd8dc5d96f718bec554ec49` | Root fora HTTP, check symlink abans/després de mkdir, reús amb bytes/hash verificats |
| `src/Service/VerifactuFiscalPdfRenderer.php` | `62c65ba0240bb644b397237ebbda5ae774fcd814` | `540bee6465e1182a5864c5152ca5361bd672eb5a` | Paritat de receptor NIF/IDOtro amb registre AEAT i snapshot fiscal immutable, text XML segur, PDF terminal |

## 2. Recorregut real i punts de fallada

1. **Emissió SIF autoritativa:** `InvoiceService` i `InvoiceRepository` de main congelen la factura i creen `document_job` de PDF idempotent dins de la mateixa transacció fiscal; l'emissió no ha d'esperar el render ni reemetre per una fallada documental.
2. **Worker offline:** `scripts/run-document-worker.php` resol `private/documents`; ara construeix `PrivateDocumentWriter` amb `publicRoot` real abans de reclamar job/obrir connexió fiscal. Un destí de custòdia igual a `public/`, contingut dins de `public/` o que englobi el webroot falla tancat.
3. **Render immutable:** `FiscalDocumentJobProcessor::processNext` consulta l'evidència fiscal. `VerifactuFiscalPdfRenderer` exigeix snapshot d'emissor/receptor i `aeat.record.Destinatarios.IDDestinatario[0]` coherent per F1/rectificatives completes. `NIF` i `IDOtro` són opcions excloents; es pot mostrar un IDOtro **històric** amb el gate actual OFF, sense autoritzar nova emissió. F2/R5 mantenen la seva excepció documentada. No infereix identificació del país de domicili.
4. **Bytes i custòdia:** el PDF ha de començar amb `%PDF-` i finalitzar amb `%%EOF` terminal (blancs finals permesos); es custodia privat amb hash SHA-256, mida i clau immutable. Un fitxer existent només es reaprofita si `readVerifiedIfExists` retorna **els bytes originals verificats**. Cap `UPDATE` al snapshot o re-render per curar una publicació anterior.
5. **Persistència posterior:** `DocumentRepository::registerDocument` i `DocumentJobRepository::complete` governen els registres i estats. **#921 encara no és main**: els guards de metadades sense bytes, `lastInsertId` i errors/estats continuen pendents de promoció. No s'acredita integració transaccional conjunta.
6. **Accés i descàrrega:** `InvoiceDocumentAccessService` limita la sortida a READY/ARCHIVED, amb comprovacions d'ACL i propietari preexistents. **#876 encara no és main**: `PrivateDocumentStore` té un guard de symlinks interns corregit només en branca, imprescindible abans d'afirmar seguretat d'accés a custòdia. **#923 encara no és main**: `DocumentDownloadId` i el seu ús a la ruta HMAC de descàrrega, inclosa entrada de manifest de publicació, segueixen al propietari. No prometre funcionalitat descarregable global.
7. **Recuperació i backfill:** `InvoicePdfJobRecoveryService` revalida `ESTAT_FACTURA`, `ESTAT_AEAT`, `SOURCE_CHANNEL` sota lock SQL abans de reencuar PDF. Factures històriques, NO_VERIFACTU o de migració no es converteixen en emissió nova. Una fallada conserva estat de recuperació/incident, no genera altra factura.

## 3. Proves del lot i evidència

- **Promoguts exactament de #928 (3 proves de classes existents):** `Integration/InvoiceDocumentAccessServiceTest.php`, `Integration/PrivateDocumentWriterTest.php`, `Unit/VerifactuFiscalPdfRendererTest.php`.
- **Promoguts exactament de #928 (10 runners):** `run-uc078-{download-scope,internal-role-download,pdf-backfill-lock,pdf-recovery-envelope,private-custody-pure,render-custody,renderer-pure,worker-root-boundary-pure}.php`, `run-uc087-pdf-identity-no-db.php`, `run-uc087-pdf-postal-xml-no-db.php`. Els fitxers corresponen als blobs Git originals; no es fan dobles simplificats competidors.
- **Promogut exactament:** `.github/workflows/uc078-pdf-custody.yml` del propietari. Inclou lint, proves de classificar el PDF immutable, simulacions de custòdia/reintents, readiness de descàrrega i backfill amb PDO fals. `run-immutable-pdf-custody-offline.php` i `run-pdf-fiscal-unit.php` ja estan a main i es conserven.
- **NO EXECUTAT AQUEST LOT**: tests PHP sobre checkout complet del nou HEAD, PHP/MySQL, PDF òptic real després de rasteritzar, concurrent locks/custòdia en hosting, proves HTTP/HMAC i permisos físics, crash #696 ajornat, AES/AEAT i SMTP. Els PASS en dossiers històrics del propietari pertanyen als seus SHA i **no** són evidència executada d'aquesta nova branca. Els jobs d'Actions sense passos no acrediten PASS ni FAIL PHP.
- Contrastos estàtics i SHAs verificats a la font (afegir evidència JSON dins de `documentacio/05-proves-i-evidencies/UC-078/`). El manifest PAY actual ja declara els sis PHP runtime; no s'edita ni es desplega el manifest.

## 4. Pendents i delimitació fiscal

- **Dependencies blocking full download and operation:** #876 `PrivateDocumentStore`, #921 `DocumentRepository/DocumentJobRepository`, #923 `DocumentDownloadId` + endpoint HMAC i manifest. Són PR propietàries independents; fer reconciliacions en els seus fronts sense sobreescriure #928.
- **UC-087:** els guards fiscals SIF #1146, confirmació WEB/PAY #1160 i manifest #1166 **ja són main**; IDOtro OFF i tipus 07/cens NIF/CP no-ES/multireceptor continuen **PENDENT VALIDACIÓ FISCAL**. Mostrar un IDOtro existent en un PDF de registre immutable no obre una via per emetre'n un de nou.
- **UC-078:** PDF amb QR per al receptor acordat; QR independent, factura XML independent i cap ús operatiu del PDF final no autoritzats per aquesta decisió. Prova òptica del QR **pendent i necessària** per homologació; no s'infereix PASS a partir del PNG o d'un mock de motor PDF.
- **Proves postpujada:** relacionades amb [#1150](https://github.com/orgmeriemprismacat-del/verifactu/issues/1150); desenvolupar sobre Git i validar entorns quan s'acordi explícitament. No elevar estat a GO.

**Codi propi #928 preparat per revisió a la branca; sense merge, FTP, deploy, flags, migració o dades reals.**
