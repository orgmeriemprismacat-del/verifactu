# UC-087 · Identificació del receptor fiscal (NIF/IDOtro)

> **CORRECCIÓ ACOTADA EN BRANCA · 18/10/2026 (NO MAIN):** `InvoicePayloadValidator.php@2cc4823` executa abans de la transacció la regla compartida amb `FiscalSnapshotFactory.php@ca406c3` per rebutjar `billing.id_type` no canònic, espais perifèrics IDOtro 02–06 dades postals incompletes/Unicode XML invàlid i un receptor `NombreRazon` que superi els 120 caràcters Unicode d'AEAT. Freeze i registre protegeixen també els snapshots directes abans dels INSERT fiscals i del seu `previous(PDO)`; no implica absència de tots els SELECT/locks en altres errors. `run-uc087-issuance-boundaries-no-db.php@4265dfc` conté **50 rebutjos esperats + 5 controls positius NO EXECUTATS**, inclosos 14 casos que passen pel `InvoiceService::issueInvoice` real amb un PDO tripwire. Inspeccions estàtiques dels successius lots **16/16 + 12/12 + 14/14 + 13/13 PASS**; PHP, E2E, rollback i entorn **NO EXECUTATS/AJORNATS**. IDOtro OFF i cap política fiscal nova. [Dossier 19](19-auditoria-recorregut-main-2026-10-18.md) · [evidència JSON](../../05-proves-i-evidencies/UC-087/2026-10-18-reauditoria-main-independent.json). **Aquesta correcció és codi en #1179, no està integrada ni desplegada.** **La pantalla/política signada encara admet fins a 150 caràcters; cal coordinar la limitació preventiva amb #945 i PACK #1006 abans de Redsys, sense tocar el pagador declarat.**


