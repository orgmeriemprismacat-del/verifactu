# Candidata CURS — lot 1: intenció PAY i retorn segur

**Data:** 14/10/2026. **Estat:** CANDIDATA PARCIAL, NO-GO d'activació. No és un paquet FTP ni una inscripció/pagament E2E acreditat.

## Encàrrec i autoritat

Meriem ha demanat «comença» després de concretar la primera fita: alta WEB → confirmació PAY → Redsys → liquidació SIF → projecció WEB → document i notificació. Aquesta tasca inicia una candidata separada; no interpreta l'encàrrec com una autorització de fusionar a main, desplegar, activar flags o executar operacions amb dades reals.

Aplica els contractes existents `DEC-GOV-2026-10-11-01`, `DEC-UC014-PAY-INTENT-2026-10-12` i `DEC-PAY-BILLING-CONFIRM-2026-10-12-01`. No introdueix política fiscal/comercial, termini nou d'un enllaç de cobrament ni exclusió d'altres variants. Els límits tècnics de sessió de #881 continuen candidats a qualificació del hosting, no es converteixen en GO.

Consultats AGENTS, protocol, entrada de vigència del registre i README pertinents; lectura parcial del registre extens, no revalidació de totes les decisions històriques. La [matriu P1](../../../00-control/05-qualitat-i-cobertura/matriu-canonica-p1-web-pay-sif-2026-10-14.md) i els dossiers continuen governant la resta del circuit.

## Fonts i combinació sense substituir main

| Font | SHA fixat | Tractament |
| --- | --- | --- |
| main | `7cb5a00398477989263df7ad8bc51eb1a85dcbe8` | Es preserva com a primer pare, inclosa la correcció GRUP V1 |
| #881 | `65d889037806185f50660801ff5e99c7077347e5` | Rutes i retorn CURS; 37 paths, dos lots existents |
| #874 | `574c6c11839bfd9e91da0140596a3ab7dbf7833e` | Sis paths del client estricte, test i documentació |

S'han contrastat les llistes de paths: #881 i #874 no se solapen. La composició parteix de l'arbre `abbe636ea8b824c1200ac65e925ad96c2969d55d` del test-merge GitHub `1177d930d02aafec5583e0d9bbfa94e4b125aaeb`, amb pares main/#881 verificats; s'hi afegeixen els sis blobs de #874. El commit propi conserva els dos caps font com a pares addicionals. **El test-merge existent no significa que #881 s'hagi fusionat a main.**

No es retargeten ni es tanquen les PR originals. Cap implementació paral·lela del retorn, callback, writer o SMTP. La candidata és una composició per validar; la revisió exhaustiva de tots els deltes heretats i la release completa continuen pendents.

## Resultat executable d'aquest lot

El checkout de #881 crida el client estricte de #874 i, abans de l'HTML/Redsys, guarda una correlació en sessió PAY. Els retorns OK/KO no acrediten el cobrament pel seu nom: JS → GET `ajax/consultar_estat_pagament_curs.php` → context privat → client HMAC → API SIF existent `/api/redsys/course-status.php`.

La nova prova `web/tests/course_candidate_intent_return_contract_test.php` encadena els clients i la sessió reals sobre respostes SIF sintètiques. Cobreix dues intencions, ID int/string exacte, ordre, moneda/import/terminal, HMAC de cada ruta, reconsulta sense recrear intenció, alliberament del lock de sessió, estats terminals, dos UUID obligatoris, timeout, selector aliè, sessió perduda, caducitat i entorn discordant. No crida l'endpoint de registre ni el checkout HTTP complet.

La correcció de vigència és acotada: **SUPERADA PER #881@65d8890**, només en aquesta candidata, la frase del README i dossier de #874 que deia que el retorn CURS no tenia consulta connectada. S'afegeix un avís al README i es conserva íntegre el seu cos anterior. La resta de conclusions no queda superada en bloc.

El runner de canals existent conserva totes les ordres anteriors i afegeix: test de client #874, prova creuada nova i runner de retorn #881. No s'afegeix un segon workflow ni es reconfigura GitHub Actions.

## Prova efectivament executada

PHP **8.4.24 CLI -n**, quatre fitxers runtime complets reconstruïts i contrastats amb els SHA de blobs de GitHub, sense checkout complet. No s'usen fitxers de configuració ni secrets reals; sessions temporals privades retirades al final. El test rebutja HTTP i una execució amb cURL carregat; el recompte esperat és explícit per evitar PASS amb una bateria incompleta.

