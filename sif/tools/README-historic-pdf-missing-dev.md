# PrisMa — Generador selectiu de PDF històrics (PAY-DEV)

## Diagnòstic (09/11/2026)

El primer generador HTTP intentava obrir `gestio_dev` mitjançant `ConnectionFactory::makeLegacy($config)`. Aquest lector SIF està reservat a `web_dev` en DEV. El resultat era **«Connexio no segura: esperat gestio_dev»**, abans de crear un lot.

**No modificar `SIF_LEGACY_DB_DSN`: ha de continuar apuntant a `web_dev`.**

## Codi canònic a GitHub

- `sif/public/tools/sif_historic_pdf_missing_generate_dev.php`: PREVIEW / GENERAR. Serveix només a PAY-DEV, amb accés protegit per contrasenya i CSRF.
- `sif/public/.htaccess`: excepció de la ruta del generador només a `pay-dev.prisma.cat`.
- `sif/config/environments/development.runtime-secrets.example.ini`: plantilla de credencials, sense secrets.

## Configuració privada obligatòria a PAY-DEV

Afegir a **`/htdocs/private/config/runtime-secrets.ini`** (no a GitHub):

```ini
SIF_HISTORIC_GESTIO_DEV_DSN="mysql:host=<host-mysql-gestio-dev>;dbname=gestio_dev;charset=utf8mb4"
SIF_HISTORIC_GESTIO_DEV_USER="<usuari-lectura-gestio-dev>"
SIF_HISTORIC_GESTIO_DEV_PASSWORD="<contrasenya-privada-lectura-gestio-dev>"
```

Les credencials han de correspondre a un compte que disposi de **SELECT** sobre `gestio_dev.factures`. No reutilitzar credencials fiscals ni modificar `SIF_DB_*` o `SIF_LEGACY_DB_*` per solucionar aquest diagnòstic. Les variables noves es carreguen via `sif/config/load-runtime-secrets.php`.

Al PREVIEW, el generador verifica que `SIF_ENV=development`, que el SIF és **`sif_dev`**, que el DSN específic i `SELECT DATABASE()` són **`gestio_dev`** i que `gestio_dev.factures` és llegible. Si una condició falla, no s'obre cap lot ni es genera cap PDF. L'error no ha d'exposar credencials.

## Desplegament

1. Obtenir de `main` el fitxer `sif/public/tools/sif_historic_pdf_missing_generate_dev.php`.
2. Actualitzar-lo per FTP a **`/htdocs/public/tools/sif_historic_pdf_missing_generate_dev.php`** de PAY-DEV. El commit de GitHub **no actualitza per si mateix el servidor FTP**.
3. Actualitzar `/htdocs/public/.htaccess` preservant la resta de regles i l'excepció DEV per al generador.
4. Configurar les tres variables **només** al runtime privat del servidor PAY-DEV i confirmar que la connexió té lectura.
5. Accedir a `https://pay-dev.prisma.cat/tools/sif_historic_pdf_missing_generate_dev.php` i executar **Nova PREVIEW** després d'una auditoria completa a `DONE`.
6. Descarregar `hmg-rebut-resum.json` i `hmg-bloquejats.jsonl`. No executar `GENERAR` fins que la pujada d'arxius hagi acabat i els candidats siguin revisats.

## Diagnosi de connexió a gestio_dev (09/11/2026)

Quan `PREVIEW` retorna **«No es pot llegir gestio_dev...»** sense crear lot, ja s'han carregat les variables `SIF_HISTORIC_GESTIO_DEV_*` però ha fallat un pas PDO. No es pot inferir la causa exacta sense el codi natiu.

Des del commit corrector, el missatge identifica l'etapa (`CONNECTAR`, `VERIFICAR_BASE`, `LLEGIR_FACTURES`), el codi MySQL i SQLSTATE, sense incloure cap contrasenya, usuari ni host.

| Codi MySQL | Interpretació | Acció segura |
| --- | --- | --- |
| 1045 | Credencial incorrecta o host d'origen no autoritzat | Verificar a Comvive l'usuari, la contrasenya i l'host PHP autoritzat |
| 1044 | Sense accés a la base `gestio_dev` | Autoritzar un compte de només lectura per a aquesta BD |
| 1142/1143 | Sense privilegi `SELECT` | Concedir `SELECT` a `gestio_dev.factures` |
| 1049 | El MySQL contactat no conté `gestio_dev` | Comprovar el servidor real de la BD; no canviar a PROD |
| 1146 | La taula `factures` no existeix | Verificar el nom de taula i el servidor de destinació |
| 2002/2003 | MySQL inaccessible per socket/TCP | Comprovar host, port i connectivitat entre PAY-DEV i MySQL |
| 2005 | El host MySQL no es resol | Corregir l'hostname MySQL, no utilitzar l'URL web |

No canviar `SIF_DB_*` ni `SIF_LEGACY_DB_*`. Tampoc no copiar contrasenyes a GitHub, a un rebut o a la conversa.

