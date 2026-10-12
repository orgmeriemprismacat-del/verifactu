# PAY-TEST — prova integrada PDF / crash / recuperació via FTP + HTTPS

**Data:** 12/10/2026 · **Estat:** CODI PREPARAT, NO DESPLEGAT, NO EXECUTAT, NO-GO PRE/PROD.
**Origen:** #682 (job PDF dins transacció d'emissió) + #686 (recuperació dels bytes publicats) + prova conjunta #696.
**Restricció operativa:** només FTP i navegador HTTPS. Cap SSH, PHP CLI remot, cron manual ni GitHub Actions com a evidència.

## 0. Abast i condicions obligatòries

L'eina `sif/tools/pdf-ftp-crash-recovery.php` **no és a `sif/public/`** i **no queda publicada automàticament**. Només s'ha de copiar manualment per FTP a **PAY-TEST**, mai PAY-DEV/PRE/PROD. La pàgina exigeix el host `pay-test.prisma.cat`, HTTPS real i `SIF_ENV=test`.

Utilitza exclusivament BD MySQL `sif_test` o `sif_test_pdf_ftp`, amb DSN a `localhost` o `127.0.0.1`. Fa el doble control `SELECT DATABASE()`. Si el hosting utilitza una BD remota, falla tancat: **no relaxar el guard automàticament**.

**Impacte sobre la BD de proves:** emet **una factura sintètica de test** amb ALTA/cua fiscal de prova i **un job PDF**, com qualsevol prova d'emissió; no fa `TRUNCATE`, `DELETE`, migracions ni reemissions. Les dades sintètiques queden al test. No és de només lectura ni s'ha d'utilitzar en una BD amb dades que calgui preservar.

**Condició no verificable per FTP:** abans de l'execució, cal garantir que el scheduler AEAT i el worker de documents **no consumeixen la BD de test** durant la prova, i que no hi ha altres jobs actius. És responsabilitat de l'operador comprovar-ho. El guard refusa altres jobs `PENDING/RETRY/PROCESSING` i permet només un cicle alhora, però no pot impedir que un altre worker extern s'executi després del preflight. No continuar si no es pot garantir l'aïllament.

## 1. Preparació FTP — només PAY-TEST

Per al desplegament **pla** (`htdocs/public/` és el DocumentRoot):
- Fitxer del repositori `sif/tools/pdf-ftp-crash-recovery.php` → `htdocs/public/maintenance/pdf-ftp-crash-recovery.php`.
- Les dependències `sif/src/` → `htdocs/src/`, `sif/vendor/tfpdf/` → `htdocs/vendor/tfpdf/` (segons manifest de release). El motor necessita biblioteques i fonts reals.
- Crear `htdocs/private/config/pdf-crash-ftp.token` amb **64 caràcters hexadecimals aleatoris** (fora de `public/`).
- Crear `htdocs/private/config/pdf-crash-ftp.approved` amb una sola línia exacta: `PAY_TEST_ONLY_NO_WORKERS_AND_SYNTHETIC_INVOICES`, només després de verificar aïllament i absència de workers.
- Confirmar que `htdocs/private/documents/` és accessible segons `SIF_DOCUMENT_ROOT`, **fora de `htdocs/public/`**, i que `htdocs/private/config/` és writable per PHP per desar l'estat privat.
- `htdocs/private/config/runtime-secrets.ini` de TEST ha de configurar `SIF_ENV=test` i connexió només a `sif_test` (o `sif_test_pdf_ftp`); no enviar secrets al xat, GitHub o documents.

En topologia imbricada, respectar el DocumentRoot real i la ubicació privada equivalent. La resolució de secrets admet les dues topologies, però una ubicació ambigua falla. Si el DocumentRoot del PAY-TEST no és el confirmat, no endevinar rutes ni moure directoris.

## 2. Execució només pel navegador

Obrir:

