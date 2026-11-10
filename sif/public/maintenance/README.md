# Eines temporals de diagnòstic PAY-DEV via FTP

## Diagnòstic temporal Redsys → SIF → AEAT → PDF → correu (PAY-DEV)

L'endpoint **temporal de només lectura** és `public/maintenance/uc049-payment-fiscal-diagnostic.php` (`https://pay-dev.prisma.cat/maintenance/uc049-payment-fiscal-diagnostic.php`). Serveix per a entorns Comvive sense SSH: una petició HTTP **no** executa cap worker, no reclama feines i no modifica BD, pagaments, factures, registres AEAT, documents ni correus.

### Accés segur per FTP + HTTPS

1. Copiar **manualment només per FTP a PAY-DEV** el fitxer `sif/public/maintenance/uc049-payment-fiscal-diagnostic.php` a `htdocs/public/maintenance/`; no forma part del manifest de desplegament ordinari PAY per evitar que arribi accidentalment a TEST/PRE/PROD. Les dependències SIF ja han d'estar desplegades. El codi exigeix **host exacte pay-dev.prisma.cat, HTTPS i SIF_ENV=development**; rebutja la resta.
2. Generar localment una clau aleatòria **de 32 bytes o més** i codificar-la en base64url (mínim 32 caràcters: `A-Z`, `a-z`, `0-9`, `_`, `-`). **No** copiar-la a GitHub, ni a la URL, ni a un correu.
3. Crear via FTP `htdocs/private/config/runtime-payment-diagnostic.token` amb **només aquesta clau** en una línia. La carpeta és germana de `public/` i no és servida per HTTP.
4. Obrir l'URL HTTPS anterior, introduir la clau al formulari **POST** i opcionalment un `DS_ORDER` concret. El navegador rebrà **JSON sanejat** amb estats de cua, connexions, worker i document, sense NIF, noms, imports, mails, signatures, claus o SQL.
5. **El token desapareix abans de llegir cap dada**: per a una segona consulta cal crear-ne un altre. Si la consulta falla, no reintentar amb el mateix token. Després de la verificació, esborrar el PHP públic per FTP.
6. No activar `SIF_REDSYS_CRON_DEV_MODE=RUN`, `SIF_COURSE_FISCAL_INVOICE_AUTO_ENQUEUE=1` ni SMTP com a part d'aquest diagnòstic. L'endpoint mai inicia cap operació econòmica.

### Comprovació de preparació abans de pujar-lo

- El PHP públic està **fora** del manifest estàndard PAY: no arribarà a producció en un desplegament ordinari. Cal copiar-lo manualment només a `htdocs/public/maintenance/` de PAY-DEV i eliminar-lo al final de la diagnosi.
- L'endpoint comprova els fitxers PHP reals del servidor amb `token_get_all(..., TOKEN_PARSE)` **sense executar-los**, i compara els SHA Git exactes de la versió revisada. Això permet detectar FTP incomplet o PHP incompatible.
- L'accés al token fa `flock(LOCK_EX | LOCK_NB)`, comprova inode i fitxer regular, el deixa buit i el destrueix **sota el mateix bloqueig** abans d'entrar a MySQL. Per això un token utilitzat o una segona petició simultània no dona una altra consulta. El servidor PHP necessita permís de lectura **i escriptura** del fitxer de token privat, i permís per eliminar-lo de `private/config/`.
- La connexió SIF obre una transacció MySQL `READ ONLY` i comprova **`DATABASE() = sif_dev`** abans de llegir cap dada fiscal. Si un `runtime-secrets.ini` mal configurat apunta a `factures` o a qualsevol altra base, el diagnòstic ho bloqueja. La connexió WEB es considera verificada només si **`DATABASE() = web_dev`**. El PHP no incorpora cap consulta de modificació ni invoca serveis d'efectes fiscals; no activis mai els flags de worker/SMTP.
- Si el diagnòstic queda en `PARTIAL`, la part que sí s'ha pogut consultar continua disponible. No exigeix tenir SIF operativa per mostrar les versions dels PHP carregats al servidor.

### Com interpretar el JSON

