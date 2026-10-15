# UC-004 · A004-P06 · Corregir la projecció PDF quan el job referencia XML (10/10/2026)

**Estat:** canvi correctiu petit, **EN BRANCA STACKED** basada en `feat/uc-004-p06-backend-selectiu-2026-10-09@157d74e3ad8fb1f9c4b33f0665f814d73911b42c` (PR #317). **NO INTEGRAT A MAIN, NO DESPLEGAT**. Es conserva la PR original i no es duplica SIF.

## Troballa reproduïda amb el codi exacte

- Font: `sif/src/Service/InvoiceBeforePaymentDocumentProjectionService.php`, blob Git `40eaf59278ae993a3a1ab88a0b746c474303cf65`, mètode `project()`, bloc `$jobStatus === 'COMPLETED'`.
- El codi anterior comprovava estat `READY/CREATED/ARCHIVED` del document assenyalat per `FACTURA_DOCUMENT_ID`, però no `TIPUS`.
- Un `document_job` amb `DOCUMENT_TYPE='PDF'`, `STATUS='COMPLETED'`, `FACTURA_DOCUMENT_ID=12` i metadata `factura_documents(ID=12,TIPUS='XML',ESTAT='READY')` produïa:
  `document_status=READY, download_available=true, document_id=12`.
- S'ha executat aquest vector contra una còpia del blob original idèntica segons `git hash-object` en PHP 8.4.24. La resposta incorrecta **s'ha reproduït**.
- L'endpoint `before-payment-document.php` comprova també `TIPUS='PDF'` en baixar el document i impediria servir XML com a PDF; **això no corregeix l'estat incorrecte de consulta** ni l'acció habilitada al navegador. És una incoherència del contracte P06, no evidència de fitxer XML servit.

## Delta mínim i dependències

| Fitxer | Acció | Git SHA després del canvi |
|---|---|---|
| `sif/src/Service/InvoiceBeforePaymentDocumentProjectionService.php` | Quan el job PDF és completat exigeix que el document referenciat tingui `TIPUS=PDF` *i* estat descarregable; altrament `ERROR`, sense `document_id` ni download. La comprovació comuna `assertCurrentDownload()` reutilitza la mateixa projecció. | `bed0302d5c4c4764eb4eb6b6627ad2b58ec286a4` |
| `sif/tests/Unit/InvoiceBeforePaymentDocumentProjectionServiceTest.php` | Afegeix dos mètodes: rebutjar XML/READY sota job PDF i permetre PDF/READY. El runner preexistent descobrirà automàticament les noves proves. | `6372d843ee864125f856da638c0c7654db36e825` |
| Aquest document | Evidència i gates per revisió independent. | GitHub a la branca |

**No modificar:** `original/`, `codi-drive/`, `sif/public/api/factures/before-payment-document.php`, `InvoiceService`, repositoris, altres UC, PR #343 o PR #422. `InvoiceReadRepository::findDocumentMetadata` a main (blob `6bb35e036580bcb797e70d0fcdc5ae40e98cb180`) ordena documents amb `CREATED_AT ASC, ID ASC`; `findDocumentJobs` ordena igualment jobs; la projecció darrer element es manté.

## Seqüència observada i corregida

~~~mermaid
sequenceDiagram
  autonumber
  participant UI as Intranet PR343
  participant API as before-payment-document.php PR317
  participant R as InvoiceReadRepository main
  participant P as InvoiceBeforePaymentDocumentProjectionService
  UI->>API: POST action=status, UUID (HMAC)
  API->>R: findDocumentMetadata(UUID)
  API->>R: findDocumentJobs(UUID)
  API->>P: project(documents, jobs)
  P->>P: Trobar últim job PDF completat
  P->>P: Llegir document ID del job
  alt TIPUS=PDF i ESTAT descarregable
    P-->>API: READY, download_available=true, document_id
  else Tipus incorrecte (XML/QR) o no disponible
    P-->>API: ERROR, download_available=false, document_id=null
  end
  API-->>UI: Estat document fiscal
~~~

**ACTUAL PRODUCCIÓ:** NO VERIFICAT. **DESENVOLUPAT:** PR #317 més aquesta branca. **FINAL:** contracte P06 provat end-to-end amb HMAC/BD/documents reals i l'UI #343, sense falsos READY.

## Proves i límits

1. Reproducció negativa original: PHP 8.4.24 + blob exacte `40eaf59278ae993a3a1ab88a0b746c474303cf65` → `READY/true/12` amb document XML, incorrecte.
2. Correcció: PHP lint **PASS** i `git hash-object` de la còpia corregida = `bed0302d5c4c4764eb4eb6b6627ad2b58ec286a4`.
3. Test dirigit local: **4/4 PASS** (XML READY rebutjat, PDF READY acceptat, PDF PENDING rebutjat, XML ARCHIVED rebutjat), incloent comprovació de `assertCurrentDownload()` 409. És un test local autònom amb una classe `SifException` mínima equivalent; no substitueix el runner de la PR #317.
4. La suite formal `InvoiceBeforePaymentDocumentProjectionServiceTest` ara defineix **10 mètodes**; els dos nous encara no consten executats *com a mètodes de la suite formal en checkout complet*. El runner `php sif/tests/run-uc004-p06-unit.php` també inclou 4 proves estàtiques d'endpoint; cal executar-lo (14 proves definides).
5. Sense execució de DB, HTTP autenticat, PDF/QR fiscal complet, navegador real, cobrament posterior, CI fiable o desplegament.

## Integració i gates

- Aquesta és una **PR stacked** amb base a `feat/uc-004-p06-backend-selectiu-2026-10-09` perquè la classe que corregeix **encara no existeix en main**. Quan el backend #317 hagi passat gates, integrar el delta d'aquesta PR **abans de** fusionar/activar el P06; no recrear el fitxer a main en paral·lel.
- Revisar la divergència de main, el contracte documental amb #343, i regressions sobre el mateix UUID.
- Cap GO fins a runner íntegre amb PHP real, HMAC/HTTP, MySQL amb representació XML i PDF, idempotència, concurrència, PDF/QR i CI.
