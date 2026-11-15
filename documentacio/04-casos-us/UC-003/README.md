> **Incidència PAY-DEV 09/11/2026 — rellotge de la cua Redsys:** auditats una notificació bancària validada i un job QUEUED/0, amb una hora de desfasament MySQL/UTC. [Auditoria i runbook de recuperació](24-incidencia-cua-redsys-rellotge-2026-11-09.md). Correcció preparada en branca; execució real del cron/worker i liquidació/factura encara no verificades. No implica GO ni desplegament.

# UC-003 — Processar cobrament Redsys asíncron

> **VISTA DOCUMENTAL ACTUAL · 29/10/2026 (branca documental pendent d'integració).** Baseline `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. Per a la descripció del codi actual, llegir [24 — auditoria funcional, tècnica, inventari, PR i traçabilitat](24-auditoria-documental-i-tracabilitat-2026-10-29.md), [25 — UML Mermaid actual](25-uml-vigent-2026-10-29.md) i [26 — normativa SIF, contractes, proves i evidències](26-fiscal-proves-i-evidencies-2026-10-29.md), [27 — contracte runtime, estats i recuperació](27-contracte-runtime-estats-i-recuperacio-2026-10-29.md) i [28 — pla de QA segur i conciliació SELECT-only](28-pla-acceptacio-i-evidencia-reproduible-2026-10-29.md) i [29 — reconciliació documental #211/#156](29-reconciliacio-documental-pr211-pr156-2026-10-29.md), més [30 — matriu individual H01–H32 dels oracles històrics i tests actuals](30-matriu-32-oracles-historics-vs-main-2026-10-29.md). Els documents 00–03 reflecteixen main del 09/10 i **no s'han de citar com a estat executable vigent**. El [23 — postmerge 18/10](23-consolidacio-postmerge-2026-10-18.md) continua essent un tall històric útil, no una recertificació del SHA 29/10. **La documentació revisada no acredita E2E, BD/host, declaració SIF subscrita ni desplegament; l'esborrany global 1.0.0 existeix a `documentacio-pendent-validacio/` i continua NO SUBSCRIT; #1135 i #368 resten obertes.**

## Estat canònic posterior a les correccions — 18/10/2026

**SHA de contrast de codi:** `main@2d96380637cbbe4161d45033ea33ce8bbbc0ec27`, després de les fusions [#1112](https://github.com/orgmeriemprismacat-del/verifactu/pull/1112) i [#1043](https://github.com/orgmeriemprismacat-del/verifactu/pull/1043). **Nucli asíncron compartit UC-003: desenvolupament integrat** per al recorregut revisat, sense mancances **pròpies** de codi conegudes en aquest tall. **UC-003: NO-GO d'entorn / E2E, no es declara tot el circuit comercial validat o desplegat.**

Integrat a `main`: ingestió signada i deduplicació, cua/fencing, `DS_ORDER` exacte al repositori de notificacions, worker amb terminal coherent i protecció davant `RELEASE_LOCK` fallit abans/després de `PROCESSED`. Recorregut i dependències: [23 — consolidació postmerge](23-consolidacio-postmerge-2026-10-18.md), [21 — lock/recuperació](21-postterminal-lock-i-revalidacio-main-2026-10-17.md) i [22 — DS_ORDER exacte](22-notificacio-ds-order-exacte-auditoria-2026-10-17.md).

**Evidència prèvia atribuïble als mateixos blobs**: #1043 té 10 PASS / 0 FAIL del runner postterminal; #1112, 11 PASS / 0 FAIL i 2 lint PASS del contrast de notificacions. **En aquest canvi documental NO s'han executat novament PHP, MySQL, Redsys, CI ni E2E**: aquestes xifres són de les PR fonts i no un nou gate verd. L'inventari estàtic del manifest a `main@2d96380637cbbe4161d45033ea33ce8bbbc0ec27` mostra **23/23 paths del nucli i 2/2 de projecció declarats**, cap duplicat; no acredita el paquet construït.

**Altres fronts no absorbits:** #968 (receptor anòmal UC-051), #976 (manifest/GRUP/CLI), #1042 (preflight UC-052), #946 (projecció WEB) i #856 (multireceptor PACK) conserven el seu estat propi. El REGAL segueix aparcat. Proves amb dues connexions MySQL, sandbox Redsys, recuperació postcommit, PDF/AEAT/SMTP, hosting/cron i PRE es mantenen **ajornades**, sense DDL, flags ni desplegament.

**SUPERADA PER aquesta actualització**, únicament quant a l'estat de codi ja fusionat, la qualificació «encara només en branca» dels dossiers 16/18/19/20/21/22 escrits abans dels merges. Els textos de cada tall queden intactes a continuació com a evidència històrica.

## Revalidació consolidada 15/10/2026

[Auditoria i consolidació](auditoria-consolidacio-2026-10-14.md) · [evidència CLI](evidencia-cli-2026-10-14.json).

Base actual de consolidació: `main@d3a7f647770f2b9995502af99eb3f537f4d0399d`, que ja integra selectivament #898 (journal signat, lock per DS_ORDER, re-check del claim abans d'efectes i guards del worker). **UC-003 continua PARCIAL i sense GO PRE/PROD.**

El delta propi d'aquest dossier corregeix exclusivament la frontera del CLI i el seu comptatge terminal: opcions desconegudes/duplicades fallen abans de config/BD, i només un resultat coherent `ok=true + uuid_factura + uuid_payment` compta com a processat. No duplica `RedsysCallbackWorker`, callback, queue repository ni custòdia de #898.

Les proves de concurrència i recuperació postcommit **ja existeixen al main actual**: `RedsysIngressRecoveryTest` cobreix worker obsolet/reaper amb lock, i `ReviewedCourseReceiptSettlementTest::testFailureAfterCommitRecoversWithPersistedReceipt` cobreix retry després del commit sense segona F1/CHARGE. En aquesta represa s'han revisat estàticament, però **no s'han reexecutat amb MySQL**.

**SUPERADA PER aquesta revalidació**, només per als punts contrastats: les lectures antigues que presentaven fencing/resultat terminal/pre-effect claim guard com a absents. Es conserva íntegrament l'antecedent del 09/10 a continuació.

## Antecedent del 09/10/2026 — conservat

Reconciliació documental **del 09/10/2026**, creada sobre `main` a `eda2f15fb6dc3bef8a3d78313e5f86b4d905e660`. No certifica producció ni acceptació final.

- [00 — Fitxa funcional, quatre estats i problemes](00-fitxa-funcional-quatre-estats.md)
- [01 — Fonts, inventari, diferències i traçabilitat](01-inventari-tra%C3%A7abilitat-i-reorganitzacio.md)
- [02 — UML ACTUAL (main) / DESENVOLUPAT / FINAL](02-uml-contrastats.md)
- [03 — Proves, evidències, dependències i condicions de merge](03-proves-riscos-i-gates.md)

**Fonts recuperades, no duplicades:** [PR #211](https://github.com/orgmeriemprismacat-del/verifactu/pull/211) (paquet 08/10), [#209](https://github.com/orgmeriemprismacat-del/verifactu/pull/209), [#156](https://github.com/orgmeriemprismacat-del/verifactu/pull/156) i [#267](https://github.com/orgmeriemprismacat-del/verifactu/pull/267) (fencing+DS_ORDER). La documentació històrica es conserva a `documentacio-pendent-validacio/` i la de #211 roman en la seva branca, sense qualificar-la de vigent a `main`.

**Decisions de preservació:** `original/` immutable; `sif/` no es copia ni mou; `codi-drive/` es manté com a evidència de procedència. Aquest PR és exclusivament documental i està destinat a revisió de Codex i els xats UC paral·lels.

**Nota de rutes:** el text base de la petició diu `documentacio/04-casos-us/UC-001/` a l'apartat de diagrames; s'interpreta com un error material, perquè aquesta auditoria correspon inequívocament a UC-003. S'ha usat `UC-003/` per no contaminar UC-001.
