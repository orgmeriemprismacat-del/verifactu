> **ADDENDA VIGENT, MATEIX DIA (SUPERADA PARCIALMENT l'omissió d'auditoria):** la PR #1188 ara incorpora [Uc049PreviewAuditService i registre documental PREVIEW](06-auditoria-preview-abans-bytes-2026-10-20.md). Es registren `REQUESTED` abans dels bytes i `ALLOWED/DENIED/FAILED` després; no és una descàrrega ni prova d'enviament. El text inferior «manca encara l'auditoria per document» és **SUPERAT PER aquesta addenda únicament en codi en branca**, no en main ni en entorn. L'acció PREVIEW continua **PENDENT D'APROVACIÓ** i de proves MySQL; flag OFF / NO-GO. Test local amb servei exacte i PDO sintètic: 42 PASS PHP; 17 checks estructurals GitHub PASS. Manifest PAY actual: **0/6** paths nous, no 0/5.

# UC-049 · API privada signada de previsualització, sense SMTP (20/10/2026)

**Fonts i SHA:** `main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54` i PR [#1188](https://github.com/orgmeriemprismacat-del/verifactu/pull/1188) **DRAFT / no fusionada**. Aquest increment és només UC-049 i dependències de lectura HMAC/PDF. No modifica cap front de notificacions de CURS, GRUP, USOC, Secretaria o documents.

## Què s'ha implementat exactament

Nova ruta **`POST /api/notifications/uc049-preview.php`**, a `sif/public/api/notifications/`, que permet obtenir una **previsualització operativa estrictament no enviable** d'un document fiscal PDF ja emès. No crea un correu electrònic, no reclama notificacions i no atribueix a cap contacte la condició de receptor fiscal autoritzat.

- **Activa? NO.** Només `SIF_ENV=development` o `test` amb `SIF_UC049_PREVIEW_ENABLED=1` explícit. Flag **absent/OFF**; a `preproduction`/`production` retorna `503` fins i tot amb flag. No s'han modificat configuracions reals ni plantilles de secrets.
- Només **POST** amb `Content-Type: application/json` i cos **màxim 8192 bytes** (es llegeix un byte addicional per rebutjar truncaments abans de signar). GET i media types inesperats no accedeixen a dades.
- **Contracte de petició:** exactament `{"document_id":123}`. `Uc049PreviewRequest` reutilitza `DocumentDownloadId::fromJson` de main per impedir booleans, decimals, overflow, zeros, IDs ambigüs i altres tipus. `recipient`, `billing_email`, `send`, `template_code`, secrets i camps addicionals provoquen **422**; un body amb JSON malformat també 422.
- **Identitat:** `InternalApiAuthenticator` de main valida clau interna, timestamp, HMAC SHA-256 sobre **path exacte** `/api/notifications/uc049-preview.php` + body, UUIDv4 request-id, actor i rols. `InternalInvoiceScopeResolver` exigeix rol `invoice_query.full_read_roles`, amb projecció **FULL** i font `INTERNAL_ROLE`. No es permet afirmar rols amb un camp JSON.
- **Nota de persistència:** l'autenticador existent fa **claim idempotent del request-id** a `internal_api_request` per protegir-se del replay. És una escriptura de seguretat ja existent, **no una escriptura fiscal o d'outbox**. Els serveis de document de la UC-049 són de només lectura.
- **Document:** `Uc049InvoiceMailInspectionService` rellegeix factura, PDF/estat, `fact_rels`, `InvoiceDocumentSnapshotRepository::loadFrozen` (registre `ALTA`, hash i identitat de factura / email congelat), i `PrivateDocumentStore::readVerified` (bytes, path dins l'arrel privada, sense symlinks, SHA-256). `Uc049InvoiceEmailPreflight` confirma estat `ISSUED`, PDF `READY/ARCHIVED`, metadades tipificades, email de facturació present i el classificador de relacions.
- **Resposta segura:** un resum sense `UUID_FACTURA`, email/hash, NIF, imports, URLs, fitxers ni bytes. Retorna `subject_preview`, `text_preview`, `relation_scope`, `reason`, `status=REVIEW_REQUIRED`, `recipient_authorization=NOT_PROVEN`, `send_allowed=false`, `outbox_queued=false`. Mai «cobrada» o «lliurada» per la mera presència de la factura.
- Excepcions internes (PDO, path, secrets) es transformen en un error neutre `REVIEW_UNAVAILABLE` sense publicar el seu `getMessage()`; resposta amb `Cache-Control: private, no-store`.

```text
Intranet / client intern signat (FUTUR, no integrat)
  POST /api/notifications/uc049-preview.php + HMAC, request-id, actor i rol FULL
    ├── disabled/PROD → 503, cap SQL
    ├── errors HTTP/JSON → 405/415/413/422, cap SQL
    └── InternalApiAuthenticator (replay journal existent)
         └── InternalInvoiceScopeResolver
              └── UC049 document read + ALTA + custody SHA-256
                   ├── denegació/error → 403/404/409/503 neutre
                   └── REQUIRES_REVIEW + text genèric + send_allowed=false
```

**Cap client WEB/INTRANET ni cap opció del panell s'ha activat.** La connexió amb una pantalla autenticada, la política d'autorització de destinatari, l'outbox manual i l'enviament final són treballs funcionalment separats. No existeix en aquest lot un segon `NotificationMailComposer`, worker SMTP ni `mail()`.

## Procedència Git exacta (branca #1188)

| Fitxer | Blob Git publicat | Acció |
| --- | --- | --- |
| `sif/src/Service/Uc049PreviewRequest.php` | `9dcbd479d874622768f8f83b6880e8937d1032e3` | **NOU**: parser de petició estricta |
| `sif/public/api/notifications/uc049-preview.php` | `5fb793838249c7e0588347a4dc20d35175c3844e` | **NOU**: API privada HMAC, OFF per defecte |
| `sif/tests/run-uc049-preview-input-pure.php` | `dcd4a53902ef3696a56303a0200994e188f343b5` | **NOU**: 27 regressions pures |
| `sif/tests/run-uc049-preview-api-no-db.php` | `0a92d0a0b4e24d26e9cf9ee7e40132b284dde847` | **NOU**: 17 tests reals amb subprocessos PHP i stream `php://input` sintètic |
| `sif/tests/Contract/uc049-preview-api-boundary-no-db.cjs` | `cc56c877de89e744c30f7d0af95a02cf1bfdf9f4` | **NOU**: 20 verificacions estructurals |
| `sif/tests/Contract/uc049-preview-manifest-readonly.cjs` | `7e5202cc7774e6e73bf7388792a850e904f6a8a0` | **NOU**: preflight del manifest sense mutar-lo |
| `.github/workflows/uc049-invoice-mail-offline.yml` | actualitzat a la PR | Lint PHP/Node, tests pures i contracte del manifest |

Dependències ja integrades a main: `InternalApiAuthenticator@23b43d847d8781e746d6571bc7c6f7dc31424ada`, `InternalInvoiceScopeResolver@9b684ed9da47c893265ac65fc1ebaf107f480f27`, `DocumentDownloadId@cf176e66eaf32766dbe02c658b9734b73e9cdc2e`, `JsonResponse@f31acca01d9d79c5c6c970a6cd477eb6758a8df8`, i els repositoris/lectors de factura de main. `original/` i `codi-drive/` no s'han tocat ni restaurat.

## Proves executades en aquesta continuació

PHP 8.4.24 / Node 22.16.0 locals, fitxers **verificats amb Git blob SHA exactes**:

| Cas | Execució | Resultat |
| --- | --- | --- |
| `run-uc049-preview-input-pure.php` | PHP CLI natiu, validador i `DocumentDownloadId` canònics | **27 PASS / 0 FAIL** |
| `run-uc049-preview-api-no-db.php` | PHP CLI natiu amb endpoint exacte, 17 subprocessos i `php://input` sintètic | **17 PASS / 0 FAIL** |
| `uc049-preview-api-boundary-no-db.cjs` | Node natiu sobre els tres fitxers exactes | **20 PASS / 0 FAIL** |
| `uc049-preview-manifest-readonly.cjs` | Node natiu sobre manifest **sintètic**: manquen paths, mode estricte falla, paths presents passen | **3 estats esperats** |
| PHP lint / Node syntax | Validació del PHP executable i els fitxers de test | **PASS** |

**No executat:** cap petició signada real que obri MySQL, cap `internal_api_request` físic, permisos de sessió, cap correu SMTP, PDF/QR real, UC-058, servidor Apache, integració amb INTRANET ni CI amb passos executats. La comprovació de manifest sintètica no equival a construir un release físic.

## Packaging i dependències fora d'aquesta PR

La consulta estàtica del `sif/config/pay-domain-deployment.json@97af56ef41c3b03c002fc9d0aed8d137c8bb585b` del main fixat mostra **0/5 rutes PHP noves UC049 declarades** (les dues classes prèvies de preflight, parser nou, CLI i endpoint). Cal integrar-les amb el propietari del manifest (entre els fronts que el modifiquen hi ha la **PR #976**, DRAFT); **no** substituir el manifest amb una còpia antiga ni crear-ne una versió competidora. `uc049-preview-manifest-readonly.cjs` informa NO-GO normalment i disposa de `--strict` per bloquejar el release **només després d'incorporar les rutes**.

Per habilitar algun dia la ruta: validar primer servidor/dev, host/HTTPS, API HMAC i journal, rol humà revalidat, schema/migracions existents i dret documental, sense establir `SIF_UC049_PREVIEW_ENABLED=1` fins a autorització expressa. **Aquest lot no ha activat cap flag ni publicat codi al hosting**.

## Deute de traça abans d'obrir la ruta

El `claim` d'`internal_api_request` permet reconstruir qui va signar la petició i el seu hash, però **no equival a un registre de consulta del PDF per ID** a `fiscal_document_access`. El preflight nou llegeix bytes privats per verificar hash, sense entregar-los al client, i **encara no genera una fila de consulta documental**. Per tant la porta `SIF_UC049_PREVIEW_ENABLED` ha de continuar **OFF**, també a DEV, fins a acordar i provar la semàntica d'auditoria de `PREVIEW` (actor, document, resultat, raó, correlació, redacció de PII), sense confondre-la amb el `DOWNLOAD` fiscal ja implementat. Aquest punt no es resol inventant un INSERT ni declarant `READY` perquè existeixi la classe de lectura. **PENDENT DE DECISIÓ / IMPLEMENTACIÓ** del registre d'accés, separat del guard de destinatari.

## Decisions que no s'han inventat

- Qui és el receptor fiscal autoritzat d'un enviament manual (factura d'empresa, responsable de GRUP, alumne, representant)? **PENDENT DE DECISIÓ**.
- Quines plantilles i avisos permeten adjunt PDF vs URL privada temporal i com es verifica el dret a obtenir-los? **PENDENT DE DECISIÓ**.
- Qui pot confirmar l'enviament, amb quin journal i clau idempotent, i com es concilia amb `notification_delivery_attempt`/UC-058? **PENDENT DE DECISIÓ**.
- La correcció del guard de PDF GRUP és propietat de **#1017**, no integrada a main, **cap front competidor**.
- El preflight de lectura no concedeix autorització de lliurament ni equival a correu/Facturae/AEAT.

**Estat:** **IMPLEMENTAT EN BRANCA** (API només preview), **PROVAT OFFLINE PARCIALMENT**, **VERIFICACIÓ D'ENTORN NO EXECUTADA**, **CORREU FINAL NO IMPLEMENTAT**, **DESPLEGAT NO**.
