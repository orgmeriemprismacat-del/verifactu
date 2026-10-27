# UC-078 / UC-080 — no servir bytes falsament etiquetats PDF (27/10/2026)

> **IMPLEMENTAT EN CODI EN BRANCA #1363; NO MAIN, NO DESPLEGAT.** Correcció complementària a la DEC-UC078-FORMATS-2026-10-16-01 sense reobrir el renderer, la cadena fiscal, la generació de factures ni els fitxers immutables. La PR #1362 manté la responsabilitat de decidir si el document fiscal `TIPUS=PDF` i el receptor de la factura són autoritzats. Aquesta addenda UC-080 valida el contingut retornat per la custòdia.

> **ADDENDA TERMINAL EOF — 27/10/2026 · ACTUALITZACIÓ DEL MATEIX PERÍMETRE:** El control de descàrrega també exigeix el marcador terminal `%%EOF` (només blancs finals permesos), en concordança amb `VerifactuFiscalPdfRenderer`. Així, un PDF amb capçalera vàlida però cos truncat o una revisió incremental tallada no s'audita com `ALLOWED`, encara que el SHA-256 custodiat coincideixi. Service blob `138cf2ff6b9d8a08e5c61285a8f84256e4a7247a` i runner blob `c63a28a166ce907083d9c8ea62338d81f56fb928` a **#1363, NO MAIN**. La suite ara conté **35 assertions previstes** (21 històriques + 2 positives amb blancs finals + 12 negatives noves). Contracte regex independent en PHP 8.4.24: **7/7 PASS**; **NO** és una execució del runner complet, ni CI, ni QR òptic. **SUPERADA PARCIALMENT** la limitació històrica d'aquest document que només es validava la capçalera. La verificació del PDF real final continua pendent d'entorn.

## Defecte de contracte local

Abans d'aquest increment, `InvoiceDocumentAccessService::download()` exigia factura autoritzada, `TIPUS=PDF` per la política UC-078, estat `READY/ARCHIVED`, ruta privada segura i SHA-256 coincident. **Però no contrastava que els bytes tinguessin capçalera PDF.** Un registre PDF heretat o mal etiquetat amb hash coherent podria passar `readVerified()` i sortir com a `application/pdf`. És un defecte de defensa en profunditat/contracte documental, **no una fuga explotable demostrada**, perquè el productor canònic ja valida `%PDF-` i `%%EOF` en produir documents nous.

## Correcció de codi

- **Fitxer:** `sif/src/Service/InvoiceDocumentAccessService.php`, nova versió blob `d487b386b8608326eedb685063d2406f1335284d`.
- Després de `PrivateDocumentStore::readVerified` i **abans** d'auditar `ALLOWED` o retornar bytes: si `!str_starts_with($bytes, '%PDF-')`, fer `fiscal_document_access` `FAILED / PDF_SIGNATURE_INVALID` i llançar `SifException::conflict` (HTTP 409). No modificar, substituir, regenerar ni reenviar el PDF. La custòdia continua immutable.
- `PDF_SIGNATURE_INVALID` té 21 caràcters i cap restricció addicional d'enumeració; `REASON_CODE` a `fiscal_document_access` és `VARCHAR(80)`. No cal migració.
- Només valida la *capçalera*, no assegura que tot el PDF sigui llegible ni que el QR incrustat sigui òpticament vàlid. Això correspon als tests del renderer i al gate postpujada, **NO** s'afirma com a resultat d'aquesta comprovació.

## Test de regressió i CI

`sif/tests/run-uc080-pdf-signature-no-db.php@fad0c38ab30370324e445e9c184e1d9e242d2424`: classe de servei, política, repositoris, PrivateDocumentStore i hashes reals; només PDO/Statement sintètics. Cobreix PDF vàlid READY/ARCHIVED, XML/PNG/text/marcador desalineat amb `TIPUS=PDF` i hash coherent, i tamper SHA. És un nou runner de **21 assertions previstes**, executat pel workflow `.github/workflows/uc080-document-access.yml@4b07602bafb72e6eb71a2f1ebfc2577ea94a142f` quan GitHub Actions tingui runners funcionals. **No es declara aquí un PASS de les 21 assertions sense executar-lo sobre checkout complet.**

**Controls realment executats en aquest tall:** `php` local 8.4.24, contracte de la capçalera amb 6/6 combinacions positives/negatives PASS (prova aïllada, no la suite sencera). Relectura estàtica dels blobs Git de servei/test/workflow: 6/6 invariants de col·locació de guard/auditoria, casos negatius i alta CI, PASS. El test nou i els 6 controls locals estan separats. **NO EXECUTATS:** checkout complet del nou HEAD, 21 assertions de la suite publicada, GitHub Actions amb passos, MySQL8, HTTP signat real amb PDO real, permisos hosting, QR òptic del PDF final. Crash físic #696 ajornat.

## Abast del desenvolupament

La implementació UC-078 interna ja tenia: `InvoiceService → document_job → worker PDF+QR → custòdia immutable/hash → READY/ARCHIVED → INTRANET signada → autenticació HMAC/antireplay → ACL PDF-only/UUID FULL → PDF al destinatari`. Aquest fix evita enviar bytes que ni tan sols siguin un PDF quan les metadades indiquen PDF. Les notificacions SMTP/entitats i els permisos externs alumne/empresa són fronts separats i **no són habilitats per aquest canvi**.

**Desenvolupament d'aquest subflux:** implementat en la PR propietària, sense DDL/flags/FTP. **Integració a main:** pendent d'autorització; **verificació en entorn:** no feta; **desplegament:** no. No declarar la UC global validada ni desplegada.
