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

## Restriccions

- PREVIEW fa només SELECT a `sif_dev` i `gestio_dev` i desa rebuts a la carpeta privada `/htdocs/private/evidence/historic-pdf-missing/`.
- GENERAR únicament crea còpies PDF històriques A/R absents; **mai** emet una factura nova, modifica MySQL o envia res a l'AEAT.
- La sèrie D, les originals electròniques `E_FACT` i les discrepàncies fiscals queden bloquejades.
- Les vinculacions a `factura_documents` són una operació posterior de custòdia, diferent del generador.
- El fitxer HTTP i la seva excepció `.htaccess` són temporals i s'han de retirar després del tancament de la migració.

**Validació:** s'ha superat el control de sintaxi amb PHP 8.4 i els tests locals dels DSN absents, equivocats i duplicats. No s'ha fet cap prova contra el MySQL real de Comvive.
