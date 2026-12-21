# CUR-010 — increment de continuació 21/12/2026

Base 5db10a512eba430ceeaaecd2ebfaa75c943cd223; #2192 4830edaf51e72a188902cba4145846ec269be349; #2195 6c3b4690fad91a04b0fa25fad5aa3c9472a88d93; #2194 2f4b9f0eba5d5b2bded93d8f1b9086353705ab38; #2193 237e18433c260fa8fc9fe758a37929cc081da7a0. Origen selectiu: serveis i proves propietaris de les candidates, sense recuperar Intranet.php o el mailer global d'una branca anterior. El lector CUR-010/CUR-002, la UI integrada i la barrera HTTP de main romanen; el preview incorpora selector original d'alternatives i confirmació opcional al contracte privat. No canvis #2188/FAC044 ni motors de baixes.

| Fase | Lliurament i següent pas |
|---|---|
| 1–2 | Gestor i efectes privats conciliats; lock i validació InnoDB, 4 parells ordinaris i reobertura sense reactivar matrícules. Prova simulada; manca composició HTTP, fence transversal i verificació física. |
| 3 | Snapshot i renderer privats, gestió errors postcommit i plantilla específica de targeta; sense emissió. #2198: AcademicNoticePaymentRead depèn de HistoricalPaymentAccess::issueEnrollmentInvitation absent a main; no substituir serveis OTP actuals (revocació, revisió acadèmica, admissió de la invitació). Conciliar mètode amb el propietari de PAY, lector de fraccions i titularitat i intern ACL; no obrir endpoint fins que el contracte sigui efectiu. #2197: no substituir mailer global ni perdre signatura() de main; cal preparar envelope sense enviament sobre transport compartit acordat. |
| 4–5 | BatchPlan, selector alternatives, finalització acadèmica i classificació privades; el productor #2188/FAC044 de main es conserva. Falta propietari durable de request_id/UUID/manifest, fence inicial altes/PAY, relació fill→baixa #2113/#2211, receptor FAC044 i ACK recuperable, integració amb protecció #2182/#2223 i Redsys tardà. No usar la projecció WEB com a autoritat, ni interpretar X com ACK. PENDENT VALIDACIÓ FISCAL en els supòsits previs. |
| 6 | Planner específic i handoff de notificació de fills acreditats; oferta 25% amb asterisc i text IBAN preservat. Falta owner de staging/ACK i lectura d'evidència real, sense reenviar ni duplicar baixa individual. |
| 7 | Confirm HTTP continua 503, bridge només lectura; bloqueig legacy preservat. Falta connexió efectiva i UI de resultats diferenciats. No activar ni substituir barrera. |
| 8 | Proves locals següents; MySQL 8, HTTP ACL/CSRF físics, navegador, concurrència real, Moodle, PAY/OTP, SMTP, hosting NV. |

## Evidència local 21/12
PHP 8.5.13 CLI WASM, package @php-wasm/cli 3.1.72. No SSH, no BD real, no SMTP, no credencial d'escriptura. Les suites següents s'han executat amb exit 0:
- cur010-activation-pending-pure.php
- cur010-activation-pending-fakepdo.php
- cur010-activation-notice-snapshot.php
- intra-course-state-contract-no-db.php (61 PASS)
- intra-course-state-activation-composition-fakepdo.php (11 escenaris)
- test-course-status-communication-planner.php
- test-course-cancellation-academic-effects-no-db.php
- test-course-cancellation-batch-no-db.php
- test-course-cancellation-notice-handoff-no-db.php
- test-course-cancellation-preview-no-db.php

Comprovacions concretes: el bridge no ha canviat, confirm retorna 503, legacy Intranet.php falla abans d'escriptura; Template només afegeix paràmetre opcional, default conserva les instruccions originals. El lliurament és DOCUMENTAT / IMPLEMENTAT PARCIAL / PROVAT LOCALMENT per aquestes suites. No verificat a DEV, desplegat ni activat. No merge, flags, DDL, operacions reals ni modificació d'altres PR.

## Segon increment — consumidor PAY i coherència UI
El consumidor privat Cur010ActivationPaymentAdapter enllaça la resposta signada exacta de #2198 amb el snapshot individual i el planner. Comprova operació, edició, matrícula, IDPAG, família i hash de destinatari, imports i vigència estructural; descarta l'URL anterior abans de cada lectura i permet resoldre l'abast exactament una vegada. SifInternalApiClient::readCourseActivationNotice prepara la ruta HMAC fixa DEV; el servidor propietari i el control d'invitacions continuen pendents (no s'ha publicat ni invocat l'endpoint). IntranetCourseStateManager::withPaymentOwner compon el lector i resolutor; cap registre HTTP nou. A la UI es corregeix el límit de codi 50 i s'indica execució bloquejada en lloc de handler absent. El botó segueix disabled.
PROVAT PHP 8.5.13 WASM: cur010-payment-adapter-no-db, snapshot, composició (11 escenaris), UI i bridge (PASS); Node --check PASS. No acredita PAY real, vigència remota després de lectura, DB ni transport. El getter original de perfil SMTP pot llegir la configuració, però el pla no conserva la contrasenya; no s'ha realitzat enviament.
