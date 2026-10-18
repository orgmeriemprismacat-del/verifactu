# UC-078 · Consolidació selectiva de la descàrrega segura PDF/QR (18/10/2026)

> **ESTAT: CODI EN BRANCA D'INTEGRACIÓ, NO PUBLICAT NI VERIFICAT A HOSTING.** Aquesta branca uneix els deltes executables de lectura privada **#876 (UC-007)**, metadades/queue **#921 (UC-055)** i ID HTTP/HMAC **#923 (UC-036)** sobre el PDF+QR immutable i la custòdia **ja integrats a main per #1170**. Es manté PDF amb QR incorporat com a únic lliurament fiscal aprovat al destinatari; **no** crear PNG QR independent, Facturae ni XML del destinatari. L'XML dels registres és només del transport AEAT. IDOtro continua OFF i els 7 bloquejos HTTP 503 d'UC069 no s'han tocat.

## SHA revisats, decisions i fonts

- **Base original de branca:** `main@4373d23079c819a4cda4d4c48468ed105eaf46a3`. Es va revalidar després d'un avenç de dotze commits documentals UC-116 que **no afecten** els paths d'aquest recorregut; recomprovar main de nou abans de fusionar.
- **Codi PDF/QR ja main:** #1170, merge `de7a8ff15cbea7c6d6f43dcd07510baee3ba7f2b`, darrera integració fiscal #1172 `72f26c10384dd79ba25aebb4b1a819aaa8b26ae0`. `InvoiceDocumentAccessService@b9d7641ffa1d684f978fcf8c7671eff0b80acba7` és **main**, no s'ha substituït.
- **#876 propietària:** HEAD `c66b915bb428015c4d911475480b60a45ce53aec`, `PrivateDocumentStore.php@b07c8d0b7fc45966d037a384d6ce37fbcb5f462d`. `intranet/ajax/alumnes/sifFactures.php@fa0a317449b1de00a159991e89f029825be6790e` **ja era idèntic a main**: no copiar.
- **#921 propietària:** HEAD `03bbf3122e70276e4798b37efebd0df125d1c842`, `DocumentRepository.php@adfc5aeb00cdbf411e92d5a3b4acccd6dad95928` i `DocumentJobRepository.php@315c94c9b6dca04d276b0fba1eebb4ef790d7052`.
- **#923 propietària:** HEAD `d410dc6acfb0e7b5f43a63c6c8313c5aa369bb3a`, `download.php@ac730efb4cac8f143ec8941ea09102f7fb6816a6` i classe nova `DocumentDownloadId.php@cf176e66eaf32766dbe02c658b9734b73e9cdc2e`. El seu manifest de branca **no** s'ha copiat perquè era anterior al codi WEB/PAY de #1166 i contenia menys fonts.
- **Decisió canònica aprovada:** `DEC-UC078-FORMATS-2026-10-16-01` a main. Custòdia privada immutable, hash SHA-256, PDF+QR del destinatari i recuperació de bytes originals; no re-render després d'error de lliurament. `AGENTS.md`, registre canònic i protocol de decisions consultats. No s'ha introduït cap decisió fiscal o de permisos nova.
- **Procés/entorn:** cap FTP, SQL/DDL, migració, secret, activació de flags, enviament AEAT/SMTP, cobrament o URL pública; `original/` i `codi-drive/` intactes.

## Delta funcional exacte integrat en candidata

