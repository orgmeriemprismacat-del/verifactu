# UC-712 · E2E PDF/QR, checkout i AEAT: FTPS + navegador + phpMyAdmin

**12/10/2026 · PENDENT D'EXECUCIÓ / NO-GO PRE/PROD.** Procediment operatiu de [#712](https://github.com/orgmeriemprismacat-del/verifactu/issues/712). Sense Bash, SSH, shell ni GitHub Actions com a evidència d'execució.

## 0. Dependències abans de provar

- **Release real:** #718 ha fusionat la reparació del generador i del manifest FTP. No acredita un paquet construït ni pujat. Preparar i verificar **fora del hosting** els bytes i manifests corresponents al SHA final aprovat; transferir només per FTPS validat.
- **PAY-DEV**: DocumentRoot conegut `/furanet/sites/pay-dev.prisma.cat/web/htdocs/public`. Correspondència: `sif/public/* → htdocs/public/*`, `sif/src → htdocs/src`, `sif/config → htdocs/config`, `sif/vendor → htdocs/vendor`, `sif/database → htdocs/database`, `sif/scripts → htdocs/scripts`, i custòdia a `htdocs/private/` (mai `public/`). Sense carpeta addicional `htdocs/sif/`. WEB-DEV és un host separat.
- Configuració efectiva: `SIF_ENV=development`, `sif_dev`, WEB `web_dev`, Redsys sandbox i AEAT `test`; mai endpoints o credencials productius. Comprovar `runtime-secrets.ini`, extensions PHP, permisos, certificat i DocumentRoot real pel panell.
- A phpMyAdmin, `SELECT DATABASE(), CURRENT_USER()` i el ledger `sif_schema_migration` per comprovar migracions (veure [FTPS DEV/TEST](FTPS-DEV-TEST-READINESS-2026-10-12.md)). **No recrear `sif_dev` ni executar DDL/DELETE/TRUNCATE**. Les suites `TestDatabase::fresh()` requereixen executor segur i BD TEST aïllada.
- **#698 REVIEW ja està integrada; la prova real continua pendent**. No obrir al públic el cutover amb primer callback d'intent `REVIEW` no acreditat.

## 1. PDF/QR sintètic real del runtime: navegador

A `sif/public/maintenance/verifactu-document-runtime.php` **ja existeix** una prova HTTPS amb token; no substituir-la per una execució de `verify-verifactu-document-runtime.php` (CLI-only), ni exposar scripts CLI a HTTP.

1. Després de configurar la custòdia en DEV aïllat, crear per FTPS un token aleatori de ≥32 caràcters a `htdocs/private/config/runtime-verification.token`. No publicar-lo ni desar-lo a GitHub.
2. Obrir **https://pay-dev.prisma.cat/maintenance/verifactu-document-runtime.php** i fer POST amb el formulari i el token. **No és només lectura:** produeix artefactes sintètics dins la custòdia privada, sense factures, Redsys, AEAT ni DB.
3. El `PdfQrReadbackVerifier` necessita `pdfinfo`, `pdfimages`, `pdftoppm`, `zbarimg` executables per PHP. Si manquen: **BLOCKED_BY_HOSTING_TOOLS**, mai PASS. Una decodificació del PNG d'origen no acredita el QR en el PDF final. La prova ha de verificar URL UTF-8 exacta, mida real 30–40 mm i pàgines.
4. Guardar només resultat depurat i hora/host/SHA de release; verificar per FTP que el token d'un sol ús s'ha retirat, i eliminar-lo si no. Retirar/desactivar el verificador de manteniment quan no estigui en ús, segons política de release; cap token de manteniment permanent.
5. Fins i tot un PASS aquí és només **smoke sintètic del runtime**. No acredita el PDF real associat a una factura ni recuperació d'una caiguda després de publicar bytes.

## 2. Checkout i document PDF fiscal real

