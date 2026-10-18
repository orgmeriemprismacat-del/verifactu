> **TALL VIGENT 19/10/2026 — ADMISSIÓ PACK COMPLETA I TIPAT SIF:** la [PR #1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099) consolida en branca sobre `main@2e896a69ed75921cf65d157b1264f8590341eec5`, **encara NO integrada**, els guards de [límit de 2.000 inscripcions, lectura MySQL completa, POST fiscal tipat i resposta SIF exacta](46-admissio-pack-tipus-cardinalitat-retorn-sif-2026-10-19.md). El manifest candidat declara **969 SIF / 124 WEB / 683 WEB-runtime / 84 PAY privades**, sense fitxers físics absents ni duplicats. **PASS executat PHP 8.4.24: 94/94 assercions** de dos runners purs i 4/4 lint amb hash Git idèntic; [evidència JSON](../../05-proves-i-evidencies/UC-015/2026-10-19-pack-scope-post-echo-reconciliacio.json). **NO EXECUTAT** en aquesta sessió el runner que carrega `PackPaymentGate` complet amb `mysqli` sintètic, la suite general PHP/Node ni cap MySQL/Redsys/AEAT/E2E. **SUPERADA PER aquest tall** la fotografia operativa anterior de 681/82 dependències i el tractament de respostes SIF malformades mitjançant casts. No se supera cap decisió fiscal; F-01 N F1 / 1 CHARGE continua absent i **UC-015 global NO-GO**. Cap merge, desplegament o activació.

> **TALL VIGENT 18/10/2026 · RECONCILIACIÓ ESTESA:** sobre `main@2e896a69ed75921cf65d157b1264f8590341eec5`, la [PR integradora #1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099) (OPEN/DRAFT, **no integrada**) reuneix, sense duplicats, l'alta comercial exacta PACK de #1138, el checkout/retorn PAY–SIF de #1006, el guard de cèntims del rebut de #1154, la recuperació d'enllaços gp2/V1 de #1161, el confirmador fiscal PACK de #945, i els controls compartits GRUP. La manifestació privada candidata declara **969 SIF / 124 WEB / 681 WEB-runtime / 82 PAY**; tots els fitxers declarats existeixen en l'arbre Git candidat, sense rutes duplicades, a la darrera verificació física. [Dossier vigent de consolidació](43-consolidacio-integral-pack-main-candidat-2026-10-18.md) · [confirmació fiscal de POST](44-pack-confirmacio-post-shape-2026-10-18.md) · [evidència estàtica](../../05-proves-i-evidencies/UC-015/2026-10-18-f01-gp2-owner-guards-no-db.json).
>
> **Correccions finals en branca:** #1099 conserva el consentiment fiscal per `IDPAG` amb revocació del nonce antic després d'una correcció autenticada fallida, rebutja imports derivats de percentatges arrodonits, i només genera intencions amb scope de PAY–SIF validat; #1161/integradora denega clau `keyEncriptar` absent, buida **o duplicada** amb HTTP 503, protegida per una prova sintètica i workflow sense MySQL. Els guards pures de [#1164](https://github.com/orgmeriemprismacat-del/verifactu/pull/1164) i [#1174](https://github.com/orgmeriemprismacat-del/verifactu/pull/1174) es copien byte-exactament a la candidata: [dossier F-01/UC088](45-contractes-purs-f01-uc088-2026-10-18.md). **SUPERADA PER aquesta actualització** la fotografia antiga de 961/124/674/78 i les afirmacions que falten aquests blobs *a la candidata*; **no** implica presència a `main`.
>
> **Proves executades en aquest tall:** 6/6 `php -l` sobre fitxers PHP exactes, hash Git verificat; **12.088/12.088 PASS natius** als quatre runners sense BD de l'alta PACK (44/44 cèntims, 10.000/10.000 propietats, 2.024/2.024 RID/RH1, 20/20 post-COMMIT amb SMTP fictici). També `php -l` del lector PAY exacte PASS, 8/8 en guard PHP aïllat de cardinalitat i **14/14 PASS executant el PHP exacte de l'endpoint amb dependències simulades** (no criptografia real/BD). **NO EXECUTAT** el runner complet de checkout, l'escriptura d'inscripcions MySQL, Redsys/SMTP real/PDF/QR/AEAT/E2E. GitHub Actions pot marcar `failure` amb `runner_id=0`, `steps=[]`; això és infraestructura sense execució de proves. **UC-015 global NO-GO:** `SharedReceiptWorkerBridge` segueix bloquejant explícitament el fiscal multireceptor, falta l'executor N F1 / 1 CHARGE i validació fiscal. No merge, desplegament, FTP, DDL, activació ni cobrament real.

> **UC-015/UC-016 · consolidació canònica PACK–GRUP sobre main (17/10/2026):** [dossier 35](35-consolidacio-selectiva-codi-pack-grup-main-2026-10-17.md). La candidata [#1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099) conserva les 81 fonts PACK de #1006 i els guards GRUP (146 rutes consolidades), més el manifest **961 SIF / 124 WEB / 674 WEB-runtime / 78 PAY privades**, sense perdre cap dependència del main de tall. **28/28 comprovacions estàtiques, 146/146 hashes Git i inventaris físics complets PASS**; **PHP/Node integrats, MySQL/Redsys/E2E NO EXECUTATS**. **SUPERADA PER aquest tall** qualsevol entrada anterior que indiqui que manca el manifest en la candidata; encara **NO a main**, NO-GO fiscal/producció.

> **Procedència immutable del PACK i paritat amb la candidata #1099 (17/10/2026):** [dossier 33 — cardinalitat de metadades, RID/RH1 i compatibilitat ID_PACK](33-pack-snapshot-cardinalitat-i-batch-rid-rh1-2026-10-17.md). El gate rebutja duplicació de `PACK_TOTAL` i dels altres camps comercials; no barreja matrícules de dos `RID/RH1`, preserva rebuts històrics sense aquest journal i accepta `PACK|00021` real de l'emissor canònic sense overflow. **29/29 + 17/17 PASS PHP 8.4 sobre fragments del codi**, **24/24 PASS estructural**; runner complet de fraccions encara **NO EXECUTAT**. La integradora #1099 ja inclou 4 paths SIF PACK al manifest EN BRANCA, però necessita els blobs recents de #1006 abans de qualsevol merge. **NO-GO**.

> **Pre-intent PACK, origen PAY i identitat de matrícules (17/10/2026):** [dossier 32 — admissió abans del gate i de l'intent SIF, IDPAG enter i matrícula única](32-admissio-pay-pre-intent-i-identitat-pack-2026-10-17.md). `PackPaymentGate::assertCanPrepare()` reutilitza el mateix guard Host/Origin/Fetch-Site que el retorn PAY, fins i tot amb confirmació fiscal OFF; rebutja arrays/imports i documents malformats, IDPAG amb overflow i inscripcions repetides. **19/19 controls estàtics de blobs Git PASS**; runners PHP nous/actualitzats **NO EXECUTATS en aquesta represa**. El SELECT preliminar de la pàgina compartida és anterior al gate i s'ha derivat a la propietària #1051. **#1006 en branca, NO-GO.**

> **Resultat terminal SIF PACK vs. factura real (17/10/2026):** [dossier 31 — `status`, `num_visible`, `fiscal_status` i `fiscal_documents`](31-coherencia-resultat-terminal-worker-fiscal-2026-10-17.md). Guard real de retorn coherent amb el productor fiscal canònic. **66/66 PASS PHP 8.4** sobre política i **23/23 PASS PHP 8.4** sobre productor→lector de blobs Git byte-idèntics; set regressions afegides al classificador complet **encara NO EXECUTADES**. Les fotografies 39/39 i 49/49 queden **SUPERADES PER 66/66** per aquest guard, sense superar el NO-GO de la UC global. #1006 DRAFT, cap merge/desplegament.

> **Privacitat dels errors de l'API interna PACK (17/10/2026):** [el retorn públic mai no filtra missatges de PHP/SQL/HMAC](30-errors-publics-status-pack-2026-10-17.md). El `catch` de `pack-status.php` normalitza codis públics, conserva els HTTP necessaris i només registra categoria/codi. **33/33 PASS** amb endpoint PHP/JsonResponse reals i fallada de servei després d'actor autenticat simulat, autenticador/DB simulats i canari; contraprova amb l'antic handler **FAIL esperat** (canari reflectit). Prova publicada a la mateixa PR #1006 i workflow; CI/MySQL/Redsys/hosting pendents, DRAFT/NO-GO.

> **Protecció ingress HTTP del status PACK (17/10/2026):** [endpoint intern HMAC amb límit de cos de 4 KiB](29-endpoint-pack-status-ingress-2026-10-17.md). Protecció 405/413 abans d'accedir a credencials, DB o cobrament. Prova HTTP de loopback **21/21 PASS** sobre blobs Git exactes, i 6/6 casos addicionals amb stub. No és el retorn autenticat complet ni E2E; flags OFF, DRAFT/NO-GO.

> **Consolidació documental i guard WEB–PAY–SIF (17/10/2026):** [dossier de reauditoria 25](25-reauditoria-junta-canonica-2026-10-17.md) i `web/tests/uc015_pack_canonical_seam_static_test.cjs` promocionats byte-idènticament (test) des de la PR #1079 a la candidata propietària #1006. **SUPERADA PER #1006** la PR d'auditoria separada, sense merge de la #1079 ni desplegament. 22/22 comprovacions estàtiques del `main@eedccad5` confirmades, però cap E2E de PACK. El workflow de #1006 incorpora el guard.

> **Retorn PACK i número fiscal immutable (17/10/2026):** [F1.NUM_VISIBLE verificat contra la factura real](28-retorn-pack-num-visible-sif-2026-10-17.md). El servei read-only compara també el número de cada F1 del worker amb `factura.NUM_VISIBLE`, sense convertir estats de cobrament/AEAT legítimament posteriors en falsos incidents. Reproducció prèvia de fals `CONFIRMED`, després **49/49 PASS PHP 8.4** en dades sintètiques amb blobs Git exactes. Les suites completes i l'E2E són **NO EXECUTATS**. #1006 continua DRAFT, sense merge ni GO fiscal/release.

> **Sincronització segura amb main (17/10/2026):** [reconciliació de 69 fitxers i còpies de seguretat de l'històric #1006](27-sync-selectiva-main-2026-10-17.md). Codi candidat reconciliat finalment sobre `main@eedccad53b4b5a67bbdd7dc786590c71ec746fcd`, **69 fitxers, 1 ahead/0 behind al tall**, sense solapaments de rutes ni merge. Aquesta comprovació d'integració de blobs **no** és E2E ni autoritza desplegament; #976/#1051/#856 continuen com a dependències. **NO-GO.**

> **Retorn PACK vs. resultat fiscal del worker (17/10/2026):** [conciliació de la projecció terminal i les assignacions SIF](26-retorn-pack-projeccio-fiscal-worker-2026-10-17.md). El lector read-only de #1006 només pot mostrar `CONFIRMED` quan els `fiscal_documents` i `invoice_allocations` persistits al resultat `PROCESSED` coincideixen amb el ledger, sense substituir el contracte dels rebuts històrics. La fotografia anterior de 39/39 PASS queda **SUPERADA PER 49/49 PASS** de la política fiscal immutable (dossier 28); suites combinades/MySQL/Redsys/E2E NO EXECUTADES. Quart path de release pendent del manifest propietari #976. **UC-015 PARCIAL / NO-GO.**

> **Addenda UC-087 (17/10/2026):** [UC-087 guard Unicode/XML del pagador PACK](22-uc087-guard-xml-pagador-pack-2026-10-17.md). Implementat i documentat **només en la PR propietària**; les proves focalitzades no acrediten el circuit complet ni el desplegament. Sense merge, activació d'IDOtro ni proves d'entorn.

# UC-015 — Comprar pack

**17/10/2026 — Pagador declarat i consentiment fiscal congelats (UC015-FROZEN-PAYER-01):** el retorn read-only de PACK verifica també el pagador original i l'evidència SHA dels lots contra la confirmació immutable SIF, reutilitzant `SharedReceiptCheckoutPayerResolver::fromFrozenIntent()`. Una substitució coherent de tots els propietaris no pot mostrar `CONFIRMED`; un consentiment incomplet és `REVIEW`, i els rebuts històrics sense confirmació conserven el camí anterior. [Dossier i resultats](24-retorn-pack-pagador-declarat-congelat-2026-10-17.md): **264/264 PASS locals**, no MySQL/Redsys/E2E ni GO.

**17/10/2026 — Coherència del pagador i propietari dels lots (UC015-RECEIPT-OWNER-SHAPE-01):** #1006 comprova `PAYER_TYPE/PAYER_REF`, `FUND_OWNER_TYPE/FUND_OWNER_REF`, `OWNERSHIP_BASIS/EVIDENCE_REF`, el pagador comú dels lots d'un mateix CHARGE i `UUID_MOVEMENT` no duplicat. `DIRECT` exigeix identitat de pagador/propietari; `THIRD_PARTY` i `ASSIGNMENT` exigeixen evidència. No confon el pagador amb el receptor fiscal. [Dossier i proves](23-retorn-pack-coherencia-pagador-propietari-2026-10-17.md): **247/247 PASS locals**, sense MySQL/Redsys/E2E real; release NO-GO.

**17/10/2026 — Procedència dels lots del rebut (UC015-RECEIPT-FUND-PROVENANCE-01):** el retorn PACK comprova que cada lot financer pertanyi a l'operació congelada, al DS_ORDER Redsys, a una línia/matrícula única i a l'evidència immutable de propietat PACK. Anomalies o duplicacions amb cèntims quadrats -> `REVIEW`. [Codi, regressions i límits](21-retorn-pack-procedencia-lots-fons-2026-10-17.md). **222/222 comprovacions locals PASS** en cinc runners exactes sense MySQL/Redsys real; UC global NO-GO.

**17/10/2026 — Identitat econòmica del CHARGE PACK:** el retorn PAY–SIF comprova `METODE=REDSYS`, `SOURCE_CHANNEL=REDSYS` i `PROVIDER_REF=DS_ORDER` abans d'exposar `CONFIRMED`, igual que el liquidador compartit. Regressions negatives per origen absent o aliè; cinc runners locals **204/204 PASS** sobre blobs exactes, sense MySQL/Redsys real. [Dossier, proves i límits](20-retorn-pack-contracte-origen-redsys-2026-10-17.md). No és un GO de release ni merge.

**17/10/2026 — Custòdia Redsys signada (UC015-SIGNED-CUSTODY-01):** el retorn PACK consulta el registre compartit `redsys_signed_callback_evidence`, només amb SELECT; discrepàncies, múltiples registres o `REVIEW_REQUIRED` impedeixen mostrar falsos `CONFIRMED` i donen `REVIEW`. [Dossier i regressions](19-retorn-pack-custodia-signada-2026-10-17.md). **191/191 comprovacions locals PASS** en cinc runners sense BD, no és E2E.

**17/10/2026 — Retorn PACK sense callback (UC015-PENDING-UTC-01):** el lector no torna `PENDING` per un intent `PROCESSING/PROCESSED` sense notificació, ni per una data UTC explícita impossible o caducada; qualsevol incoherència retorna `REVIEW`. [Auditoria, fitxers i proves](18-retorn-pack-intent-pending-utc-2026-10-17.md). Proves locals exactes en subconjunt sense BD: **180/180 comprovacions PASS** entre cinc runners; CI, MySQL/Redsys/E2E/hosting continuen NO EXECUTATS.

**17/10/2026 — Rebut PACK i matrícules congelades:** #1006 ara verifica que els lots pagats pertanyin a les inscripcions del snapshot SIF del mateix IDPAG/PACK; un lot extern ja no pot mostrar CONFIRMED. Regressió anterior reproduïda i **166/166 comprovacions locals sintètiques PASS** sobre runners exactes (no MySQL/Redsys). [Dossier i evidència](16-retorn-pack-readonly-sif-2026-10-16.md). Cap GO ni merge.

**17/10/2026 — Correcció de cursa del retorn PACK (#1006):** les respostes antigues d'una consulta PAY no poden sobreescriure el darrer estat SIF després d'una reconsulta o bfcache; regressió contra el codi anterior FAIL esperat i **30/30 PASS** al JavaScript corregit amb Node. [Detall i evidència](16-retorn-pack-readonly-sif-2026-10-16.md). Codi encara en PR DRAFT, sense GO d'entorn.

**Proves incrementals 17/10/2026:** 146/146 comprovacions PASS als cinc runners originals no-DB/Node sobre blobs Git exactes en un subconjunt aïllat (72 política, 25 servei, 18 browser, 15 release, 16 parser). [Evidència i límits](16-retorn-pack-readonly-sif-2026-10-16.md). No són MySQL/Redsys/E2E; CI sense runner (`steps=[]`) i UC global NO-GO.

**17/10/2026 · Fix de retorn PACK contra saldo contradictori:** #1006, commit `f3c9d9380337`. El lector PAY–SIF ara comprova `payment_transaction` per `DS_ORDER` fins i tot davant ERROR, cancel·lació o callback encara absent; la presència d'un moviment sense worker `PROCESSED` impedeix mostrar REJECTED/CANCELLED/PENDING i passa a REVIEW. [Dossier i proves](16-retorn-pack-readonly-sif-2026-10-16.md). Proves locals aïllades PASS 25+17 i lint 2; suites completes/MySQL/banc pendents. No és GO ni merge.

## Tall UC-015 — 17/10/2026 · PR #1006 DRAFT, sense merge

[Retorn PACK read-only, guard d'assignacions, matriu de fonts i límits de proves](16-retorn-pack-readonly-sif-2026-10-16.md) · [Evidència de proves natives dirigides](../../05-proves-i-evidencies/UC-015/2026-10-17-pack-allocation-type-guard-native.json).
La candidata #1006 reuneix les antigues #1003/#868 i la nova correcció `INVOICE_PAYMENT`, però no és main ni un entorn. `main@40a7c5cf` i el manifest del front #976 continuen sense els tres components SIF del nou endpoint PACK. NO-GO: executor fiscal multireceptor (#856/#778), conciliació de release, MySQL/Redsys/callback/SMTP/PDF/AEAT i proves d'entorn. Mantenim les fotografies històriques següents sense elevar-les a estat vigent.

## Revalidació del 14/10/2026 — consolidació parcial

[Auditoria nova, correcció del guard d'entorn i evidència executable](12-auditoria-consolidacio-guard-entorn-2026-10-14.md).
Tall de codi: `main@78e6878c15b86092f80fc294c69df74a97a77d6c`.
La #840 ja consta fusionada; #861, #856, #839, #838 i #841 continuen en branca al tall consultat.
No presentar les fraccions PACK com a funcionalitat globalment absent ni donar per integrats aquests altres fronts.

El lot corregeix `web/inc/PackPaymentGate.php` perquè els tres flags no habilitin fraccions fora de DEV/TEST.
Proves locals del guard: **108 comprovacions PASS**, lint **2/2 PASS**, regressió reproduïda contra el codi anterior.
No equival a HTTP real, MySQL, Redsys, SMTP, PDF/QR o AEAT ni a una autorització d'activació.
El canvi està en la branca que conté aquesta revalidació; la UC continua **parcial / NO-GO de desplegament**.

**SUPERADA PER** [aquesta revalidació](12-auditoria-consolidacio-guard-entorn-2026-10-14.md), només pel que fa als estats i rutes que s'hi han contrastat, la lectura dels pendents de 09–10/10 com si fossin una fotografia de `main` actual.
La regla general de factura única o de cobrament sempre íntegre queda subordinada a DEC-FRAC-2026-10-11-01..06 i DEC-INT-PACK-GRUP-2026-10-12-01.
Això no modifica la política d'alta pública, no acredita multireceptor i no revalida en bloc els UML antics.

## Històric del tall 09–10/10/2026 — conservat, no estat actual

> **Nota d'integració 10/10/2026:** document recuperat de la PR #392. L'estat i els SHA de codi descriuen el tall de revisió indicat, no una revalidació del desplegament ni dels canvis funcionals posteriors a `main`. No s'han executat proves MySQL/Redsys.\n\n> **Actualització 10/10/2026:** [PR #340 worker UC-003](https://github.com/orgmeriemprismacat-del/verifactu/pull/340) i [PR #413 consumidor/verificador UC-015](https://github.com/orgmeriemprismacat-del/verifactu/pull/413) substitueixen #216 com a candidates prioritàries de la ruta `DS_ORDER → queue → worker`. **No fusionar fins validar MySQL i preproducció.**


**Estat a 09/10/2026:** auditoria documental i estàtica **parcialment contrastada** sobre `main@a3f576f8cd0b`. **ACTUAL PRODUCCIÓ NO VERIFICADA**; codi a `main` ≠ desplegament. Cap autorització de cutover ni de desplegament.

## Documents d'aquest tall

1. [00 · Auditoria de represa](00-auditoria-represa-2026-10-09.md) — fonts, SHA, quatre estats, PR i decisions de fitxers.
2. [01 · Fitxa i traçabilitat](01-fitxa-tracabilitat-2026-10-09.md) — actors, pàgines PK-A01..PK-A10, A04b/A04c, dades, errors, proves i dependències.
3. [02 · UML ACTUAL desenvolupat / FINAL](02-uml-pagines-actual-final-2026-10-09.md) — 12 diagrames/fluxos per pàgina i acció; **sense render ni E2E verificat**.

Els originals de fitxa v1.18 i els UML previs segueixen **preservats** a `documentacio-pendent-validacio/06-fitxes-funcionals/uc-015.md` i `documentacio-pendent-validacio/07-uml-integrat/`; no els actualitzar ni considerar automàticament vigents.

## Enllaços de coordinació

- [#392 — PR documental original (conservada per traçabilitat)](https://github.com/orgmeriemprismacat-del/verifactu/pull/392)
- [#216 — tokens/pagaments i worker dirigit DS_ORDER (draft gran i divergent)](https://github.com/orgmeriemprismacat-del/verifactu/pull/216)
- [#271 — integració navegador gp2 PACK/GRUP (draft; cutover pendent)](https://github.com/orgmeriemprismacat-del/verifactu/pull/271)
- [#246 — staging comercial PACK integrat](https://github.com/orgmeriemprismacat-del/verifactu/pull/246)
- [#264 / #265 / #266 / #269 — hardening ja integrat](https://github.com/orgmeriemprismacat-del/verifactu/pull/269)

## Accions independents pendents

- Extreure sense divergència les funcionalitats no integrades de #216 **sense modificar a cegues** els workers Redsys compartits amb UC-003, UC-006 i UC-063.
- Resoldre amb negoci la política de TTL, fallback i reemissió per als enllaços històrics abans de posar #271 en producció.
- Executar PHP lint, tests selectius UC015 i MySQL en `sif_test*`, concurrència, Redsys E2E, evidència de cua→worker→factura/pagament/ledger/outbox→sync, notificació SMTP (UC-058).
- Revisar bit a bit paritat de desplegament `codi-drive/web-actual` i `pay-prisma-cat-canvis-verifactu` abans de trasllats justificats a `web/`.
- Consultar `main` recent i les PR actives **just abans** de qualsevol canvi o merge.

**NO-GO PRODUCCIÓ.** Els documents poden passar una revisió documental independent; la UC funcional continua sense certificació de producció.
## Estat consolidat de desenvolupament — 17/10/2026

**SUPERADA PER PR #1006** la separació històrica de les correccions en #1003 (sessions) i #868 (guard WEB de fraccions). Les dues PR s'han tancat sense merge després de copiar byte-idèntics els seus fitxers a #1006. Main de referència: 89859625f94629c56d83649cf7c62358a962f22d. #1006 continua DRAFT, no fusionada ni desplegada.
Guard #868: 108 proves PHP PASS al blob original; sessions #1003: 10+19 comprovacions PASS al seu tall. Són evidències de proves aïllades, no E2E. La nova capacitat de retorn PACK té tests offline; el manifest SIF propietat #976 encara no declara els tres paths del retorn.
**NO-GO de la UC general:** executor fiscal N-F1/1 CHARGE multireceptor i validació fiscal (#856/#778), coordinació GRUP (#1002/#976), MySQL8, Redsys, callback, SMTP/outbox, PDF/QR/AEAT i proves d'entorn. Cap merge, FTP, migració ni activació de flags.