> **REAUDITORIA INDEPENDENT `main@2e896a6` (18/10/2026):** [fitxa funcional i UML UC087/20 revalidats](20-fitxa-funcional-uml-revalidats-main-2026-10-18.md) · [dossier 19 de recorregut, inventari `original`/`codi-drive` i defecte PACK propietari #1006](19-auditoria-recorregut-main-2026-10-18.md) · [evidència 20 PASS / 5 FAIL **ESTÀTICS**](../../05-proves-i-evidencies/UC-087/2026-10-18-reauditoria-main-independent.json). Els cinc FAIL documenten tres defectes de la pàgina PACK (presentació/transport `id_type`/`id_country` i recuperació 422) i dues mancances de la sessió PACK a `main` (ordre CSRF/validació i revocació de nonce) que la branca #1006 ja corregeix, però no ha integrat; **no** són proves PHP executades. El nucli SIF i WEB CURS/GRUP/REGAL/PDF/rectificació segueixen integrats a `main`; no duplicar el front #1006. IDOtro OFF, 7 HTTP 503, fiscalitat i validacions d'entorn encara NO-GO. Aquest tall **SUPERADA PARCIALMENT** només les fotografies històriques de codi no integrat, sense substituir les evidències originals.


> **DOCUMENTS FISCALS POSTMERGE (18/10/2026 · VIGENT):** el **PDF fiscal amb QR i custòdia immutable és MAIN per [#1170](https://github.com/orgmeriemprismacat-del/verifactu/pull/1170)**, la **rectificació amb identificació original és MAIN per [#1172](https://github.com/orgmeriemprismacat-del/verifactu/pull/1172)** i la **lectura privada, metadades/document_job i descàrrega HMAC de PDF és MAIN per [#1177](https://github.com/orgmeriemprismacat-del/verifactu/pull/1177)** (merge `1a584036647f73aec9477973264df85e5ef63125`). La fotografia anterior de #928/#880/#876/#921/#923 només en branques queda **SUPERADA PER #1170/#1172/#1177** quant als deltes integrats, no als resultats de tests. [Dossier UC078/13](../UC-078/13-integracio-descarrega-segura-2026-10-18.md); **31/31 controls ESTÀTICS PASS** de la frontera de descàrrega, però MySQL/HMAC/ACL/hosting, PDF final òptic i crashes segueixen **NO EXECUTATS / AJORNATS**. IDOtro OFF, 7 HTTP 503 UC069 i **NO-GO de desplegament**.


> **WEB/PAY CURS, GRUP I REGAL INTEGRATS A `main` (18/10/2026):** la [PR #1160](https://github.com/orgmeriemprismacat-del/verifactu/pull/1160), merge `f35fe72b16ed4fea7f6a94cd91a01baf1e0a17bc`, ja ha integrat els confirmadors WEB i la revalidació signada SIF selectivament de #945. La fotografia «candidata, no main» queda **SUPERADA PER #1160**. El **manifest de dependències WEB/PAY està també integrat a `main` per [#1166](https://github.com/orgmeriemprismacat-del/verifactu/pull/1166)**, merge `59ca8400f481ed4ab81b63da7b35fc209583ff14`, per promoció selectiva del propietari #976; [dossier 18](18-promocio-manifest-webpay-post-1160-2026-10-18.md). Quatre dependències de WEB incloses i col·lisió de destí eliminada; la fotografia «manifest en candidata» queda **SUPERADA PER #1166**.  PACK és #1006; PDF/QR de #928 **ja main per #1170**, rectificació de #880 **ja main per #1172**, descàrrega privada de #876/#921/#923 **ja main per #1177**; multireceptor #856 pendent. IDOtro OFF i 7×503 UC069 intactes; proves completes/entorns expressament ajornats. **NO-GO d'activació**, cap desplegament ni nova decisió fiscal.


> **ESTAT CANÒNIC POSTMERGE · 18/10/2026:** el **CODI SIF CENTRAL** d'UC-087 (mapper AEAT NIF/IDOtro, guard XML/Unicode, validador, congelació i registre pre-PDO) està **INTEGRAT A `main` per la PR #1146**, merge [`f6bb6fc926494f4ce4bb77bff9c37a749f186116`](https://github.com/orgmeriemprismacat-del/verifactu/commit/f6bb6fc926494f4ce4bb77bff9c37a749f186116). Els controls es mantenen **fail-closed**, IDOtro OFF i 7 rutes UC069 amb HTTP 503. Les proves nadiues completes i l'entorn estan **NO EXECUTATS / AJORNATS**; **UC-087 global PARCIAL / NO-GO d'activació**.
>
> **Canvi important:** UC-069 ja és **main** per #1125 (merge `569ab4a566a066a446ffef265636c451f74da4ee`), preservant 7 rutes HTTP 503. Les referències de dossiers històrics a UC069 només en #1067/#1073/#1083 estan **SUPERADES PER #1125** quant a integració, no a verificació ni activació. Nucli pur i decisions són a **main** per #1063/#1065; els guards centrals finalment **a main per #1146**. La branca font #942 està **TANCADA SENSE MERGE / SUPERADA PER #1063 + #1146**, sense perdre l'històric.

## Estat i fonts

| Tram | Estat |
| --- | --- |
| Decisió funcional de dades fiscals i país ES per defecte | **Acordada parcialment** a `DEC-UC087-DADES-FACTURACIO-2026-10-16-01` |
| Tipus d'identificació i catàleg XSD purs | **Integrats a main** (#1063) |
| `FiscalMapper`, `InvoicePayloadValidator`, `FiscalSnapshotFactory`, `RegistrationSnapshot`, XML Cf | **Integrats a `main` per #1146**; IDOtro OFF, sense proves d'entorn ni autorització d'activació |
| WEB/PAY confirmadors `id_type/id_country` i recuperació CURS/GRUP/REGAL | **Main per #1160**; #945 continua font propietària de deltes no promocionats; PACK sota #1006 |
| Manifest WEB/PAY i quatre dependències fiscals WEB | **Main per #1166**; paritat de llista de fitxers, no paquet de hosting validat |
| INTRANET UC004-V2 HMAC/consentiment | Codi **main** per #1125, entrades **503**, proves ajornades #1134 |
| PDF/QR i custòdia / rectificatives amb original / descàrrega segura | **Integrats a main per #1170 / #1172 / #1177**, proves natives i d'entorn pendents |
| PACK i multireceptor | **#1006 / #856** pendents i independents, sense obrir IDOtro |
| IDOtro, tipus 07, CP no-ES, cens NIF, N F1/1 CHARGE | **PENDENT VALIDACIÓ FISCAL / DECISIÓ**; IDOtro OFF per defecte |

## Documents revisats

- [UC-078/13 · Lectura privada, metadades i descàrrega signada](../UC-078/13-integracio-descarrega-segura-2026-10-18.md) — **main per #1177**, 31 controls estàtics; proves de l'entorn ajornades.

- [18 · Manifest WEB/PAY i paritat post-#1160](18-promocio-manifest-webpay-post-1160-2026-10-18.md) — **integrada selectivament a main per #1166**, quatre dependències WEB i control de destins sense duplicats; E2E/hosting encara NO-GO.

- [16 · Integració selectiva de la frontera AEAT sobre UC069 a main](16-integracio-aeat-sobre-main-uc069-2026-10-18.md) — **implementació ara integrada per #1146** (fotografia de branca històrica SUPERADA quant al merge), blocs PHP, errors/recuperació i proves efectives.
- [13 · Nucli pur UC087 integrat per #1063](13-integracio-nucli-pur-2026-10-17.md) — història de la promoció inicial, **SUPERADA PARCIALMENT** la seva fotografia premerge.
- [Auditoria independent 17/10 i comparació amb codi-drive/original](2026-10-17-auditoria-independent-main-e61-ac355.md) — evidència històrica abans de #1125; **SUPERADA PARCIALMENT PER #1125** l'estat d'UC069 en branca.
- [Evidència local i estàtica de la candidata del 18/10](../../05-proves-i-evidencies/UC-087/2026-10-18-integracio-main-uc069-evidencia.json) — 51 PHP pures PASS, 4 lint i 16 controls estàtics; les suites de mapper/registre sobre checkout complet segueixen NO EXECUTADES.
- [Resultats locals exactes del tall històric 17/10](../../05-proves-i-evidencies/UC-087/2026-10-17-auditoria-main-vs-942-exact-blobs.json) — no és una execució del HEAD actual.
- [Decisió canònica vigent](../../../00-control/01-governanca/DEC-UC087-DADES-FACTURACIO-2026-10-16.md) i [registre de decisions](../../../00-control/01-governanca/registre-decisions.md).
- [Branca propietària de procedència #942](https://github.com/orgmeriemprismacat-del/verifactu/pull/942). Conservar els dossiers 00–15 de #942 com a antecedents **sense promoció documental en bloc**.

**#1146, #1160, #1166, #1170, #1172 i #1177 FUSIONADES a `main`: nucli SIF, WEB/PAY, manifest, PDF/QR, rectificació i lectura segura.** L'únic sentit de «NO-GO» restant en aquest lot és operatiu/fiscal, no la disponibilitat d'aquests quatre fitxers de paquet. No s'ha fet desplegament, FTP, migració de BD, publicació de rutes ni activació de flags. La finalització del codi central i la validació d'entorn són estats independents.
