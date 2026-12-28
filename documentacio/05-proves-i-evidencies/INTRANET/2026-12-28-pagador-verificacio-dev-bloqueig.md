# AL-021 · Verificació real DEV de lectura (28/12/2026)

Meriem autoritza accedir a les seves fitxes de prova de DEV. Comprovació estrictament de lectura des de la interfície real amb sessió autenticada i autoritzada, sense dades personals, captures, identificadors o credencials en aquest document. No s'ha modificat ni creat cap registre, enviat correu, emès OTP, desplegat, executat migracions ni activat flags. Base de contrast de codi: 97fcb63bcb3e86fe5584fa38fbe796f75208e288; #2592 integrada prèviament. No s'acredita equivalència del binari desplegat amb main.

## Resultats observats

- PASS: inici de sessió (recuperat després de caducitat), shell, menú, cerca i obertura de fitxa de prova autoritzada.
- PASS: obertura del modal `Consulta informació` i pestanya `Pagament` en dues matrícules CURS individuals amb import pendent. El resum WEB mostra un pendent; el detall no acredita les dades econòmiques.
- FAIL/BLOQUEIG: en tots dos casos apareix «Dades de pagament no disponibles o sense permís de consulta econòmica. No es pot confirmar l’estat del pagament.» El botó `Gestionar pagador` i el resum del gestor són absents (no només ocults; zero elements `.payer-v2-open,.payer-v2-summary`). El reintent explícit de la lectura del primer cas reprodueix el resultat.
- HTTP de document 200; el navegador també observa respostes 503 de `wallet_summary` de la pàgina general. Aquesta observació no prova que la consulta del pagador falli per la mateixa causa.
- Els dos casos observats tenen estat WEB No inscrit [0]. El codi de main exigeix `INSC CURS='1'`, individual, IDPAG no compartit al servei específic i altres guards; cal una matrícula elegible per a la prova del circuit. No es modifica l'elegibilitat ni es dedueix que aquesta sigui la causa de la lectura econòmica fallida.

## Diagnòstic delimitat, no verificat al servidor

`IntranetEnrollmentPaymentReader::read` retorna `unavailable()` davant d'una excepció, amb exactament aquest missatge genèric. Abans del render verifica l'àmbit WEB i consulta l'evidència SIF de mitjans de pagament. El render només crea `.payer-v2-open` amb `payerEntry`, individual, revisió buida, font activa, `INTRA_PAYER_V2_DEV=1` i `SIF_ENV=development`; l'entrada exigeix també OTP habilitat i ACL vigent. `IntranetPayerV2::dispatch` torna a validar gates, sessió i autorització. El navegador no permet afirmar quin flag o ACL és efectiu ni quina excepció s'ha produït; cal inspecció del diagnòstic segur `INTRA_DEV_ENROLLMENT_PAYMENT_READ_UNAVAILABLE` al hosting DEV i la ruta/credencial de lectura dels propietaris. No fer fallback, relaxar ACL, moure la frontera del motor de diners o activar flags unilateralment.

## Estat

**NO GO operatiu.** El gestor està implementat a main; a DEV no ha estat accessible en la mostra. Paritat visual del gestor, directori, fiscal, ASSIGN/REPLACE/RELEASE, READ_LINK, retirades, justificants, confirmació, OTP, SMTP, rollback, concurrència real continuen NV. Després de recuperar lectura acreditada i una matrícula elegible, repetir la comprovació visual i de previsualitzacions abans d'autoritzar cap mutació real. 
