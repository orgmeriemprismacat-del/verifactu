# PDF #682/#686 — prova HTTP amb només FTP (12/10/2026)

## Estat de desplegament i bloqueig vigent — 12/10/2026

**BLOQUEJAT. NO PUJAR A CAP HOST NI EXECUTAR ENCARA.**

La responsable del projecte informa que el desplegament de **PAY-DEV/SIF amb BD `sif_dev` és encara incomplet**, i PAY-TEST/`sif_test` no està preparat per a aquesta prova. El procediment FTP+HTTPS d'aquest document **és una instrucció futura**, no una instrucció d'execució immediata. No soluciona els prerequisits absents.

Seqüència real: (a) completar fitxers, dependències i configuració de PAY-DEV per FTP, (b) inventari/preflight de només lectura i verificació d'esquema DEV sense proves que emetin factures, (c) habilitar i aïllar TEST després de validar DEV, (d) executar aquesta prova sobre BD descartable de TEST amb workers desactivats/aïllats i una release completa. Sense (a–c), aquest assaig no és representatiu i és potencialment perillós.

Ni aquest verificador ni el runner CLI es poden utilitzar contra `sif_dev`, `sif_pre`, `factures` o una `sif_test` incompleta. No crear dades fiscals de prova a DEV per salvar aquest bloqueig. **No existeix cap evidència PASS/GO del flux complet PDF→SQL→recuperació en el servidor.**

--- 


**Estat:** executor implementat en PR #696; **NO EXECUTAT al hosting**. Només és una prova tècnica; no autoritza PRE/PROD.

## Per què no s'executa `run-tests.php` al servidor

L'usuària només té accés via FTP/HTTPS, no SSH ni PHP CLI remot. La suite habitual `sif/tests/run-tests.php` invoca `TestDatabase::fresh()`, que **trunca taules de la BD de proves**. Per això aquesta prova té un executor separat, **sense `fresh()`, `TRUNCATE`, migracions, `proc_open` ni connexions a AEAT**. La petició HTTP del pas 2 fa `exit(92)` després de publicar físicament el PDF amb hard link, abans d'entrar a la transacció SQL que registra el document i completa el job.

**No confondre:** finalitzar una petició PHP per `exit` no reprodueix un tall real del procés FPM ni una fallada d'energia/disc. La garantia que s'assaja és recuperar els mateixos bytes sota el buit entre publicació a disc i registre SQL.

## Precondicions obligatòries

- Domini **exclusiu**: `https://pay-test.prisma.cat`. L'endpoint rebutja qualsevol altre Host, inclosos `pay-dev`, `pay-pre` i `pay`.
- PAY-TEST real: `SIF_ENV=test` i `SIF_AEAT_MODE=disabled`, amb producció AEAT desactivada. En aquestes proves no s'executa cap worker AEAT.
- BD MySQL **nova i aïllada**, nom exacte **`sif_test_pdf_crash`**, usuari MySQL que només pugui accedir-hi i credencials pròpies. No és `sif_test`, ni `sif_dev`, ni `sif_pre`, ni `factures`.
- BD **ja migrada** amb el mateix esquema SIF de la release. L'executor només executa `MigrationRunner::inspect()` (lectura). Mai executa les migracions.
- Taules `factura`, `factura_registres`, `fiscal_queue`, `document_job` i `factura_documents` inicialment buides. No hi ha cap cron/workers que consumeixin aquesta BD.
- PHP web amb `pdo_mysql`, `mbstring`, `DOM`, `zlib`; engine tFPDF i fonts del repositori; fitxers privats accessibles.
- **Si no tens creació/gestió de BDs**, el test HTTP integrat queda bloquejat fins que existeixi aquesta BD; no intentis reutilitzar `sif_test` ni les dades fiscals.

## FTP: preparar sense publicar secrets

Topologia plana confirmada de PAY (`htdocs/public` és el DocumentRoot):

