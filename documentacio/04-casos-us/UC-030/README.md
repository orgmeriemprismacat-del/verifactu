# UC-030 — Anul·lar un registre improcedent

**Lliurament vigent:** [composició amb la continuació canònica UC-031](07-composicio-canonica-2026-10-28.md).
La pantalla localitza les referències sense SQL manual. La implementació i
composició de la candidata #1391 són completes per al recorregut declarat,
sense pendent de codi propi identificat. El tall anterior
`c8d053bf80b677d670e1675f3775125bacf6e28a` conserva la seva evidència històrica.
La composició actual té **587 PASS PHP, 43 PASS JavaScript i 18 lint PASS**,
amb fonts, ordres, límits i resultats fixats a les
[evidències finals](../../05-proves-i-evidencies/UC-030/2026-10-28/composicio-canonica/README.md).
**El desenvolupament canònic UC-030 continua pendent d'integració.**

**Main de publicació revalidat: `3880abd4940552de3c8582bb056ade82fff58b27`.**
Preserva les integracions UC007/053 posteriors al tall de proves e1a7,
sense cap intersecció amb el runtime provat UC030, i el tancament documental
UC053 posterior a 94a80d08; vegeu el dossier07.
El tall `e1a7f3bd9f0777b942e5a7e2bafba02af0bb6c6b` ja incorpora
UC-031 mitjançant #1392, fusionada a ef345ce3 el 28/10/2026, i la seva
certificació posterior. El delta ef345ce3 → e1a7f3bd és exclusivament documental;
els blobs compartits de
#922/#924 són idèntics als integrats. La composició continua sobre aquest
selector canònic dins de #1391, preservant els dos contractes i sense crear
una implementació competidora a les branques font antigues.

**Auditoria nova del 28/10/2026. Base: `ebc252d5fbe687741405b14262c1feddb821b272`.**

La decisió funcional UC-030 reutilitza la classificació/aprovació **UC-074** i
l'executor **UC-075**. Aquesta correspondència és expressa a
[DEC-UC074-TANCAMENT-CIRCUIT-COMU-2026-10-26-01, §2](../../../00-control/01-governanca/DEC-UC074-TANCAMENT-CIRCUIT-COMU-2026-10-26-01.md).
El circuit compartit ja és a `main`; no cal promoure el vell `anularFactura()`
ni crear un segon emissor.

El predecessor rebutjat admès és `ALTA`, `SUBSANACIO` o `ANULACIO`, sempre
amb successor `ANULACIO/RECHAZO_PREVIO` aprovat per UC-074/075. **SUPERADA
PARCIALMENT PER el dossier 07, §3.1**, la restricció pròpia anterior a només
ALTA/ANULACIO: el contracte canònic ja admetia la cancel·lació després de
SUBSANACIO. La contraprova ha reproduït el 409 i la correcció té 9 PASS locals
del subcas, amb logs; això no amplia UC-030 a crear subsanacions ni constitueix
el recompte final de tota la composició.

**Estat de la composició #1391: IMPLEMENTACIÓ COMPLETA I PROVADA LOCALMENT.**
El [dossier 07](07-composicio-canonica-2026-10-28.md) i l'
[inventari vigent](08-inventari-composicio-2026-10-28.json) descriuen el mateix
lot de codi; el commit publicat queda fixat a la PR, sense atribuir-lo a main.
La certificació DESENVOLUPAMENT COMPLET requereix les dependències integrades a
main segons DEC-GOV-UC-DEV-2026-10-16-01. La qualificació anterior de completitud
en candidata queda SUPERADA PER aquesta distinció i els dossiers 06/07.
El circuit nominal continua integrat a main; la continuació explícita després
d'un rebuig està implementada i provada en aquesta branca, amb gates OFF.
El disseny tècnic es desenvolupa sota l'encàrrec acordat; el contracte d'ús
operatiu continua pendent de ratificació. La continuació UC-030 no s'ha
integrat a main, activat, desplegat ni verificat a l'entorn.
La composició inactiva és desenvolupament autoritzat; l'autorització de merge
d'UC-031 no s'estén a UC-030.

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
- [Main amb UC-031 integrada, paritat dels propietaris, composició i criteri de certificació](07-composicio-canonica-2026-10-28.md).
- [Inventari de la composició: 245 fonts, 218 ja consolidades i 27 adaptades](08-inventari-composicio-2026-10-28.json).
- [587 PASS PHP, 43 PASS JavaScript, 18 lint i límits del tall final](../../05-proves-i-evidencies/UC-030/2026-10-28/composicio-canonica/README.md).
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
**SUPERADA PARCIALMENT PER el dossier 07** la fotografia que situava tots els
selectors UC-031 i la correcció documental en branques obertes: ara són a main.
La contraprova anterior conserva el seu FAIL, superat per la composició
implementada i provada. No s'ha integrat UC-030 ni fet desplegament, FTP,
migració o activació de flags. La validació d'entorn continua ajornada segons
la decisió existent.
