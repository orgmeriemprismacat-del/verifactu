# AL-021 · Impacte del canvi i abast de la retirada (29/12/2026)

## Abast i contracte

Revisió focal del main posterior a #2751 sobre la maqueta acordada Consulta-alumne-Pagador-v2. Només els actius del gestor (JS i CSS), dues proves específiques i aquesta evidència. Es mantenen el shell comú, la decisió DEC-INTRA-PAGADOR-V2-ENTRADA-2026-12-28-01 (CURS individual Inscrit [1], IDPAG únic i evidència econòmica), els propietaris reals, les regles ASSIGN/REPLACE/RELEASE, la titularitat dels cobraments, la cobertura de documents fiscals, la retirada OTP independent i la recuperació exacta dels resguards. No hi ha una nova decisió funcional, mandat obligatori, saldo, escriptura de diners, activació de flag, migració o desplegament.

## Correccions

- El resum «Què canviarà?» i la confirmació mostraven «Sense canvi» per al responsable del pendent, sense identificar l'entitat que el conserva. Ara llegeixen l'assumpció acreditada (no el contacte OTP) i el pendent actual; distingeixen manteniment, proposta d'assignació/substitució, retirada, assumpció anterior a revisar, liquidació i absència d'assumpció registrada. Si falta identitat no es fabrica; no atribueixen automàticament deute a l'alumne.
- La retirada OTP només es pot confirmar quan la resposta coincideix amb l'abast visible: versió, matrícula, IDPAG, curs, identitat/correu autoritzats, imports, estat i responsable del deute, cobertura fiscal i context d'accés/QA. El mateix contracte s'aplica a les previsualitzacions de pagador, correu i PAY. No es canvien els controls de servidor ni s'accepta un ticket incoherent. Una resposta incompatible deixa la retirada sense confirmació; no reenvia.
- El resum i la confirmació recuperen les línies i l'avís destacat del disseny V2, en CSS encapsulat, amb la paleta corporativa #486aa9 / #f0f8ff. Versió de l'actiu CSS 20261229-2. No es modifica el CSS general.

## Evidència i límits

- Node: 13 blocs PASS, incloses respostes de retirada i proposta amb versió correcta però matrícula/IDPAG/contacte/imports/cobertura/deute diferents, i les variants del resum del pendent. SQLite: 11 comprovacions de l'SQL d'entrada PASS. Contra el lector compartit vigent i el client SIF rellegit a main 0714f6865752d691ed0bc353fa76f941f52ac4cc; no es publiquen canvis d'aquests fitxers. Sintaxi JS i generador DOM PASS; fixture DOM ampliada i generada, sense navegador Chromium executable ni PHP CLI. No s'acrediten proves MySQL ni HTTP d'escriptura.
- Sessió DEV de la verificació immediatament anterior: login renovat malgrat retorn DEV_ACCESS_CSRF_REQUIRED (tornar va mostrar sessió iniciada); fitxa de prova accessible i onze matrícules, cap en estat Inscrit [1]. La següent sessió tornà a caducar (401). No s'ha obtingut una matrícula elegible ni obert la superfície V2 real. La comprovació de la maqueta ha estat estructural, no de píxels ni responsive en el hosting. Cap registre real alterat.

## Estat

IMPLEMENTAT, QA local parcial PASS; NO GO operatiu. Per tancar l'evidència cal una matrícula DEV individual Inscrit [1], amb IDPAG únic, evidència econòmica i permisos, i el desplegament efectiu dels actius. Provar DOM / PHP / MySQL, ACL, ASSIGN/REPLACE/RELEASE, retirada/recuperació, directori, OTP i fiscal documental en entorn controlat, sense modificar altres apartats ni recuperar mandats eliminats.
