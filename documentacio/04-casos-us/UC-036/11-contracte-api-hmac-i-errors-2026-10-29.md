# UC-036 — Contracte HTTP, HMAC i errors (29/10/2026)

> **Estat:** especificació de la implementació observada a `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`; document nou exclusivament a PR #1415. No és una API pública per a alumnes, ni aprova una activació real. **Propietaris dels controls:** UC-036 entrega documental; UC-007 consulta de metadades; UC-078 format/custòdia; UC-080 autorització i auditoria.

## 1. Participants i superfície exacta

1. La pantalla `intranet/alumnes-factura.php` i `intranet/js/alumnes-factura.js` consulta factura/metadades per la via UC-007. El botó de descarregar només apareix per `TIPUS=PDF`, estat `READY|ARCHIVED` i ID canònic 1–2147483647. **Això no concedeix accés.**
2. El navegador crida per `POST` a `intranet/ajax/alumnes/sifDocument.php`; l'endpoint només funciona si `SIF_UC080_DOCUMENT_ENABLED=1`, supera el gate del canal, el control same-origin i la sessió INTRANET. En absència de flag retorna 503.
3. `intranet/SifInternalDocumentClient.php` construeix la petició interna signada; comprova URL de destí i no segueix redireccions HTTP.
4. `POST /api/documents/download.php` a PAY/SIF autentica i protegeix replay; el `document_id` no és cap token d'accés. `InvoiceDocumentAccessService` resol document, factura, relacions i permís efectiu. El document només es serveix si compleix **PDF + READY/ARCHIVED + FULL + bytes verificats**.

## 2. Petició

`Content-Type: application/json; charset=utf-8`; cos d'exemple sintètic:

```json
{"document_id":123}
```

**Identificador:** enter JSON o cadena decimal canònica sense zeros inicials, signe, espais, decimals ni sufixos; `1…2147483647`. El parser del backend `DocumentDownloadId::fromJson` en fa validació pròpia, sense confiar en la validació prèvia INTRANET.

