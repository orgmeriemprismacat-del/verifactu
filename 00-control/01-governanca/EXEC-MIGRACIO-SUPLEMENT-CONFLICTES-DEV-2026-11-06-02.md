# EXEC-MIGRACIO-SUPLEMENT-CONFLICTES-DEV-2026-11-06-02

Data: 06/11/2026. Responsable: Meriem. Continuació de #1605, apilada sobre
#1410. Àmbit exclusiu: dades WEB/GESTIO/INTRA DEV del suplement C37/C40;
cap canvi d'estructura ni circuit SIF.

## Aprovació, motiu i seqüència

La responsable explica: «els usuaris de intra ho entenc perque vam haver
d'avançar». Les modificacions d'INTRA corresponen a treball posterior al
snapshot; es preserven les 32 files d'usuaris i 2 funcionalitats diagnosticades.
No s'autoritza restaurar contrasenyes, timestamps, imatges ni permisos antics.

Per als dos IDs de mailing ocupats amb proves, indica primer:
«substitueixlos. eren proves meves noves». Abans de lliurar el procediment
afegeix: «els he eliminat. podem tornar a executar-lo o que fem?».
L'aclariment final fa innecessària qualsevol substitució: el pla lliurat
només admet INSERT absent o verificació d'una coincidència amb l'original.
No implementa UPDATE/DELETE per a mailing ni assumeix que l'esborrat s'ha
verificat: la primera lectura ha de confirmar-ho.

**ACORDADA:** continuació amb els originals de mailing i conservació de
l'estat avançat d'INTRA. L'adaptador i la representació mitjançant un lot
derivat són decisions tècniques de l'agent, no cites literals de la responsable.

## Abast i decisions superades

**SUPERADA PARCIALMENT PER aquesta decisió** la condició del suplement
EXEC-MIGRACIO-SUPLEMENT-DADES-DEV-2026-11-06-01 que exigia coincidència exacta
amb els originals per a aquestes 34 files concretes del lot INSERT.
Es preserven i es reporten separadament; no es declaren migrades ni idèntiques
a les fonts. Identitats i evidència per camp consten al manifest privat
vinculat al diagnòstic, fora de Git. No hi ha exclusió genèrica per taula.

Continuen vigents les 976 actualitzacions C37 / 18 taules, els 979 conflictes
de snapshot amb els seus estats, la còpia administrativa C40 separada i les
exclusions fiscals. No s'amplia autoritat a dades, servidors, entorns ni
permisos no revisats. La proposta inicial de substituir proves de mailing
queda **SUPERADA PER l'aclariment de l'esborrat manual** abans d'implementar
cap substitució. L'agent no ha executat SQL remot.

## Implementació i controls

Nou `continua-dades.php` al costat del paquet existent, sense editar els seus
110 fitxers pinats, manifest, plans o evidències. Nou subdirectori privat
`reconciled-inserts` amb 3.041 files / 59 lots, obtinguts retirant exactament
34 files dels 3.075 candidats; conserva IDs de lot i payloads no afectats.
La revisió de conflictes es reconstrueix amb el productor canònic i els
mateixos originals. El runner d'aplicació, journals, locks i comprovacions
no es modifiquen ni s'eludeixen amb monkeypatches.

Primera execució `check-inserts`, `allow_writes=false`: verifica les 976
actualitzacions, contrasta diferències observades d'INTRA i desa fingerprints
salats de les files completes, vinculats al servidor. Les fases següents
comproven aquestes empremtes abans/després. Canvis nous o IDs de mailing
ocupats amb altres dades bloquegen. L'adaptador només fa SELECT; les
escriptures posteriors passen pel runner existent i requereixen el mode
explícit corresponent. Es comparteix `panel.lock` amb el llançador original.
La comprovació no immobilitza l'aplicació INTRA: un canvi concurrent pot
provocar un bloqueig i requereix revisar l'estat, no recrear el snapshot.

## Alternatives

- Reexecutar sense canvis: els dos IDs lliures resolen mailing, però les
  34 divergències legítimes d'INTRA encara bloquegen.
- Restaurar les 34 originals: descartat perquè perdria l'avanç d'INTRA.
- Ignorar divergències globalment o editar els manifestos congelats:
  descartat per pèrdua de traçabilitat i ampliació indeguda d'autoritat.
- Substituir les proves mitjançant UPDATE: ja no és necessari després
  de l'esborrat manual; no forma part del codi lliurat.

## Evidència i estat real

El resultat aportat per la responsable acredita `apply-updates` finalitzat
i verificat: 976 files, 18 lots; el journal i la rerelectura són coherents.
El `check-inserts` posterior visita els 60 lots: 1.859 coincidents, 1.180
absents i 36 divergents. Diagnòstic: 32 usuaris i 2 funcionalitats INTRA,
2 proves mailing. Els recomptes després de l'esborrat manual estan pendents
de lectura: si no hi ha altres canvis, serien 1.182 absents i 1.859 exactes
en el nou lot, més 34 preservades. No s'afirma encara aquesta situació live.

- DOCUMENTAT: decisió, registre i guia en #1605.
- IMPLEMENTAT: adaptador addicional, política privada vinculada i derivació.
- PROVAT: 10 proves de reconciliació i 75 regressions canòniques passen.
  Proves amb dades sintètiques; no equivalen a integració MySQL/PHP.
- VERIFICAT offline: reconstrucció real amb originals pinats de 3.041 files,
  59 lots i revisió canònica de 979 conflictes / 18 taules acceptada.
- Hosting del suplement anterior: les 976 actualitzacions sí consten
  aplicades per la responsable. Hosting d'aquest nou adaptador: pendent.
- DESPLEGAT/integrat a main: no. Cap merge, nova emissió o enviament AEAT.

SHA revisat de #1605 abans d'afegir aquesta continuació:
`5d8cdf32cd1365f77888941bc49fde734df25fff`. Main consultat:
`5e706b5a3e9ee4b40d5ebe0c47f235584de54b56`.
La decisió i implementació són en branca; no s'han de donar per integrades.