```text
php -n web/tests/course_candidate_intent_return_contract_test.php
# 50 comprovacions PASS / 0 FAIL, exit 0
```

Dues mutacions locals de control detectades amb exit 1: comparació d'ordre sense respectar majúscules i retirada de verificació dels UUID de CONFIRMED. Fonts restaurades i 50/50 PASS reexecutat. Les mutacions no es publiquen com a canvis d'aplicació ni se sumen als 50 casos.

Lint de quatre runtime i test: 5/5 PASS. `bash -n` del runner modificat: PASS. Comparació local comprova que els bytes previs del runner i del README es recuperen retirant només l'addició d'aquest lot.

El self-test `.github/scripts/test-channel-route-checks.py` de la base no arribava a validar la fixture positiva: faltaven els scripts C-01/GRUP/rutes ja exigits pel runner. Defecte reproduït amb els dos blobs originals, abans dels canvis d'aquesta candidata. S'actualitzen només les fixtures explícites, es conserva la prova d'inventari PHP buit malgrat els nous stubs i s'afegeixen quatre negatives del lot CURS. **14 controls PASS** executant el runner real sobre fixtures; no són 14 suites d'aplicació. Cap ordre del runner s'elimina per fer passar el self-test.

**No reexecutats aquí:** els 76 casos heretats de #874, les suites PHP/JS/HTTP de #881, les suites reals completes de canals i la CI. Els resultats històrics es conserven, però no es recompten com a proves noves. No s'atribueix l'omissió de suites pures a MySQL.

[Evidència completa i pins](../../05-proves-i-evidencies/2026-10-14-candidata-curs-lot1.json).

## El que impedeix encara la primera inscripció completa

### A. Codi i integració

- **Alta real WEB:** no queda validada pel test de clients. Al main fixat, `web/ajax/enviarInscripcio.php` construeix tres `MailSMTPComvive` abans de l'INSERT d'inscripcions, i el constructor executa `send()`. És una troballa estàtica del camí llegit, no un correu real enviat en aquesta tasca. Cal separar persistència de notificació i recuperar l'alta sense repetir-la si SMTP falla. La #841 és del correu postpagament, no prova la correcció d'aquests correus d'alta.
- **Autoritat de la tarifa d'alta:** al tram llegit, la revalidació de tarifa al servidor és explícita per TIPUS_DESC=1; altres imports parteixen del POST. Cal seguir i tancar l'autoritat del preu ordinari abans de donar per acreditat el formulari. No s'afirma aquí una explotació o un càrrec real amb import alterat.
- **#835, #838, #839 i #841:** no incorporades en aquest lot. La precisió monetària, les relacions de documents WEB, els reforços de callback/worker i el consumer SMTP s'han de consolidar sense duplicar-los. La projecció de saldo ja integrada no substitueix #838.
- **Release:** conservar la correcció de #860 i reconciliar el generador amb el delta de retorn de #881; inspeccionar el paquet complet i dependències transitives. No usar aquesta branca parcial com a fitxer ZIP de desplegament.
- **Composició del checkout i recuperació:** cal qualificar el guard de confirmació preexistent amb Origin/no-referrer, el comportament SameSite real després del banc i les dependències del document. El test directe de remember no acredita que totes les navegacions prèvies hi arribin.

### B. Configuració, dades i prova d'entorn

WEB-DEV `web_dev` i PAY-DEV `sif_dev`, mateix entorn, configuració privada i curs/edició/tarifa de prova coherents. La migració històrica del 13/10 es preserva; no bootstrap, backfill ni VERIFIED massiu. Cap consulta/escriptura a les BDs live feta aquí.

Les proves MySQL destructives continuen ajornades fins a executor i BD aïllats autoritzats. No s'ha creat `sif_test`, instal·lat un executor remot ni usat un worker com a URL pública. Hosting per FTPS, navegador i phpMyAdmin, sense pressupostar SSH. Callback Redsys sandbox, worker, assignacions/factura, writer WEB, PDF/QR, SMTP de proves i AEAT s'han de verificar sobre la mateixa release abans de GO.

**Estats separats:** DOCUMENTAT i IMPLEMENTAT en candidata; PROVAT només el contracte de clients/sessió indicat; CI/E2E/hosting NO ACREDITATS; main i PROD intactes; DESPLEGAT NO.
