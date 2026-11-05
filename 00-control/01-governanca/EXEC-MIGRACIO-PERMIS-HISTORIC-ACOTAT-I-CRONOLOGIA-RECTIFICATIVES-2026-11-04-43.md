# EXEC-MIGRACIO-PERMIS-HISTORIC-ACOTAT-I-CRONOLOGIA-RECTIFICATIVES-2026-11-04-43

**Data:** 04/11/2026. **Estat:** ACORDADA EXPRESSAMENT quant a les dues
confirmacions delimitades següents. **Font:** responsable del projecte,
durant la continuació de #1410, després dels aclariments C41/C42.
No és una autorització d'aplicar SQL a BD reals ni d'activar l'emissió SIF.

## Confirmació de cronologia de set rectificatives

**Pregunta literal:** «En les rectificatives de baixa amb retorn de diners acordat, confirmes que la inscripció ja s’havia cobrat abans d’emetre la rectificativa? He trobat set casos més amb retorn documentat i original únic; em falta confirmar aquesta cronologia. La confirmació no crearà cap cobrament ni devolució al sistema.»

**Resposta literal de la responsable:** **«SI»**.

La confirmació acredita només aquest fet de cronologia per al conjunt de
set casos identificat al dossier privat. S'ha de vincular cada fet al seu
original, context documental i font; no convertir-lo en una regla per a
totes les rectificatives, imports negatius o baixes.

Les dates documentals i els valors originals es conserven. La confirmació
no crea un cobrament o devolució, ni prova una devolució bancària executada,
ni modifica `data_pagament`. No habilita relacions d'inscripció inventades,
un flag fals o una cobertura sense origen acreditat. El criteri
R1/DIFERENCIES de C41 manté el seu supòsit delimitat i la resta de guards
per document: original, imports, emissor, identitat, relacions i
rectificacions prèvies.

**Motiu:** resoldre el dubte expressament consultat sobre el cobrament
anterior dels set casos, sense substituir les altres proves materials.
**Alternatives descartades:** deduir cronologia econòmica només de dates
documentals, modificar l'històric per fer-lo encaixar, o donar per
qualificades totes les R.

## Permís històric acotat de coexistència

**Pregunta literal:** «Per a les 65 factures recents, el migrador UC011 bloqueja els números posteriors al checkpoint SIF. Proposo preparar, dins del mateix importador, un permís limitat al lot històric revisat: conservar números originals, no avançar el comptador i mantenir l’emissió SIF desactivada fins al tall definitiu. Confirmes aquest criteri de coexistència?»

**Opció seleccionada literalment per la responsable:**
**«Preparar el permís històric acotat»**. L'alternativa no seleccionada era
deixar les 65 pendents de coexistència.

**Abast aprovat:** preparar el suport d'aquest permís per als 65 originals
revisats i vinculats a la font/lot exactes. No és una excepció genèrica per
als 495 buits d'identitat, tots els documents d'un emissor, un rang d'IDs o
noves factures del sistema original actiu. Les 121 SL de 2015 continuen
excloses de SIF i conservades només a GESTIO-DEV.
La confirmació de cronologia de les altres set R no amplia aquest permís
de 65 casos ni n'incorpora nous membres.

La importació històrica conserva números, IDs, contingut i estats
HISTORICAL/NO_VERIFACTU, sense nova emissió, cobraments, devolucions, registres
AEAT o hashes fiscals. `fiscal_sequence` i `fiscal_chain` han de romandre
exactament iguals abans/després; el permís no és una manera d'avançar el
comptador o obrir emissió ordinària. Una identitat existent amb contingut
divergent continua en revisió i no s'actualitza.

## Contracte conservador d'implementació

El comportament per defecte continua sent **DENEGAR**. L'excepció exigeix
un permís explícit, auditable i reconstruïble que vinculi:

- Aquesta decisió i el conjunt exacte dels 65 casos revisats, amb els SHA
  del snapshot, lot i material originals i les seves identitats.
- L'UUID real del servidor, esquema, emissor, sèrie i exercici corresponents;
  no n'hi ha prou amb un nom d'entorn o un host declarat.
- El checkpoint revisat de `fiscal_sequence`/`fiscal_chain`, contrastat amb
  l'estat real i conservat durant l'operació, sense cap increment ni hash nou.
- Evidència vigent i comprovable que l'emissió ordinària SIF està
  efectivament aturada per a aquell abast fins al tall definitiu.

