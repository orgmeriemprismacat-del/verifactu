# UC-030 — Anul·lar un registre improcedent

**Auditoria nova del 28/10/2026. Base: `ebc252d5fbe687741405b14262c1feddb821b272`.**

La decisió funcional UC-030 reutilitza la classificació/aprovació **UC-074** i
l'executor **UC-075**. Aquesta correspondència és expressa a
[DEC-UC074-TANCAMENT-CIRCUIT-COMU-2026-10-26-01, §2](../../../00-control/01-governanca/DEC-UC074-TANCAMENT-CIRCUIT-COMU-2026-10-26-01.md).
El circuit compartit ja és a `main`; no cal promoure el vell `anularFactura()`
ni crear un segon emissor.

**Estat del tall: implementació nominal integrada i regressions offline
executades; recuperació completa després d'un rebuig AEAT BLOQUEJADA per
DEP-UC030-01. UC-030 no es declara acabada.**

Seguiment publicat: [#1388 — recuperació i reconciliació documental](https://github.com/orgmeriemprismacat-del/verifactu/issues/1388).

- [Abast, SHA, regla vigent, recorregut, dades, errors i configuració posterior](01-auditoria-i-recorregut-2026-10-28.md).
- [Inventari de procedència per fitxer](02-procedencia-2026-10-28.json): 62 peces,
  52 ja consolidades, 7 adaptades i 3 substituïdes. Cap promoció necessària
  identificada en els counterparts revisats; això no és certificació funcional.
- [Dependència de recuperació, reproducció i propietat dels fronts](03-dependencies-2026-10-28.md).
- [PR i SHA revisats](04-fronts-2026-10-28.json).
- [Proves noves, logs, fonts exactes i límits](../../05-proves-i-evidencies/UC-030/2026-10-28/README.md).

## Canvi consolidat en aquest lot

Dos runners nous fan reproduïble el contracte UC-030 reutilitzant les proves
dels propietaris i el worker real. El mode `--require-recovery` és una
contraprova diagnòstica d'aquest tall, amb exit 1 esperat: una correcció queda
darrere d'un capçal rebutjat `DEAD_LETTER`. No acredita ni executa un procediment
d'alliberament. El mode normal comprova les garanties de seguretat i informa
explícitament del bloqueig.
Cap runner obre una BD ni envia a AEAT.

La documentació històrica UC-030 queda **SUPERADA PARCIALMENT PER aquest
dossier** quant a la fotografia d'implementació, les rutes i la persistència.
Es conserva íntegra com a procedència, sense promocionar-ne les llistes
genèriques de taules, PDF o notificacions com a requisits nous.

Els fitxers compartits de les PR UC-074/075/077/054 es preserven. Els defectes
que els afecten porten fitxer, prova, SHA i propietari a les dependències.
No s'ha fet merge, desplegament, FTP, migració ni activació de flags. La
validació d'entorn continua ajornada segons la decisió existent.