| Entrada canònica | Abans a main | Promoguda exactament | Efecte |
| --- | --- | --- | --- |
| `sif/src/Service/PrivateDocumentStore.php` | `e63dc9b99e47132b35905ef5a51bb93eb1bac6f5` | `b07c8d0b7fc45966d037a384d6ce37fbcb5f462d` (#876) | Rebutja symlinks interns i ancestres lèxics abans/després de llegir, revalida realpath, mida i hash |
| `sif/src/Repository/DocumentRepository.php` | `c16b28fd85c56951eb2358056ba12d0fe7a6e446` | `adfc5aeb00cdbf411e92d5a3b4acccd6dad95928` (#921) | No admet bytes buits, ni `prepare/execute` fallit, ni ID de document inexistent |
| `sif/src/Repository/DocumentJobRepository.php` | `316e291ae705fe41d8e3e7f832182ef836c2d052` | `315c94c9b6dca04d276b0fba1eebb4ef790d7052` (#921) | Fail-closed de cua PDO, ID inserit i reutilització idempotent de job només si identitat/factura/tipus/versió coincideixen |
| `sif/public/api/documents/download.php` | `584c22ab6313b677feb7061a9becbbfc7903d2c7` | `ac730efb4cac8f143ec8941ea09102f7fb6816a6` (#923) | POST estricte, limita body a 128 KiB abans de config/SQL/HMAC i valida document_id sense coerció |
| `sif/src/Service/DocumentDownloadId.php` | **ABSENT** | `cf176e66eaf32766dbe02c658b9734b73e9cdc2e` (#923) | Només enter JSON o cadena decimal canònica positiva, màxim 2147483647, no floats, bool, 0, zeros inicials o notació científica |

**Promoció del manifest sense sobreescriure versions:** a `sif/config/pay-domain-deployment.json` s'ha afegit **només** `src/Service/DocumentDownloadId.php` a `sifFiles` sobre el manifest de main ja consolidat per #1166 (`cb9ebd762c54d9fe8ab5ed67f104870d9acdeff7`). Resultat `97af56ef41c3b03c002fc9d0aed8d137c8bb585b`, amb **964 SIF / 124 WEB / 676 WEB-runtime**, `public/api/documents/download.php` preservat i sense duplicats WEB ni eliminació de cap font. La PR #923 conté un manifest **més antic**: no copiar-la mai en bloc.

**Tests versionats amb blobs exactes de les propietàries:** També s'ha afegit un **runner conjunt pur no-DB** i un workflow PHP 8.2/8.4 `uc078-secure-document-download-composed-offline.yml` sobre els fitxers que ja són al checkout, sense crear un segon servei. #876 runner symlinks + workflow, #921 tres runners de metadades/cua + workflow, #923 tres runners PHP d'ID/HMAC/body i test Node de manifest + workflow. La suite genèrica UC-007 de lectura `run-uc007-read-boundary-no-db.php@586ffa9a9d4830f30b46414938bf9d0d25d2df8a` ja existia a main: no duplicada.

## Recorregut d'entrada a bytes i tractament dels errors

1. **Emissió immutable → job PDF:** SIF central `InvoiceService`/registres AEAT crea la factura i el job fiscal; `FiscalDocumentJobProcessor` de #1170 llegeix l'ALTA congelada, renderitza PDF amb QR, escriu en custòdia privada i desa SHA/ID/estat `READY`. Un error PDF no reemet una altra factura ni reassigna cap pagament.
2. **Cua/document:** `DocumentJobRepository::ensurePending` revalida idempotència amb mateixa factura, tipus i renderer, inclòs conflicte de clau concurrent. `DocumentRepository::registerDocument` exigeix bytes no buits, comprovació d'escriptura de metadades i ID positiu; `complete` conserva la barrera de lease/intent.
3. **Proxy INTRANET / petició SIF:** la consulta INTRANET existent passa per sessió/rol i client HMAC. El SIF `POST /api/documents/download.php` no admet GET; exigeix raw body acotat a 128 KiB abans de configurar BD, manté `InternalApiAuthenticator` amb cos original i anti-replay, classifica el JSON i aplica `DocumentDownloadId::fromJson`.
4. **Autorització i estat:** `InternalInvoiceScopeResolver` i `InvoiceDocumentAccessService` comproven factura, relacions i `ResolvedDocumentAuthorizationPolicy` abans de llegir. `CREATED` o estat d'error **no és** PDF descarregable; només `READY` o `ARCHIVED`, amb audit `DENIED/FAILED/ALLOWED`.
5. **Custòdia:** `PrivateDocumentStore::readVerified` exigeix ruta sota l'arrel privada, comprova els components `is_link` abans i després, mida positiva limitada, SHA-256 igual i `realpath` estable; retorna els mateixos bytes originals. No segueix symlinks interns encara que apuntin a bytes/hash vàlids.
6. **Resposta:** retorna adjunt amb MIME de tipus document i headers no-store/nosniff; per a l'abast aprovat el productor real és **PDF amb QR incorporat**. Els mapatges històrics de MIME XML/QR a la ruta NO acrediten productor ni autorització de Facturae/PNG separat.

**Errors i recuperació:** 405 per mètode, 413 per body massa gran, 422 per ID JSON malformat, 401/403 per HMAC/scope/alias, 404 per document absent, 409 per hash/path/idempotència inconsistent, 503 per custòdia/estat no disponible o fallada de metadades. Reintentar només quan s'hagin corregit autorització, fitxer o cua, sense sobreescriure factures congelades, PDFs custodiats, `DS_ORDER` ni registres fiscals. Els errors i estats es distingeixen; no s'infereix una descàrrega completada per `ALLOWED` a la BD.

## Proves, cobertura i límits

**En aquesta candidata:** comprovacions de font GitHub **27/27 controls estructurals PASS** sobre guards, ordre de validació, read path, APIs del repositori i manifest; aquest recompte **NO** és execució PHP ni HTTP. S'ha comparat la signatura de `registerDocument`, `ensurePending`, `complete` i `readVerified` amb els consumidors de #1170 a main sense modificar-los.

**Nova prova executable d'aquest lot, independent de la suite completa:** el runner versionat `sif/tests/run-uc078-download-composed-no-db.php@17fd51bd816f9130144784a169685635b61fa33a` s'ha reconstruït localment amb el **mateix Git blob** i les classes originals `SifException@666b776e`, `DocumentDownloadId@cf176e66`, `PrivateDocumentStore@b07c8d0b`. PHP **8.4.24 `-n`: 26/26 PASS, exit 0**, més **4/4 PHP lint PASS**. L'autoload del checkout privat s'ha substituït exclusivament per un autoload mínim local que carrega les tres classes exactes; per tant no és prova de la suite/checkout global. Inclou ID HTTP malformat (422), bytes/hash, symlinks interns/externs, arrel privada i fitxer buit/gran. Una segona prova independent local contra les mateixes classes obté **33/33 PASS**, però no és el runner versionat. [Evidència SHA i abast](../../05-proves-i-evidencies/UC-078/2026-10-18-integracio-lectura-segura-876-921-923.json).

**Evidència propietària històrica, no traslladada al HEAD conjunt:** #876 runner symlinks **17/17 PHP PASS** davant l'antic **11 PASS/6 FAIL** al seu SHA; #921 metadades sense DB amb casos `prepare/execute/lastInsertId` fallit; #923 27 casos purs d'ID i altres HMAC/body (executats al seu entorn/tall). Els seus resultats tenen SHAs/temps propis; no són PASS de la branca composta.

**PENDENT / NO EXECUTAT:** suite completa amb checkout coherent, unitàries PDO/CI real, MySQL8/concurrència, permisos efectius de `SIF_DOCUMENT_ROOT` i risc TOCTOU sota escriptura concurrent de directoris, HTTP/TLS/HMAC/antireplay/ACL real, prova de descarga de bytes sobre navegador, verificació QR òptica llegint el PDF final, AEAT, SMTP, DEV/PRE/PROD i crash del procés PDF #696 expressament ajornat. Un job Actions amb `steps=[]` és absència de traça de tests, **no** FAIL PHP acreditat. No activar `SIF_UC080_DOCUMENT_ENABLED`, ni flags fiscals o d'IDOtro.

## Dependències i sortida

- Els fronts #876, #921 i #923 són **fonts propietàries**, no s'han rebasejat o fusionat en bloc. #928 també conserva documentació històrica mentre el codi propi PDF/QR ja és main per #1170; #939/altres operacions INTRANET es consulten pel seu estat real.
- L'issue [#1150](https://github.com/orgmeriemprismacat-del/verifactu/issues/1150) continua com a seguiment de la verificació postpujada, no per reiniciar treball de codi ja promocionat.
- **Codi consolidat en candidata** i provable sense BD amb els runners originalment revisats. La fase d'entorn és independent de la integració. **UC-078/087 globals encara NO-GO d'activació** fins a portes operatives i decisions fiscals pendents.
