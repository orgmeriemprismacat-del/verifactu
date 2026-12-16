# CUR-010 — composició QA de comunicacions 16/12/2026

Branca **QA aïllada, no release, no desplegament**. Base #2194 ec538e13; composició 47dc2628 i correccions 474f6db2. Prova conjunta 80fd43d9. No s'han fusionat les PR ni substituït fitxers complets d'Intranet.php d'altres branques. Les rutes i executors encara no estan connectats.

## Propietaris i fonts
- #2192 @8319b380: productor d'intents, lector i snapshot, dates i perfil original.
- #2194 @ec4aeaf3: plantilles, planner, còpies i abast PAY.
- #2195 @23ea16f9: gestor i contracte de transacció; sense adaptador canònic de staging.
- #2197 @6fce8777 sobre #2165: MailConfig, wrappers, PHPMailer privat i preparació diferida; Workspace OFF.
- #2198 @98155cc5: servei privat d'invitacions CURS/PACK/GRUP, gates OTP/DEV/PRE, no endpoint HMAC.
- #2193/#2188: executors massius no incorporats; el test consumeix el contracte del manifest amb dades sintètiques, no confirma cap baixa.

10/10 blobs nuclears rellegits a la branca conjunta i coincidents amb les revisions propietàries. No implica compatibilitat de totes les PR completes ni prova d'entorn.

## Correccions 16/12
- PENDENT tutor: no convertir l'apartat independent d'avisos d'alumnes en un nou gate; conservar el text i el recordatori originals.
- ACTIU: identitat canònica de l'edició al consumidor i coherència entre total, cobrat i pendent (max(0,total-cobrat)). Comprovació del snapshot autoritzat, no una font monetària nova. No canviar el tractament dels diners ni el criteri fiscal.
- IBAN i resguard originals.

## Evidència
PHP CLI local 8.4.24, runner focalitzat: lint PASS, **14/14** assertions PASS dels tres mètodes exactes de #2192 contrastats amb FNV-1a UTF-16 (build b741df4b, studentEligible 4fba9fe5, validateIntent 167c93df). Imports coherents (parcial, complet, impagat, sobrepagament sense pendent); rebuig d'imports contradictoris, identitat, edició, event i mètode absents. No és execució de la classe completa, de la suite del repositori ni de BD real.

Preparada la prova conjunta `php intranet/tests/cur010-comunicacions-composition-no-network.php`. Usa els PDO sintètics de la suite PAY, servei real d'invitacions, productor i planner reals, wrapper compartit i PHPMailer real en preSend (subclasse prohibeix send). No SMTP ni OTP real. **No executada**. Executar també en processos CLI separats:
```sh
php intranet/tests/cur010-activation-pending-pure.php
php intranet/tests/cur010-activation-pending-fakepdo.php
php intranet/tests/cur010-activation-notice-snapshot.php
php intranet/tests/test-course-status-communication-planner.php
php intranet/tests/intra-course-state-contract-no-db.php
php intranet/tests/intra-course-state-activation-composition-fakepdo.php
php intranet/tests/intra-mailconfig-workspace-no-smtp.php
php intranet/tests/intra-mail-envelope-no-smtp.php
php sif/tests/Unit/AcademicPaymentInvitationTest.php
```
No usar dades o credencials reals. L'ús de flags a les fixtures és local al procés de test, no configuració de runtime.

## NO-GO i dependències no substituïbles
1. El registre #1957 només admet els seus avisos PENDENT i transacció separada; no compleix el contracte de staging atòmic WEB de #2195. Sense un propietari canònic de l'event i ACK no crear una cua/taula nova ni fingir atomicitat.
2. #2198 requereix event vigent i imports acreditats. #2182 encara no té fence global/titularitat/cobertura històrica completa. No exposar endpoint HMAC que accepti únicament imports i event del JSON; UC42 consulta econòmica no atorga aquesta autorització.
3. #2188/#2193 encara no tenen executor massiu complet (fence altes/cobraments, manifest durable, reutilització expedients, fiscal zero diners, PAY i acadèmica). No crear executor alternatiu des de comunicacions.
4. #2197 Workspace OFF; cal validar configuració conjunta amb WEB, política QA DEV/PRE, PHPMailer i PHP8.5. UI #2189 continua bloquejada per executor.
5. Cap merge, DDL, Actions, deploy, SMTP real, flags, rectificatives, saldos, compensacions, devolucions automàtiques o AEAT.

No modifica l'inventari funcional global: #2195 n'és propietari i el CUR-010 continua PARCIAL/NO-GO. La composició QA no habilita runtime.
