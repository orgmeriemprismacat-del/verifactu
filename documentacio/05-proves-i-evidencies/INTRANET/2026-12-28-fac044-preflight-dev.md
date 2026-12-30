# FAC-044 / AL-012 · Prova física de DEV, 28/12/2026

**Abast:** prova real amb sessió de la responsable i dades existents al hosting DEV, no dades injectades ni crons de mostra. Disseny de la PR #2664 integrat a main, no desplegament FTP executat des de l'assistent.

## Resultat observat

- Safata DEV: 4/4 expedients oberts, tots amb origen Prova DEV, 380 EUR pendents de retornar (incidència inclosa) i 72 EUR pendents de decidir. L'expedient de 180 EUR conserva el motiu QA manual només consulta i la UI antiga sense els controls operatius; no és prova d'un retorn real ni del disseny del nou main.
- Consulta alumne: matrícula de prova 125458, edició 2027TEA01A, IDPAG 3000054, preu 180 EUR, pagament WEB 180 EUR, pendent 0 EUR, TPV, estat No inscrit. El detall de pagament mostra falta de referència WEB i l'observació SIF identifica A2026/2956 PAID. No s'infereix titularitat, disponibilitat, ni una rectificativa únicament a partir d'aquesta pantalla.
- Execució **real** de «Desa i comprova la baixa» amb tractament «Deixar pendent de revisió econòmica» i correu de l'alumne desactivat. Primer intent del motiu de prova superava 80 caràcters i va rebre el missatge genèric de revisió; es va corregir el motiu al límit vàlid. Segon intent: «No s’ha pogut completar l’operació. Recupera la preparació i revisa la matrícula abans de reintentar.» Recuperar la mateixa preparació: «No hi ha cap preparació desada per a aquesta matrícula.» Cap baixa confirmada ni nou expedient acreditat. No s’ha executat cap devolució, fet cap rectificativa, concedit cap permís ni canviat cap flag.
- Línia del log aportada per Meriem: `INTRA_TERMS_HISTORY mysqli_sql_exception; PHP message: INTRA_CANCELLATION_COMMAND Error 0`. L'error fatal és de classe PHP Error, sense fitxer/linia al log anterior. El lector de l'historial atrapa el seu propi error i retorna una advertència; no es pot concloure que el seu error SQL sigui la causa de la baixa.
- Main conté des del commit 375b8497fb6d la compatibilitat de `operatorText` per al snapshot de l'operador (accepta l'objecte Text o la cadena de la sessió; refusa dades no verificades). Una versió anterior feia `->get()` directament. És un candidat concret previ al primer INSERT, no confirmació de la causa real exacta ni demostració que l'host executava aquesta variant. No revertir aquesta correcció ni els canvis CUR010 posteriors.

## Correcció de diagnòstic

