# EXEC-MIGRACIO-VERIFICACIO-PAQUET-PREPARAT-2026-11-01-33

**Estat:** continuació tècnica ACORDADA de #1410/#1441.
**Aprovació:** responsable del projecte, instrucció del01/11/2026:
«de moment oblida't de l'auoritzacio i prepara tot el que es necessita per
fer la migracio» després de `40a43b7` i de la comprovació d'accés sense connexió.

## Encàrrec vigent

SUPERADA PER aquesta instrucció la prioritat immediata d'aplicació real de
«doncs migra per poder-ho confirmar». El lliurament actual és el paquet de
preparació reproduïble, amb eines i instruccions completes; no demanar accés
o autorització per avançar aquest desenvolupament. No executar SQL a les BDs
DEV/producció ni presentar la preparació com a dades migrades al servidor.

## Buit concret i composició existent

El preparador comprova els artefactes mentre els genera, amb identitats en
memòria. El finalitzador WEB comprova els lots i la procedència que necessita,
però no és una CLI offline de verificació dels787 artefactes d'un paquet
preparat o transferit. L'antic verificador d'exports estructurals té un altre
format i abast; no substituir-lo ni considerar-lo equivalent pel seu nom.

Afegir `--mode verify-package` al mateix preparador. Reutilitzar
`GeneratedOutputBinding`, els pins de codi/contractes, el manifest de lots,
els lectors i les comprovacions existents. No crear un executor o publicador
nou, un segon MigrationRunner, importador fiscal o splitter de permisos.

## Contracte de verificació offline

Exigir directori privat i SHA-256 extern del report final revisat. Rebutjar
report de postflight, marcador pendent, JSON ambigu, fitxers o directoris
inesperats, absències, bytes modificats, paths insegurs, enllaços, permisos
privats incorrectes i pins de codi/contractes diferents del checkout revisat.
Vincular el report i revalidar-lo abans/després de recórrer els artefactes;
traslladar un paquet conserva bytes però no certifica la seva procedència
només perquè els hashes interns coincideixin.

Una verificació correcta acredita la integritat d'aquell paquet respecte de
l'empremta externa i el codi revisats. No acredita el servidor, el contingut
actual de les BDs, permisos, resolucions materials, autorització d'aplicació
o migració completa. Cap connexió, SQL, secret, HMAC o consumidor propietari
s'executa en aquest mode. Els errors públics no exposen paths o files privades.

## Materials i qualificació

Completar la guia única amb la verificació abans/després de transferir el
paquet, prerequisits i plantilles sense secrets. Usar el checkout complet
revisat;57 pins de runtime no són un manifest de totes les dependències PHP.
Conservar els perfils UC011 seleccionats i la separació de les seves fonts.
Provar trasllat, manipulació, omissions, elements inesperats, enllaços,
hash extern incorrecte i canvis durant la verificació, sempre sense BD.

Les revisions de dades i les exclusions d'EXEC03/13/31/32 es conserven.
No afegir writers per fer desaparèixer diferències ni aprovar buits per nom
de taula. Mateixos148 SQL SIF, MigrationRunner i ledger; prefix>14 només
laboratori. Cap sobreescriptura, DROP/TRUNCATE nou, grant/seed, cobrament,
factura modificada/reemesa, registre/hash fiscal, activació, desplegament o merge.
