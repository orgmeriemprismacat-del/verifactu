# UC-118 — revisió real abans d'integrar a main

Data: 27/10/2026. PR de treball: #1370. Validació ajornada: #1368.

## DEC-UC118-INTEGRACIO-MAIN-2026-10-27-01

**ACORDADA expressament per Meriem:** «SI LA IMPLEMENTACIÓ ESTA COMPLETA INTEGRA-LA AL MAIN».

Autoritza integrar el codi complet pel circuit ordinari de PR, preservant el main vigent i les dependències propietàries. Les proves continuen ajornades segons la instrucció anterior registrada a #1368. La instrucció supera la restricció anterior de no fusionar sense una nova autorització; no autoritza desplegar, activar flags, aplicar DDL, fer FTP, enviar correus reals, cobrar, emetre factures o trametre a l'AEAT.

Alternatives descartades: fusionar una candidata amb conflictes sense reconciliar, substituir fitxers compartits per versions antigues o exigir les proves ajornades com si fossin una nova decisió de la responsable. La reconciliació del codi i la validació funcional són pendents diferents.

## Correcció de les afirmacions anteriors

El HEAD real de #1370 a l'inici d'aquesta revisió era `612f4918228daaf71e629c0f326010df5defd531`. Les descripcions de PR/issue i la resposta de xat anteriors anunciaven aquests commits sense que les operacions Git haguessin reeixit:

- `19c62fe137ea80ff49815af60c67aab493a2eade`;
- `c45c89ae9c626da088aa67f78bbec2cc89c0c30f`;
- `f1cb71ebdc21f91f26928c37066c82f5687fd28`.

**Es retiren aquestes referències com a evidència de publicació.** No s'han de copiar a noves fitxes ni utilitzar per desplegar. Tampoc queda acreditada la compilació PHP anunciada en aquell tancament; no es reclassifica com a PASS ni com a prova executada en aquesta revisió.

El commit real `612f4918228daaf71e629c0f326010df5defd531` sí que conté el monòlit reconciliat, tres controladors, formulari, JS i proves de consentiment, sobre les peces SIF/WEB dels dos commits precedents. Això no equival a reconciliació amb el main actual.

## Correcció efectivament publicada

**Commit:** `49e7948a93dcbb82d005fd42151a049be82eedef`.
**Arbre:** `c60f25742075c393c7aa45e922728d1b7988aaf6`.

Canvis rellegits mitjançant el diff de GitHub abans de moure la branca:

1. `sif/config/pay-domain-deployment.json`: exclusivament sis addicions a `webFiles`, sense modificar la resta del manifest de la branca:
   - `ajax/afegirAlumne_desompteGrup.php`;
   - `ajax/enviaDades_DescompteGrup.php`;
   - `ajax/mostrar_resum_dades_descompte_grup.php`;
   - `ajax/mostra_dades_curs_i_grup.php`;
   - `js1619773569/mostrarDescompteGrup.min.js`;
   - `pagina_descompte_grup.php`.
2. `scripts/uc118-uc091-native-gate.cjs`: runner WEB recuperat del blob existent `a46987b6ff4270de3072d04900529462a727ad37`. El fitxer no existia al HEAD anterior. Inclou inventari, lint i contractes PHP/Node; **NO EXECUTAT**. El runner SIF `scripts/uc091-sif-native-gate.cjs` continua separat: no s'afirma haver publicat el wrapper conjunt anunciat anteriorment.

La publicació ha estat fast-forward amb `expected_sha=612f4918228daaf71e629c0f326010df5defd531` i `force=false`.

## Integració encara pendent, no pas proves imposades de nou

Main contrastat: `5e5a7f90c21bed9f7ed574969fbda4fc57389e81`.

En redirigir #1370 a `main`, GitHub informa `mergeable=false`. En aquell tall la comparació mostra 216 commits exclusius de la candidata i 468 de main, amb 365 fitxers al diff de PR: inclou història anterior d'UC-016, no només els tres increments UC-118.

S'ha construït el commit **desconnectat de qualsevol branca** `b5e303488d58d9ab5dd280415afee4c78abb08e9` per inspeccionar vuit fitxers contra el main exacte. És exclusivament un comparador i **NO una candidata per fusionar**. La lectura del seu diff demostra que copiar directament el manifest antic damunt de main eliminaria entrades recents d'UC-080 i UC-111, incloses APIs de documents externs, serveis de permisos i dependències de la promoció docent. No s'ha publicat aquesta substitució a main ni a la branca de treball.

Pendents de codi/integració:

- Construir la unió del manifest amb el main vigent, preservant les dependències d'UC-080, UC-111 i les altres UC; no resoldre el conflicte triant íntegrament el manifest vell.
- Reconciliar selectivament el consumidor `RedsysGroupPaymentIntentService.php` i les dependències UC-016/UC-088 del seu origen. No assumir que tots els helpers de la branca apilada ja existeixen a main.
- Revisar els fitxers WEB i els contractes de regressió sobre l'arbre resultant; publicar una candidata integrable i comprovar-ne els SHA reals abans de fusionar.

No s'afirma que aquests pendents siguin només QA o configuració: són reconciliació efectiva del codi encara no acabada.

## Estat del lliurament en aquesta revisió

- Increments identificats: **IMPLEMENTATS EN BRANCA**.
- Completitud de la candidata integrable amb main: **PENDENT DE RECONCILIACIÓ**.
- Validació funcional i d'entorn: **AJORNADA a #1368; no executada**.
- Fusió a main: **NO EFECTUADA**.
- Desplegament, DDL, flags, SMTP, Redsys i AEAT: **NO EFECTUATS**.

L'autorització de la responsable ja consta; el pendent no és demanar-la una altra vegada. Aquest document substitueix les afirmacions no acreditades de tancament global que figuraven a les descripcions, sense esborrar la història dels commits reals.