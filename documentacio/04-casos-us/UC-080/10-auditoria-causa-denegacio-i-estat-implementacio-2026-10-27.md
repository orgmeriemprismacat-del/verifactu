# UC-080 · Auditoria precisa de denegacions i tall d'implementació del canal intern

**Data:** 27/10/2026. **Repo:** `orgmeriemprismacat-del/verifactu`; base `main@85f5205795b3e4051810d6a3d2fc499ae1733cfb`. Codi **només en [PR #1363](https://github.com/orgmeriemprismacat-del/verifactu/pull/1363) OPEN/DRAFT**; no és `main`, ni un desplegament ni una aprovació de merge.

## Última correcció funcional d'UC-080

La política propietària de [#1362 UC-078](https://github.com/orgmeriemprismacat-del/verifactu/pull/1362) aprova exclusivament documents `TIPUS=PDF` per al destinatari. En combinar-la, `InvoiceDocumentAccessService` rebutjava XML/QR/BIN però registrava `fiscal_document_access.REASON_CODE=INVOICE_SCOPE` genèric, com si la causa només fos el rol o la titularitat.

**Correcció al servei d'UC-080**, `sif/src/Service/InvoiceDocumentAccessService.php@4199c2929930975a8509d13362ee2e9b912ee61f`: davant una denegació de la política, si el tipus rebutjat no és una cadena exacta `PDF` (comparació insensible a majúscules), registrar `DENIED/DOCUMENT_FORMAT_NOT_APPROVED`; per al PDF que falla per abast/rol, mantenir `DENIED/INVOICE_SCOPE`. La **resposta HTTP continua sent 403 genèrica**, sense revelar permisos ni receptor.

**No hi ha un segon guard d'autorització de format aquí**: la decisió de concedir o rebutjar pertany exclusivament a la política de #1362. Així es preserva la propietat dels fronts, el `request_id` i el journal de factura existent. Cap nou camp, taula, token o permís.

El mateix blob de servei preserva també la comprovació de signatura física `%PDF-` abans de registrar `ALLOWED`; si metadades PDF apunten a XML amb hash correcte, retorna 409 i audita `FAILED/PDF_SIGNATURE_INVALID` sense regenerar fitxer.

## Proves executades sobre blobs exactes

`php sif/tests/run-uc080-document-access-no-db.php` amb el runner `85f5b3527bcb8b317fe6bb51553f0aa64e406b7e` i el servei `4199c2929930975a8509d13362ee2e9b912ee61f` (hashos comparats amb GitHub): **31/31 PASS** en PHP 8.4.24. Inclou sis comprovacions noves d'XML, QR i BIN rebutjats per una **política de prova amb contracte equivalent però no copiada del front #1362**, la causa de denegació real, i dues comprovacions de bytes no-PDF amb hash coincident. Cap falsa concessió ni auditoria `ALLOWED` davant aquestes negatives.

Reexecutades sis suites SIF addicionals al mateix subconjunt de fonts: `19/19` claim HMAC, `15/15` errors HTTP, `34/34` HMAC real + PDO simulat, `22/22` escriptor SIF, `91/91` HTTP signat local + PDO simulat, `87/87` denegacions sense factura. **Total SIF = 299/299 PASS**, 0 FAIL. Els tests es fan en còpia acotada del repositori, amb autoload real i dependències reproduïdes, no un checkout complet ni MySQL real.

**Intranet consumidor**, independent de SIF: `run-uc080-pdf-proxy-http-no-db.php` **38/38 PASS** amb l'endpoint PHP exacte i xarxa limitada a 127.0.0.1, **2/2** gates OFF reals i `uc080-pdf-download-ui.test.cjs` **22/22** amb el fragment de renderització fidel reproduït (el checkout complet/JS no executat). **Total de comprovacions locals diferenciades = 361 PASS / 0 FAIL**; aquest nombre **no acredita un únic E2E** ni una verificació en hosting.

[Evidència agrupada](../../05-proves-i-evidencies/UC-080/2026-10-27-candidat-circuit-intern.json) · [Dossier consumidor](08-consumidor-intranet-pdf-unic-2026-10-27.md) · [Decisió d'auditoria aprovada](../../../00-control/01-governanca/DEC-UC080-AUDITORIA-SENSE-FACTURA-2026-10-27-01.md).

## Matriu d'implementació real i no-go

| Recorregut | Estat de codi | Condició pendent |
| --- | --- | --- |
| Intranet interna: UI PDF READY/ARCHIVED → actor/sessió → proxy → HMAC/replay → SIF ACL → bytes immutables → auditoria | **IMPLEMENTAT EN BRANCA UC-080** | Integrar #1362, revisar composició i gates del checkout, MySQL8/HTTP real i autorització de merge |
| Document absent, HMAC invàlid, role MINIMAL, format XML/QR/BIN, hash/bytes incorrectes | **IMPLEMENTAT FAIL-CLOSED EN BRANCA** | Validació real de persistència, recuperació i transport per entorn |
| Auditoria `sif_audit_event` sense `UUID_FACTURA` fiable (DEC expressament aprovada) | **IMPLEMENTADA EN BRANCA**, cap factura falsa ni DDL | Grants efectius i proves de SQL MySQL8 |
| PDF-only/identitat document-factura a la política autoritativa del SIF | **EN BRANCA SEPARADA #1362**, no a main, no duplicat a UC-080 | Integració autoritzada i test compost |
| Portal de l'alumne i receptor/empresa/representant amb grants revocables i identitat individual | **NO IMPLEMENTAT NI ACTIVAT EN AQUEST LOT** | Dependències de portals/UC-102/126, titularitat verificada i model segur de grants; no confondre participant, pagador, receptor o email |

**Límit de la declaració de finalització:** és possible donar per implementat **el codi del subflux intern en branca**, però **no declarar implementada la UC-080 completa per a tots els actors** mentre no existeixin canals externs segurs, ni declarar-la VERIFICADA/DESPLEGADA sense SQL/hosting. No s'estableixen permisos per conjectura ni s'inventa una decisió addicional.

**No fet:** merge, FTP, flags, DDL/migracions, SMTP, AEAT, dades reals, prova física de crash #696 (expressament ajornada). GitHub Actions en runs anteriors ha fallat amb `steps=[]`; no equival a PHP FAIL ni PASS.