- `source_checks.*=EXACT_DEPLOYMENT`: el fitxer privat PHP és idèntic byte a byte al Git blob auditat; `DIFFERENT_VERSION` indica un desplegament diferent (també per salts de línia) i `PHP_PARSE_ERROR` una errada detectada pel parser **del PHP del hosting**. Els fitxers no s'executen durant aquesta comprovació. `php_runtime` indica versió i extensions del servidor.
- `schema_checks.*`: comparació de les columnes mínimes de 12 taules SIF; `MISSING_COLUMNS_OR_TABLE` identifica les peces absents i no executa cap migració.
- `diagnostic_status=PARTIAL`, `issues[]`: mostra quina lectura ha fallat sense divulgar SQL ni excepcions. `SIF_DATABASE_TARGET_MISMATCH` exigeix corregir el DSN abans de cap consulta de dades; `SIF_DATABASE_UNAVAILABLE` indica connexió o configuració. Si `sif_database_connected=false`, la comprovació de versions PHP continua sent utilitzable.
- `runtime.redsys_deferred_dispatcher=false`: el hosting no té desplegat el dispatcher per origen de la PR #1668, encara que GitHub `main` sí.
- `redsys_last_run.status=FAILED`: comprovar `stage` i el log privat `redsys-worker-last.json` via FTP; el diagnòstic no revela errors SQL ni codi PHP.
- `worker_job=QUEUED`, `worker_attempts=0`, `job_due_mysql=true`: el worker no ha reclamat aquella fila. Verificar cron, config, despliegue, PHP CLI i connectivitat.
- `sif_charge=CONFIRMED`, `invoice=ISSUED` i `worker_job=INCIDENT`: s'ha confirmat el cobrament, i la incidència pot ser **postcommit**. Mira `economic_committed`, `postcommit_incident`, `attention[]` i `next_check`: si l'AEAT està pendent, és el pas següent, mentre la incidència Redsys/SMTP es concilia per separat. **No repetir el cobrament ni la factura.** Per a les dues incidències UC-058 conegudes, existeix el llançador privat `comvive-course-notice-recovery.php` en mode `INSPECT` per defecte.
- `aeat_queue` pendent o `pdf_document` no READY: comprovar els seus workers independents. `mail` només informa dels estats del outbox.
- `aeat_record`, `aeat_record_sent`, `invoice_aeat`, `aeat_queue`: cal verificar la resposta fiscal de l'ALTA, no només l'estat del cobrament. `pdf_job`, `pdf_job_attempts`, `pdf_document` separen generació i custòdia. `qr_aeat_cotejo=NOT_CHECKED` és deliberat: el diagnòstic no consulta el portal de l'AEAT ni acredita «Factura encontrada».
- `pipeline_activity`: últim treball finalitzat segons el rellotge **MySQL local** (AEAT, PDF, correu de cobrament i correu fiscal). No demostra per si sol que el cron estigui actiu; un valor buit pot indicar que no s'ha executat mai, que encara no hi ha feina o que la taula no conté enviaments complets.
- `ok=true` significa **consulta completada**, no AEAT ACCEPTED, pagament confirmat, QR llegible ni SMTP lliurat.

**Important:** no deixar l'endpoint disponible permanentment, no fer servir un token compartit amb els altres verificadors temporals, i no posar mai l'identificador de comanda ni el token a la URL. La visibilitat del HTTP no substitueix la traça dels crons privats ni l'evidència del coteig del QR.

---

## Verificador PDF + QR

Aquest directori conté eines temporals de verificació operativa. No són endpoints de negoci.

## Ús sense SSH

1. Desplegar els fitxers del SIF per FTP.
2. Crear per FTP una carpeta de documents fora del webroot. Amb el suport de ruta relativa del SIF, la configuració recomanada és `SIF_DOCUMENT_ROOT="private/documents"`. Després crear `private/config/runtime-verification.token` amb una cadena aleatòria d'almenys 32 caràcters.
3. Obrir per HTTPS `maintenance/verifactu-document-runtime.php` sota el document root del SIF.
4. Introduir el token i executar.
5. Guardar la sortida JSON del resultat com a evidència.
6. Si el resultat és `PASS`, comprovar que `runtime-verification.token` ha desaparegut. Si no, eliminar-lo manualment per FTP.
7. Eliminar també del servidor `maintenance/verifactu-document-runtime.php` quan la verificació ja no sigui necessària.

## Què comprova

