# CUR-010 — Gestor compartit simplificat (DRAFT / NO-GO)

## Rectificació 15/12/2026

Meriem confirma que no calen les dues taules candidates del gestor i que l'anul·lació massiva ja té el circuit funcional acordat. Es retira el DDL candidat i la dependència del journal genèric. No s'ha aplicat cap migració. No es proposa una altra taula ni es reobre la decisió de l'anul·lació. Substitueix el contracte inicial d'aquesta PR i el comentari inicial a #2188 en allò referent al journal propi.

Referències: #2177 (mode transitori), #2193 (impacte i contracte ANUL·LAT), #2188 (productor), #2113 (baixa acadèmica), #2181 (expedients i reserves), #2182 (motor compartit), #2112 (canvi posterior), #2180 (retorn efectiu), #2192 (ACTIU/PENDENT), #2194 (comunicacions), #2196 (arquitectura comuna).

## Operativa

Conservar la pantalla i el procediment original «Guardar canvis i enviar missatges» i els punts comuns Intranet.php / mostrarMain.php. JS i gateway públic corresponen a la integració amb #2189/#2191. Una confirmació de l'operador, no una pantalla de passos tècnics.

- ACTIU / PENDENT: POST amb sessió, ACL READ+WRITE, origen i CSRF. Una transacció WEB, relectura i bloqueig d'edició, ús de Cur010ActivationPendingEffects::stage de #2192 amb el mateix PDO i port compartit de notificacions. Comprovar estat final i commit. Si l'estat ja és el destí, no repetir la mutació ni enviar avisos; retornar ALREADY_TARGET, que no és prova d'ACK de la petició. Si l'estat difereix, STALE_EDITION, recarregar. No hi ha prepare persistent ni resume genèric. El control de reintents d'avisos correspon al circuit compartit; no reenviar a cegues, ni reclamar idempotència completa davant d'ABA o ACK perdut fins que els serveis propietaris acreditin la correlació i els fences.
- ANUL·LAT: reutilitzar el pla intern de #2193 i el circuit acordat; la vista prèvia/fingerprint visual és opcional, sense convertir-la en requisit de l'execució. El desament habitual és la confirmació. Relectura i validació sota els fences del circuit propietari; si s'ha mostrat la vista prèvia, comprovar també el fingerprint present. Circuit #2188/#2113/#2181/#2182. Una confirmació per edició, amb motiu original CURS ANUL·LAT; sense decisions econòmiques individuals. Baixes acadèmiques automàtiques, diners preservats, expedients Pendents de decidir per lots acreditats, factures amb revisió independent, invalidació d'enllaços i control de callbacks tardans. #2112 resol canvis posteriors, #2180 registra retorn extern efectiu. No reobrir la matrícula, no moure PAGAMENT sense moviment real. Reutilitzar identificadors, evidències i recuperació del circuit propietari; no duplicar-los en un journal de curs. El port IntranetCourseCancellationPort ha de validar impacte i estat anterior real sota els fences canònics, garantir idempotència i reconciliar ACK amb els serveis propietaris; no hi ha adaptador real d'execució en aquesta branca. Mantenir bloqueig mentre manqui. La recuperació no depèn d'un nou circuit genèric de resume/status.
- Reactivació d'una edició anul·lada: no reactivar matrícules automàticament; l'handler acadèmic específic encara no és a #2192, per tant no s'exposa en aquesta candidata. No és una nova decisió funcional.
- Comunicacions: preparar després de confirmació, no SMTP des del gestor; delegar al circuit compartit i projectar els flags existents després d'ACK acreditat. La connexió entre l'escriptura WEB i el mecanisme comú encara no està integrada; no forçar outbox fiscal ni inventar FK, ni afegir taules d'aquest apartat. DEV sense destinataris reals.

## Contracte privat

IntranetCourseStateCommand::run: POST JSON, autentica actor des de sessió, ACL exacta READ+WRITE i CSRF course_state. Factory privada encara no publicada.

