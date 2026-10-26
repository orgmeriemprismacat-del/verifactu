# UC-111 #1109 — adaptació a UC087 i tall final de proves

**SUPERAT PARCIALMENT:** la responsable confirma posteriorment l'exempció de
formació JASOM; regla real implementada i tornada a provar.
[Dada aprovada, factory real i proves noves](2026-10-26-exempcio-confirmada-i-factory-real.md).
El registre buit i el doble fiscal esmentats a sota són la fotografia anterior.

El main ha avançat de nou durant el lliurament: 75 commits fins a
`9755203d58a6b87092844288e8d2b1c0d07a75b4`, inclosa la integració UC087 #1307.
Incorporat **només a la branca UC111** al merge
`c594621c5b63835f9c8216324423a7b9f4bcb03f`, sense conflictes. S'han consultat
DEC-UC087-SENSE-REVISIO-DOCUMENTAL-2026-10-24-01, -TRES-PENDENTS-TECNICS i
-INTEGRACIO-MAIN; les autoritzacions dels altres fronts no amplien aquesta UC.

## Correcció implementada

La matrícula ara persisteix `TIPUS_DOCUMENT` i `PAIS_EMISSOR_DOCUMENT` junt amb
`DNI`. El lector UC111 anterior només comprovava la forma del número; podria
confondre un passaport amb aparença de DNI. Ara llegeix també els dos camps de
la mateixa fila i només accepta DNI/NIE amb emissor ES. Reutilitza exactament
`Uc087StudentDocument::fromRequest()` per comprovar sintaxi i lletra de control;
el nom de l'API no canvia l'origen: els valors provenen del SELECT persistit,
mai del POST al worker. No s'autentica físicament el document.

Es conserva la clau completa `legacy-dni-sha256` del participant SIF. La prova
de procedència v2 lliga tipus/país, a més d'ID_INSC/IDPAG/intent. Falten camps,
tipus/país incoherents, document d'altre tipus o lletra invàlida → 503 genèric,
sense document a la sortida. Files històriques sense classificació no es
reinterpreten ni es backfillejen. L'abast aprovat DNI/NIE no s'estén a altres
documents ni crea directori, vinculació manual o identitat per USUARI.

[Addenda de la decisió d'identitat](../../../00-control/01-governanca/DEC-UC111-IDENTITAT-DOCUMENT-COMPLET-2026-10-26-01.md).
La captura del preu/factory del commit `995193977` es preserva. També el writer
tipat, la protecció de replays UC107, el control de capacitat acadèmica, el
gate documental UC020b i les altres millores de main. Els fitxers #1018 no es
copien. `original/` i `codi-drive/` continuen sense modificacions.

## Execució real del conjunt final

[Sortides completes i 46 blobs exactes](../../05-proves-i-evidencies/UC-111/2026-10-26-uc087-final-offline.txt).
PHP 8.4.24 `-n`, contenidor sense xarxa i muntatges només lectura:

- 46 lints i 21 runners WEB UC111, exit 0.
- Identitat tipada i paritat amb SIF real: **77 PASS**; inclou passaport amb
  aparença de DNI, país/tipus absents, històrics i lletra de control incorrecta.
- Preu servidor/snapshot/outbox/lector: 94 PASS; factory real amb autoritat
  fiscal sintètica explícita: 12 PASS; registre fiscal real indisponible: 9 PASS.
- Composició HMAC real #1018: 50 PASS, sense HTTP real.
- Quatre regressions PHP del pricing: 33 + 19 + 10 + 21 PASS; selection/admission
  UC020b: 51 PASS i 20 casos sense fallades; validador documental UC087: exit 0.
- Contractes Node: 39 + 27 PASS. El primer Node fallava perquè la signatura
  completa antiga de bind no incloïa els camps UC087. Ara comprova la columna
  A_PAGAR, el seu placeholder, argument i tipus textual reals, amb cardinalitats
  concordants. No es modifica el writer per adaptar-lo a una fixture antiga.
- Dos runners purs SIF amb PHP 8.4.27: journal 10/10, recipient 13/13.

Això és verificació offline de dependències consumides per UC111, no una
qualificació global d'UC087 ni de l'entorn. Cap prova MySQL/Performance Schema,
dues sessions, HTTP/TLS, hosting o E2E. Cap migració/DDL executat ni flag activat.

## Estat vigent i pendents exactes

**SUPERADA PARCIALMENT** la referència a main `1cd9bfc12` i al lector de persona
sense classificació del [lliurament anterior](2026-10-26-reconciliacio-main-i-lliurament-font-preu.md).
Els resultats anteriors segueixen vinculats als seus blobs i no es sumen com a
cobertura independent. Font d'imports/factory implementades i provades; falta
la dada IVA/exempció real de JASOM. El registre fiscal és buit expressament;
si escau, **PENDENT VALIDACIÓ FISCAL**. La CLI continua sense obrir BD quan les
dependències no estan disponibles.

La migració de snapshot UC111 i les migracions documentals del propietari
UC087 estan preparades, no aplicades. #1018 continua OPEN/DRAFT i separada;
el client canònic és absent. Secretaria #915, custòdia #965/#1044, grants #1046,
qualificació de BD/transport/resultats incerts i recorregut funcional complet
continuen als seus fronts. No s'han fet merge a main, desplegament, SMTP,
Redsys ni operacions fiscals reals. Les regles comercials del saldo ja aprovades
es mantenen. #1173 queda oberta per la dada fiscal, no per manca d'una factory.
