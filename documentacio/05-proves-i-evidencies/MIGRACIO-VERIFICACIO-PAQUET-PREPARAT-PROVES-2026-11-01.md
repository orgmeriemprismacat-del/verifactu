# Verificació offline del paquet preparat

**Abast vigent:** preparar tot el necessari; l'aplicació real queda ajornada
per instrucció de la responsable del01/11/2026.
[EXEC33](../../00-control/01-governanca/EXEC-MIGRACIO-VERIFICACIO-PAQUET-PREPARAT-2026-11-01-33.md)
i [guia única de preparació/aplicació posterior](../05-bases-de-dades/MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md).

## Canvi implementat

El mateix `prepare_four_db_migration.py` incorpora `--mode verify-package`,
amb directori privat i SHA-256 extern del report final revisat. Reutilitza
`GeneratedOutputBinding`, els pins actuals, el lector de lots i el binding
WEB existent. No interpreta els deltes com a SQL executable, no connecta a BD,
no crea fitxers i no invoca el consumidor propietari UC011.

L'antic `verify_release.py` comprova un altre format d'export estructural.
El finalitzador WEB comprova el paquet de lots que necessita, però no tots
els altres artefactes de preparació. Es conserven aquestes eines i els seus
àmbits; no es crea un segon executor per a una funció amb nom semblant.

La nova comprovació exigeix un paquet intacte anterior als journals de treball.
Vincula el report extern, comprova fitxers/directoris esperats, bytes, permisos,
enllaços, originals pinats, codi/contractes, manifest i lots; repeteix les
comprovacions de mutació abans de retornar. Un paquet només amb hashes interns
coherents no passa si difereix de l'empremta externa revisada.

## Proves executades

| Comprovació | Resultat | Abast real |
| --- | --- | --- |
| Passada local consolidada |388/388 PASS; zero errors, fallades o skips;113 fonts compilades | Xarxa i BD reals bloquejades; inclou36 proves noves del verificador. |
| Trasllat i manipulació | Paquet copiat amb noves identitats acceptat; hashes, absències, fitxers extra, links, permisos i mutacions rebutjats | Dades sintètiques, sense servei de BD. |
| Compatibilitat dels modes existents | Passada focal121/121 PASS | Inclosa a la qualificació; no se suma com si fossin121 proves diferents addicionals. |
| Fonts SIF |115/115 PASS i469 pins estables | Mateixes148 fonts SQL,90 classificacions i rutes86/4; quatre bindings del registre i annex EXEC33. |
| Control estàtic | PASS,53 fonts Python revisades | Es corregeixen les expectatives obsoletes146/34 a148 SQL SIF/35 operacions WEB; la primera execució antiga havia fallat. |
| Workflow | YAML parsejat i ordres dels tests nous i C32 presents | No s'afirma un resultat de GitHub Actions. |
| Paquet C32 amb el verificador actual | CLI exit2, error fix i report intacte | El codi/contracte anterior45 no es presenta com si hagués estat generat amb els46 actuals. |

La CLI no requereix `--source-dir` o `--out-private` en aquest mode i rebutja
arguments d'altres fases. Les fallades públiques són fixes, sense paths o
contingut de files. Un report de postflight no és un paquet de preparació.
El verificador no exigeix credencials ni autorització d'aplicació.

## Preparació integral i verificació del paquet real

La CLI integral acaba amb exit0 en400,722s:787 fitxers/57 directoris vinculats,
60 lots per3.075 absències candidates en37 destinacions. El postflight sobre
els dumps aportats acaba amb exit2 de revisió vàlida en170,752s, amb40 fitxers
i sis directoris. Es rehashen independentment els827 artefactes, amb els
mateixos57 pins de runtime i46 de contractes abans/després i al codi actual.

La nova CLI `verify-package` s'ha executat realment sobre els787 artefactes:
exit0 en2,159s a la ubicació original i exit0 en2,525s després de reanomenar
el directori privat al mateix filesystem. La ubicació s'ha restaurat i no
s'han canviat els bytes. No es presenta aquest assaig com una transferència
entre servidors; la còpia amb noves identitats es prova als casos sintètics.
Cap de les dues execucions ha creat fitxers o obert connexions.

Els lots, vuit artefactes de dades UC011 i quatre CSV d'identitat conserven
els bytes C30. El report propietari conserva només els canvis de procedència
del codi existent; no s'ha reexecutat el consumidor UC011. Les sortides
d'inventari i els quatre recomptes SELECT-only publicats coincideixen amb
els del paquet privat actual. El report de preparació és acceptat pel binding
WEB existent; el report de postflight continua rebutjat com a paquet executable.

L'[evidència agregada](migracions-4bd-2026-10-29/continuation33-prepared-package-verification-proof.json)
conserva recomptes i resultats sense dades personals ni hashes dels dumps.

## Materials completats

La guia detalla el checkout complet, els originals privats, el paquet sencer,
l'empremta externa separada, els prerequisits i la verificació abans/després
del trasllat. La plantilla `operator_inputs.example.json` conté només camps
buits i noms de variables; és documental i no s'autocarrega als executors.

Les170 anotacions de revisió de destins conserven les polítiques pendents.
590 referències verificades permeten aclarir169 funcions o preservacions;
només l'ús actual de `web_dev.estat` continua sense acreditar. No s'afirma
que els writers administratius de holds, revocacions o referències genèriques
ja existeixin. La preservació i l'absència de síntesi històrica no autoritzen
cap estat buit o importació: la classificació executable131/170 no canvia.

## Límits conservats

Integritat del paquet, dades conciliades, aplicació i verificació del hosting
són estats diferents. Es conserven els3.075 absents i976 divergents de còpia,
els65 absents/31 divergents administratius, les revisions ACL i UC011.
Les dades i SQL amb contingut personal continuen fora de Git.

Cap SQL real a DEV/producció, importació fiscal, cobrament, registre/hash nou,
seed/grant, canvi manual de ledger, activació, desplegament o merge.
SIF>14 continua LAB-ONLY. Les proves MySQL anteriors mantenen els seus inputs
i abast; no es reetiqueten com una prova nova d'aquesta funcionalitat offline.
