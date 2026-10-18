# UC-087 · Identificació del receptor fiscal (NIF/IDOtro)

> **REVISIÓ POSTMERGE PDF/QR I DESCÀRREGA (18/10/2026):** PDF amb QR fiscal incorporat, renderer, worker i custòdia **JA SÓN A `main` per [#1170](https://github.com/orgmeriemprismacat-del/verifactu/pull/1170)** (merge `de7a8ff15cbea7c6d6f43dcd07510baee3ba7f2b`). La fotografia «candidata no integrada» queda **SUPERADA PER #1170**; les rectificatives també són main per #1172 (`72f26c10384dd79ba25aebb4b1a819aaa8b26ae0`). La **descàrrega signada i lectura de custòdia segura** de #876, #921, #923 es prepara selectivament a `integration/uc087-uc078-document-download-secure-20261018`; [dossier canònic UC-078/13](../UC-078/13-integracio-custodia-descarga-2026-10-18.md). Fonts exactes, **34/34 controls estàtics** i **26/26 proves PHP pures amb blobs SHA exactes** executades localment amb autoload mínim; això no acredita la suite completa de checkout, HMAC/ACL HTTP ni hosting. **IDOtro OFF i 7×HTTP 503 UC069 preservats**, proves nadiues/QR òptic/HTTP/host ajornades; cap activació, FTP, DDL ni desplegament.


> **WEB/PAY CURS, GRUP I REGAL INTEGRATS A `main` (18/10/2026):** la [PR #1160](https://github.com/orgmeriemprismacat-del/verifactu/pull/1160), merge `f35fe72b16ed4fea7f6a94cd91a01baf1e0a17bc`, ja ha integrat els confirmadors WEB i la revalidació signada SIF selectivament de #945. La fotografia «candidata, no main» queda **SUPERADA PER #1160**. El **manifest de dependències WEB/PAY està també integrat a `main` per [#1166](https://github.com/orgmeriemprismacat-del/verifactu/pull/1166)**, merge `59ca8400f481ed4ab81b63da7b35fc209583ff14`, per promoció selectiva del propietari #976; [dossier 18](18-promocio-manifest-webpay-post-1160-2026-10-18.md). Quatre dependències de WEB incloses i col·lisió de destí eliminada; la fotografia «manifest en candidata» queda **SUPERADA PER #1166**.  PACK és #1006; PDF #928, rectificació #880, multireceptor #856. IDOtro OFF i 7×503 UC069 intactes; proves completes/entorns expressament ajornats. **NO-GO d'activació**, cap desplegament ni nova decisió fiscal.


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
| PDF/QR i custòdia fiscal, rectificatives | **Integrats a main per #1170 i #1172**; no equival a verificació funcional/deploy |
| Descàrrega segura PDF/QR | **Candidata #1175**: lectura #876, cua/meta #921 i ID/HMAC #923; encara NO MAIN |
| PACK i multireceptor | #1006 / #856 pendents; guard fail-closed |
| IDOtro, tipus 07, CP no-ES, cens NIF, N F1/1 CHARGE | **PENDENT VALIDACIÓ FISCAL / DECISIÓ**; IDOtro OFF per defecte |

## Documents revisats

- [18 · Manifest WEB/PAY i paritat post-#1160](18-promocio-manifest-webpay-post-1160-2026-10-18.md) — **integrada selectivament a main per #1166**, quatre dependències WEB i control de destins sense duplicats; E2E/hosting encara NO-GO.

- [16 · Integració selectiva de la frontera AEAT sobre UC069 a main](16-integracio-aeat-sobre-main-uc069-2026-10-18.md) — **implementació ara integrada per #1146** (fotografia de branca històrica SUPERADA quant al merge), blocs PHP, errors/recuperació i proves efectives.
- [13 · Nucli pur UC087 integrat per #1063](13-integracio-nucli-pur-2026-10-17.md) — història de la promoció inicial, **SUPERADA PARCIALMENT** la seva fotografia premerge.
- [Auditoria independent 17/10 i comparació amb codi-drive/original](2026-10-17-auditoria-independent-main-e61-ac355.md) — evidència històrica abans de #1125; **SUPERADA PARCIALMENT PER #1125** l'estat d'UC069 en branca.
- [Evidència local i estàtica de la candidata del 18/10](../../05-proves-i-evidencies/UC-087/2026-10-18-integracio-main-uc069-evidencia.json) — 51 PHP pures PASS, 4 lint i 16 controls estàtics; les suites de mapper/registre sobre checkout complet segueixen NO EXECUTADES.
- [Resultats locals exactes del tall històric 17/10](../../05-proves-i-evidencies/UC-087/2026-10-17-auditoria-main-vs-942-exact-blobs.json) — no és una execució del HEAD actual.
- [Decisió canònica vigent](../../../00-control/01-governanca/DEC-UC087-DADES-FACTURACIO-2026-10-16.md) i [registre de decisions](../../../00-control/01-governanca/registre-decisions.md).
- [Branca propietària de procedència #942](https://github.com/orgmeriemprismacat-del/verifactu/pull/942). Conservar els dossiers 00–15 de #942 com a antecedents **sense promoció documental en bloc**.

**#1146, #1160 i #1166 FUSIONADES a `main`: nucli fiscal SIF, confirmadors CURS/GRUP/REGAL i manifest WEB/PAY revisat.** L'únic sentit de «NO-GO» restant en aquest lot és operatiu/fiscal, no la disponibilitat d'aquests quatre fitxers de paquet. No s'ha fet desplegament, FTP, migració de BD, publicació de rutes ni activació de flags. La finalització del codi central i la validació d'entorn són estats independents.
