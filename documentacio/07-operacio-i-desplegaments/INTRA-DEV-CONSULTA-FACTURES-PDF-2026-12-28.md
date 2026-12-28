# Consulta factures des de Consulta alumne · DEV, diagnòstic PDF

Objectiu de prova, no autorització d'activar flags ni d'escriptura. En el modal, «1 factura vinculada» identifica el lector UC042; «Factures 1–1» el lector UC007. Cap dels dos demostra disponibilitat UC080.

## INTRANET-DEV
Fitxer privat `htdocs/private/config/runtime-secrets.ini` (o ruta efectiva INTRA_RUNTIME_SECRETS_FILE). No duplicar claus ni copiar secrets.

```ini
SIF_ENV="development"
SIF_UC007_QUERY_ENABLED="1"
SIF_UC080_DOCUMENT_ENABLED="1"
SIF_INTERNAL_API_URL="https://pay-dev.prisma.cat/api/factures/query.php"
SIF_INTERNAL_API_SIGNED_PATH="/api/factures/query.php"
SIF_INTERNAL_DOCUMENT_API_URL="https://pay-dev.prisma.cat/api/documents/download.php"
SIF_INTERNAL_DOCUMENT_SIGNED_PATH="/api/documents/download.php"
SIF_INTERNAL_API_ALLOW_HTTP="0"
```
UC007 i UC080 exigeixen pins explícitament aprovats dels bytes instal·lats: SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB (app/inc/comprovarSessio.php) i SIF_UC001_APPROVED_SIF_READ_CONTEXT_BLOB (app/SifInvoiceReadContext.php). Verificar amb el Git blob SHA dels fitxers desplegats i aprovar, mai copiar un pin desconegut. HMAC SIF_INTERNAL_API_KEY_ID i SIF_INTERNAL_API_SECRET existents (mínim 32 bytes), compartits amb el verificador PAY del mateix entorn i origen permès.

El lector econòmic alternatiu UC042 requereix SIF_UC042_ECONOMIC_UI_ENABLED="1" i SIF_STUDENT_ECONOMIC_READ_ENABLED="1" a INTRA, amb SIF_STUDENT_ECONOMIC_API_URL="https://pay-dev.prisma.cat/api/students/economics.php" i SIF_INTERNAL_STUDENT_ECONOMICS_SIGNED_PATH="/api/students/economics.php". No cal UC042 per al lector UC007. SIF_UC001_INVOICE_PAGE_ENABLED només per a la cerca general (preflight i pins addicionals); no és necessari al modal. No activar UC005, escriptures ni tall fiscal pel visor.

## PAY-DEV / SIF
Fitxer privat `htdocs/private/config/runtime-secrets.ini` (o runtime efectiu de PAY). Els endpoints query.php i download.php no comproven les flags INTRA UC007/UC080; no duplicar-les per aquest motiu. Configurar SIF_ENV=development, la mateixa identitat HMAC autoritzada de DEV, rutes signades exactes /api/factures/query.php i /api/documents/download.php, SIF_DOCUMENT_ROOT privat real, connexions i permisos de lectura i auditoria reals. SIF_INVOICE_FULL_READ_ROLES amb els rols reals aprovats per llegir factures completes; SIF_INVOICE_MINIMAL_READ_ROLES no autoritza PDF. No concedir rols ni fer servir noms inventats. UC042 contextual usa ACL efectiva d'INTRA (Consulta alumne + Factures) i les connexions de lectura dedicades existents. WEB/Moodle: no cal cap flag nou; WEB prova ID+DNI, no és propietari del PDF. Conservar AEAT i QR OFF en mode transitori.

## Diagnòstic després de desplegar codi coordinat INTRA i PAY
1. Obre la matrícula 125448 → Factures. Si apareix DISABLED (canal UC080 desactivat), revisa la flag a INTRA. FILES_MISSING: desplegar app/ajax/alumnes/sifDocument.php i public/ajax/alumnes/sifDocument.php i dependències. READ_GATE: comprovar entorn i els dos pins; TARGET_CONFIG: URL, ruta signada, HMAC configurat. READY només acredita preflight local, no connexió ni permisos PAY.
2. Si el canal és disponible però NO_RECORD, revisa els registres a sif_dev amb consultes SELECT (no mostrar paths, hashes ni credencials). NOT_READY: existeix metadata que no acredita READY/ARCHIVED; LIMITED: permís de lectura limitat. No generar una nova factura ni duplicar el PDF.
```sql
SELECT f.NUM_VISIBLE, d.ID, d.TIPUS, d.ESTAT
FROM factura f LEFT JOIN factura_documents d
  ON d.UUID_FACTURA=f.UUID_FACTURA AND d.TIPUS='PDF'
WHERE f.NUM_VISIBLE='A2026/2952';

SELECT f.NUM_VISIBLE, j.ID, j.STATUS, j.ATTEMPTS
FROM factura f LEFT JOIN document_job j
  ON j.UUID_FACTURA=f.UUID_FACTURA AND j.DOCUMENT_TYPE='PDF'
WHERE f.NUM_VISIBLE='A2026/2952';
```
3. Si hi ha PDF READY/ARCHIVED, «Veure factura» ha de fer POST autenticat a /ajax/alumnes/sifDocument.php i rebre HTTP 200 application/pdf. Si 403, revisar ACL Factures i Consulta, rol FULL del verificador PAY i auditoria UC080; 404, existència real del document; 409, context/integritat; 503, transport/configuració. Si job pendent/fallat, revisar cron document worker existent a PAY i el seu informe privat; no reexecutar ni reemetre documents sense verificar la causa.
4. Verificar descàrrega, rectificatives, múltiples factures, denegació a un rol no autoritzat i error sense JSON en navegació. No compartir captures de payload amb DNI ni tokens. Estat: codi i proves locals; validació física DEV pendent.
