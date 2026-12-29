# AL-021 · Revalidació després de #2778 (29/12/2026)

## Base i abast

Main contrastat: `5d1ab30685d7786dbbd6719def4d32e59fa94e6d`, descendent del merge #2778 (`89ffa8c06765067bc264842531ae511c3587d6c0`). Els commits intermedis d'altres apartats no canvien els actius o serveis propis del pagador; s'han rellegit els fitxers compartits de Consulta alumne, factures i certificats modificats i verificat els seus SHA Git. No es modifica el codi funcional en aquesta PR documental. Es conserva DEC-INTRA-PAGADOR-V2-ENTRADA-2026-12-28-01 i la separació WEB/PAY/SIF, sense mandats recuperats, saldos, flags, desplegament o migracions.

## QA local

- `node intranet/tests/payer-v2-corrective.test.cjs`: 13 blocs PASS sobre el codi propi i les dependències rellegides a la base indicada; inclou presentació estructural V2, identitat del deute, titularitat de cobraments, previsualització, retirada, directori, fiscal/documental, ACL i contractes d'operació/recuperació.
- `python3 intranet/tests/payer-v2-entry-scope-sqlite.py`: 11 comprovacions de fixtures PASS, no contra la BD real.
- `node --check intranet/tests/payer-v2-dom.cjs`: PASS sintàctic. PHP CLI/Chromium executable no disponibles a la sessió local; no es declara execució PHP/MySQL ni paritat visual del modal en navegador.

## DEV real (lectura)

- Sessió iniciada correctament, cerca i consulta de fitxa / modal Consulta informació > Pagament accessibles.
- Filtre curs PROVA i Inscrit [1]: dos resultats inscrits individuals. Dades de l'edició no verificades i mètode de pagament no acreditat a la vista. Accés anterior PAY/OTP visible; no es mostra l'acció V2; avís: «El gestor del pagador requereix una matrícula individual inscrita amb una ordre de pagament única.» No s'ha demostrat que la causa sigui un IDPAG duplicat: no hi ha evidència econòmica i d'edició suficient a la vista.
- PROVA2 i PROVAM amb Inscrit [1]: cap resultat. Una consulta d'una matrícula històrica individual CLEE sense import/IDPAG acreditats també mostrà el mateix avís i l'accés PAY/OTP anterior. No és un control positiu d'elegibilitat.
- Cap canvi d'alumne, autorització, responsable, document fiscal, correu, diners o pagament executat. No s'ha verificat el desplegament efectiu de #2778 ni la visualització completa del modal V2 o els efectes d'escriptura.

## Estat i següent pas

IMPLEMENTAT a main; QA local parcial PASS; DEV connexió i lectures negatives PASS; NO GO operatiu. Per tancar la verificació cal una matrícula DEV de prova explícitament identificada (ID_INSCRIPCIO), CURS individual Inscrit [1] amb edició identificada, IDPAG positiu no compartit, evidència econòmica completa i ACL/gates vigents. Validar l'obertura i la maqueta acordada, les eines de directori, els fluxos de canvi i retirada, les factures i rectificatives, resguards, reintents/concurrència/rollback i permís de les accions. Fins llavors no es relaxa l'entrada ni es declara paritat visual/funcional DEV.