- preview_cancellation: action, edition {any,mes,curs}, from. Delega al port d'anul·lació i retorna només el resum autoritzat i el fingerprint del propietari. No efectes.
- confirm: action, edition, from, to, reason (pot ser buit; no és nova justificació obligatòria), request_id (32 hex, conservar per a la mateixa petició), fingerprint (null en ACTIU/PENDENT i en el desament habitual ANUL·LAT; SHA-256 només si s'ha utilitzat la vista prèvia opcional), confirmed=true. La clau de petició és correlació, no prova d'ACK ni autorització. El port conserva la signatura string per compatibilitat amb CourseStatusPreviewBridge de #2189: cadena buida és absència de preview, MAI absència de validació. El propietari construeix el pla intern server-side sota els seus locks i ha de vincular la clau al seu registre canònic; en cas d'incertesa, consultar els registres dels propietaris i no repetir a cegues.
- En ACTIU/PENDENT, el gestor usa l'estat real de curs i retorna ACADEMIC_APPLIED, ALREADY_TARGET o STALE_EDITION. El resultat acadèmic no acredita l'enviament dels correus. No assumeix que totes les escriptures externes respectin el lock. assertReady s'executa ara dins la transacció, sota el bloqueig de curs, amb request_id per impedir replays antics (ABA) mitjançant evidència del propietari; sense adaptador real, 503.
- En ANUL·LAT el gestor retorna el resultat del circuit propietari, sense transacció WEB externa sobre operacions distribuïdes. Sense adaptador, 503.
- No hi ha cap registre ni taula propis de CUR-010. No es modifiquen Intranet.php, controlador de pantalla, codi d'altres PR o DDL de serveis compartits en aquest canvi.

## Validació pendent

La prova pura actualitzada valida identitat, parelles, mètode/origen i payload, confirmació explícita, fingerprint opcional, bloqueig sense adaptadors i absència de les ordres prepare/resume/status. No acredita sessió, SQL o execució real.

NO-GO: adapters #2192/#2194 i #2193/#2188, compatibilitat de contractes, permisos reals, InnoDB i índex real d'edició, fences amb altres escriptors, reintents i reconciliació entre sistemes, PHP 8.5/MySQL/HTTP i proves conjuntes. Vegeu l'evidència local de les dues suites a continuació. PHP 8.5/MySQL real/HTTP no executats. No es canvien decisions de negoci, ni es demana una nova decisió de l'anul·lació. Cap merge, desplegament, migració, flag, SMTP, rectificatives, saldos, compensacions o AEAT.

## Conciliació 15/12, 19:59 · continuació

- #2193 @308eece: aclariment funcional ja registrat: filtre original de baixa massiva INSC CURS='0', altres estats oberts REVIEW; la vista prèvia no és obligatòria. No ampliar la selecció a 1/M ni imposar una pantalla nova. CourseCancellationAcademicEffects finalitza els canvis locals sota evidència canònica. #2195 accepta confirmació ANUL·LAT sense fingerprint visual i conserva la signatura del port de #2189 @a99997d7. El bridge de #2189 continua PREVIEW ONLY; no obrir confirm abans d'integrar els serveis.
- #2188 @05c0720: productor parcial, sense executor complet; l'acord de negoci es manté però encara no existeix un adaptador d'execució verificat que enllaci productor, #2113, PAY, finalitzador i correus. No construir un segon productor ni journal en aquesta PR. 
- #2192 @bdd58dc: stage compatible amb el gestor en transacció; revisar ACK compartit i salvaguardes REGAL del legacy amb el propietari. ANUL·LAT→ACTIU/PENDENT és política de reactivació acadèmica explícita sense reactivar matrícules; encara falta handler que la implementi. No confondre indisponibilitat tècnica amb prohibició funcional.
- #2194 @e3977e1: reutilitzar COM-007, snapshot per matrícula i flags post-ACK; encara manca una passarel·la no fiscal durable que garanteixi el handoff entre WEB i correus. El port queda tancat, no usar transport fiscal fals ni crear taula.
- #2196: arquitectura comuna; #2191: lector únic, no duplicar consultes de negoci.
- No canvis a les branques dependents; coordinació via comentaris. Validacions reals i rutes bloquejades, sense DDL.

### Evidència local 15/12

PHP 8.4.24 CLI, cap Actions. Còpies temporals de fitxers obtinguts de GitHub, git hash-object concordant; lint correcte dels cinc PHP. Sense accés al hosting, a MySQL, a serveis SIF/PAY, Moodle ni SMTP.

- `php intranet/tests/intra-course-state-contract-no-db.php`: **56 PASS**. Contracte POST/origen, JSON, confirmació habitual ANUL·LAT sense preview, preview opcional, delegació sense transacció pròpia, rebuig de BD/tx incorrecta, bloqueig sense adaptadors. Blobs command 68cccd06434ceb0270c659e4364e55726b67b359, manager 581439a5d27a85be29e5f181a75e3b2122b65a2a, suite 356abae4da532dcbc783a1b243cdad322b21391e.
- `php intranet/tests/intra-course-state-activation-composition-fakepdo.php`: **6 escenaris PASS**, composició local de #2195 i el fitxer real de #2192 (blob 14d32c6ac94e4d172eb21be7e6a6a4e6c4ab9ac8; suite acc95050cf149d612a564ec5cb2b6c6bb00e7671). ACTIU↔PENDENT, intencions en transacció, ja a destí, stale, fallada del port d'avisos, rebuig de la prova de readiness. Simulació PDO; no comprova sintaxi SQL contra MySQL ni durabilitat dels avisos. El fitxer de #2192 no es copia a la branca, cal compondre'l en QA. No reprodueix concurrència real ni un canvi A→B→A; cal evidència canònica de l'operació.

### Contractes encara no disponibles

- #2188 reserva amb UUID d'event i manifest durable per matrícula, mentre #2195 rep request_id de 32 hex; l'adaptador propietari ha de resoldre el mateix event persistent per al mateix request, no crear un UUID nou a cada reintent ni reconstruir lots després de la reserva. No es pot declarar execució integrada pel fet d'existir reserve().
- #2193 finalitzador local no és el fence inicial PAY/WEB. Abans d'usar-lo, el circuit canònic ha d'acreditar handoff/roster i protecció d'altes/pagaments. Es manté filtre original de matrícula 0.
- #2192 i #2194: staging real de notificacions no fiscals / ACK amb correlació, reintents i protecció DEV (COM-007). No substituir amb una closure que retorni true o enviï correu, ni amb una segona cua. Verificar predicats REGAL legacy i reactivació explícita sense reactivar baixes; no ampliar política.
- #2189 continua PREVIEW ONLY. No obrir l'endpoint de desament fins a resoldre aquests punts i QA conjunta; conciliar inventari CUR-010, contracte de resposta i resum postoperació.

## 16/12 — composició QA i impediments
Branca de proves `integration/cur010-comunicacions-20261216` @55773453 amb peces privades exactes #2192/#2194/#2195/#2197/#2198, 10/10 blobs nuclears verificats; no release ni integració de PR completes. Prova conjunta preparada no executada; 14/14 comprovacions focalitzades #2192 amb PHP8.4.24 no acrediten gestor/SQL. #1957 no és un registre genèric i opera en transacció separada; #2113 té preparació WEB individual amb PK enrollment_id, no acredita un event CUR-010 per edició. No reutilitzar-los amb significat diferent ni inventar atomicitat. Mantenir 503 fins propietari real de staging i assertReady, fence compartit, execució massiva #2193/#2188, economia #2182 i UI #2189. No crear taules ni bypass, no merge/deploy.


## Acord 16/12 — retirar bloqueig del registre de notificacions
Meriem aprova explícitament eliminar l'exigència atòmica d'avisos per al canvi ordinari. El gestor usa lock d'edició i transacció WEB, selecció en memòria, commit i comunicacions postcommit (comptadors selected/accepted/qa/review/not_sent). No exigeix stageNotice ni assertReady extern; aquest darrer és opcional per a protecció acadèmica addicional, no registre. Sense mailer o amb error SMTP/PAY no es desfà l'operació acadèmica. ALREADY_TARGET/STALE_EDITION no reenvien. withCommunications connecta el productor #2192 i la preparació MailSMTPComvive #2197; DEV prepara sense SMTP per defecte. QA autoritzat mai acredita flag real. #2193/#2188 mantenen les seves garanties econòmiques i de recuperació; no s'han activat. No garanteix recuperació automàtica dels avisos si cau la petició ni replay ABA durable. Ruta HTTP #2189 continua preview-only.
Evidència real: PHP CLI 8.4.24, 11/11 escenaris PASS amb PDO simulat. Gestor i suite contrastats amb git hash-object (f2949d90c55979160b53d326f0b7d62b1ed9f42b i cdfcb0444b5a1d531d0adf98d6b678526efeea3b); mètodes stage/stateChange/studentEligible/noticePlan i rows de #2192 contrastats FNV-1a f92e291d/ef1a4018. No classe ACK completa ni MySQL/HTTP/PHP8.5/SMTP. Branca QA integration/cur010-comunicacions-20261216 @28f63ee2; 4 casos postcommit de composició completa preparats, no executats. No merge ni deploy.

## 21/12 — conciliació de continuació

La composició privilegiada continua **sense registre HTTP d'execució**. Es recupera #2192 i #2195, el renderer #2194 i la planificació/finalització privada #2193. El transport predeterminat de la composició és explícitament `not_sent` (renderització sense SMTP ni transferir credencials al pla (el perfil reutilitza el getter original)); no substituir el mailer global de main per la versió antiga de #2197, que elimina `signatura()`. Les crides QA continuen reservades al transport autoritzat. En manca el propietari de la composició real. El bloc de pagament específic ACTIU és targeta sola; la plantilla compartida sense el paràmetre conserva el contingut de main. Cap canvi a la resta de mètodes de Template, Intranet.php o CourseStatusPreviewBridge.php.

El port d'anul·lació admet confirmació ordinària amb fingerprint opcional; la previsualització segueix READ ONLY i el confirm HTTP retorna 503. El selector d'edicions alternatives, batch plan, finalitzador acadèmic i handoff de notificacions són serveis privats, no un executor durable. No s'inventa el propietari de manifest, UUID, ACK ni fence.

## Resum postanul·lació (22/12/2026)

Millora de presentació sol·licitada per la responsable: després de confirmar o recuperar una anul·lació, la mateixa vista CUR-010 mostra una targeta amb edició/referència original, baixes acreditades sobre roster congelat, expedients vinculats, reserva inicial acreditada i comunicacions per destinatari (alumnes, tutors, resguards i còpies internes). No s'afegeix cap regla econòmica, nou servei operatiu ni persistència: `CourseCancellationOperationSummary` és una projecció pura dels rebuts existents; el terminal es reconstrueix del rebut original (no de l'estat WEB posterior). Una dada no acreditada es mostra desconeguda; un ACK QA no equival a enviament natural i una reserva inicial no és saldo actual ni devolució executada. Enllaç al gestor de devolucions existent, no filtrat per operació; la transferència manual de diners a Consulta informació continua sent responsabilitat del circuit existent. Es pot tancar el resum i recuperar una operació incompleta amb la referència original, sense crear una de nova. Cap canvi de gates/ACL/rutes d'escriptura, cap enviament real, migració o desplegament.

Evidència local: `sif/tests/course-cancellation-operation-summary-no-db.php`, `intranet/tests/course-cancellation-summary-ui.cjs` (DOM simulat) i regressió de recuperació `intranet/tests/cur010-durable-manifest-fakepdo.php`. Validació UI en navegador contra HTTP/MySQL i transport real pendent de l'autorització operativa existent. No equival a GO.

Ajust de resum abans del merge: cada reserva monetària acreditada consulta l’estat vigent del seu cas FAC044 amb el mateix ACL per actor i matrícula exacta. La política canònica separa autorització pendent de cobrament/retorn i reserva encara per decidir (també autorització parcial). El resum agrega casos pendents, no exposa identificadors ni assumeix resolució si la lectura és desconeguda. La reserva inicial continua sent històrica. Sense canvis d’escriptura ni controls.