Per diagnosticar, després de desplegar via FTP el PHP actualitzat de `main`, clicar **Nova PREVIEW** i conservar únicament `etapa`, `mysql` i `sqlstate`. No executar `GENERAR` fins que `PREVIEW` sigui correcta.

## Dompdf absent a PAY-DEV: instal·lació per FTP (09/11/2026)

La PREVIEW no requereix Dompdf. Una PREVIEW `READY` es conserva quan falla la
comprovació del motor en iniciar `GENERAR`. No cal perdre ni repetir el lot
exclusivament per una dependència no carregada.

El SIF versiona `tfpdf`, però no `dompdf`. No canviar el renderer històric
HTML/CSS a tFPDF: no preservaria necessàriament el format.

1. Baixar un **packaged release** de https://github.com/dompdf/dompdf/releases
   (no pas l'arxiu automàtic **Source code** sense dependències).
2. Descomprimir i pujar per FTP tot el paquet (incloent `vendor/`) a
   `/htdocs/private/vendor/dompdf/` del servidor PAY-DEV.
3. La ruta esperada és `/htdocs/private/vendor/dompdf/autoload.inc.php`,
   amb `vendor/autoload.php` dins del mateix directori de distribució.
4. El generador nou detecta aquesta ruta automàticament. Opcionalment es pot
   indicar un altre fitxer autoload privat mitjançant
   `SIF_DOMPDF_AUTOLOAD="private/vendor/dompdf/autoload.inc.php"` a
   `/htdocs/private/config/runtime-secrets.ini` (mai al repositori).
5. Desplegar el PHP de `main` per FTP i prémer
   **Comprovar Dompdf (sense generar)**. Fa un PDF sintètic en memòria.
6. Només amb `DOMPDF_OK` i una auditoria recent, autoritzar `GENERAR`.

Diagnostics del loader: `DOMPDF_NO_INSTAL_LAT`, `DOMPDF_AUTOLOAD_NO_TROBAT`,
`DOMPDF_AUTOLOAD_NO_LLEGIBLE`, `DOMPDF_LOADER_PUBLIC_O_INVALID`,
`DOMPDF_AUTOLOAD_SENSE_CLASSE`, `DOMPDF_DEPENDENCIES_INVALIDES` i
`DOMPDF_RENDER_TEST_FAILED`.

**Nota:** GitHub no instal·la les biblioteques de tercers al servidor:
el ZIP oficial s'ha de pujar per FTP fora de `public/`. No modifiquis
`SIF_LEGACY_DB_*`, les factures o `factura_documents` per aquest bloqueig.

## Restriccions

- PREVIEW fa només SELECT a `sif_dev` i `gestio_dev` i desa rebuts a la carpeta privada `/htdocs/private/evidence/historic-pdf-missing/`.
- GENERAR únicament crea còpies PDF històriques A/R absents; **mai** emet una factura nova, modifica MySQL o envia res a l'AEAT.
- La sèrie D, les originals electròniques `E_FACT` i les discrepàncies fiscals queden bloquejades.
- Les vinculacions a `factura_documents` són una operació posterior de custòdia, diferent del generador.
- El fitxer HTTP i la seva excepció `.htaccess` són temporals i s'han de retirar després del tancament de la migració.

**Validació:** s'ha superat el control de sintaxi amb PHP 8.4 i els tests locals dels DSN absents, equivocats i duplicats. No s'ha fet cap prova contra el MySQL real de Comvive.

## Custòdia HTTP dels PDFs existents i generats (DEV)

L'eina `sif/public/tools/sif_historic_pdf_custody_dev.php` també és a `main`.
L'excepció per a `/tools/sif_historic_pdf_custody_dev.php` queda limitada
a `pay-dev.prisma.cat` per `sif/public/.htaccess` i el mateix PHP comprova
host, HTTPS, contrasenya privada i CSRF.

1. Executar una auditoria **DONE** després de completar les pujades dels anys.
2. Executar `PREVIEW` de custòdia; verificar `hpc-rebut-resum.json`, elegibles
   i bloquejats, i comprovar l'espai disponible.
3. Només quan els rebuts siguin correctes, executar `APPLY` amb confirmació
   literal i actor. El servei `HistoricalInvoiceDocumentCustodyService`
   copia els PDF immutables a la custòdia canònica, registra
   `sif_dev.factura_documents`, comprova hash i deixa evidència d'auditoria.
4. Davant `STOP_ERROR` / `POSTCHECK`, **no reintentar a cegues**: inspeccionar
   primer el document i la transacció. Fer una auditoria global final.
5. Retirar les eines HTTP temporals i les seves excepcions de `.htaccess`
   quan la migració estigui tancada.

**No es tracta d'un desplegament automàtic.** Les eines en `main`
s'han de copiar manualment a PAY-DEV via FTP juntament amb l'últim
`.htaccess`. Els fitxers privats i credencials no es versionen.

**No s'ha executat cap APPLY contra Comvive** des d'aquest repositori.
L'eina utilitza la credencial privada de l'auditor ja configurada al host.
