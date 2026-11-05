# EXEC-MIGRACIO-EQUIVALENCIA-TEMPORAL-CONCILIACIO-2026-10-30-29

**Estat:** continuació tècnica de l'encàrrec ACORDAT #1410.
**Font:** «continua» després de C28 `facec52d`, 30/10/2026.
L'encàrrec exigeix conciliar dades preexistents, reutilitzar les eines i deixar
les diferències reals en revisió. No aprova preferències o canvis de dades.

## Diferència reproduïda

La comparació offline de còpies comercials compara literals SQL i només
reconeix l'equivalència enter→text declarada. INTRA compara literals després
de la projecció inert de credencials/configuració. L'executor existent ja
reconeix equivalència temporal segons el tipus i la precisió físics.

Una reproducció pura sobre facec52d compara DATETIME amb fracció .000000 i
la mateixa data sense fracció: el comparador offline retorna divergència,
mentre el verificador existent accepta el mateix valor tipat. També ocorre
amb la representació de data zero. Els controls VARCHAR i diferència real
d'1 microsegon continuen divergents. No s'ha acreditat encara la incidència
als originals privats: no deduir-ne una reducció dels 976 casos.

El postflight de totes les files reutilitza els generadors; aquesta
inconsistència també afecta files preexistents fora dels lots candidats.

## Compleció dins els comparadors existents

Reutilitzar decode_sql i contextual_date_match del runner no fiscal, sense
executar cap mode de connexió. Conservar la signatura de resultat de
records_match i el significat de la projecció enter→text; no barrejar les
observacions temporals amb les 411 equivalències ja classificades.

Retenir tipus i precisió temporal declarats dins el mateix lector CREATE
existent i la mateixa passada de validació DDL/INSERT. Conservar la sortida
de tipus base dels consumidors actuals. Només un tipus temporal igual i
acreditat als dos extrems pot justificar una comparació temporal; comprovar
el valor amb les dues precisions declarades. La precisió zero d'un tipus
temporal sense parèntesi deriva de la definició MySQL, no d'un valor suposat.
Metadades absents, invàlides o no qualificades no autoritzen equivalència.

No normalitzar VARCHAR que sembli data, truncar microsegons, canviar zona,
convertir tipus temporals diferents o col·lapsar NULL/buit/zero. Les dates
zero no es corregeixen ni s'aproven: només se'n compara la representació
sota el contracte existent; la política de dates continua separada.
Les altres conversions i els literals monetaris conserven la seva política.

Connectar aquest comparador a WEB/GESTIO i INTRA, després de la projecció
inert existent de PASSWORD/VALOR, i així als reconciliadors/reconstructors
que ja els reutilitzen. No crear un altre migrador, reconciliador o writer.

## Procedència i resultats

Els paquets i índexs de conflicte C28 es conserven immutables amb el seu codi.
Preparar un paquet nou per a C29; comparar payloads, comptadors i manifest
amb l'anterior, sense editar-lo per adaptar-lo a la nova comparació.
Si canvien els conflictes, acreditar-ne la causa temporal amb agregats
privats i conservar totes les divergències reals; no imposar el recompte antic.

Les divisions històriques CURS/PACK/GRUP, tarifes, consentiments, regals i
UC011 mantenen els seus límits documentats. No s'ha trobat un writer
històric nou autoritzat: no sintetitzar-ne per completar taules de runtime.
El nou HEAD UC011 es revisa com a dependència, no s'adopta automàticament;
perfil seleccionat126b/32 pins i contracte font a44 continuen separats.

Registrar els hashes nous de codi, contracte i classificació i les referències
documentals afectades mitjançant el mecanisme existent de bindings SIF.
La incorporació d'aquest annex no altera rutes, propietats o autoritats
fiscals. Els 148 SQL, MigrationRunner, ledger i plans88/89/90 es conserven.

## Qualificació i prohibicions

Cobrir comparadors, generadors reals i postflight amb dades sintètiques;
preservar els tests anteriors i els casos amb dades preexistents. Executar
lint/proves i la preparació offline completa sobre els originals privats.
No atribuir els rebuts C28 als inputs nous ni inventar un PASS.

Cap SQL o connexió a DEV/producció, DROP/TRUNCATE addicional, ledger manual,
grant/seed, factura històrica modificada/reemesa, cobrament, hash fiscal/AEAT,
HMAC, importador propietari, activació, desplegament o merge. Dumps, deltes,
files, IDs i empremtes de dades fora de Git. La validació al hosting i
l'aplicació efectiva continuen sent passos posteriors.