Executar amb fixture sintètica el runbook de [#699](https://github.com/orgmeriemprismacat-del/verifactu/issues/699) (12 escenaris) després de verificar la release que inclou #698: WEB-DEV → PAY-DEV → Redsys **sandbox** → callback **signat** → worker Redsys del planificador privat → factura → `document_job` → worker documental del planificador → PDF `READY`. **No crear URL GET per disparar workers.**

A phpMyAdmin seleccionar explícitament `sif_dev` i comprovar l'existència de columnes a `information_schema.COLUMNS`. Substituir el UUID fictici de l'exemple per un UUID de test. **Només SELECT**:

```sql
SELECT DATABASE() AS db_actual, CURRENT_USER() AS usuari;
SELECT UUID_FACTURA, DOCUMENT_TYPE, STATUS, ATTEMPTS, MAX_ATTEMPTS,
       OUTPUT_HASH, FACTURA_DOCUMENT_ID
FROM document_job
WHERE UUID_FACTURA = '00000000-0000-4000-8000-000000000001'
  AND DOCUMENT_TYPE = 'PDF';
SELECT ID, UUID_FACTURA, TIPUS, ESTAT, HASH_FITXER
FROM factura_documents
WHERE UUID_FACTURA = '00000000-0000-4000-8000-000000000001'
  AND TIPUS = 'PDF';
```

**Criteri:** factura única, job `COMPLETED`, registre `factura_documents` `READY`, `OUTPUT_HASH=HASH_FITXER`, mateix document en replay, sense segona factura. La recuperació de caiguda entre escriure el PDF i el commit SQL **només** es pot provocar en un executor i BD físicament aïllats; no al servidor compartit per HTTP.

Per comprovar el fitxer final sense terminal:

- La descàrrega passa per l'endpoint **autenticat** `POST /api/documents/download.php`; no s'ha d'inventar una URL directa del directori privat. Comprovar també denegació d'accés a un actor sense permís.
- Obrir en un navegador local `sif/tools/uc712-comprovar-hash-pdf.html` (descarregat del mateix commit), seleccionar el PDF **sintètic** descarregat i enganxar el hash fiscal `factura_documents.HASH_FITXER` obtingut de la DB, no del PDF. El comprovador no fa xarxa ni conserva el fitxer. Coincidència del hash acredita bytes de descàrrega; mida esperada opcional, si se'n disposa. **No acredita QR ni autorització**.
- La prova òptica del **PDF final** és addicional: lector independent, URL exacta, UTF-8, QR de 30–40 mm i casos rectificativa/multipàgina. Si no hi ha lector/entorn independent fiable, deixar `NOT_RUN`; `decode=null` no és PASS.

## 3. AEAT TEST real

1. Només a PAY-DEV, copiar manualment `sif/tools/aeat-check.php` a `htdocs/public/aeat-check.php` i crear token privat nou `htdocs/private/config/aeat-check.token`. Executar el diagnòstic per HTTPS amb el formulari POST. És **només preflight de configuració/certificat**, sense consulta DB ni enviament. Retirar PHP i token via FTPS i verificar 404.
2. Verificar per SELECT a phpMyAdmin `fiscal_queue`, `factura_registres`, `aeat_submission_attempt` i schema real per a la **factura de prova**, sense publicar XML personal ni secrets. Per a SOAP TEST, el destí de ledger és `ENVIRONMENT=preproduction`, `RELEASE_ID=NULL`; confrontar transport/endpoint TEST i bundle real, no inferir-los només del nom de DB.
3. Enviar **una sola** alta sintètica per mitjà del worker fiscal **ja existent** `run-aeat-worker.php` operat com a tasca privada autoritzada al planificador del hosting. Si no hi ha aquesta execució privada, registrar **BLOCKED_BY_WORKER_EXECUTION**; no crear un botó o endpoint públic que enviï registres.
4. Inspeccionar **resposta fiscal real** i cadena d'evidència (XML immutable, SHA, HTTP, endpoint, request/response i ledger). HTTP 200 **no és** automàticament ACCEPTED. `UNCERTAIN` exigeix conciliació amb evidència immutable completa; cap reenviament implícit. `REVIEW`/bloquejos de la cua no es poden saltar.
5. Cap prova AEAT PROD ni canvi de flags de PRODUCCIÓ.

## 4. Evidència que acredita PASS

Per a cada cas, incorporar a [#712](https://github.com/orgmeriemprismacat-del/verifactu/issues/712): `ID | PASS/FAIL/BLOCKED/NOT_RUN | hora UTC | host + BD | SHA i manifest real | UUID/DS_ORDER sintètic | estats abans/després | hash PDF/AEAT | referència de captura depurada | incidència`.

**No pujar a GitHub** PDF/XML fiscals amb dades personals, PAN, signatures, DNI, certificats, tokens, contrasenyes ni rutes privades. Cap test sintètic, merge o prova local autoritza GO a PRE/PROD per si sol.

**Font de veritat:** #712 (gate transversal), #699 (Redsys E2E), #698 (protecció REVIEW), #718 (font de release), #682/#686 (PDF), #188/#683 (QR), #662 (ledger AEAT), i els runbooks oficials a `documentacio/07-operacio-i-desplegaments/`.

## Consolidació de #725 sobre main actual

Recuperació selectiva dels dos fitxers de #725; el comprovador HTML conserva el blob original `df3ea62fdbb63685a27498a9cc0562cf1e781d21`. Només s'actualitza l'estat d'integració de #698. La preparació física DEV/TEST continua ajornada per Meriem; aquest document no inicia cap prova al hosting. Sintaxi del JavaScript original comprovada amb V8; no és prova de navegador/WebCrypto ni d'un PDF real. Decisions DEC-PR-HYGIENE-2026-10-12-01 i DEC-QR-LOCAL-2026-10-12-01; validació òptica local sobre els bytes custodiats, sense demanar instal·lacions al hosting.
