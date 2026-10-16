# UC-087 · Connexió documental PDF i declaració d'operador UC004 — continuació 16/10/2026

**Estat global:** IMPLEMENTACIÓ PARCIAL EN BRANQUES, PENDENT INTEGRACIÓ I POLÍTICA FISCAL / **NO-GO**. Aquesta addenda continua [08](08-controls-format-invisible-2026-10-16.md), preserva 00–08 i no declara completes les UC dependents.

## SHA i autoritat revisats

- `main`: **23d37db9ceb5b919fd9349ee1aee0c7cf9de0c0c** (branch inspeccionada sense canvis).
- #942, propietària de la frontera fiscal: **90d41d1b17c5084e2f31aa7b3708b372bc4a0348**, OPEN/DRAFT, no mergeable en el tall.
- #945, captures WEB/PAY: **e4f7fe5f5d4c0246b52ddde8e9503598b426e75b**, OPEN/DRAFT.
- #880, rectificatives i lectura immutable: **ce3f64160f71cb7ff30f89475e36744d76fcb600**, OPEN/DRAFT.
- #928, propietària del renderer i custòdia UC078: **531c0e68c9307be23c970e7b6dfdd044a1ceb837**.
- #944, propietària d'acceptació fiscal UC069 i declaració UC004: **0be5e981f6275db0b1b8f8702ff60bc7e6792447**.
- Dependències UC004 transport #852 i multireceptor #856 continuen sense integració; no s'ha duplicat codi propi.
- Consultades les decisions canòniques i els dossiers de #942, #928, #944, #945 i #880. No s'aprova un tractament fiscal nou.

## Recorregut real contrastat

1. Captura WEB/PAY CURS/GRUP/PACK/REGAL #945: país domicili, identificació `NIF/IDOtro`, país del document si escau, confirmació de pagador/receptor, sessió/nonce; una classificació incompatible es rebutja abans de crear intenció. Un document no valida per si sol l'elegibilitat fiscal.
2. Entrada UC004 d'operador a INTRANET #944/#852: la UI i el validador V2 **ja capten i transmeten** `billing_country`, `billing_id_type` i `billing_id_country`, signats i preservats a `InvoiceBeforePaymentLegacyPreparationService`, preview i consentiment; font `OPERATOR_DECLARED`. No és absent en les candidates. `main` manté **503** abans de l'operació per decisió de tall. #944 falla tancada per identificació estrangera si el guard canònic #942 no està instal·lat.
3. PAY/SIF: `FiscalRecipientIdentificationBoundary` classifica país del domicili independent del tipus i país documental, rebutja confusions, Unicode invisible i `IDOtro` amb flag real OFF; `InvoicePayloadValidator` → `FiscalSnapshotFactory` (congelació) → `RegistrationSnapshot` → `FiscalMapper/XmlCodec` i l'alta fiscal immutable. Imports/IVA/registre/hash/cua no es reescriuen.
4. Després de commit, el worker documental UC078 carrega `InvoiceDocumentSnapshotRepository` (verifica hash i paritat de billing/totals/lines amb el fiscal_snapshot) i el PDF. El renderer propietari #928 ara comprova que la identitat **visible** al PDF coincideix amb `aeat.record.Destinatarios.IDDestinatario`: NIF o IDOtro, nom, número, tipus i país documental. No permet doble choice ni doble destinatari d'una F1. El PDF etiqueta l'elecció AEAT i l'escapa com HTML; F2 queda exempta. No consulta flags per recuperar un **PDF ja emès** amb IDOtro. Documents/QR i notificacions continuen com a consumidors, no són permís d'emissió fiscal.
5. Errors i recuperació: 422 per captura/presència/composició invàlida, 409 per incompatibilitat congelada o IDOtro OFF, 503 de l'entrada UC004 no activada. El PDF rebutja discrepància AEAT abans de publicar bytes i el worker conserva retry/incidència. No emetre nou DS_ORDER, canviar factura emesa ni inventar retorn bancari. Rectificació postemissió via #880/UC074/093.

## Codi de propietaris realment publicat en aquesta continuació

