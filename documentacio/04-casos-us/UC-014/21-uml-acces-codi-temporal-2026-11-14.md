# UC-014 / UC-1764 · UML transversal: accés a pagaments CURS amb codi temporal

**Revisió original:** 14/11/2026. **Actualització de l'estat a 16/11/2026:** el codi funcional d'OTP ja consta fusionat a `main` via PR #1768 i correccions #1777/#1781/#1782. La validació MySQL/HTTP/SMTP i desplegament real continuen separats. Aquesta PR amplia l'auditoria d'errors.  
**Àmbit:** només `CURS` a PAY-DEV; la creació manual de les taules a la BD, comunicada per la responsable, és independent de la integració i activació de l'aplicació.  
**Tipus de diagrames:** casos d'ús, classes i components, entitats/relacions, seqüència i estats. Font editable PlantUML, **renderitzat no executat**.

Complementa [UML canònic de pagament UC-014](18-uml-vigent-2026-10-17.md), sense substituir el circuit Redsys/SIF i sense declarar els diagrames de 2026-10 obsolets per una candidata encara no integrada. Diccionari de dades complet: [UC-1764, `payment_access_*`](../../05-bases-de-dades/PAYMENT-ACCESS-OTP-UC1764-2026-11-14.md).

## U1 · Casos d'ús i límit funcional

~~~plantuml
@startuml
left to right direction
actor "Alumne / pagador\namb enllaç" as Buyer
actor "Secretaria autoritzada" as Sec
actor "Servidor SMTP" as Mail
rectangle "PAY / SIF: accés CURS amb codi temporal" {
  usecase "Sol·licitar codi" as Req
  usecase "Validar codi i sessió" as Verify
  usecase "Consultar dades fiscals\nsense emmascarament" as Fiscal
  usecase "Confirmar pagament\n(total o fracció)" as Pay
  usecase "Autoritzar contacte\nalternatiu amb motiu" as Set
  usecase "Revocar contacte i\ninvalidar codis vigents" as Revoke
  usecase "Auditar esdeveniments\nd'accés" as Audit
  usecase "Enviar codi per\nSMTP configurat" as Send
}
Buyer --> Req
Buyer --> Verify
Buyer --> Fiscal
Buyer --> Pay
Sec --> Set
Sec --> Revoke
Mail --> Send
Req ..> Send : <<include>>
Req ..> Audit : <<include>>
Verify ..> Audit : <<include>> èxit
Fiscal ..> Verify : <<include>> autorització vigent
Pay ..> Verify : <<include>> autorització vigent
Set ..> Audit : <<include>>
Revoke ..> Audit : <<include>>
@enduml
~~~

**Invariants:** acreditar el correu serveix per accedir a **una matrícula**, no verifica censalment el NIF ni canvia el destinatari fiscal, els imports, el pagador bancari o l'estat de cobrament. L'usuari confirma les dades fiscals després d'accedir-hi. El saldo, l'import parcial i el token original es validen al servidor. PACK/GRUP **exclosos d'aquesta candidata**.

## U2 · Classes, components i fronteres de confiança

