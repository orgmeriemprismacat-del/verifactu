# UC-004 · A004-P06 · Validesa del contracte de resposta documental SIF → intranet

**Data:** 10/10/2026. **Estat:** candidat en branca *stacked* basada en `feat/uc-004-p06-intranet-selectiu-2026-10-09` (PR #343), **no integrat a main, ni desplegat**.

## Anàlisi i reproducció

La comprovació de status del proxy `intranet/ajax/alumnes/sifFacturaAbansPagarDocument.php` invoca `SifUc004DocumentResponseGuard::assertStatusPayload()` quan el backend retorna HTTP 200. Abans del canvi, la classe validava MIME JSON, `ok===true` i mateix UUID, **però no el contracte de disponibilitat i identificador**. Un exemple acceptat era:

```json
{"ok":true,"uuid_factura":"11111111-1111-4111-8111-111111111111","document_status":"READY","download_available":true,"document_id":"1bad"}
```

La reproducció es va executar en PHP 8.4.24, amb còpia de `intranet/SifUc004DocumentResponseGuard.php` de SHA **`f055b88398bd9f800755633669cb13492dd4fa4e`** contrastat amb `git hash-object`. L'entrada **era acceptada** pel guard antic. El backend P06 valida separadament la propietat, tipus i ID a `download`, per tant **no es demostra cap accés il·lícit o descàrrega efectiva**; és un defecte del contracte de resposta i habilitació del botó.

## Solució de canvi mínim

| Fitxer | Acció | Blob Git |
|---|---|---|
| `intranet/SifUc004DocumentResponseGuard.php` | Rebutja camps de status/availability inconsistents amb error HTTP 502; no modifica la comprovació MIME, UUID ni PDF. | `432861d3cc407a721af98737c13195c75a90859a` |
| `intranet/tests/test-uc004-document-response-guard.php` | Adapta la fixture vàlida a l'esquema real; afegeix 4 casos amb vectors de regressió: READY, no-READY, ID malformat, disponibilitat contradictòria. | `86c7b5f6241d355a3199e121051bec51e169e406` |
| Aquest document | Traçabilitat, Mermaid, proves i gates | Blob a la PR |

**Contracte de status HTTP 200** del SIF que es comprova:
- `document_status` és un string no buit, sense espais al principi/final.
- `download_available` és estrictament booleà.
- Si `document_status === READY`, `download_available === true` i `document_id` és un enter positiu representable sense pèrdua al JavaScript (`<=9007199254740991`).
- En qualsevol altre estat, `download_available === false` i `document_id === null`.
- `uuid_factura` de resposta continua exigint identitat exacta; mismatch 409. Les respostes malformades retornen 502.

Això reprodueix el contracte del projector `InvoiceBeforePaymentDocumentProjectionService::project()` de #317 i és compatible amb l'esmena #438 que rebutja falsos READY de fitxers no PDF. Els estats no READY no se sotmeten a una allowlist de noms, per tolerar nous valors de job del SIF sense habilitar descàrregues.

## UML de la frontera

```mermaid
sequenceDiagram
  autonumber
  participant UI as JavaScript intranet PR343
  participant P as Proxy intranet PHP PR343
  participant S as Endpoint document SIF PR317
  participant G as ResponseGuard (aquesta branca)
  UI->>P: POST action=status, uuid
  P->>S: HMAC POST status, uuid
  S-->>P: HTTP 200, JSON
  P->>G: assertStatusPayload(payload, headers, uuid)
  alt MIME/UUID incorrectes
    G-->>P: 409 o 502
  else READY + integer ID positiu + available true
    G-->>P: Contracte vàlid
    P-->>UI: READY, document_id
    UI->>UI: Mostrar descàrrega PDF
  else Status no READY + false + null
    G-->>P: Contracte vàlid
    P-->>UI: Estat pendent/error
  else Schema contradictori
    G-->>P: 502
    P-->>UI: Error sense habilitar PDF
  end
```

## Evidència i límits

## Validació conjunta amb el backend documental #438 (PHP real)

S'han reconstruït localment els **dos fitxers exactes** de GitHub, amb confirmació independent de `git hash-object`:

- Projecció backend `sif/src/Service/InvoiceBeforePaymentDocumentProjectionService.php` de #438: blob `bed0302d5c4c4764eb4eb6b6627ad2b58ec286a4`. `php -l` PASS.
- Guard intranet `intranet/SifUc004DocumentResponseGuard.php` de #461: blob `432861d3cc407a721af98737c13195c75a90859a`. `php -l` PASS.

Amb PHP 8.4.24 s'ha executat `project($documents, $jobs)` del backend i s'ha traslladat el seu resultat (amb `ok` i `uuid_factura`) a `assertStatusPayload(...)` del guard real. **9/9 escenaris PASS**: sense documents, PDF READY pre-job, PDF ARCHIVED pre-job, PDF PENDING pre-job, job PDF COMPLETED apuntant a XML (ERROR), job PDF COMPLETED correcte (READY), job PENDING que oculta PDF anterior, job COMPLETED amb document absent (ERROR) i només XML sense job (NOT_ENQUEUED).

Aquesta és una **prova de compatibilitat de classes PHP en còpia aïllada**, no prova HTTP autenticada, autorització real ni MySQL. No s'han incorporat mòduls SIF duplicats a la intranet i els scripts locals d'exploració no són peces de producció.

- PHP 8.4.24 local: `php -l` **PASS** amb còpia del guard corregit; `git hash-object` = **`432861d3cc407a721af98737c13195c75a90859a`** igual al blob pujat.
- Runner local de regressió dirigit `test-response-fields.php` **17/17 vectors PASS**, amb 4 situacions vàlides i 13 malformades; és una prova **local dirigida**, sense MySQL/HTTP/sessió.
- La suite formal `intranet/tests/test-uc004-document-response-guard.php` té ara **18 casos**, però no consta executada íntegrament en un checkout Git autenticat. Els tests originals que només passaven `document_status` s'han alineat amb `download_available=false` i `document_id=null`.
- No verificat: suite formal del checkout, HMAC/HTTP, MySQL, PDF/QR real, test navegador integrat, cobraments, preproducció, CI fiable.
- No es modifica `original/`, `codi-drive/`, `sif/`, l'endpoint de descàrrega, `intranet/SifInternalDocumentClient.php`, pagaments o altres UC.

**GO/NO-GO:** no fusionar #343 ni habilitar P06 sense integrar aquesta correcció, la #438 a #317, executar regressions i documentar resultats HTTP+MySQL i fiscal. `main` ha avançat en paral·lel i cal revalidar el HEAD en el moment de fusionar.
