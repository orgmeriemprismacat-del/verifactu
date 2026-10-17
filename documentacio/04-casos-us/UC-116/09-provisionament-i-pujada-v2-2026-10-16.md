# UC-116 — Productor de cas documental i càrrega WEB → PAY privada

**16/10/2026 · Base revalidada:** `main@23d37db9ceb5b919fd9349ee1aee0c7cf9de0c0c`.
**Composició:** branca apilada sobre #1029 → #972 → #958, sense integrar. **PARCIAL / NO-GO**; no desplegada.

## Regla i governança

Revisats AGENTS.md, registre/protocol DEC-GOV, fitxa històrica UC-116 v2.2 i PR #950/#958/#972/#996/#1029. DEC116-01…05 conserven: revisió manual de Secretaria; permisos per persona/expedient/acció; conservar tres mesos després de resolució amb interpretació de final de mes encara pendent; no cobrar quan pendent; denegació conserva matrícula i oferta de preu Alumne PrisMa si és elegible o ordinari si no. L'estat fiscal o econòmic no canvia per aportar un justificant. No s'inventen grants ni permisos de Gestió/Facturació.

## Recorregut implementat (en branca)

1. WEB rep `confirmation_token` UC-107 V2 AES-GCM de la matrícula ja confirmada, juntament amb un document en `POST multipart` a `web/ajax/enviarJustificantDescompte.php`. No admet ID de matrícula arbitrari del POST, nom original com a autoritat ni URL de fitxer.
2. WEB comprova origen, AJAX, límit 3 MB HTTP / 2 MiB bytes, `is_uploaded_file`, MIME real PDF/JPEG/PNG, la clau de confirmació `params`, matrícula documental 5–8 `VALID_DESC=0` i pagament zero. No escriu bytes al webroot.
3. `WebUc116PrivateEvidenceClient` fa POST intern HMAC cap al PAY del mateix entorn, amb host/path TLS fixats, nonce nou, límit de cos/resposta i sense redirects. Secret/rol/actor només al servidor.
4. `/api/discount-evidence/provision.php` requereix HMAC vàlid i rol explícit. `DiscountEvidenceCaseProvisioningService` **rellegeix WEB** `inscripcions` i `curs`, comprova IDPAG, curs/edició, titular, categoria, pendent i absència de pagament/factura. Crea o reconcilia en transacció SIF `commercial_operation` NON_BILLABLE + `discount_validation` PENDING + event auditat, zero imports fiscals. El `SUBJECT_PARTY_KEY` és hash del document normalitzat, no document en clar. Grant `SUBMIT_EVIDENCE` per actor i expedient amb TTL explícit; no renova revocacions/expiracions en replay.
5. WEB crida `/api/discount-evidence/manage.php` de #972, acció `submit`, amb UUID retornat, base64 i request id estable per matrícula + SHA-256 dels bytes; #958 guarda i verifica físicament. Només una resposta READY confirma `PENDING_REVIEW`, mai aprovació o permís de pagament.
6. Fallades: 401/403 identitat/rol/origen, 409 conflicte/vincle, 422 format/mida, 503 dependència. Respostes genèriques, sense PII ni bytes, noms, diagnòstics o secrets. Una fallada posterior a PAY és incerta: el mateix token/fitxer pot reintentar-se; mai una segona matrícula automàtica.

## Configuració pendent, sense activació

WEB: `SIF_ENV=development|preproduction|production`, `WEB_UC116_ACTOR`, `WEB_UC116_ROLE`, `WEB_UC116_KEY_ID`, `WEB_UC116_SECRET`. SIF: `SIF_UC116_WEB_SUBMIT_ROLE`, `SIF_UC116_WEB_GRANT_SECONDS` (3600–2592000, sense default), `SIF_LEGACY_DB_DSN/USER/PASSWORD` del mateix entorn, grants de #972, root privat/DDL d'#958/#972. WEB TEST no està confirmat. Cap valor real, grant, credencial ni migració aplicats.

## Procedència i solapaments

El writer `web/ajax/enviarInscripcio.php` i `Uc107ConfirmationTokenV2` moderns de main es preserven. No es restaura `codi-drive`/`original`. El nou endpoint és diferent del handler públic `enviarImatgeCarnetInscripcio.php`, encara bloquejable per #950. **No s'ha modificat** el JS compartit `mostrarInscripcions.min.js`: #950/#963/UC-107 són propietaris de l'adaptació, i la versió de #950 és anterior a la confirmació V2. No es restaura via pública antiga. `CommercialOperationRepository`, `DiscountValidationRepository` i `OperationalEventRepository` de main es reutilitzen; #958/#972 són propietaris del storage/revisió.

## Proves i límits

- `php sif/tests/run-uc116-provision-boundary-pure.php`: **60 PASS / 0 FAIL** local (política 5–8, matrícula, identitat, rebuig de cobrament, HMAC, nonce/path/rol/entorn).
- `php -l`: PASS als PHP nous (s'introdueix la classe transaccional amb el mateix codi minificat funcional i sintàcticament verificat).
- **NO EXECUTAT:** MySQL real, FK/locks de dos servidors, HTTP/HMAC real, cURL, navegador, SMTP, Redsys, AEAT, CI i E2E; proves d'entorn ajornades.
- Aquest lot **no** connecta UI: #950 ha d'adaptar-se sobre main actual i evitar l'upload públic. No registra resolució de Secretaria ni projecta l'oferta: #972 crea `REVIEW/PENDING_PROJECTION` i manca el consumidor comercial durable. Falten també la reemissió d'accés, notificació genèrica, reconciliació d'orfes/versions i ratificació de política de permisos/retenció.

**Cap merge, FTP, desplegament, execució DDL, cron ni flags. No equival a UC acabada.**
