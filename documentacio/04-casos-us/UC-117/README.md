# UC-117 — Promocions actives · WEB

> **ESTAT CANÒNIC POSTMERGE · 17/10/2026:** [#1131](https://github.com/orgmeriemprismacat-del/verifactu/pull/1131) **MERGED** a `main` amb commit [`c7d65cc28fa4481cf4776028415af65e15f53b91`](https://github.com/orgmeriemprismacat-del/verifactu/commit/c7d65cc28fa4481cf4776028415af65e15f53b91). Verificació postmerge **8/8 blobs exactes PASS**. El codi principal UNIQUE/MEETING, preu, claim i snapshots ja s'havia integrat per [#1097](https://github.com/orgmeriemprismacat-del/verifactu/pull/1097); **la previsualització personal `ACUM=1` i el guard dels quatre endpoints retirats també estan ara INTEGRATS A MAIN**. El preview és informatiu: no valida compra, identitat completa ni fiscalitat. Verificacions MySQL, HTTP/navegador, concurrència, PAY/SIF i entorn **PENDENTS; sense desplegament acreditat ni activació de flags**. **UC-117 global no es declara VERIFICADA ni COMPLETADA.**

**REGALA/REGAL, UC-017/018 i cicle GIFT associat: APARCAT** per decisió expressa ja registrada al [registre canònic](../../../00-control/01-governanca/registre-decisions.md). Les branques que contenen GIFT, inclosa la [#1128](https://github.com/orgmeriemprismacat-del/verifactu/pull/1128), es conserven com a històric, **no són dependència ni candidata de fusió d'aquest tram**.

## Documents revisats per a aquest tram

- [27 · Consolidació de promocions actives, implementació, errors, SHA, proves i límits](27-consolidacio-promocions-actives-2026-10-17.md).
- [28 · UML complementari: use-case, seqüències, activitat, classes, estats i release](28-uml-promocions-actives-2026-10-17.md).
- [Evidència offline 17/10/2026](../../05-proves-i-evidencies/UC-117/2026-10-17-promocions-actives-offline.json).
- [03 · Protecció històrica de la consulta personal](03-privacitat-codi-personal-2026-10-16.md), **SUPERADA PARCIALMENT** en estat de main i tests, preservada per procedència.
- [UC-020d · Fitxa funcional vigent](../UC-020/uc-020d-fitxa-funcional-vigent-2026-10-17.md) i [UML del checkout integrat](../UC-020/uc-020d-uml-integrat-main-2026-10-17.md). No reimplementar aquests consumidors sota UC-117.

## Propietat i no-duplicació

- [#1131](https://github.com/orgmeriemprismacat-del/verifactu/pull/1131): **MERGED**, única PR que ha integrat el canvi UC-117 actiu de preview/guard. 8 fitxers contrastats, sense canvi a l'escriptor WEB ni al manifest PAY.
- [#1091](https://github.com/orgmeriemprismacat-del/verifactu/pull/1091): **CLOSED / NOT MERGED, SUPERADA FUNCIONALMENT PER #1131**. Exactament tres blobs del helper i dos tests PHP de preview han arribat a `main`. El dossier i l'evidència originals són històrics; el workflow `.github/workflows/uc117-personal-preview-acum.yml` **NO s'ha integrat**: cap CI executada ni acreditada, deute d'automatització diferit.
- [#1106](https://github.com/orgmeriemprismacat-del/verifactu/pull/1106): **CLOSED / NOT MERGED, SUPERADA PER #1131**. El guard de quatre rutes retirades és a `main` (adaptació única de fixture GIFT a no-GIFT), els 13 casos s'han conservat. El dossier 20 original és històric i queda substituït pel dossier 27.
- [#953](https://github.com/orgmeriemprismacat-del/verifactu/pull/953): **CLOSED / NOT MERGED, SUPERADA FUNCIONALMENT**. `MeetingPromotionPreview.php` és idèntic a `main` i l'endpoint actual `obtenirCodisPromo.php` és posterior i més robust. El test històric de 10 casos **NO s'ha importat literalment**: `main` té proves pròpies d'endpoint, horari Madrid, abast i claim `uc020d_meeting_*`. No presentar els 10 casos històrics com a nova execució postmerge.
- [#1097](https://github.com/orgmeriemprismacat-del/verifactu/pull/1097): **MERGED** i propietària dels guard de preu, claim UNIQUE i snapshots WEB/PAY/SIF; no duplicar-la. Els fronts antics #1052/#978/#967 han de reconciliar deltes abans de qualsevol merge posterior; #963 manté propietat de la privadesa de `calcularPreu.php`.

## Gates pendents

**PASS de consolidació Git:** 8/8 blobs de #1131 reconsultats a `main`; `web/ajax/enviarInscripcio.php`, endpoints personal/MEETING i `sif/config/pay-domain-deployment.json` preservats. **PASS històric offline de la PR sobre els mateixos blobs:** 31/31 helper personal, 13/13 endpoint amb connector sintètic, 1/1 UTC i 13/13 guard Node; no s'han reexecutat com a bateria completa postmerge. **NO EXECUTAT / AJORNAT:** CI, MySQL amb dues connexions, navegador/HTTP reals, claim concurrent, `ACUM=0/1`, snapshots WEB/SIF, pagament, SMTP, factura/PDF/QR/AEAT i E2E DEV/PRE. La verificació ajornada no és un nou GO; no desplegar, executar DDL, canviar flags, fer FTP ni noves fusions sense autorització independent.

**Font funcional:** la fitxa general V1.1 de `documentacio-pendent-validacio/06-fitxes-funcionals/uc-117.md` continua `STRUCTURED_DRAFT_NEEDS_CASE_REVIEW` en la seva ambició transversal; aquest README no l'ha promoguda ni implica que els cicles futurs no GIFT tinguin política aprovada.