- URL QR VERI*FACTU per HTTPS;
- UTF-8 + percent-encoding RFC3986;
- correcció d'errors M;
- mida QR dins 30–40 mm;
- generació PNG QR real amb encoder PHP inclòs al repositori, sense `qrencode` obligatori;
- descodificació exacta del QR **del PDF final** després de rasteritzar-ne totes les pàgines amb `pdftoppm`, utilitzant `zbarimg`; un decoder absent o `decode=null` és NO-GO;
- generació PDF real amb tFPDF + DejaVu Sans inclosos al repositori, sense Composer ni Dompdf obligatoris;
- comprovació òptica del PDF final amb `pdfinfo`, `pdfimages`, `pdftoppm` i `zbarimg`, amb mesura real 30–40 mm, URL idèntica i pàgina del QR;
- storage documental fora del document root HTTP;
- escriptura, relectura i SHA-256 coincidents;
- eliminació del fitxer sintètic de prova.

La prova usa dades sintètiques. No consulta alumnes ni factures reals i no mostra secrets ni rutes físiques.

## Limitació important de hosting FTP

### Inventari per FTP (sense credencials ni dependències)

Copiar temporalment `sif/scripts/probe-pdf-readback-tools.php` a
`htdocs/public/maintenance/probe-pdf-readback-tools.php` de PAY-DEV. Obrir
`https://pay-dev.prisma.cat/maintenance/probe-pdf-readback-tools.php`, guardar
el JSON i eliminar la còpia HTTP per FTP. L'eina no carrega secrets, BD ni
factures. `TOOLS_PRESENT_NOT_VERIFIED` només acredita presència i permisos;
cal executar el lector per acreditar una prova. `NOT_VERIFIED` identifica
les eines o funcions absents. Les rutes comprovades són `/usr/bin/`.

### Matriu real reproduïble (CLI local o entorn de verificació)

`php sif/scripts/verify-pdf-qr-matrix.php /ruta/privada/nova`

Executa F1, R1-I, R1-S i F1 de 100 línies amb tFPDF i Dompdf reals. Escriu
cada PDF amb `PrivateDocumentWriter`, el rellegeix amb `PrivateDocumentStore`
i passa aquests bytes al `PdfQrReadbackVerifier`. Conserva els PDF sintètics
i `evidence.json` fora de `public/`: URL exacta amb `À` codificada, mida,
SHA-256 generat/escrit/rellegit, pàgina del QR i rebuig d'una URL diferent.
Requereix PHP DOM/GD/mbstring, Poppler i zbarimg. Per un altre autoload de
Dompdf, definir `SIF_MATRIX_DOMPDF_AUTOLOAD`. No emet factures, no consulta
BD ni AEAT i no substitueix la verificació del hosting o del worker SQL.

### PDF custodiat al hosting: verificació local acordada el 12/10/2026

No demanar instal·lacions al proveïdor. Descarregar per FTP el PDF original
de `private/documents/` i verificar-lo localment, sense regenerar-lo.
Al mateix directori del PDF, preparar `manifest.json` amb una llista
`documents`; cada entrada requereix `file` (nom de fitxer), `sha256` i
`bytes` registrats a la custòdia SIF, `expected_url` derivada del snapshot
fiscal immutable i `qr_size_mm` (35). No copiar l'URL esperada del QR llegit
ni substituir el hash esperat pel hash calculat sobre la descàrrega.

Executar `php sif/scripts/verify-custodied-pdf-qr.php manifest.json` en
l'entorn local que té Poppler/zbarimg. El lector no modifica el PDF:
compara mida/hash de la descàrrega amb SIF, rasteritza totes les pàgines,
compara l'URL exacta i mesura la imatge del QR. Retorna JSON i codi 0
només si passen totes les entrades. El PASS acredita els bytes aportats
contra les metadades aportades, no autentica per si mateix aquestes
metadades ni acredita eines instal·lades al hosting.

La verificació anterior amb `jsQR` sobre el PNG original podia marcar PASS sense haver descodificat el QR del PDF. **Aquest PASS ja no és acceptable.** Sense Poppler i `zbarimg` executables, el gate falla i conserva el token; no és un error fiscal ni una prova passada. Cal validar les eines al hosting o executar el mateix PDF final en un entorn de verificació independent, conservant SHA-256 i evidència reproduïble. Les mostres F1 i R1 de `verify-fiscal-pdf-synthetic.php` són descàrregues visuals, no acreditació per si soles.
