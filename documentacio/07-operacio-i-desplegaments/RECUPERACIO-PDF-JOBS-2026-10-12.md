# Operació — PDF transaccional i recuperació de jobs (12/10/2026)

**Estat:** preparat en PR; no és una autorització de desplegament ni un log d'execució.

## Abans d'integrar

1. Verificar que existeixen les migracions de `document_job` i `factura_documents` en l'entorn; preflight i permisos de la BD.
2. Executar `php -l` sobre els PHP canviats, i `php sif/tests/run-tests.php` **exclusivament** amb `SIF_ENV=test` i `sif_test*` local. Aquesta suite buida les taules de test i no es pot executar contra `sif_dev`, `sif_pre` o `factures`.
3. Casos mínims: emissió nova i idempotent, UC-004, curs fraccionat amb pagament, packs/grups/regals/USOC, rectificativa, rollback atòmic, worker PDF READY, worker fallit RETRY/ERROR, recuperació i doble execució concurrent, PDF historitzat intacte.
4. Verificar el render PDF/QR i el seu hash sobre una fallada entre l'escriptura de fitxer i la confirmació del job. Si el PDF inclou un timestamp no estable, corregir la reproducció determinista o reaprofitar els bytes originals abans d'activar el worker; no sobrescriure un document immutabilitzat.
5. Revisar la cadència real de `run-document-worker.php` (cron/supervisor) i l'arrel privada `SIF_DOCUMENT_ROOT`. **No activar només l'encuat sense el consumidor, l'observabilitat i el procediment de reintents.**

## Recuperació: per defecte sense escriptures

Des de l'arrel PAY/SIF de cada entorn, amb secrets carregats només al servidor:

```bash
php sif/scripts/recover-missing-pdf-jobs.php --limit=100
```

La sortida JSON indica `mode=DRY_RUN`, `candidates` i comptadors. Comprovar la llista real de factures i l'esquema corresponent abans d'autoritzar `--apply`. L'operació és acotada per lot, no una migració automàtica de totes les factures.

Només amb autorització de l'entorn i després del dry-run:

```bash
# Exemple DEV. No substituir per PRE/PROD sense autorització específica.
SIF_ENV=development php sif/scripts/recover-missing-pdf-jobs.php --limit=100 --apply --confirm-env=development
```

El script no genera PDF; crea `document_job` per a les factures SIF candidates vàlides. El worker s'executa separadament:

```bash
php sif/scripts/run-document-worker.php
```

Cal repetir el recuperador per lots fins a `candidates=0`; qualsevol `failed>0` exigeix investigació, no reenviar la factura. No executar-lo simultàniament amb migracions d'esquema ni com a rearmament indiscriminat de jobs `ERROR`.

## Evidència després de cada lot

Conservar ID de release/commit, entorn, `UUID_FACTURA` de mostres, comptadors abans/després de `factura`, `factura_registres`, `fiscal_queue`, `document_job`, `factura_documents`, identificadors dels jobs, estats del worker, identificador/hash de document, lectura autoritzada i QR decodificat. Cap seqüència ni hash fiscal ha de variar a causa de la recuperació.

**Rollback funcional:** no esborrar jobs/documents ja existents. Davant d'error, aturar només el scheduler documental si cal, mantenir la factura i tractar incidències segons protocol; un rollback de codi no ha de modificar dades fiscals immutables.

## Alertes i límits

- `invoice.pdf_status=NOT_ENQUEUED`: absència de job i PDF READY; recuperar només amb ALTA vàlida.
- `PENDING/PROCESSING/RETRY`: esperar/analitzar worker sense crear factura.
- `ERROR`: incidència documental, no reemissió fiscal; aplicar recuperació específica del job després d'investigació.
- `COMPLETED` / `READY`: veureificació de permisos/hash de descàrrega separada. 
- La recuperació **no** afecta factures històriques NO_VERIFACTU ni documents PDF READY, i no demostra per si sola que el PDF es pugui descarregar en el hosting.

**Pendent per a GO:** suite local real, prova de concurrència, bytes deterministes PDF, prova d'error de disc, validació del hosting i E2E amb tots els canals.
