# UC-030 — Anul·lar un registre improcedent

**Lliurament vigent:** [descoberta operativa i revalidació dels fronts](06-descoberta-i-revalidacio-fronts-2026-10-28.md).
La pantalla localitza les referències sense SQL manual. La implementació pròpia
està completa i provada en candidata; **el desenvolupament canònic continua
pendent de consolidació**. La composició amb els selectors de les noves branques
UC031/077/054 té un FAIL reproduït, documentat als propietaris.

**Auditoria nova del 28/10/2026. Base: `ebc252d5fbe687741405b14262c1feddb821b272`.**

La decisió funcional UC-030 reutilitza la classificació/aprovació **UC-074** i
l'executor **UC-075**. Aquesta correspondència és expressa a
[DEC-UC074-TANCAMENT-CIRCUIT-COMU-2026-10-26-01, §2](../../../00-control/01-governanca/DEC-UC074-TANCAMENT-CIRCUIT-COMU-2026-10-26-01.md).
El circuit compartit ja és a `main`; no cal promoure el vell `anularFactura()`
ni crear un segon emissor.

**Estat de la candidata #1391: IMPLEMENTAT I PROVAT LOCALMENT.**
La certificació DESENVOLUPAMENT COMPLET requereix les dependències integrades a
main segons DEC-GOV-UC-DEV-2026-10-16-01. La qualificació anterior de completitud
en candidata queda SUPERADA PER aquesta distinció i el dossier 06.
El circuit nominal continua integrat a main; la continuació explícita després
d'un rebuig està implementada i provada en aquesta branca, amb gates OFF.
El contracte tècnic de continuació és una proposta pendent de ratificació
operativa: no s'ha integrat a main, activat, desplegat ni verificat a l'entorn.

La fotografia inicial de manca de recuperació queda **SUPERADA PARCIALMENT PER
[la continuació revisada i la matriu de tancament](05-continuacio-revisada-2026-10-28.md)**
per a aquesta candidata. Els resultats històrics es conserven amb el seu SHA.

Seguiment publicat: [#1388 — recuperació i reconciliació documental](https://github.com/orgmeriemprismacat-del/verifactu/issues/1388).

- [Abast, SHA, regla vigent, recorregut, dades, errors i configuració posterior](01-auditoria-i-recorregut-2026-10-28.md).
- [Inventari de procedència per fitxer](02-procedencia-2026-10-28.json): 62 peces,
  52 ja consolidades, 7 adaptades i 3 substituïdes. Cap promoció necessària
  identificada en els counterparts revisats; això no és certificació funcional.
- [Dependència de recuperació, reproducció i propietat dels fronts](03-dependencies-2026-10-28.md).
- [PR i SHA revisats](04-fronts-2026-10-28.json).
- [Descoberta sense IDs, proves finals i nous SHA dels fronts](06-descoberta-i-revalidacio-fronts-2026-10-28.md).
- [Proves noves, logs, fonts exactes i límits](../../05-proves-i-evidencies/UC-030/2026-10-28/README.md).

## Canvi consolidat en aquest lot

El primer lliurament va afegir dos runners i va reproduir el bloqueig. La
continuació afegeix revisió humana a Intranet/API, justificant append-only,
prova immutable del terminal i del successor aprovat, i selecció comuna per
al worker i el claim. No s'edita el resultat REJECTED/DEAD_LETTER ni s'envia
de nou el predecessor. El nou endpoint exposa observació física/efectiva i HOLD,
sense atribuir-se la disponibilitat global del preflight compartit.

El botó «Localitza i previsualitza» deriva capçal, intent i successor aprovat
al servidor. `discover` és una lectura funcional; només la confirmació humana
posterior pot registrar el justificant. La comanda incerta bloqueja noves
descobertes fins que se'n recupera l'estat.

`php sif/tests/run-uc030-offline.php --require-recovery` comprova ara el
nucli de continuació i les suites compartides en models locals. Les proves
del nou consumidor Intranet, el client HTTP i el JavaScript s'executen
separadament. El conjunt usa SQLite en memòria, PDO/transport sintètics i,
per al client, loopback efímer; cap BD ni AEAT real.
Les [evidències noves](../../05-proves-i-evidencies/UC-030/2026-10-28/continuacio/README.md)
separen els PASS de cada àmbit dels límits d'entorn.

La documentació històrica UC-030 queda **SUPERADA PARCIALMENT PER aquest
dossier** quant a la fotografia d'implementació, les rutes i la persistència.
Es conserva íntegra com a procedència, sense promocionar-ne les llistes
genèriques de taules, PDF o notificacions com a requisits nous.

Els fitxers compartits de les PR UC-074/075/077/054 es preserven. Els defectes
que els afecten porten fitxer, prova, SHA i propietari a les dependències.
No s'ha fet merge, desplegament, FTP, migració ni activació de flags. La
validació d'entorn continua ajornada segons la decisió existent.
