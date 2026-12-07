# UC-014 — activitats UML desglossades per pàgina / consumidor (17/10/2026)

> **ADDENDA P-CUR-02 / P-CUR-03 (14/11/2026):** la branca UC-1764 preveu una activitat intermèdia **P-CUR-02a Sol·licitar codi** i **P-CUR-02b Verificar codi** abans del POST de confirmació fiscal. El botó és voluntari/sota demanda, no automàtic en obrir la URL. Sense codi, els POST directes a P-CUR-03a/03b es deneguen pel router PAY abans de llegir fiscalitat o crear intenció. La quantitat fraccionada és visible/editable **abans** de l'OTP, sempre revalidada al backend. La pantalla posterior manté fiscalitat completa; si hi ha contacte alternatiu, no precàrrega de NIF/adreça/correu acadèmic. Aquestes activitats són **candidates**, i no s'han d'atribuir als diagrames històrics de MAIN següents. [UML nou](21-uml-acces-codi-temporal-2026-11-14.md) · [fitxa UC-1764](../UC-1764/README.md).


**Tall de lectura:** `main@c2082d981f7520846b4a1c17286139a3be7a3457`. Complement del [model UML transversal](18-uml-vigent-2026-10-17.md) i la [fitxa funcional](01-fitxa-funcional-vigent-2026-10-17.md). Els diagrames són models **documentals de les accions connectades al codi**, no evidència d'execució o desplegament. Cada activitat declara una frontera distinta, fins i tot quan l'executor no és una pàgina HTML. No s'ha executat PlantUML.

## P-CUR-01 — confirmar la inscripció (WEB)

**Superfície:** `PagamentCursAutomatic::mostrarPaginaConfirmacio()`, `pagina_confirmacio_inscripcio_automatic.php`; consulta de dades de l'alumne/inscripció i identificació del curs.

~~~plantuml
@startuml
title P-CUR-01 - confirmar inscripció
start
:Rebre identificador d'inscripció;
:Consultar inscripció, curs i identitat autoritzats;
if (Existeix i correspon a un CURS ordinari?) then (sí)
 :Mostrar curs, edició i dades de confirmació;
 :Preparar accés al pagament amb identitat vinculada;
else (no)
 :No exposar dades alienes ni avançar al pagament;
endif
stop
@enduml
~~~

## P-CUR-02 — seleccionar import / fracció (WEB/PAY)

**Superfície:** `PagamentCursAutomatic::mostrar()`, `pagina_pagament_automatic.php`, `web/templates/dades/pagaments/textManeresPagarVersioWebTargeta.php`, JS del formulari. **Integració #959:** renderitzar `[INPUT_FRACC]` i limitar el valor de referència a **saldo pendent**.

~~~plantuml
@startuml
title P-CUR-02 - total o fracció
start
:Rellegir A_PAGAR i PAGAMENT de la inscripció;
:Calcular pendent exacte en cèntims;
if (Pendent positiu i inscripció vàlida?) then (sí)
 if (Fraccionament permès?) then (sí)
  :Mostrar importPagare editable;
  :Validació visual de límit al pendent;
 else (no)
  :Mostrar import complet pendent;
 endif
 :Emetre token/context de checkout;
 :Presentar POST cap a confirmació fiscal PAY;
else (no)
 :No renderitzar formulari de cobrament;
endif
stop
@enduml
~~~

**Control:** ni el camp HTML ni el JS autoritzen importar quantitats; el POST següent **torna a validar a servidor**.

## P-CUR-03a — confirmar fiscalitat i pagador (PAY)

**Superfície:** `web/pagina_confirmar_facturacio_automatic.php`, `CourseCheckoutPostGuard` i `CourseBillingConfirmation`.

~~~plantuml
@startuml
title P-CUR-03a - confirmació fiscal
start
:Rebre POST de formulari;
:Validar origen PAY, token, sessió i import;
:Rellegir inscripció / saldo en BD;
if (Permisos, token i import coherents?) then (sí)
 :Presentar receptor fiscal i pagador declarat separats;
 :Verificar CSRF, camps obligatoris i nonce;
 if (Confirmació coherent amb inscripció i import?) then (sí)
  :Guardar confirmació versionada a sessió;
  :Emetre POST privat a efectuar pagament;
 else (no)
  :Rebutjar sense generar intenció;
 endif
else (no)
 :Rebutjar sense generar intenció;
endif
stop
@enduml
~~~

## P-CUR-03b — efectuar pagament / preparar Redsys (PAY→SIF)

**Superfície:** `web/pagina_efectuar_pagament_automatic.php`, `SifRedsysCourseIntentClient`, `sif/public/api/redsys/course-intent.php`, `RedsysCoursePaymentIntentService`.

~~~plantuml
@startuml
title P-CUR-03b - preparar intenció i Redsys
start
:Validar tall SIF, gateway, callback i claus TPV;
if (Configuració vàlida?) then (sí)
 :Validar POST, token, dret i revocació;
 :Comprovar confirmació fiscal vigent;
 if (Autoritzat?) then (sí)
  :Enviar cos exacte via HMAC/TLS a SIF;
  :Bloquejar saldo i crear/reutilitzar intenció idempotent;
  if (Resposta SIF vàlida i import/ordre exactes?) then (sí)
   :Guardar context privat de retorn;
   :Signar formulari Redsys amb import autoritzat;
  else (no)
   :No enviar al banc; conciliar intent si resposta ambigua;
  endif
 else (no)
  :Rebutjar sense nou pagament;
 endif