| Origen GitHub | Destí FTP temporal a PAY-TEST |
| --- | --- |
| `sif/tools/pdf-crash-http-test.php` | `htdocs/public/maintenance/pdf-crash-http-test.php` |
| `sif/tests/bootstrap.php`, `tests/Support/Fixtures.php`, `tests/Integration/IssueInvoiceTest.php` | `htdocs/tests/` (sempre fora del DocumentRoot) |
| `sif/src/`, `sif/vendor/tfpdf/`, `sif/database/migrations/` | `htdocs/src/`, `htdocs/vendor/tfpdf/`, `htdocs/database/migrations/` (versió de PR #696) |
| Token privat creat per FTP | `htdocs/private/config/pdf-crash-http.token` |
| Configuració de BD creada per FTP | `htdocs/private/config/pdf-crash-db.ini` |
| Carpeta privada d'evidència | `htdocs/private/pdf-crash-e2e/` (la crea PHP si té permís) |

No copiar `sif/tools/` íntegre a `public/`: només **aquest** fitxer. No publicar el token ni la configuració a GitHub, ni a `public/`, ni en URL/query string, ni als logs.

El token ha de tenir **almenys 32 caràcters aleatoris** (recomanat 64 hex de 32 bytes criptogràfics), exclusiu d'aquest assaig, en fitxer privat amb permís restrictiu. Introduir-lo manualment al formulari per HTTPS en cada pas.

Contingut de `private/config/pdf-crash-db.ini` (valors sintètics, substituir amb secrets nous de la BD aïllada):

```ini
dsn="mysql:host=127.0.0.1;dbname=sif_test_pdf_crash;charset=utf8mb4"
user="sif_pdf_crash_only"
password="CONTRASENYA_PRIVADA_DE_PROVA"
```

L'usuari ha de tenir permisos únicament sobre `sif_test_pdf_crash`; el DSN pot usar el servidor MySQL real del hosting, però el nom de BD no es pot canviar. El runner comprova `SELECT DATABASE()`.

Si PAY-TEST utilitza arrel imbricada, conservar la mateixa relació `sif/public`/resta de carpetes i mantenir `private/` fora de la web. **Verificar DocumentRoot físic abans de copiar.**

## HTTPS: les tres accions del formulari

URL (disponible **només després** de la còpia FTP manual):

`https://pay-test.prisma.cat/maintenance/pdf-crash-http-test.php`

0. **Preflight de lectura:** introdueix el token i prem «Comprovar requisits». Valida entorn, BD, migracions, extensions i tFPDF sense emetre factura ni modificar el sistema de fitxers de prova; sortida esperada `READ_ONLY_PREFLIGHT`. No prova que la posterior emissió passi.
1. **Emetre i encuar:** requereix BD buida, comprova migracions i emet una F1 de fixture sintètica amb `InvoiceService`. Resultat esperat `ISSUED_AND_QUEUED`, comptadors 1/1/1/1/0. El test guarda IDs només a `private/pdf-crash-e2e/state.json`.
2. **Simular caiguda HTTP:** executa el `FiscalDocumentJobProcessor` amb tFPDF real, publica el PDF a custòdia privada immutable, força `exit(92)` en el writer abans del registre SQL. **És normal que la pantalla quedi en blanc.** No repetir aquest pas. Tornar a obrir la URL.
3. **Recuperar i verificar:** exigeix mateix job `PROCESSING`, `ATTEMPTS=1`, cap `factura_documents` i PDF físic vàlid. Envelleix només la lease d'aquest job en la BD sintètica. El renderer de reintent està prohibit; la recuperació ha de reutilitzar exactament bytes/hash, completar el job (`ATTEMPTS=2`), registrar un únic PDF `READY`, i retornar el mateix `UUID_FACTURA`, número, ordre fiscal i `UUID_JOB` en el replay d'emissió. Comptadors finals 1/1/1/1/1. Un segon `processNext()` ha de retornar `null`.

Només el pas 3 emet `PASS_HTTP_REQUEST_TERMINATION` després de totes les assercions, elimina el token si pot i registra SHA-256/mida a `state.json`. **Qualsevol altre resultat és NO-GO**, sense inventar-ne un PASS. No hi ha neteja de registres fiscals automàtica ni regeneració del PDF després d'una fallada.

## Evidències i retirada

Guardar per via privada: resultat del preflight i dels passos 1 i 3, hash final, nom/identificador de commit, versió PHP web, presència d'extensions, estat de `state.json` i comprovació de la ruta privada. No compartir tokens/credencials.

Acabada la prova:
- Retirar **per FTP** l'endpoint públic temporal, el token (si existeix) i `pdf-crash-db.ini`.
- Copiar l'evidència privada a una ubicació segura; retirar la carpeta sintètica de prova només després de preservar les evidències. La BD aïllada pot quedar segregada per inspecció posterior; cap automàtica no la buida.
- **No aplicar aquest paquet a PRE/PROD.** No activar workers AEAT en aquesta BD.
- L'assaig no certifica QR òptic del PDF fiscal final, ni un tall d'energia real, ni desplegament productiu.

## Preflight de seguretat i estat

El codi està versionat en #696; no s'ha pogut provar PHP/MySQL sobre el hosting des d'aquesta conversa. El codi local addicional s'ha d'acreditar amb proves de sintaxi PHP reals quan hi hagi un runtime accessible; no utilitzar GitHub Actions fallides com a prova.
