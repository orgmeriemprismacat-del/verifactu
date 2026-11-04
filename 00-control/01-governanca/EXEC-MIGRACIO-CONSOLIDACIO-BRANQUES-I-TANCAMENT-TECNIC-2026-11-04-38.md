# EXEC-MIGRACIO-CONSOLIDACIO-BRANQUES-I-TANCAMENT-TECNIC-2026-11-04-38

**Estat:** ACORDADA, responsable del projecte, 04/11/2026.
**Font literal:** «consolidem blaques i tanquem els pendents», després de
l'estat C37 amb cinc conflictes d'integració, dades preparades i gates oberts.
**Abast:** consolidació tècnica de #1410 i #1441; sense merge a main,
aplicació DEV/producció, desplegament o activació.

## Consolidació autoritzada i preservació

Consolidar la branca principal de #1410 amb la seva continuació controlada,
preservant els dos historials i totes les aportacions revisades. El tall inicial
és #1410 `2dfad43bb0aed18dea643da2b8c656bae53c914a` i #1441
`dfb205301e3ae7757a9118df32f1f4d57ca6e123`. Contrastar els caps abans de
publicar; no substituir canvis nous o usar force-push per evitar conflictes.

**SUPERADA PARCIALMENT PER aquesta decisió** la restricció anterior de no
fer merges, només per a la consolidació d'aquestes branques de treball.
El merge controlat ha de conservar els dos pares i les cinc resolucions
revisades; la prohibició de fusionar main continua vigent. No és aprovació
del cutover ni dels pendents materials o fiscals.

C37 ja conserva selectivament els quinze commits/set fitxers nous de #1410:
els blocs documentals originals, les entrades de workflow/validador i els
onze tests originals del verificador de lots. Les tres regressions i
l'allowlist dels dos journals són compatibles amb el nou pas UPDATE.
Resoldre aquests cinc conflictes amb la versió consolidada acreditada,
comprovant que no es perd cap canvi de la principal. No reescriure les
decisions històriques ni reconstruir la solució des de zero.

## Tancament tècnic i límit dels pendents

Reconèixer al catàleg només les polítiques de taula que ja tenen una
autoritat exacta en decisions o SQL canònic: preservació de ledgers sota el
seu runner, prerequisit/comptador IDPAG existent i prohibicions explícites
de backfill històric. Cada entrada ha de citar el seu text i taula exactes;
una regla d'una taula pare o un nom semblant no cobreixen una altra taula.
Reutilitzar els components i tests del classificador existent.

Aquest reconeixement tanca una manca de classificació tècnica. No concedeix
aprovació de població material, estat buit, grants/seeds, escriptura automàtica
o acceptació de les dades actuals. No transformar les revisions genèriques
restants en taules runtime o buits aprovats. Conservar l'inventari de tots
els destins i una matriu de tancament amb evidència i propietari.

Les nou anomalies ACL s'han d'analitzar amb el parser existent i les
decisions INTRA. Un rol absent o un token buit no autoritzen a crear rols,
normalitzar permisos o concedir drets. Preparar els casos revisables sense
exposar dades personals; el significat no acreditat continua pendent.
Els tres valors params específics de DEV no es copien dels originals ni es
substitueixen per valors de producció. No publicar secrets o configuració.

La preparació tècnica dels comparadors i handoffs administratius/UC011
no equival a resoldre les 65 absències, 31 divergències o identitats materials.
EXEC13 i C37 conserven les factures històriques i els propietaris independents.
No afegir un importador fiscal o writer administratiu paral·lel.

Els 148 SQL i els guards estructurals SIF existents es conserven. El límit
SIF superior a14 LAB-ONLY és una restricció d'entorn aprovada, no un recompte
de DDL pendent: no retirar-la ni inferir aprovació de transicions de les proves.
Qualificar FK, frescor, metadades efectives i hosting és aplicació posterior;
desconegut no es converteix en zero per tancar una checklist.

## Verificació i lliurament

Reexecutar les comprovacions pertinents sobre el tall consolidat i regenerar
el paquet si canvien els inputs pinats. Conservar originals, paquets i rebuts
anteriors. Una restauració de ZIP o una prova retinguda per pins immutables
no s'ha de presentar com una nova execució MySQL/PHP o validació al hosting.
Els temporals RAM poden haver desaparegut; comprovar-ne l'existència i
restaurar només en una carpeta privada nova, sense editar reports pinats.

Proves noves amb dades sintètiques o preparació offline; cap SQL a
web_dev, gestio_dev, intra_dev, sif_dev o producció. Cap DROP/TRUNCATE,
ledger manual, factura modificada/reemesa, cobrament, registre/hash fiscal,
AEAT, grant/seed, activació o desplegament. Dumps, deltes, plans i revisions
amb dades queden fora de Git. Diferenciar DOCUMENTAT, IMPLEMENTAT, PROVAT
localment, VERIFICAT AL HOSTING i DESPLEGAT; els dos últims no s'infereixen.