La prova d'aturada d'emissió és obligatòria: `SIF_ENV`, flags d'un curs,
configuració declarada o una plantilla de desplegament no la substitueixen.
Cal contrastar el bloqueig efectiu dels punts d'emissió pertinents i
conservar la seva procedència. La manca d'evidència, canvi de servidor,
checkpoint, fonts, contingut o abast impedeix l'excepció abans d'escriure.
No inferir que el hosting està bloquejat perquè un laboratori ho estigui.

El tall definitiu i la futura emissió ordinària requereixen un altre
procediment amb exports coherents, reconciliació i verificació de seqüències
i col·lisions. El permís històric no activa el cutover ni cobreix documents
generats després del lot revisat.

**Motiu:** preparar la coexistència de l'històric original amb SIF encara
sense emissió, preservant la numeració original i les proteccions existents.
**Alternatives descartades:** importació oberta sense permís, renumeració,
avançar seqüències, desactivar guards globalment o tractar flags d'entorn
com a prova de bloqueig real.

## Mecanisme tècnic derivat del criteri autoritzat

El disseny de desenvolupament proposat per Codex és un **hold tècnic
persistent singleton**, amb lectura actual bloquejant i dos triggers
`BEFORE INSERT` / `BEFORE UPDATE` de `fiscal_sequence` que impedeixin
assignar o modificar comptadors mentre el hold estigui ACTIVE. És una
traducció tècnica del criteri autoritzat, pendent de revisió i qualificació;
la responsable no ha triat literalment una taula o uns triggers.

El DDL additiu es proposa com a migració canònica **149** de C43, amb
MigrationRunner i registre natural després del postflight. No es
reescriuen els 148 SQL ni el ledger qualificats a C41. No hi ha seed ni
fila activa per defecte; sense hold ACTIVE acreditat, el permís històric
continua denegat.

L'activació serà explícita: `LOCK TABLES` ha de drenar les assignacions
concurrents i protegir l'alta del registre tècnic ACTIVE. No s'actualitza
cap cel·la del comptador o cadena. Aquesta actuació tècnica s'ha de
preparar i provar separadament; el document no la dona per executada ni
autoritza fer-la a les BD reals.

La caducitat d'un permís limita només l'admissió de noves importacions:
**mai allibera automàticament el hold**. La represa d'emissió continua
vinculada al tall definitiu i al seu procediment; cap temporitzador,
neteja o expiry pot obrir-la per efecte secundari.

El hold acredita el bloqueig d'assignació de comptadors quan s'ha
qualificat el seu funcionament concurrent. La quiescència de workers,
xarxa i altres circuits operatius és una comprovació separada; no es
declara coberta només per aquests triggers. Les proves han de contrastar
els punts reals d'assignació/emissió i les carreres d'activació/importació,
sense substituir l'evidència efectiva per un flag de configuració.

## Propietat, traçabilitat i estat

Reutilitzar servei, preflights i CLI canònics UC011; cap segon writer,
importador, conciliador o SQL autònom. Les comprovacions de contingut,
identitat, cobertura, transacció, lock, idempotència i represa es conserven.
MigrationRunner i el ledger estructural no es modifiquen manualment.

UC011/#870 manté propietari independent. Preparar el canvi en una continuació
controlada, amb fonts/pins proposats, proves i revisió identificades; no
escriure unilateralment a la seva branca ni adoptar un HEAD nou en bloc.
El checkpoint local C41 qualificat i els seus artefactes privats es conserven
immutables. C43 es prepara en un nou espai de treball i requereix
requalificar els consumidors afectats després de registrar aquesta decisió.

**SUPERADA PER C43** només la manca de confirmació d'aquella cronologia de
set casos i la manca d'aprovació per preparar aquest permís de 65 casos.
Es mantenen les altres revisions, els sis vincles ajornats de C42,
l'exclusió SL i els límits de R1. Un fet confirmat no significa que el
productor o writer ja l'hagi incorporat ni que una factura s'hagi importat.

DOCUMENTAT i versionat en la branca privada de continuació C43; publicació
a GitHub pendent de revisió. Implementació,
proves, integració propietària i verificació efectiva del bloqueig d'emissió
s'han d'acreditar separadament. Sense aplicació a DEV/producció, modificació
o reemissió històrica, nova emissió, circuit fiscal, desplegament o merge a main.

Antecedents:
[C41](EXEC-MIGRACIO-COBERTURA-HISTORICA-I-ASSAIG-COMPLET-2026-11-04-41.md) i
[C42](EXEC-MIGRACIO-ACLARIMENTS-EMISSOR-I-VINCULACIONS-2026-11-04-42.md).