~~~plantuml
@startuml
skinparam classAttributeIconSize 0
package "INTRANET (operador autenticat)" {
  class "alumnes-autoritzar-pagador.php" as IntraPage
  class "SifInternalApiClient" as SignedClient
}
package "PAY-DEV / SIF (sif/)" {
  class "pay-web.php" as Router
  class "PaymentAccessOtpService" as OTP {
    +request(token)
    +verify(token, code)
    +status(token)
    +verifiedPayer(token)
  }
  class "api/payment-access/contact.php" as Admin
  class "CoursePaymentLegacySmtpProfile" as SMTPProfile
  class "NotificationPhpMailerTransport" as Transport
}
package "WEB legacy - font acadèmica" {
  class "inscripcions" as Enroll
  class "PagamentCursAutomatic" as CoursePage
  class "CourseBillingConfirmation" as Billing
}
package "SIF - persistència accés" {
  class "payment_access_contact" as Contact
  class "payment_access_challenge" as Challenge
  class "payment_access_audit" as Audit
}
package "Circuit econòmic existent (NO modificat)" {
  class "RedsysCoursePaymentIntentService" as Intent
  class "RedsysCallbackWorker" as Worker
  class "Invoice/Payment services" as Ledger
}
IntraPage --> SignedClient
SignedClient --> Admin : API interna signada
Admin --> Contact : SET/READ/REVOKE
Admin --> Challenge : invalidar en revocació
Admin --> Audit : CONTACT_*
CoursePage --> Router : enllaç / sol·licitud / verificació
Router --> OTP : token signat i sessió
OTP --> Enroll : només lectura per ID+IDPAG
OTP --> Contact : contacte alternatiu opcional
OTP --> Challenge : preparar / verificar
OTP --> Audit : events d'accés
OTP --> SMTPProfile
SMTPProfile --> Transport : WEB.params
Router --> Billing : només amb grant vigent
Billing --> Intent : intenció fiscal i econòmica normal
Intent --> Worker
Worker --> Ledger
@enduml
~~~

`SifInternalApiClient` és el pont administratiu, no un permís per al navegador. `PaymentAccessOtpService` controla el grant de sessió; no emet factures ni envia cap ordre Redsys. SMTP és **síncron en l'acció sol·licitar codi** en la branca observada: no hi ha nou worker ni ús de `notification_outbox`.

## U3 · Dades i cardinalitats (ER lògic)

