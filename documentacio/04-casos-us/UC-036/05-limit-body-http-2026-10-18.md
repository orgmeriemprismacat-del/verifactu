# UC-036 · Límit del cos HTTP de la descàrrega documental — 18/10/2026

## Abast, propietat i decisions

**Main revisat:** `2d5d100555bb26e1e9e84a96ce5d5136bb31c919`. **Candidata:** PR #923, sense merge ni desplegament. La correcció és exclusivament a `sif/public/api/documents/download.php`, un fitxer ja propietat de #923. No toca la consulta d'UC-007, l'emmagatzematge d'UC-078, la cua d'UC-055 ni els manifests de #967/#976.

Les decisions DEC-GOV-2026-10-11-01 i DEC-UC078-FORMATS-2026-10-16-01 continuen aplicables. La regla funcional aprovada de document per al destinatari és PDF amb QR incorporat; XML de registre AEAT és separat i QR PNG/Facturae independents no s'activen. Aquest canvi és un límit tècnic de recepció, **no** una decisió fiscal o de format nova.

## Defecte i correcció comprovats

A `main`, el POST a `/api/documents/download.php` llegia tot el cos amb `file_get_contents('php://input')` sense límit propi, encara que `intranet/ajax/alumnes/sifDocument.php` ja establia **131072 bytes**. Un client directe de l'API signada no passava necessàriament pel proxy.

A la **#923**, la lectura és acotada a **131073 bytes**, i un cos superior a **131072** es rebutja amb **HTTP 413** i JSON estructurat abans de carregar `config/sif.php`, obrir MySQL, reclamar l'anti-replay, consultar `factura_documents` o llegir custòdia. El cos vàlid per sota del límit segueix el mateix contracte HMAC i ACL de sempre; no es signa ni es processa un cos truncat.

**Blobs verificats:**
- `main` download: `584c22ab6313b677feb7061a9becbbfc7903d2c7`.
- Candidat #923 download: `ac730efb4cac8f143ec8941ea09102f7fb6816a6`.
- Runner HTTP nou: `ddabc05e51f587a19a66a80936f519a67b8696b3`.
- Autoload i JsonResponse intactes: `90a706911186688d3f4e81cdcd3ef137dddadbd8`, `f31acca01d9d79c5c6c970a6cd477eb6758a8df8`.

## Execució reproduïda

PHP **8.4.24 CLI Linux**; bytes reconstruïts de les fonts GitHub amb `git hash-object` i comprovació exacta. Runner `sif/tests/run-uc036-download-body-http-no-db.php` inicia un servidor PHP local exclusivament a `127.0.0.1`, envia HTTP real amb socket i el tanca en `finally`. No necessita config, dades, secrets ni accés a servidor extern.

| Cas | Main antic (control negatiu) | #923 |
|---|---|---|
| GET: 405 i JSON | 2 PASS | 2 PASS |
| POST 131073 bytes: 413 + JSON | 2 FAIL | 2 PASS |
| POST 150000 bytes: 413 + JSON | 2 FAIL | 2 PASS |
| **Total** | **2 PASS / 4 FAIL; exit 1** | **6 PASS / 0 FAIL; exit 0** |

`php -l` del runner i l'endpoint: **PASS**. El mateix runner s'ha executat contra el blob **exacte** de main i el blob **exacte** corregit. [Evidència JSON](../../05-proves-i-evidencies/UC-036/2026-10-18-download-body-http-local-6-pass.json).

El workflow `.github/workflows/uc036-document-id.yml` s'ha ampliat amb el lint i l'execució d'aquest runner dins de `uc036-php-boundary`. **L'execució CI d'aquest HEAD no es presenta com a PASS fins que hi hagi passos verificables.**

## Límits i dependències

Aquest control només certifica 405/413 abans de configuració i BD. **NO EXECUTAT**: POST vàlid i signat amb HMAC real, índex MySQL d'anti-replay, política FULL amb documents reals, verificació de hash, navegador, SMTP, AEAT, worker, QR òptic, DEV/PRE/PROD.

**Bloqueig de paquet independent:** `sif/config/pay-domain-deployment.json` continua sense incloure `src/Service/DocumentDownloadId.php` mentre inclou l'endpoint que la invoca. Correspon als fronts #967/#976 la reconciliació del manifest; la #923 manté el test que detecta l'absència. També romanen candidates separades #928/#921/#876/#939.

La prova de crash #696 continua expressament ajornada. No merge, desplegament, FTP, migracions, flags ni recuperació `--apply`.
