# UC-117 — Promocions actives · WEB

**Estat del tall:** codi principal de UNIQUE/MEETING, preu, claim i snapshot **integrat a `main`** per [#1097](https://github.com/orgmeriemprismacat-del/verifactu/pull/1097); millora de preview personal `ACUM=1` i guard d'endpoints retirats **preparats en una candidata neta, sense merge**. Verificacions MySQL, navegador, pagament i entorn **pendents**. No declarada completada.

**REGALA/REGAL, UC-017/018 i cicle GIFT associat: APARCAT** per decisió expressa ja registrada al [registre canònic](../../../00-control/01-governanca/registre-decisions.md). Les branques que contenen GIFT, inclosa la [#1128](https://github.com/orgmeriemprismacat-del/verifactu/pull/1128), es conserven com a històric, **no són dependència ni candidata de fusió d'aquest tram**.

## Documents revisats per a aquest tram

- [27 · Consolidació de promocions actives, implementació, errors, SHA, proves i límits](27-consolidacio-promocions-actives-2026-10-17.md).
- [28 · UML complementari: use-case, seqüències, activitat, classes, estats i release](28-uml-promocions-actives-2026-10-17.md).
- [Evidència offline 17/10/2026](../../05-proves-i-evidencies/UC-117/2026-10-17-promocions-actives-offline.json).
- [03 · Protecció històrica de la consulta personal](03-privacitat-codi-personal-2026-10-16.md), **SUPERADA PARCIALMENT** en estat de main i tests, preservada per procedència.
- [UC-020d · Fitxa funcional vigent](../UC-020/uc-020d-fitxa-funcional-vigent-2026-10-17.md) i [UML del checkout integrat](../UC-020/uc-020d-uml-integrat-main-2026-10-17.md). No reimplementar aquests consumidors sota UC-117.

## Propietat i no-duplicació

- [#1091](https://github.com/orgmeriemprismacat-del/verifactu/pull/1091): font propietària de l'acceptació `ACUM=1` al **preview personal**. Codi i proves importats selectivament amb blobs Git exactes; l'antic dossier conserva evidència històrica però el seu estat de #1097 «en branca» queda **SUPERAT PARCIALMENT**.
- [#1106](https://github.com/orgmeriemprismacat-del/verifactu/pull/1106): font del guard de quatre endpoints promocionals antics, adaptat només al fixture sintètic sense GIFT.
- [#953](https://github.com/orgmeriemprismacat-del/verifactu/pull/953): helper MEETING idèntic al de `main`; no substituir l'endpoint actual per l'antic.
- [#1097](https://github.com/orgmeriemprismacat-del/verifactu/pull/1097): **fusionada**. Els fronts antics #1052/#978/#967 han de reconciliar deltes abans de qualsevol merge posterior; #963 manté propietat de la privadesa de `calcularPreu.php`.

## Gates pendents

Verificar MySQL amb dues connexions, la previsualització personal i MEETING en navegador/HTTP, el claim UNIQUE en concurrència i el càlcul amb `ACUM=0/1`, snapshots WEB/SIF i dependències del pagament. És una verificació **ajornada**, no una ordre de desplegar. Cap DDL, flag, FTP, merge ni escriptura fiscal llegat sense autorització.

**Font funcional:** la fitxa general V1.1 de `documentacio-pendent-validacio/06-fitxes-funcionals/uc-117.md` continua `STRUCTURED_DRAFT_NEEDS_CASE_REVIEW` en la seva ambició transversal; aquest README no l'ha promoguda ni implica que els cicles futurs no GIFT tinguin política aprovada.
