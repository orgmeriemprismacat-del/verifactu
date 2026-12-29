# AL-021 · Responsables de l'entitat en reobrir el gestor (29/12/2026)

## Abast i contracte

Segona revisió després de la fusió #2730. Es conserva la maqueta acordada Consulta-alumne-Pagador-v2, el CSS propi, el shell i els contractes vigents de transitori; només es modifica el JS del gestor i les proves específiques. No es canvien els propietaris WEB/PAY/SIF/INTRANET, la titularitat, IDPAG, factures emeses, mandats, deute, elegibilitat ni cap flag. La decisió DEC-INTRA-PAGADOR-V2-ENTRADA-2026-12-28-01 (CURS individual Inscrit [1], IDPAG únic i evidència completa) continua vigent.

## Residus reals corregits

- En reobrir un perfil desat amb ID d'entitat, el selector mostrava només el responsable de la matrícula i «Nou responsable». Ara es consulta l'operació existent `entity_detail` del directori autoritzat i s'afegeixen les opcions acreditades del responsable principal actual (si difereix) i els complementaris, sense duplicats. La consulta és independent de l'edició: no modifica les dades, la proposta fiscal, l'estat de deute, ni la revisió que habilita una modificació de directori; cal la cerca explícita i els controls existents per sincronitzar. La resposta d'una altra entitat, una fitxa incompleta o una consulta fallida no substitueix el perfil.
- El canvi explícit de responsable afecta la proposta contextual, sense actualitzar automàticament el directori. Es manté «Nou responsable» i la selecció diferenciada; els contactes complementaris no habiliten actualització del responsable principal.
- La cerca rebutja projeccions malformades en lloc d'entrar en error JS. La confirmació/previsualització requereix que el servidor retorni exactament entitat, responsable, motiu, matrícula, IDPAG, preu, cobrat, pendent, estat de deute i cobertura fiscal del context, a més de les opcions explícites. Permet la normalització fiscal canònica de camps textuals. Els límits de correu i motiu coincideixen amb els 254 del servidor (altres camps 150).

## Evidència

- 12 blocs Node unitari/estàtic PASS, 11 comprovacions de l'SQL d'abast en SQLite PASS. JS i generador DOM: sintaxi PASS. Ampliada la fixture DOM per reobertura amb responsable desat diferent del principal, contacte secundari, proposta fiscal intacta i sense sync; generada amb jQuery local. Chromium executable absent i PHP CLI absent: proves DOM/PHP/MySQL/HTTP reals NV.
- Reexecució al lector general del main vigent; la #2730 continua integrada. No es modifica el lector compartit.
- DEV real abans d'aquesta candidata: sessió renovada (el primer retorn mostrà DEV_ACCESS_CSRF_REQUIRED, tornar a la pàgina anterior va mostrar sessió iniciada). Consulta del cas de prova i pestanya Pagament PASS: lectura WEB, pendent positiu, accés OTP anterior i avís explícit que el gestor V2 requereix matrícula individual inscrita amb ordre única. Zero botons V2. Observada la referència al CSS propi de #2730 en el DOM de la pàgina; la lectura directa de l'actiu fou bloquejada pel navegador, no s'acredita renderització ni càrrega efectiva. Amb la matrícula No inscrit [0] no és possible verificar el gestor V2 real, incloses les opcions de responsable.

## Estat

IMPLEMENTAT; QA local parcial PASS. GO integració de codi sol·licitada; NO GO operatiu. Provar a DEV amb matrícula individual Inscrit [1], IDPAG únic i evidència econòmica completa, o acord explícit i versionat si s'ha d'ampliar No inscrit [0]. Confirmar la publicació efectiva dels actius i paritat visual, directoris/responsables, ASSIGN/REPLACE/RELEASE, OTP, documents, ACL i idempotència en entorn real. No s'han modificat dades, activat flags, executat migracions ni desplegat.