`intranet/app/IntranetCancellationCommand.php`: avís específic de límits motiu/observacions i caràcters no admesos, mateixa validació i HTTP 409. `intranet/app/ajax/alumnes/consulta.php`: correlació aleatòria (referència a l'operador i log), acció, classe, codi i fitxer base/línia interns; SQLSTATE i errno només si és PDOException, formats acotats. No es registren missatge cru, consulta SQL, identificadors de la persona ni secrets. Cap reintent automàtic, mateixa resposta de recuperació, cap relaxació de propietari/ACL o canvi de criteri fiscal. Proves: PHP WASM lint dels dos PHP i test; mètode normalize extret literalment i prova local de 3 casos de validació i límit de 80; branca de diagnòstic provada aïlladament amb referència, HTTP 503 i no exposició de missatge cru. Suite integral no executada, MySQL i retest físic pendents.

## Pas següent

Pujar del mateix main `intranet/app/IntranetCancellationCommand.php` i `intranet/app/ajax/alumnes/consulta.php`, junt amb els fitxers del modal aprovats. Recarregar a DEV, obrir la mateixa 125458 i «Recupera la preparació» abans de tornar a desar; si no existeix, comprovar el mateix motiu i el mateix cobrament. Si persisteix l'error, correlacionar el log amb la referència de pantalla, no recrear l'operació amb SQL. No executar un moviment bancari ni afirmar que els 15 expedients han estat creats. La demostració funcional segueix bloquejada fins a completar almenys una alta nativa i comprovar els estats i la reserva.

## Retest físic posterior i correcció de codi

Després del desplegament dels modals: nom del curs, dues columnes, botons al peu, targetes de decisió i Veure factura visibles i correctes. Es mantenen quatre expedients QA només consulta. La preparació de 125458 retorna «Dades de l’operador no verificades»; la consulta del cas QA A2026/2947 retorna 409, sense alta o moviment. S'ha localitzat el contracte incompatible de signatura opcional i el tipus de factura absent en la projecció PAY. [Correcció i proves locals](../../../../00-control/01-governanca/DEC-FAC044-BAIXA-OPERADOR-FACTURA-CONTEXTUAL-2026-12-28-09.md). Retest postcorrecció pendent de FTP INTRA + PAY, no adjudicar causes físiques sense correlació del log.

## AL-012 · Signatura individual amb sessió mínima

A DEV, «Recupera la preparació» de 125458 ha indicat que no hi havia cap preparació desada. En prémer «Desa i comprova la baixa» amb revisió econòmica pendent i avís a l’alumne desmarcat mitjançant «No enviar correu», ha aparegut «Dades de l’operador no verificades». No s’ha confirmat la baixa.

El flux de login DEV pot deixar tots tres camps de signatura a null. Admetre cognoms i departament opcionals encara deixa l’autor buit. La previsualització i la preparació individuals ara comparteixen la consulta del perfil a INTRA si falta l’autor. La consulta exigeix una única coincidència exacta amb l’usuari autenticat i un nom visible. Conserva els perfils complets i no modifica rols ni el tractament dels lots.

Proves locals PHP 8.3, SQL de perfil amb SQLite, DOM i Chromium a 1280, 740, 390 i 320 px. Pendent publicar IntranetCancellationOperator.php juntament amb IntranetCancellationCommand.php i IntranetEnrollmentAcademicReader.php. Després cal recuperar primer la preparació, comprovar la signatura i repetir la prova si continua absent. Queden pendents la confirmació acadèmica, els efectes de Moodle i les comunicacions i la reserva efectiva a FAC-044.

## AL-012 · Repetició amb sessió nova i revisió de la V4

En recuperar la 125458, DEV ha informat que no hi havia cap preparació. Amb revisió econòmica pendent i «No enviar correu» marcat, «Desa i comprova» ha retornat «El nom de l’operador no està informat al perfil de la intranet». El shell mostrava el nom complet. No s'ha confirmat la baixa. A main 4570f7b8 el missatge prové d'operatorSignature, que mailContext només invoca per als lots. No s'ha verificat la versió PHP carregada al servidor.

Cal contrastar els fitxers desplegats amb la mateixa revisió de main. A intranet/app, el flux individual utilitza IntranetCancellationOperator.php, IntranetCancellationCommand.php, IntranetEnrollmentAcademicReader.php i IntranetCancellationModal.php. El perfil compartit depèn de Usuari.php i inc/comprovarSessio.php segons [la decisió de sessió](../../../../00-control/01-governanca/DEC-INTRA-FAC044-PERFIL-SESSIO-2026-12-28-01.md). Verificar també la versió en execució si els fitxers ja coincideixen. Recuperar la preparació abans de repetir l'operació.

Localment el modal diferencia errors de lectura WEB i de signatura INTRA. Sense dades verificades no mostra correus incomplets. Proves de perfil de sessió, baixa, comunicacions, reserves i V4 a 1280, 740, 390 i 320 px superades. La prova comuna consulta-alumne-dev-seguretat.test.cjs busca l'antic retorn literal de Campus sense stage ni reference. No s'ha modificat aquest contracte compartit.

## AL-012 · Comprovació de la signatura al mateix modal

Nova prova de 125458 abans del canvi. Recuperar indica que no hi ha preparació. L’esborrany de revisió de 180 € acaba amb el comiat sense signatura. En desar amb l’avís a l’alumne desactivat, DEV encara indica que falta el nom de l’operador. No s’ha confirmat la baixa ni cap devolució.

El resum «Comprovacions pendents del mode transitori» permet comprovar ara si la previsualització ha validat la signatura mitjançant el mateix mètode que el desament individual. Si el lector detecta una comanda anterior, avisa que les versions difereixen. Si el missatge no hi és en una consulta autenticada, comprovar la versió del lector. Aquest indicador no prova l’estat de PAY, el desament ni l’aprovació.

Comprovar a INTRANET DEV els quatre PHP del flux individual de la mateixa revisió de main indicats al punt anterior. Revisar la ruta privada que serveix el lloc i la memòria cau PHP si els fitxers coincideixen però el comportament no. Per repetir, obrir la matrícula de prova, revisar la signatura al resum i a l’esborrany, recuperar primer i desar només si no existeix. No confirmar la baixa per comprovar el desament.

Localment han passat les proves de signatura, comunicacions, operacions, recuperació i controls d’import. Amb 0,01 € l’opció parcial no es mostra i amb 0,02 € sí. La V4 s’ha comprovat en Chromium a quatre amplades. Pendent validar en servidor després de publicar.

## 29/12 · AL-012 · Signatura verificada i esborrany pendent

A DEV, abans d'aquest canvi, la matrícula de prova 125458 ja mostra la signatura verificada, amb nom i departament a l'esborrany. «Recupera la preparació» ha recuperat una preparació existent de 180,00 € en revisió, amb l'avís a l'alumne desactivat. Sense canviar les dades, «Desa i comprova» ha retornat la referència f9caf5dc7015183a. La recuperació posterior ha conservat la mateixa referència de baixa i ha indicat esborrany, no aprovació. No s'ha confirmat la baixa.

Canvi local provat amb PHP 8.3, DOM i Chromium a 1280, 740, 390 i 320 px. Una resposta 404 només indica expedient absent si correspon al missatge específic del propietari SIF. En editar una preparació interrompuda, WEB conserva les dades anteriors si no es verifica l'absència o un expedient encara pendent i sense decisió. En fallar la previsualització individual, el controlador conserva la referència i distingeix validació acadèmica, consulta d'estat i previsualització econòmica. Els errors interns no es mostren.

Pendent consultar INTRA_CANCELLATION_COMMAND amb la referència anterior al registre privat de DEV. Després de desplegar el canvi, recuperar abans de comprovar. No queda acreditada la causa de l'error anterior, ni l'aprovació, la baixa efectiva, Moodle, els enviaments o la reserva real. Sense canvis de flags.

## 29/12 · AL-012 · Consulta d'estat i destinació de la petició

DEV abans del canvi, amb la PR #2722 observable al formulari. Recuperació de l'esborrany WEB de 180 € en revisió amb l'avís a l'alumne desactivat. Expedient SIF no verificat. En comprovar sense canviar les dades, error a la fase status, referència e99195dbf1eb9003. No s'ha confirmat la baixa. Colors de repòs dels botons reals #486aa9 i #f0f8ff.

El client enviava la baixa a factures/query.php si faltava la URL específica. La prova cancellation-individual-transport.php ha reproduït el defecte i passa amb el destí DEV de baixes. Es mantenen les URL explícites. No consta la configuració efectiva del servidor ni el motiu precís del rebuig anterior.

En aplicació de DEC-INTRA-FAC044-ACREDITACIO-INDISTINTA-2026-12-21-01, la petició individual signada de consulta i preparació té comprovació pròpia de lectura i edició de Consulta alumne a INTRA i del registre WEB de la mateixa matrícula, operador, referència i intenció. Amb llistes de rols explícites es continuen comprovant. Sense llista genèrica només s'admet aquesta consulta o preparació acreditada. No habilita l'execució, l'acreditació de fons ni el circuit de lots.

Publicar primer a PAY DEV src/Service/EnrollmentCancellationRouteAuthority.php i public/api/enrollment-cancellations/manage.php. A INTRANET DEV publicar app/SifInternalApiClient.php i app/IntranetCancellationCommand.php. Sense canviar flags. Recuperar la preparació existent abans de comprovar-la. Si es rep un altre rebuig, contrastar la referència a INTRA_CANCELLATION_COMMAND i la configuració de destinació i permisos al servidor.

Proves locals PHP 8.3, digest WEB, permisos per URL, DOM de recuperació, comunicacions, reserves i Chromium a 1280, 740, 390 i 320 px superades. Pendent validar en servidor la consulta SIF, la preparació, l'aprovació i els efectes de la baixa.

### 29/12 · Baixa individual després de #2727

A DEV, amb sessió activa, es recupera la mateixa preparació de 180 € en revisió amb la factura i l’avís de possible rectificativa. La comprovació de l’enllaç PAY no queda acreditada. El desament sense canvis no retorna una resposta confirmada. La recuperació manual posterior manté la mateixa referència. No es pot inferir si el desament ha arribat al servidor ni si el problema de PAY és de permisos, servei o correspondència del pagament.

En aquesta revisió, l’històric de DEV consulta l’enllaç amb el client individual. Es comproven la identitat i el booleà de bloqueig i es diferencien els errors de PAY. Després de perdre la resposta a la preparació només es demana una recuperació. Cal que coincideixin l’import, l’opció, el retorn parcial si escau, el motiu, les notes i l’opció de comunicació. Una discrepància conserva el formulari. Cap confirmació automàtica ni canvi de permisos o flags.

Proves locals de recuperació, contracte de decisió, PHP i Chromium a 1280, 740, 390 i 320 px. Pendent publicar i repetir a DEV amb la preparació existent. Verificar el resultat de PAY i el desament abans de tramitar cap operació. No s’han executat baixes acadèmiques, retirades de Moodle, comunicacions ni moviments de diners a DEV.

### 29/12 · Revalidació del vincle en recuperar una baixa individual

DEV amb sessió activa i càrrega nova de Consulta alumne. Recuperació de la preparació de 180 € i la mateixa factura del SIF. Es manté la revisió per possible rectificativa i l’avís genèric de PAY sense codi ni referència de diagnòstic. El resultat no permet acreditar quin component de la versió v23 està publicat. Colors mesurats en repòs #486aa9 i #f0f8ff. Sense nou desament, confirmació, moviments ni comunicacions.

En recuperar READY o APPROVED, el servidor torna a consultar el vincle original. Si PAY no confirma que estigui lliure, conserva l’estat de la decisió i omet el tiquet. La comprovació de la confirmació continua vigent. En recuperar PREPARING sense pagament, una fallada de PAY conserva la informació de revisió i el diagnòstic sense repetir la consulta. L’històric del modal reflecteix la nova lectura.

Proves locals PHP 8.3, diagnòstics FAC044, DOM i contractes de baixa, incloent resposta absent, incoherent, bloqueig, indisponibilitat i recuperació del servei. Chromium a quatre amplades sense desbordament. Pendent validar en servidor després de publicar INTRA v24 i el diagnòstic corresponent de PAY. Cal identificar la causa del 503 abans de validar el desament i els efectes finals.

### 29/12 · Vincle PAY de la baixa individual pel mateix servei UC006

La darrera recuperació autenticada amb la v24 mostrava PAY_RESPONSE_UNVERIFIED sense referència al resum i a l’històric, tot i recuperar la mateixa factura i preparació de 180 €. La sessió ha caducat en la revisió següent. No es pot atribuir el 503 a una causa física concreta ni donar-lo per resolt.

La consulta i la revocació de la baixa individual ordinària DEV utilitzen el mateix destí signat que la preparació, amb accions pròpies. Es conserven la comprovació de configuració, l’afirmació signada de revocació i la comprovació independent de lectura i edició de Consulta alumne i Anul·lar enllaç de pagament. S’exclou PAYMENT_CHANNEL. WEB ha de confirmar la matrícula ordinària i el pagament no compartit. Per revocar, es comproven també l’actor, el registre i la seva integritat, la fase BLOCKING_PAY, l’estat X i DATA_BAIXA. S’utilitza PaymentLinkSourceBlockService. Cap reintent per una segona ruta ni canvi de permisos, flags, esquema, propietaris o servei administratiu.

Proves locals PHP 8.3 de transport, forma de les peticions, denegació de permisos, correspondència del registre i separació de CUR010. La prova del transport admet la lectura especialitzada de main. No s’han fet operacions econòmiques, enviaments ni baixes reals.

Ordre de publicació a DEV des de la mateixa revisió de main

1. PAY · sif/src/Service/EnrollmentCancellationRouteAuthority.php
2. PAY · sif/public/api/enrollment-cancellations/manage.php
3. INTRA · intranet/app/SifInternalApiClient.php

Recuperar la preparació existent abans de desar. Si hi ha error, contrastar la referència amb SIF_UC006_PAY_LINK_FAIL. Verificar el vincle real, la resposta del desament i la decisió fiscal abans de passar a la baixa acadèmica. Queden pendents Moodle, comunicacions i la continuïtat fins a Gestió de devolucions a DEV.

### 30/12/2026 · AL-012 · Recuperació individual i factura V4

En editar es conserva la factura de l’última consulta com a històric i es retira l’autorització. El text provisional de WEB queda ocult si el SIF mostra documents. Si després de perdre la resposta la consulta troba la decisió aprovada, en tramitació o acabada, el formulari impedeix tornar a desar i permet consultar l’estat. La discrepància de matrícula, pagament o registre de baixa després de validar els permisos retorna 409 REQUEST_FAILED. Es manté el bloqueig.

Proves locals PHP 8.3 WASM, DOM i Chromium amb el formulari PHP i el shell a 1280, 740, 390 i 320 px sense desbordament. PASS de les 45 combinacions, comunicacions, recuperació, transport, permisos i propietaris de cobrament. La prova comuna consulta-alumne-dev-seguretat.test.cjs falla a la línia 111 per la comprovació literal del lector de Campus. Fora de l’abast d’aquest canvi.

DEV ha retornat DEV_ACCESS_CSRF_REQUIRED en reprendre l’accés. Pendent repetir la consulta PAY de la preparació existent després del desplegament. Sense confirmació de baixa, transferència, enviament ni modificació de flags.

### 30/12/2026 · AL-012 · Reserva coneguda després de la revisió

Reconciliada la intervenció amb #2801 (DEC-FAC044-RETEST-DEV-2026-12-30-01) i main. Si la consulta de Gestió de devolucions detecta una reserva de la mateixa matrícula mentre es mostra la decisió econòmica, s’invalida aquella acció fins a recuperar la preparació. Una fase APPROVED pot continuar la baixa acadèmica segons la comprovació vigent, amb la reserva ja acreditada. El resultat favorable de consulta del bloqueig CURS apareix encara que restin comprovacions fiscals; no acredita l’autorització de cobrament. El full de Consulta alumne només canvia la versió de l'script de baixa, v26, perquè no es reutilitzi la còpia anterior.

Les proves locals combinades amb #2801 inclouen el requisit de rectificativa en el recorregut natiu, conservació íntegra, devolució parcial, recuperació amb reserva concurrent, 45 modes, les comunicacions, l'ACK acadèmic, recuperació de Moodle i propietaris dels rebuts. Chromium a 1280, 740, 390 i 320 px: colors #486aa9/#f0f8ff i desbordament horitzontal absent. La prova comuna de Campus queda fora d’abast.

Evidència DEV documentada a #2801: la preparació de 180 EUR continua en revisió fiscal (CLASSIFY/APPROVAL). No s'ha acreditat la resolució fiscal, reserva ni baixa efectiva. En aquest torn la sessió continua a la pantalla de login; no s'han verificat físicament els canvis v26 ni executat cap moviment, enviament o baixa. Desplegar la pàgina i JS de la mateixa revisió abans del retest. Cap canvi de flags ni connexions.