**https://pay-test.prisma.cat/maintenance/pdf-ftp-crash-recovery.php**

Introduir el token per POST; no passar-lo mai en una URL. Executar les cinc accions en aquest ordre, tornant a la pàgina entre accions:

| Pas | Acció | Resposta esperada | Què verifica |
|---|---|---|---|
| 0 | `preflight` | JSON `ok=true`, `ready_for_prepare=true`, `other_active_document_jobs=0` | Config TEST, taules, permisos i custòdia |
| 1 | `prepare` | JSON `ok=true`, `phase=PREPARED` | Factura + ALTA + fiscal_queue + document_job PENDING a la mateixa transacció |
| 2 | `publish_crash` | **HTTP 503 intencional** amb `expected_abort=true` | Render tFPDF i publicació física, seguida d'`exit(92)` abans del commit SQL |
| 3 | `recover` | JSON `ok=true`, `same_sha256=true`, `no_rerender=true` | Lease caducada, reutilització de bytes, un job COMPLETED, un PDF READY |
| 4 | `verify` | JSON `ok=true`, `result=PASS`, `token_consumed=true` | Replay de mateixa factura, número, ordre i job; cap duplicat ni canvi de hash |

**Important:** l'`exit(92)` de PHP executat sota el servidor web és una terminació de la petició, no un codi de procés visible al navegador. Es força **HTTP 503** com a senyal observable del tall esperat. El pas 3 comprova que el PDF va sobreviure i el registre SQL del document encara no existia. Un HTTP 503 fora del pas 2 no és una prova passada.

El document de prova és PDF tFPDF real, però inclou un missatge visible «PROVA SINTÈTICA»; no és una factura fiscal legal ni una prova independent de QR llegible del PDF final. En TEST, la BD registra una factura sintètica pel circuit SIF: no usar dades personals ni credencials reals.

## 3. Evidència i GO/NO-GO

Guardar els cinc JSON/estat HTTP, el commit, el host real (sense credencials), `UUID_FACTURA` sintètic, `UUID_JOB`, comptadors 1/1/1/1/1 i SHA-256. El script escriu estat privat `pdf-crash-ftp-<runId>.json` amb `0600`; consultar-lo exclusivament per FTP si cal. Les comprovacions de permissos físics, descàrrega autenticada del PDF fiscal real, disponibilitat del PDF final amb QR i durabilitat del disc continuen sent gates separats.

**GO d'aquesta regressió només** quan el pas 4 retorna `result=PASS`, després dels quatre passos previs acreditats. Un test web PASS **no equival** a GO global SIF, QR/AEAT ni PRE/PROD.

## 4. Neteja obligatòria per FTP

- El pas 4 consumeix `pdf-crash-ftp.token` en èxit; si no, eliminar-lo manualment.
- Eliminar **sempre** `htdocs/public/maintenance/pdf-ftp-crash-recovery.php` i `htdocs/private/config/pdf-crash-ftp.approved`.
- Recollir i després eliminar, si escau, `pdf-crash-ftp-<runId>.json` i `pdf-crash-ftp.lock` de la carpeta privada.
- **No eliminar ni reemetre** registres fiscals ni documents immutables amb scripts improvisats. La BD TEST conservarà els registres sintètics per traçabilitat.

## 5. Limitacions i bloquejos

Si el servidor PAY-TEST encara no existeix, no té `SIF_ENV=test`, usa MySQL remot, no té esquemes migrats, no permet `link()`/tFPDF, o no es poden aturar els consumidors de cua, registrar **BLOQUEJAT** sense executar ni el pas 1. La prova local de la PR #696 es conserva i requereix una màquina de verificació externa amb PHP CLI i MySQL, però **no se li demana aquest pas a la responsable**, ja que només disposa d'FTP.

Aquest verificador és **temporal, de superfície reduïda i de desplegament manual**. Cap element del resultat s'ha de considerar executat mentre no hi hagi resposta real del servidor HTTPS.
