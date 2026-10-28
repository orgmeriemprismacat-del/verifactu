# UC-128 · Dades fiscals mínimes i verificació postal diferenciada

## Estat vigent · DESENVOLUPAMENT COMPLET del perímetre mínim fiscal

La [PR #1387](https://github.com/orgmeriemprismacat-del/verifactu/pull/1387)
està **fusionada a main**. SHA d'integració del codi:
[`e81663f6bbb10e00414387eda3bda74c0c562bf8`](https://github.com/orgmeriemprismacat-del/verifactu/commit/e81663f6bbb10e00414387eda3bda74c0c562bf8).
El tree `d3df038d4d4e7fd81e27fbd048d8154f8aacb7cd` coincideix exactament amb el HEAD autoritzat
`5b2cf1979d1b1b57a737e74da695b36e67934846`; el merge no introdueix diferències de fitxers respecte d'aquella candidata.

**DESENVOLUPAMENT COMPLET**, segons la revisió estàtica i
[DEC-GOV-UC-DEV-2026-10-16-01](../../../00-control/01-governanca/DEC-GOV-UC-DEV-2026-10-16-01.md),
per a la fase mínima de captura, confirmació, correcció, congelament i consum del
receptor fiscal a **CURS, GRUP, PACK, REGAL i PACK/GRUP separat per receptor**.
Les correccions de consentiment i les dependències revisades són al SHA indicat,
sense cap altra manca de codi essencial identificada dins d'aquest perímetre.
Les altres variants comercials i fiscals de les UC consumidores mantenen els seus
estats propis.

- **Documentat i implementat a main:** correccions compartides, GRUP/PACK de #1386,
  acceptació UC019 de CURS, proves preparades i governança consolidada.
- **Proves:** es conserven els resultats estàtics vinculats als blobs de la candidata.
  No s'han executat proves noves durant aquesta integració.
- **Proves natives i verificació d'entorn:** **NO EXECUTAT / AJORNAT** a
  [#1150](https://github.com/orgmeriemprismacat-del/verifactu/issues/1150).
- **Desplegament:** no. Tampoc s'han fet FTP, migracions, activacions de flags ni
  operacions reals de pagament, AEAT o SMTP.

[Autorització expressa de Meriem](../../../00-control/01-governanca/DEC-UC128-INTEGRACIO-2026-10-28-01.md)
· [Compleció i addenda d'integració](2026-10-28-complecio-implementacio.md).
La normalització postal avançada continua ajornada; no hi ha una nova política
internacional ni una autorització d'activació implícita.

**SUPERADA PARCIALMENT PER aquesta integració** la qualificació inferior
«candidata / pendent d'integració» de la preparació del 28/10. Es conserven els
SHA, motius i resultats anteriors com a històric. La integració selectiva de #1387
no declara fusionades en bloc les PR propietàries antigues.

## Històric de preparació de la candidata · 28/10/2026

**Main revisat:** `ebc252d5fbe687741405b14262c1feddb821b272`.
**Consolidació candidata:** [PR #1387](https://github.com/orgmeriemprismacat-del/verifactu/pull/1387), sense merge.
[Compleció de la implementació, procedència i estat per frontera](https://github.com/orgmeriemprismacat-del/verifactu/blob/audit/uc128-consent-recovery-20261028/documentacio/04-casos-us/UC-128/2026-10-28-complecio-implementacio.md).

La fase mínima confirma el receptor fiscal real abans de crear el nonce i de
congelar una intenció, amb dades editables, pagador separat, CSRF i abast
comprovats, i recuperació controlada. La normalització postal avançada continua
**AJORNADA EXPRESSAMENT**; no es dedueixen població o província ni s'aprova cap
nova política internacional.

| Tram | Codi comprovat i situació |
| --- | --- |
| CURS, GRUP i REGAL; contracte fiscal PAY → SIF | Integrats per #1160; límit del receptor de 120 caràcters Unicode també a main, preservat amb les millores posteriors |
| PACK: pantalla, sessió per IDPAG, CSRF i recuperació; retorn | Ja integrats per #1194 i #1202. No considerar-los absents perquè #1006 segueixi oberta |
| PACK/GRUP: pagament separat per receptor fiscal | Ja integrat per #1349; un receptor per pagament, sense recuperar la proposta retirada d'un cobrament amb receptors diferents |
| Correccions autenticades i recuperació del consentiment | Delta candidat #1387, amb aportacions en els fronts propietaris #945, #1006 i #1370; integració canònica pendent |
| Control offline del registre de decisions | Font propietària #1182; scripts revalidats, amb promoció selectiva a la candidata de consolidació |
| Hosting, configuració efectiva i flux real de pagament/documents | NO EXECUTAT / AJORNAT a #1150; no és codi absent ni autorització d'activació |

La [primera auditoria del 28/10](https://github.com/orgmeriemprismacat-del/verifactu/blob/11aa8c8d4873af73c5ee588b01356a23fe7a0ff9/documentacio/04-casos-us/UC-128/2026-10-28-auditoria-consolidacio-receptor.md)
fixa les fonts i els defectes originals. El dossier de compleció anterior
identifica els canvis que els resolen i els SHA candidats; cap PR oberta es
considera integrada només per existir.

**Desenvolupament canònic: PENDENT D'INTEGRACIÓ.**
La [DEC-GOV-UC-DEV-2026-10-16-01](../../../00-control/01-governanca/DEC-GOV-UC-DEV-2026-10-16-01.md)
requereix contrastar el codi i les dependències integrats a `main` per declarar
DESENVOLUPAMENT COMPLET. La implementació preparada en una candidata, les
proves i el desplegament són estats independents; les proves d'entorn ajornades
no constitueixen per si soles un bloqueig de desenvolupament. Aquest estat no
aprova merge, FTP, migracions, flags ni desplegament.

**Verificació d'aquest seguiment:** 20/20 proves Python del control de governança
PASS sobre els blobs exactes de #1182 i comprovació del registre real de main
PASS. Són comprovacions documentals offline. Els runners PHP de confirmació i
render s'adapten i es preparen per a la fase autoritzada; aquests PASS Python no
acrediten PHP, HTTP, MySQL, Redsys, AEAT, PDF/QR o SMTP.

**SUPERADES PARCIALMENT PER aquesta revalidació i el dossier de compleció** les
fotografies de 18–20/10 que descrivien PACK com a absent de main, ometien el
circuit integrat per receptor o barrejaven estat de desenvolupament amb proves
d'entorn. Es conserven els seus SHA, resultats i motius. Els enllaços d'aquells
dossiers apunten al seu commit històric exacte; no es promocionen en bloc com a
especificació vigent.

## Històric preservat · talls de 18–20/10/2026

> **RECONCILIACIÓ DE LA BRANCA #1182 (20/10/2026):** [07 · reconstruit selectivament sobre `main@0e2d556e` sense merge](https://github.com/orgmeriemprismacat-del/verifactu/blob/a257e2723440552191de29efacba5ab47d498191/documentacio/04-casos-us/UC-128/07-reconciliacio-selectiva-pr1182-main-0e2d-2026-10-20.md). **12 blobs** propis preservats, nou commit `90557d254a01489e34e38c316ef9114aeea391d0` amb un sol pare; **1 ahead / 0 behind** al tall; antic HEAD arxivat a `archive/uc128-pr1182-before-main-0e2d-20261020`. La #1099 conserva en el seu arbre dues còpies `CourseBillingConfirmation` de 150 Unicode, mentre el main nou és 120: **risc de regressió només si es promociona l'arbre obsolet**; [avís al propietari](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099#issuecomment-6283030131). Governança **20/20 PASS local**, proves natives/entorns ajornades. **PR #1182 DRAFT / NO-GO**, cap merge/desplegament/DDL/flags.



> **TALL POSTPROMOCIÓ DE MAIN (20/10/2026, SUPERADA PARCIALMENT LA NOTA INFERIOR):** [06 · revalidació Git de `main@0e2d556e`](https://github.com/orgmeriemprismacat-del/verifactu/blob/a257e2723440552191de29efacba5ab47d498191/documentacio/04-casos-us/UC-128/06-revalidacio-main-post-limits-2026-10-20.md). Les cinc peces PHP de CURS/GRUP/REGAL que limitaven el receptor fiscal a **120 Unicode** són ara **JA A MAIN** mitjançant [commit `0e2d556e`](https://github.com/orgmeriemprismacat-del/verifactu/commit/0e2d556e8c12c67d9f3e128f37069dbf1ea2de54), blobs exactes de la font #945; el pagador 150 no canvia. La fotografia «només a #945» de sota queda superada quant a aquests cinc blobs, **no** quant a proves, PACK, IDOtro o fiscalitat multireceptor. Hi ha dos nous tests 120 al main, **NO EXECUTATS en aquesta represa**. La governança pura #1182 segueix **20/20 PASS** amb els seus dos blobs nous. **No és GO de release**: altres fronts i proves d'entorn ajornades, sense merge/desplegament/flags en aquest xat.



> **ESTAT MÉS RECENT, 20/10/2026 · BRANCA #1182, NO MAIN:** [**05 — diff actual de 55 paths de #945, sis deltes fiscals i solapament Python**](https://github.com/orgmeriemprismacat-del/verifactu/blob/a257e2723440552191de29efacba5ab47d498191/documentacio/04-casos-us/UC-128/05-reconciliacio-owner-945-main-2026-10-20.md). `main@2e896a69ed75921cf65d157b1264f8590341eec5`; `#945@b015068327b19a1a1f7dab1ed946dbbddf67fcfc` **reconciliada amb main, 0 behind**, però encara DRAFT. La #945 **JA CODIFICA EN BRANCA** el límit AEAT `NombreRazon` de **120 Unicode** als confirmadors CURS/GRUP/REGAL i a la política SIF, preservant el pagador declarat de 150; **NO ESTÀ A MAIN**. PACK està al propietari #1006, amb reconciliació de main però sense merge; multireceptor #856/#1099 pendent. **SUPERADA PARCIALMENT** la fotografia de sota de 75 paths i de 120 encara per codificar: [04 · inventari 75 històric](https://github.com/orgmeriemprismacat-del/verifactu/blob/a257e2723440552191de29efacba5ab47d498191/documentacio/04-casos-us/UC-128/04-inventari-75-paths-pr945-main-2026-10-19.md); no esborrem cap antecedent. #1182 té **20/20 proves Python PASS sobre blobs Git exactes i `py_compile` PASS** ([evidència del 20/10](https://github.com/orgmeriemprismacat-del/verifactu/blob/a257e2723440552191de29efacba5ab47d498191/documentacio/05-proves-i-evidencies/UC-128/2026-10-20-reconciliacio-55-paths-i-python.json)), executades localment també el 20/10; cap PHP/Node/HTTP/BD/Redsys/AEAT/SMTP o E2E d'aquest tall, per ajornament. **NO-GO / IDOtro OFF / postal avançada AJORNADA / cap merge, deploy, FTP, DDL ni flags.**



> **CONTINUACIÓ AUDITADA (19/10/2026 · BRANCA #1182, NO MAIN):** [03 · fitxa i UML de codi ACTUAL versus postal FINAL ajornat](https://github.com/orgmeriemprismacat-del/verifactu/blob/a257e2723440552191de29efacba5ab47d498191/documentacio/04-casos-us/UC-128/03-fitxa-i-uml-canonics-2026-10-19.md) · [04 · classificació individual de **75** fitxers de #945](https://github.com/orgmeriemprismacat-del/verifactu/blob/a257e2723440552191de29efacba5ab47d498191/documentacio/04-casos-us/UC-128/04-inventari-75-paths-pr945-main-2026-10-19.md) · [evidència actual](https://github.com/orgmeriemprismacat-del/verifactu/blob/a257e2723440552191de29efacba5ab47d498191/documentacio/05-proves-i-evidencies/UC-128/2026-10-19-reauditoria-main-governanca.json). Dos scripts Python adaptats en #1182, **16/16 regressions locals PASS amb nous SHA verificats**; el recompte anterior de **12/12** es conserva com a tall històric **SUPERAT PARCIALMENT**, no com a proves PHP. **22/75 blobs ja main** i tres documents de governança revalidats; 44 fonts històriques no promocionades. Gap de **150 versus 120 caràcters Unicode** de receptor confirmat/AEAT atribuït als propietaris #945/#1179 (PACK #1006). **Cap canvi del runtime fiscal, merge, BD, desplegament o flag**; verificacions completes ajornades i UC global NO-GO.


> **REAUDITORIA INDEPENDENT (19/10/2026 · CANDIDATA NO MAIN):** [02 · recorregut, SHA, classificació codi-drive/original, promoció de governança i propietaris](https://github.com/orgmeriemprismacat-del/verifactu/blob/a257e2723440552191de29efacba5ab47d498191/documentacio/04-casos-us/UC-128/02-reauditoria-independent-main-2026-10-19.md). Reconsultat `main@2e896a69ed75921cf65d157b1264f8590341eec5`: CURS/GRUP/REGAL i manifest **ja main** per #1160/#1166; no es dupliquen. Dos scripts Python de control de decisions **promoguts literalment des de #945** amb CI de només governança i [evidència local 12/12 PASS](https://github.com/orgmeriemprismacat-del/verifactu/blob/a257e2723440552191de29efacba5ab47d498191/documentacio/05-proves-i-evidencies/UC-128/2026-10-19-reauditoria-main-governanca.json); això no implica cap PASS de les suites WEB/PAY/SIF ajornades. PACK encara depèn de #1006/#1099; F-01 multireceptor de #856; IDOtro OFF. **NO-GO**, sense merge, deploy, migracions ni flags.



> **ESTAT POSTMERGE (18/10/2026):** els confirmadors fiscals WEB/PAY de **CURS, GRUP i REGAL** i la revalidació SIF són **A MAIN per #1160**, merge `f35fe72b16ed4fea7f6a94cd91a01baf1e0a17bc`; la frase històrica «candidata, no main» queda **SUPERADA PER #1160**. #1146 ja havia integrat el nucli fiscal SIF i #1125 UC069, amb 7 rutes HTTP 503. El manifest de dependències WEB/PAY ja és **main per #1166** (merge `59ca8400f481ed4ab81b63da7b35fc209583ff14`), promoció selectiva de #976 sense fusionar GRUP; PACK segueix sota #1006. **IDOtro OFF · UC-128/087 NO-GO d'activació, proves natives i d'entorn ajornades.**

## Font funcional i tècnica

- [Decisió mínima expressament aprovada](../../../00-control/01-governanca/DEC-UC128-MINIM-2026-10-16-01.md) — les dades fiscals reals es confirmen abans del snapshot; no acoblar tot el desenvolupament a geonormalització postal avançada. IDOtro, CP estranger, NIF censal i tipus 07 no aprovats.
- [01 · Integració WEB/PAY → SIF de CURS/GRUP/REGAL](01-integracio-captura-web-pay-sif-2026-10-18.md) — **dossier d'integració històric de #1160, ara fusionada**, amb SHAs, entrada→SIF, errors 409/422, dependències i proves.
- [UC-087, nucli, confirmadors i manifest ja a main](../UC-087/README.md).
- [18 · Manifest WEB/PAY recuperat selectivament de #976](../UC-087/18-promocio-manifest-webpay-post-1160-2026-10-18.md) — no és desplegament ni certificat de paquet.
- [Font propietària #945](https://github.com/orgmeriemprismacat-del/verifactu/pull/945): conservar les fitxes històriques 01–21 i evidències de cada HEAD dins la seva PR. Aquest dossier **no** les promociona en bloc ni confon la seva anterior fotografia «#1067/#942 encara en branca» amb l'estat de main.
- [Verificacions postpujada del recorregut fiscal](https://github.com/orgmeriemprismacat-del/verifactu/issues/1150): proves reals expressament ajornades; no importar resultats de proves parcials d'altres commits.

## Estat per tram

| Tram | Estat |
| --- | --- |
| WEB/PAY confirmadors CURS/GRUP/REGAL, document/país, província ES, control CSRF tipat, Unicode, pagador separat i retorn d'error editable | **Integrat a main per #1160**; manifest **main per #1166**, paquet real encara NO VERIFICAT |
| Confirmació PACK i protecció estricta de la sessió | **DEPENDÈNCIA #1006**, no promocionada en aquest lot |
| Contracte signat SIF `CourseBillingConfirmationPolicy` | **Integrat a main per #1160**; revalida el receptor i el pagador |
| Emissió i registre fiscal central UC087 | **Main** via #1146; IDOtro OFF |
| UI/intranet UC069 | **Codi a main** via #1125, 7 rutes HTTP 503 |
| Dades reals/host/AEAT/Redsys/PDF/SMTP | **NO EXECUTAT / AJORNAT** |
| Geonormalització avançada, elegibilitat internacional i multireceptor | **PENDENT DECISIÓ / VALIDACIÓ FISCAL** |

**#1160 ja fusionada a main, sense desplegament, FTP, migració, canvi de dades o activació de flags.** La correcció del manifest ja és a **main per #1166**; la construcció del paquet, les proves completes i el hosting continuen **NO EXECUTATS / AJORNATS**.