else (no)
 :503 / no crear nova intenció;
endif
stop
@enduml
~~~

## P-CUR-04 — recepció callback Redsys (SIF/UC-003)

**Superfície:** `sif/public/api/redsys/callback.php`, `RedsysCallbackService`. No és el retorn HTML de l'alumne.

~~~plantuml
@startuml
title P-CUR-04 - notificació bancària
start
:Rebre dades i signatura servidor de Redsys;
:Validar signatura, ordre literal, import, divisa i terminal;
if (Comprovacions bancàries coherents?) then (sí)
 :Registrar evidència signada i notificació idempotent;
 if (Callback duplicat?) then (sí)
  :Reutilitzar resultat i custòdia, sense nou job econòmic;
 else (no)
  if (Tardà o no conciliable?) then (sí)
   :REVIEW / incidència sense CHARGE;
  else (no)
   :Encolar job per worker privat;
  endif
 endif
else (no)
 :Rebutjar o custodiar per revisió sense CHARGE;
endif
:Respondre a Redsys sense facturar a la petició HTTP;
stop
@enduml
~~~

## P-CUR-05 — retorn consultable per alumne (PAY/WEB)

**Superfície:** `PayCourseReturnContext`, `web/ajax/consultar_estat_pagament_curs.php`, `PayCourseStatusClient` i `RedsysCoursePaymentStatusService`.

~~~plantuml
@startuml
title P-CUR-05 - consultar estat de pagament
start
:Navegador arriba a retorn OK/KO del banc;
:Recuperar selector/context privat, no confiar en query oberta;
if (Context autoritzat i correlacionat?) then (sí)
 :Consultar endpoint signat de SIF sense escriure;
 if (Job terminal vàlid i UUIDs comprovables?) then (sí)
  :Presentar CONFIRMED;
 else (no)
  :Presentar PENDING / PROCESSING / REVIEW / REJECTED segons SIF;
 endif
else (no)
 :No revelar dades d'una altra intenció;
endif
stop
@enduml
~~~

El retorn del navegador pot precedir el callback o worker; un OK del banc per si sol **no** equival a `CONFIRMED`.

## P-CUR-06 — liquidació de callback asíncrona (SIF/UC-002/003/004/023)

**Superfície:** CLI `sif/scripts/process-redsys-callback-queue.php`, `RedsysCallbackWorker`, dispatcher CURS i `RedsysCourseSettlementHandler`.

~~~plantuml
@startuml
title P-CUR-06 - worker fiscal i econòmic
start
:Claim de job amb propietari, intents i fencing;
if (Claim vigent i evidència autoritzada?) then (sí)
 :Verificar DS_ORDER, intenció, snapshot i notificació;
 if (Rebut ja confirmat?) then (sí)
  :Reutilitzar UUID i assignacions, sense duplicar CHARGE;
 else (no)
  :Planificar cobertura sobre factura preemesa / nova / mixta;
  :Persistir CHARGE, factures necessàries i assignacions;
 endif
 if (UUID_FACTURA, UUID_PAYMENT i resultat complet?) then (sí)
  :Continuar postcommit/projectors;
  :Marcar PROCESSED només després dels guards;
 else (no)
  :RETRY o INCIDENT segons causa i intents;
 endif
else (no)
 :No processar claim obsolet / REVIEW;
endif
stop
@enduml
~~~

**Precisió:** la projecció acadèmica, l'outbox i la finalització del job han de respectar els guards del processador actual; la representació d'activitat és conceptual i no afirma transacció distribuïda SIF+WEB.

## P-CUR-07 — projecció, notificació i recuperació (consumidor privat, UC-058)

**Superfície:** `CourseLegacyPaymentSyncService`, `CoursePaymentNotificationService`, outbox i CLI de notificació CURS; és un **subprocés postcommit**, no una pàgina HTML.

~~~plantuml
@startuml
title P-CUR-07 - projecció i outbox recuperables
start
:Rebre rebut fiscal/econòmic confirmat pel DS_ORDER;
:Verificar identitat, import i UUIDs;
if (Projecció WEB ja feta correctament?) then (sí)
 :No sumar dues vegades PAGAMENT;
else (no)
 :Projectar import confirmat a inscripcions;
endif
:Crear/reutilitzar notificació idempotent per DS_ORDER;
if (Notificació ja terminal?) then (sí)
 :Consultar estat sense preparar SMTP ni reenviar;
else (no)
 :Preparar dependències SMTP i reclamar PENDING;
 if (Claim positiu?) then (sí)
  :Enviar només a destinatari verificat;
 else (no)
  :No enviar correu;
 endif
endif
if (Falla la projecció o SMTP?) then (sí)
 :Registrar/reintentar només postcommit, no CHARGE ni factura;
endif
stop
@enduml
~~~

## Estat i fonts

Diagrames d'activitats **DOCUMENTATS** per P-CUR-01/02/03a/03b/04/05/06/07, amb alternatives d'error i recuperació. Les variants TALLER/JORNADA/GRUP/PACK/REGAL i els subcasos de preu/descompte es documenten a les seves UC. Renderitzat visual i validació d'execució **pendents**; no hi ha aprovació d'entorn. Vegeu la [matriu codi–proves](19-matriu-documental-i-proves-2026-10-17.md) i [decisions de fraccionament](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md).