~~~plantuml
@startuml
hide circle
skinparam linetype ortho
entity "WEB.inscripcions (externa)" as WEB {
  * ID : bigint <<PK WEB>>
  --
  * IDPAG : bigint
  CORREU : varchar
}
entity "payment_access_contact" as C {
  * UUID_AUTHORIZATION : char(36) <<PK>>
  --
  * SOURCE_TYPE : varchar(12) = CURS
  * ID_INSC : bigint
  * IDPAG : bigint
  * PAYER_NAME : varchar(150)
  * PAYER_EMAIL : varchar(254)
  * EMAIL_SHA256 : char(64)
  * AUTHORIZED_BY : varchar(120)
  * CHANGE_REASON : varchar(255)
  * STATUS : ACTIVE / REVOKED
  CREATED_AT : datetime(6)
  REVOKED_AT : datetime(6)?
  REVOKED_BY : varchar(120)?
  ACTIVE_ID_INSC : generated
}
entity "payment_access_challenge" as CH {
  * UUID_CHALLENGE : char(36) <<PK>>
  --
  * SOURCE_TYPE : varchar(12) = CURS
  * ID_INSC : bigint
  * IDPAG : bigint
  UUID_AUTHORIZATION : char(36)? <<FK>>
  * RECIPIENT_EMAIL_SNAPSHOT : varchar(254)
  SMTP_DESTINATION_EMAIL : varchar(254)?
  * RECIPIENT_SHA256 : char(64)
  * SESSION_BINDING_HASH : char(64)
  * OTP_HASH : char(64)
  * STATUS : varchar(24)
  * FAILED_ATTEMPTS : tinyint
  * EXPIRES_AT : datetime(6)
  VERIFIED_AT : datetime(6)?
}
entity "payment_access_audit" as A {
  * ID : bigint <<PK>>
  --
  * EVENT_CODE : varchar(48)
  * SOURCE_TYPE : varchar(12) = CURS
  * ID_INSC : bigint
  * IDPAG : bigint
  UUID_AUTHORIZATION : char(36)?
  UUID_CHALLENGE : char(36)?
  * ACTOR_TYPE : varchar(16)
  ACTOR_ID : varchar(120)?
  RECIPIENT_SHA256 : char(64)?
  * CREATED_AT : datetime(6)
}
C ||--o{ CH : "FK (opcional per challenge)"
WEB .. C : ID_INSC/IDPAG (sense FK)
WEB .. CH : ID_INSC/IDPAG (sense FK)
WEB .. A : ID_INSC/IDPAG (sense FK)
CH .. A : UUID_CHALLENGE (sense FK)
C .. A : UUID_AUTHORIZATION (sense FK)
@enduml
~~~

**Revisió incremental 16/11:** `SMTP_DESTINATION_EMAIL` ha estat incorporat posteriorment al DDL candidat: és la bústia **real** de SMTP, mentre que `RECIPIENT_EMAIL_SNAPSHOT` és l'adreça prevista. Cal comprovar la columna real de la BD creada manualment abans d'activar el flux.

**Precisió:** en el diagrama ER `C ||--o{ CH` representa els challenges que **sí** fan referència a un contacte. També són legals challenges amb `UUID_AUTHORIZATION=NULL` (contacte acadèmic); per això no s'ha de deduir que tot challenge exigeixi autorització. `audit` **no té claus foranes**. Les propietats omeses per llegibilitat (`RECIPIENT_NAME`, marques SMTP, error, etc.) són al diccionari complet.

## U4 · Seqüència: primer accés → correu → verificació → cobrament

~~~plantuml
@startuml
title UC-1764 - CURS / PAY-DEV (candidat, no E2E acreditat)
actor "Comprador" as U
participant "PAY UI" as UI
participant "pay-web.php" as P
participant "PaymentAccessOtpService" as O
database "WEB.inscripcions" as W
database "SIF.payment_access_contact" as C
database "SIF.payment_access_challenge" as H
database "SIF.payment_access_audit" as A
participant "SMTP legacy configurat" as M
participant "Confirmació fiscal" as F
participant "Intenció Redsys + worker SIF" as R

U -> UI : Obre enllaç CURS amb token
UI -> P : POST /sollicitarCodiPagament/ + token
P -> O : request(token)
O -> O : HMAC/exp, id_insc/idpag, sessió
O -> W : Revalidar matrícula única i pagable
O -> C : Consultar contacte ACTIVE (opcional)
alt Hi ha contacte autoritzat
  C --> O : nom/correu alternatius
else No hi ha contacte autoritzat
  W --> O : nom/correu acadèmics
end
O -> H : Invalidar challenges antics; inserir PREPARING
O -> A : OTP_REQUESTED
O -> H : SENDING
O -> M : Enviar codi 6 dígits per SMTP\n(a la bústia QA en DEV)
alt SMTP accepta
  M --> O : referència d'acceptació
  O -> H : SENT, SMTP_DESTINATION_EMAIL, SMTP_ACCEPTED_AT
  O -> A : OTP_SMTP_ACCEPTED
else Acceptació desconeguda
  O -> H : UNCERTAIN, ERROR_CODE
  O --> UI : Error genèric, no reintentar a cegues
end
U -> UI : Introdueix el codi
UI -> P : POST /verificarCodiPagament/ + token + code
P -> O : verify(token, code)
O -> H : SELECT ... FOR UPDATE
O -> W : Revalidar matrícula actual
O -> C : Revalidar contacte vigent / hash
alt Codi vàlid, no caducat, attempts < 5
  O -> H : VERIFIED, VERIFIED_AT
  O -> A : OTP_VERIFIED
  O -> O : Rotar sessió; grant limitat a matrícula+contacte+token
  O --> UI : verified=true
  U -> UI : Confirmar fiscalitat i import
  UI -> P : POST confirmació fiscal / pagar
  P -> O : verifiedPayer(token)
  O --> P : pagador autoritzat actual
  P -> F : Continuar confirmació fiscal
  F -> R : Checkout normal, import revalidat
else Codi/estat invàlid
  O -> H : Incrementar FAILED_ATTEMPTS, eventual INVALIDATED
  O --> UI : Error genèric, sense dades personals
end
@enduml
~~~

**Limitació del dibuix:** el camí d'error no ha de representar un `OTP_VERIFIED` ni un event d'auditoria de fallada perquè aquests últims **no consten** per a cada error en el codi candidat. El pagament final continua funcionant segons UC-014, UC-003, UC-002/023, UC-004 i UC-058.

## U5 · Màquina d'estats del challenge (DDL i transicions observades)

~~~plantuml
@startuml
[*] --> PREPARING : nova petició
PREPARING --> SENDING : reservar intent SMTP
SENDING --> SENT : SMTP acceptat
SENDING --> UNCERTAIN : resultat no confirmable
SENT --> VERIFIED : OTP correcte i grant
PREPARING --> INVALIDATED : substitució/revocació
SENDING --> INVALIDATED : substitució/revocació
SENT --> INVALIDATED : substitució/revocació o 5 errors
note right of SENT
  EXPIRES_AT és límit temporal.
  Si caduca, verify() rebutja;
  no hi ha estat EXPIRED al DDL.
end note
note bottom of UNCERTAIN
  No presumeix correu lliurat.
  Reintent SMTP automàtic no acreditat.
end note
note bottom of PREPARING
  FAILED existeix al CHECK SQL,
  però no es veu un pas executable
  explícit cap a FAILED a la candidata.
end note
@enduml
~~~

## U6 · Activitats i controls d'operació

~~~plantuml
@startuml
start
:Obrir enllaç CURS;
:Mostrar curs / imports autoritzats sense DNI previ;
:Sol·licitar codi per correu;
if (Token i matrícula vàlids?) then (sí)
  :Llegir contacte vigent o acadèmic;
  :Crear challenge i enviar SMTP;
  if (SMTP acceptat?) then (sí)
    :Introduir codi;
    if (Challenge, codi i sessió vàlids?) then (sí)
      :Concedir accés limitat;
      :Mostrar i confirmar dades fiscals;
      :Validar saldo i import al servidor;
      :Crear intenció Redsys existent;
      :Callback / worker / factura / notificacions existents;
    else (no)
      :Incrementar errors / eventual invalidació;
      stop
    endif
  else (no)
    :Indicar que no s'ha pogut confirmar l'enviament;
    stop
  endif
else (no)
  :Denegar sense exposar dades;
  stop
endif
stop
@enduml
~~~

**Revalidació imprescindible abans de publicar:** revisió de DDL físic, índex únic de contacte actiu, grants SQL, permisos Secretaria, SMTP real DEV, caducitat/revocació, 5 intents, peticions repetides, cookies i diverses pestanyes, dades fiscals després del grant, fraccions de pagament i continuïtat de Redsys. No pressuposa suport de PACK, GRUP ni activació a PRE/PROD.

**Traçabilitat:** [contracte SIF i taules](../../05-bases-de-dades/PAYMENT-ACCESS-OTP-UC1764-2026-11-14.md) · [decisió](../../../00-control/01-governanca/DEC-PAY-ACCESS-OTP-2026-11-14-01.md) · [UML UC-014 històric vigent](18-uml-vigent-2026-10-17.md).

## U7 · Recorregut per pantalles i dependències que també s'han de documentar

El primer pas manté **títol, dates, hores, preu, pagat, pendent i quantitat fraccionada editable**; no pot incloure nom, DNI o correu de l'alumne ni tan sols en inputs ocults. El codi **es demana amb el botó**, no en carregar l'enllaç. La validació obre exclusivament el permís temporal de la matrícula; `/confirmarFacturacioAuto/` i `/efectPagAuto/` continuen protegits al router servidor. El pagador alternatiu introdueix fiscalitat pròpia, sense reutilitzar la de l'alumne.

La pantalla Intranet de canvi de pagador manté **historial de contactes** i **historial de codis amb destinatari previst i efectiu**, que només l'operador autoritzat pot veure. El correu OTP es tramita inline sota demanda amb el perfil SMTP existent; **no** per `notification_outbox`, que continua reservada al seu circuit. El model OTP CURS no representa PACK/GRUP ni anul·la el circuit bancari/fiscal anterior.

**Referències transversals:** [fitxa funcional UC-1764](../UC-1764/README.md) · [contracte API](../../03-contractes-i-integracions/PAY-ACCESS-OTP-CONTRACTE-2026-11-14.md) · [matriu QA](../UC-1764/02-matriu-proves-i-traçabilitat-2026-11-14.md) · [runbook](../../07-operacio-i-desplegaments/PAY-ACCESS-OTP-DEV-2026-11-14.md).
