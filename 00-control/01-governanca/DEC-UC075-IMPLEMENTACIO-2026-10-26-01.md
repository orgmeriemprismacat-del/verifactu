# DEC-UC075-IMPLEMENTACIO-2026-10-26-01 — Completar el recorregut preparat

**Estat:** ACORDADA per a implementació; no és aprovació fiscal ni operativa.
**Data:** 26/10/2026.
**Aprovació:** instrucció expressa de la responsable en aquest xat:
«realitza la implementació del cas doncs», després d'explicitar que faltaven
recuperació, adaptador Intranet, consolidació i decisions fiscals/rols.
**Abast:** UC-075 i les fronteres UC-074/076, cua/recuperació AEAT i empaquetat
que consumeix; sense desenvolupament funcional dels altres casos.

## Regla i límits

Completar el codi reutilitzant el motor fiscal i l'API signada existents. La
classificació humana i l'execució són passos separats; el navegador no aporta
actors, rols, arbres AEAT, hashes ni decisions fiscals executables. La recuperació
d'una anul·lació rebutjada conserva el predecessor i la cadena, i recupera només
la font ALTA immutable de la mateixa factura. L'executor queda identificat en
payload i auditoria atòmica; un replay no crea un segon registre ni una segona
execució fiscal.

El desenvolupament inclou una pàgina Intranet dedicada amb els controls de
sessió/lectura/edició compartits i permisos fiscals configurats explícitament.
Les causes, els identificadors reals de rol i l'autorització operativa segueixen
**PENDENT VALIDACIÓ FISCAL / CONFIGURACIÓ APROVADA**. Les allowlists buides i els
flags OFF són la configuració per defecte; no s'ha inventat cap autorització.

**Alternatives descartades:** restaurar `anularFactura` o el modal antic, crear
un segon executor/worker o reimplementar la signatura HMAC; fer una PR competidora
de #1316; substituir el manifest PAY d'un altre front perdent-ne les entrades.

## Consolidació i procedència

La continuació s'incorpora a la candidata existent #1316. La correcció i evidència
de #1323@`efc72da11c0975c3375a7479d1a4f755526e2e58` s'hi absorbeixen amb procedència;
#1323 es conserva com a font històrica i no s'ha de fusionar en paral·lel. La
dependència AEAT #1297 es conserva al seu front: cap còpia d'un worker alternatiu.
El manifest PAY s'amplia per unió additiva amb main; la futura composició amb
#1297 ha de conservar també les quatre fonts pròpies d'aquella candidata.

**SUPERADA PER aquesta continuació**, quant al treball propi, la decisió
operativa de la primera passada de limitar-se a registrar els defectes de
#1316: ara es resolen en aquella mateixa candidata. No se superen les decisions
fiscals, els límits d'altres fronts ni els ajornaments d'entorn.

## Estats independents

DOCUMENTAT i IMPLEMENTAT en candidata; proves locals acotades amb evidència
versionada. No equival a integració a main, prova MySQL/hosting/AEAT ni
desplegament. No autoritza merge, FTP, DDL/migracions, flags, correus o SOAP.

Traça: [dossier d'implementació UC-075](../../documentacio/04-casos-us/UC-075/2026-10-26-implementacio-recorregut.md),
[protocol](PROTOCOL-DECISIONS-2026-10-11.md) i
[criteri de desenvolupament](DEC-GOV-UC-DEV-2026-10-16-01.md).

## Addenda — continuació fins a completar el codi, 26/10/2026

La responsable indica «continua fins a tenir la implementació del cas acabada».
Es manté l'autorització d'implementació i proves locals amb el mateix abast;
no és una autorització nova de merge, hosting, BD o activació. Es revalida
main `46da43261aa29de0360ac4d99bf7830c6a7c5e6a` i la candidata #1332
`5df0d1d717221fb590f512f966e80c61974376b6`, amb #1316 i #1333 fixades al
[dossier vigent UC-075](../../documentacio/04-casos-us/UC-075/2026-10-26-finalitzacio-implementacio.md).

Main ja integra AEAT #1297 i el circuit comú UC-074. **SUPERADA PARCIALMENT PER
aquesta composició** la previsió anterior de mantenir #1297 com a dependència
pendent d'integració: es preserva el seu runtime canònic actual, sense worker
alternatiu. El pont comú a UC-075 s'adapta al productor tipificat, context
d'execució servidor i writer aprovat; els mètodes legacy continuen bloquejats.
Preview, consulta i recuperació/handoff es revaliden contra evidència del SIF,
amb confirmació servidor i les mateixes fronteres d'identitat compartides.

La regla de reintents ja acordada és
`DEC-UC054-RETRY-CONFIRMACIO-2026-10-26-01`, integrada a main. **SUPERADA PER
aquesta regla** la condició documental que exigia tornar a ratificar la
proposta històrica d'alertes abans de completar UC-075. No es canvien capçal,
llindars, modes fiscals ni la gestió dels resultats remots incerts.

Les causes, rols/configuració efectius i validació fiscal/operativa segueixen
separats de la finalització del codi suportat. Les proves noves només es
declaren PASS amb logs del nou arbre; les d'entorn ajornades es mantenen.