**Límits:** només POST; 128 KiB màxim de body (`131072` bytes, lectura amb byte addicional per detectar l'excés), abans d'obrir configuració/SQL per aquest error. A INTRANET existeix igualment límit de 128 KiB. L'HTTP 405 declara `Allow: POST`.

**Headers interns signats per `SifInternalDocumentClient`:**

| Header | Origen, validació i ús |
| --- | --- |
| `X-SIF-Key-Id` | Identifica la clau interna esperada, mai una autorització per si sola |
| `X-SIF-Timestamp` | Unix timestamp contrastat contra desviació màxima configurada |
| `X-SIF-Request-Id` | UUID v4; protecció de replay persistent per la parella de petició |
| `X-SIF-Actor-Id` | Identitat de la sessió INTRANET validada; no confiar en un valor browser |
| `X-SIF-Actor-Roles` | Rols normalitzats de la sessió per al resolver del SIF |
| `X-SIF-Signature` | HMAC-SHA256 de la representació canònica següent |
| `Accept: application/pdf` | Preferència del client; **no habilita** nous formats |

Canònica signada (elements separats per `\n`): `POST`, signed path, timestamp, request ID, actor ID, rols normalitzats separats per comes i `sha256(body)`. El secret es pren de configuració d'entorn privada i **mai s'inclou a documents o exemples**. La validació `InternalApiAuthenticator` s'executa abans de JSON i d'ID. Per al backend, el path per defecte és `/api/documents/download.php` (`document_signed_path`); el client INTRANET usa `SIF_INTERNAL_DOCUMENT_SIGNED_PATH`. Han de coincidir exactament.

## 3. Respostes i comportament del proxy

**Èxit PAY:** `200`, `Content-Type: application/pdf`, `Content-Length`, `Content-Disposition: attachment`, `X-SIF-Document-Id`, `X-SIF-Document-Type: PDF`, `X-SIF-Invoice-UUID`; bytes exactes custodiats. **Totes les respostes PAY i INTRANET:** `Cache-Control: private, no-store, max-age=0`, `Pragma: no-cache`, `X-Content-Type-Options: nosniff`.

**Verificació addicional INTRANET:** el proxy exigeix `200`, `application/pdf`, `X-SIF-Document-Type=PDF`, ID retornat idèntic al sol·licitat, body no buit i ≤20 MiB, inici `%PDF-` i terminació `%%EOF`; sanifica el filename. Un `200` de PAY amb contingut inesperat **no** es propaga com a factura al navegador.

| Condició | PAY (orientatiu per fase) | Proxy INTRANET i conducta |
| --- | --- | --- |
| Canal desactivat | No es crida PAY | 503 JSON, cap byte |
| Mètode diferent de POST | 405, `Allow: POST` | 405 |
| JSON invàlid o body il·legible | 400 | 400 o error controlat |
| `document_id` no canònic | 422 | 422 |
| Body superior a 128 KiB | 413 | 413 |
| Credencial/signatura invàlida o replay | 401 o classe d'error del servei | Sense bytes; el proxy pot normalitzar errors no reconeguts a 502 |
| Rol MINIMAL, factura aliena, format no aprovat | 403 | 403 |
| Document inexistent | 404 | 404 |
| PDF danyat/hash desigual | 409 (o 503 segons el tipus de fallada) | 409 o 503 |
| Document no READY/ARCHIVED; fitxer inaccessible | 503 | 503 |
| Resposta upstream 200 amb MIME/ID/bytes incoherents | — | 502 |
| Error intern PDO, configuració o auditoria | 500/503 sanejats | Sense bytes; error 5xx genèric |

**Important:** els codis exactes d'una excepció es deriven de `SifException`, `JsonResponse` i la fase. No prometre una correspondència unívoca d'un text de frontend a un únic error del SIF. PAY oculta els missatges interns als 5xx; el proxy normalitza els estats upstream no previstos a 502.

## 4. Autorització, integritat, auditoria i alternatives

- `ResolvedDocumentAuthorizationPolicy` exigeix que `document.TIPUS` sigui PDF i que el document pertanyi a la mateixa factura; només s'admet projecció `FULL` tipada real, global o per UUID, sense àlies amb majúscules/minúscules ambigus. El tipus `XML` o `QR` dels enums genèrics **no** obre un format descarregable per al destinatari.
- `InvoiceDocumentAccessService` rebutja transaccions actives i PDO sense `ERRMODE_EXCEPTION`: la fila d'auditoria ha de ser durable abans de lliurar bytes. Revalida factura, estats, arrel de custòdia, symlinks, mida, hash i signatura bàsica de PDF.
- Si la factura/document és resolta, `fiscal_document_access` desa `DOWNLOAD`, `ALLOWED|DENIED|FAILED`, motiu, actor/rol/canal, request i correlation. Una fallada d'auditoria bloqueja els bytes.
- Quan una petició no arriba a tenir document/factura resolta, `documents/download.php` utilitza `sif_audit_event` amb acció `DOCUMENT_DOWNLOAD_ATTEMPT` quan hi ha PDO disponible; els errors abans de SQL (mètode/body excessiu) **no** prometen fila persistent.
- El PDF ja custodiat no s'alterarà ni es re-renderitzarà en una descàrrega fallida. Un client només pot reintentar una petició amb **request ID nou** després d'avaluar el motiu; un retry dels mateixos headers és replay i ha de ser rebutjat.

## 5. Variables i límits d'entorn (no contenen valors sensibles)

| Variable | Responsable |
| --- | --- |
| `SIF_UC080_DOCUMENT_ENABLED` | Gate de descàrrega INTRANET; OFF per defecte on no s'ha habilitat |
| `SIF_INTERNAL_DOCUMENT_API_URL` | URL PAY del canal i entorn correctes |
| `SIF_INTERNAL_DOCUMENT_SIGNED_PATH` | Signed path del client; per defecte `/api/documents/download.php` |
| `SIF_INTERNAL_API_KEY_ID`, `SIF_INTERNAL_API_SECRET` | Configuració HMAC interna, separada per entorn |
| `SIF_INTERNAL_API_MAX_SKEW` | Tolerància del rellotge pel validador |
| `SIF_DOCUMENT_ROOT`, `SIF_DOCUMENT_MAX_BYTES` | Custòdia privada PAY; límit màxim de bytes |

Les variables del backend estan a `sif/config/sif.php`, les del client a `intranet/SifInternalDocumentClient.php`. No afirmar que els flags ni els secrets estan configurats al hosting per la sola presència d'aquest codi.

## 6. Proves i evidències verificables

- `sif/tests/run-uc036-document-id-pure.php`: 27 comprovacions d'ID segons el dossier del 27/10.
- `sif/tests/run-uc036-download-body-http-no-db.php`: 6 controls de mètode/body.
- `sif/tests/run-uc036-signed-download-boundary-no-db.php`: 23 comprovacions de frontera signada.
- `sif/tests/run-uc036-document-access-sqlite.php`: 31 comprovacions de scope, estat, integritat i auditoria.
- `sif/tests/run-uc036-signed-download-mysql-http.php`: 24 comprovacions reals locals de MySQL, HMAC, HTTP i QR.
- `intranet/tests/uc036-document-download-ui.test.cjs` i `uc036-document-asset-pin.test.cjs`: disponibilitat i correspondència d'asset.

**Evidències de resultats existents:** `documentacio/05-proves-i-evidencies/UC-036/2026-10-27-local/`. **No executat en aquesta modificació:** cap E2E real de PAY-DEV/PRE/PROD o sessió de navegador; el resultat de GitHub Actions no és una acreditació funcional.

**Enllaços:** [especificació i matriu](09-auditoria-especificacio-i-tracabilitat-2026-10-29.md) · [UML](10-uml-operatiu-2026-10-29.md) · [matriu de QA](12-matriu-acceptacio-qa-2026-10-29.md).
