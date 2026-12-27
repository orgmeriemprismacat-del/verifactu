# Consulta alumne V12 · recuperació de lectures i llistat exacte

27/12/2026 · revisió focal de la pantalla principal després de #2463; base main e7e5e302b9acae44943399c6bf57c4b479b51d29. No modifica els interiors dels modals.

## Canvis

- Cerca: els documents històrics que no compleixen el contracte del lector (caràcters, longitud o blancs marginals) no bloquegen la resta de la consulta. Es retorna el recompte separat de referències no consultables, sense normalització o fusió de documents. Es manté el límit de cercador de 2.000 coincidències.
- Client: validació del conjunt de DNI seleccionables i del recompte, unicitat i abast exacte de la taula. Un retorn incoherent és una fallada explícita. Reintents de lectura, retorn al mateix llistat i ordre quan falla la fitxa, invalidació d'una resposta antiga, concisió del títol i recompte singular/plural.
- Recuperació nativa: lectura WEB exacta independent de dades econòmiques i catàlegs; comprovació d'àncora i pertinença, visibilitat original (sense duplicats ni estats NULL), tipus i estat amb colors V12 i control d'informació no utilitzat com a destinació econòmica. Recompte, zero explícit, scroll interior i focus visible.
- Recursos de pàgina actualitzats sense substituir els canvis concurrents de pagador/altres modals.

## Proves locals

- PHP CLI WASM, sense connexió MySQL: lint dels fitxers PHP canviats; recuperació 29 PASS; àmbit DOM 28 PASS; llistat batch 32 PASS; cerca/contracte de documents PASS (Sodium no disponible, no verifica el camí criptogràfic positiu).
- Node: 21/21 fitxers de la suite Consulta alumne PASS; els casos de navegador de les suites V12 requereixen Chromium i jQuery i no s'han executat. Tests de transicions asíncrones cobreixen error de fitxa, retry, retorn a llistat, coincidència aliena, retry i recompte reduït. S'ha comprovat la branca vigent del guard de REGAL FAC044 (la fallada prèvia ja era corregida al main); no es modifica el circuit fiscal.
- No s'ha executat cap escriptor, migració o activació de flag. Cap acreditació d'HTTP/MySQL/estètica sobre hosting DEV/PRE/PROD.

## Acceptació DEV

Amb un compte QA autoritzat, dades de prova i els fitxers PHP, JS i CSS actualitzats: comparar amb V12 i original en viewport normal/estret, provar 0/1/múltiples resultats, DNI històrics no admesos, error de fitxa/llistat amb retorn i reintents, fitxa parcial amb estats i tipus, i comprovar que les lectures i permisos són els existents. No confirmar operacions de negoci. No GO de desplegament per aquestes proves locals.