**PDF propietari #928** (no és un renderer duplicat a #942):
- `sif/src/Service/VerifactuFiscalPdfRenderer.php`: blob **09cc59d9e60c16a2647ae1306db7982318e48ea3**, commits `7c0b468b5e653efe3bfa8bd3033abf2efb8e8ea4` i `227a7b15410c753b91335f2fe791e48b065f51c3`. Verificació NIF/IDOtro immobilitzat, domicili Unicode significatiu i província ES; no modifica imports, URL QR ni motors PDF.
- `sif/tests/Unit/VerifactuFiscalPdfRendererTest.php`: fixtures oficials i proves positives/negatives de receptor; `sif/tests/run-uc087-pdf-identity-no-db.php` blob **840f3ffabf768e7b0d31469653db9a6dd59fc056**, i workflow #928 actualitzat. [Dossier de propietari UC078/05](https://github.com/orgmeriemprismacat-del/verifactu/blob/531c0e68c9307be23c970e7b6dfdd044a1ceb837/documentacio/04-casos-us/UC-078/05-receptor-aeat-pdf-uc087-2026-10-16.md).

**Operador propietari #944** (no s'ha modificat #852 ni la seva signatura HMAC):
- `InvoiceBeforePaymentProvinceInput.php` blob **c06ea78ba3d9269ff4889b1d742cccbc1f3d0b39**: rebutja província invisible/Cf i manté recompte Unicode en absència de mbstring.
- `InvoiceBeforePaymentFiscalConfirmation.php` blob **688275023643acfe3f191aaae71b54af56bd22a3**: guard de presència Unicode significatiu de dades fiscals obligatòries abans de consentiment. Regressions ampliades als mateixos runners #944, sense eliminar proves prèvies. [Dossier de propietari UC069/07](https://github.com/orgmeriemprismacat-del/verifactu/blob/0be5e981f6275db0b1b8f8702ff60bc7e6792447/documentacio/04-casos-us/UC-069/07-uc087-operador-unicode-2026-10-16.md).

## Evidència executada, estàtica i pendent

- **PASS PHP local aïllat:** mètode privat exacte `immutableRecipientIdentifier()` de #928, 2727 caràcters FNV32 **b2e32c9b** idèntic al publicat, sintaxi PASS i **11/11** casos amb `SifException` simulat, sense motor PDF ni BD.
- **PASS PHP local aïllat:** mètode `InvoiceBeforePaymentProvinceInput::normalize()` de #944, 745 caràcters FNV32 **6df00430** idèntic al publicat, sintaxi PASS i **15/15** casos amb `SifException` simulat.
- **Històric d'aquesta jornada amb SHA separats:** #942 guard **67/67** amb dobles de país i excepció; #942 regex presència **16/16**. No equiparar aquests PASS als runners d'altres branques o al HEAD de main.
- **Revisió estàtica:** entrada UC004 preserva context signat NIF/IDOtro i país; PDF compara receptor contra AEAT i conserva F2; 503 d'INTRANET i IDOtro OFF no s'han desactivat.
- **NO EXECUTAT:** unit complet #928 amb PDF sintètic, runner exacte en checkout complet, conjunt #944/#945/#880, XML/XSD/mapper del HEAD actual, SQL/locks/replay, HTTP TLS/HMAC, Redsys, document PDF real/QR òptic, SMTP, AEAT, DEV/PRE/PROD. Actions dels HEAD #928/#944 consultats no acreditaven runs positives; failure/steps=[] d'altres branches no prova regressió funcional.

## Classificació i tancament

- **Ja consolidat main:** infraestructura de registre/chain/cua, lector `InvoiceDocumentSnapshotRepository`, orquestració documental bàsica i HTTP 503 de les entrades UC004; això **no** implica la UC087 a main.
- **Adaptat/p pendent de promoció:** #942 guard/mapper/factory; #945 UI/nonce/preflight; #880 rectificatives; #928 renderer PDF; #944 declaració operador; #852 transport V2; #856 preflight multireceptor.
- **Substituït / no restaurable:** original i codi-drive com a fonts històriques de descàrrega/confirmació; la comparació de blobs es conserva als dossiers 02/05. No restaurar escriptures fiscals legacy ni mapar IDOtro des del país domicili.
- **Pendent de decisió/validació fiscal:** NIF/NIE/CIF substantiu, IDOtro 02–06 per jurisdicció, tipus 07, criteris legals de país/pagador/receptor i política multireceptor; no definir-los implícitament.
- **Pendent per integració** (sense autorització aquí): reconciliació selectiva de branques amb main i prova de tots els consumers en un mateix arbre, abans de qualsevol habilitació. Configuració, dades, proves externes ajornades i hosting en fase posterior.

**No hi ha merge, deploy, FTP, migracions, activacions ni secrets publicats.** Aquest dossier supera parcialment la descripció anterior de «receptor estranger UC004 sense captura» quant a **codi disponible en #944**, i la manca de control del destinatari en PDF quant a **codi de #928**. No supera els límits NO-GO generals.
