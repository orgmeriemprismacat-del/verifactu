# UC-042 · Mostrar alumne · economia SIF ACTUAL / FINAL

**Data de tall:** 04/10/2026  
**UC:** UC-042 · Consulta / Modifica alumne  
**Àmbit:** `/alumnes/mostrar-alumne/`  
**Naturalesa d'aquest document:** vista suplementària del mateix UC-042. **No crea cap UC nou.**

## 1. Decisió d'arquitectura

La pantalla actual no es considera l'arquitectura final.

Es conserven les parts personals i acadèmiques que continuen essent útils, però l'àrea econòmica deixa de dependre dels camps resum de `inscripcions`.

A partir d'aquest tall:

- `A_PAGAR`, `PAGAMENT`, `IDPAG`, `FACTURA_RELACIONADA`, `DATA PAG` i `forma_pagament` són dades legacy de compatibilitat o traça històrica;
- aquests camps **no són font canònica** de facturació, cobrament, saldo ni assignació;
- la nova àrea econòmica de `Mostrar alumne` és **read-only**;
- les operacions que modifiquen economia o fiscalitat han d'entrar pels fluxos SIF ja definits: canvi de curs, baixa, cobrament, saldo/compensació, devolució i rectificació;
- no s'ha creat cap cas d'ús addicional per encapsular aquesta refactorització.

## 2. Diagnòstic ACTUAL contrastat amb codi

### 2.1. Pantalla legacy

`codi-drive/intranet-actual/js/alumnes-mostrar-alumne.js` encara conté:

- edició de `#dades-pagament`;
- lectura i validació de `A_PAGAR`, `PAGAMENT`, `IDPAG`, `FACTURA_RELACIONADA`;
- crides a `guardarDadesPagament_ConsultaInformacio.php`;
- crides a `guardarEnviarDadesPagament_ConsultaInformacio.php`;
- accions de canvi de curs, baixa i consulta de factura que provenen del model funcional antic.

`Intranet.php` encara utilitza aquests camps per construir diverses projeccions i modals.

Per tant, **ACTUAL** és una arquitectura híbrida: la pantalla continua tenint mutacions legacy, mentre que el repositori ja disposa de serveis SIF per factures, rectificacions, documents, pagaments, saldo i altres fluxos.

### 2.2. Peces SIF que ja existien

Abans d'aquest tall ja existien, entre d'altres:

- `InvoiceQueryService` / `InvoiceReadRepository`;
- `PaymentRepository`;
- `CreditBalanceRepository`;
- `EnrollmentFundMovementRepository`;
- `DocumentAccessRepository`;
- `AeatOperationsReadRepository`;
- `IncidentRepository`;
- `StudentProfileService` / `StudentProfileReadRepository`;
- proxys d'intranet per factura, rectificació i documents.

El buit no era una nova taula econòmica, sinó **un read model transversal per alumne** capaç de combinar totes aquestes fonts sense tornar al resum legacy.

## 3. Backend de lectura que faltava

### 3.1. Implementació creada

| Peça | Responsabilitat | Estat |
| --- | --- | --- |
| `StudentEconomyReadRepository` | Lectura conjunta de matrícules legacy i dades econòmiques SIF | IMPLEMENTAT |
| `StudentEconomyQueryService` | Agregació i projecció canònica per alumne | IMPLEMENTAT |
| `POST /api/students/economy.php` | Endpoint intern signat, només lectura | IMPLEMENTAT |
| `SifInternalApiClient::viewStudentEconomy()` | Client server-to-server de la intranet | IMPLEMENTAT |
| `ajax/alumnes/sifEconomiaAlumne.php` | Proxy intranet amb sessió/actor/rol server-side | IMPLEMENTAT |
| `alumnes-mostrar-alumne-economia-sif.js` | Nova àrea de consulta econòmica | IMPLEMENTAT darrere feature flag |

### 3.2. Fonts canòniques del read model

| Informació | Font canònica |
| --- | --- |
| Inscripcions / identitat d'enllaç | `inscripcions`, només per dades acadèmiques/personals i identificació |
| Factures | `factura` |
| Vincle factura ↔ inscripció | `factura_linia.SOURCE_TYPE/SOURCE_ID` i, durant transició, `fact_rels` |
| Rectificatives | `factura_rectificacio` |
| Estat fiscal / AEAT | `factura` + darrer `factura_registres` |
| Documents | `factura_documents` |
| Cobraments/devolucions | `payment_transaction` |
| Assignació del diner a factures | `payment_allocation` |
| Moviments per inscripció | `enrollment_fund_movement` |
| Saldo | `credit_balance` |
| Incidències | `errors_verifactu` |

El read model no recalcula el cobrament des de `PAGAMENT` ni el pendent des de `A_PAGAR - PAGAMENT`.

## 4. Regles de composició

### 4.1. Alumne i inscripcions

La consulta rep una `id_insc` d'ancoratge.

El backend:

1. resol la inscripció;
2. obté el document identificador de l'alumne;
3. recupera totes les inscripcions associades a aquest document;
4. usa els IDs d'inscripció per construir el conjunt econòmic.

Aquesta estratègia és una **frontera transitòria**. Si en el futur existeix una identitat SIF canònica independent del DNI/NIE, el resolver s'haurà de substituir sense alterar el contracte de la UI.

### 4.2. Factures i rectificatives

La consulta inicial localitza factures per:

- `fact_rels` amb `SOURCE_TYPE='INSCRIPCIO'`;
- `factura_linia` amb `SOURCE_TYPE='INSCRIPCIO'`.

Després amplia el conjunt transitant `factura_rectificacio` en tots dos sentits.

Això evita perdre una rectificativa simplement perquè no repeteixi una relació legacy.

### 4.3. Cobrat i pendent

El cobrament es calcula exclusivament a partir d'assignacions confirmades:

- `CHARGE` / `COMPENSATION`: sumen;
- `REFUND`: resten;
- moviments no confirmats: no compten.

`payment_transaction` descriu el moviment i `payment_allocation` descriu a quina factura s'ha assignat.

### 4.4. Saldo

`credit_balance.IMPORT_DISPONIBLE` és la projecció canònica de saldo disponible.

`enrollment_fund_movement` permet explicar l'origen/destí econòmic per matrícula i les transferències/reversions associades.

### 4.5. Documents i QR

La resposta només exposa metadades segures de `factura_documents`, mai `PATH_FITXER` ni hash privat.

La descàrrega continua passant pel proxy autenticat de documents.

El QR AEAT es construeix server-side des de les dades persistides de la factura; si no es pot construir de manera vàlida, es retorna `null` i no se n'inventa cap.

## 5. Diagrama ACTUAL · components

```plantuml
@startuml
title UC-042 ACTUAL | Mostrar alumne abans de la refactorització econòmica

actor Operador
boundary "Mostrar alumne" as UI
control "alumnes-mostrar-alumne.js" as LegacyJs
control "AJAX alumnes legacy" as LegacyAjax
control "Intranet.php" as Intranet
database "BD legacy\ninscripcions" as LegacyDb
control "sifFactures.php" as InvoiceProxy
control "InvoiceQueryService" as InvoiceQuery
database "BD SIF" as SifDb

Operador -> UI
UI -> LegacyJs
LegacyJs -> LegacyAjax : editar dades pagament
LegacyAjax -> Intranet
Intranet -> LegacyDb : UPDATE A_PAGAR / PAGAMENT / IDPAG / FACTURA_RELACIONADA

LegacyJs -> InvoiceProxy : consulta factura puntual
InvoiceProxy -> InvoiceQuery
InvoiceQuery -> SifDb : factura / documents / rectificacions

note bottom
La pantalla combina dos models:
el resum econòmic legacy editable
i consultes SIF parcials.
No existeix una vista econòmica única per alumne.
end note
@enduml
```

## 6. Diagrama FINAL · components i classes

```plantuml
@startuml
title UC-042 FINAL | Àrea econòmica canònica SIF

actor Operador
boundary "Mostrar alumne" as UI
control "alumnes-mostrar-alumne-economia-sif.js" as EconomyUi
control "sifEconomiaAlumne.php" as IntranetProxy
control "SifInternalApiClient" as Client
control "POST /api/students/economy.php" as Api
control "InternalApiAuthenticator" as Auth
control "StudentEconomyQueryService" as Service
control "StudentEconomyReadRepository" as Repo
database "Legacy DB\ninscripcions" as Legacy
database "SIF DB" as Sif

Operador -> UI
UI -> EconomyUi
EconomyUi -> IntranetProxy : POST id_insc
IntranetProxy -> Client : actor + rols de sessió
Client -> Api : HMAC + request id
Api -> Auth : autenticar / anti-replay
Api -> Service
Service -> Repo
Repo -> Legacy : identitat + inscripcions
Repo -> Sif : factura
Repo -> Sif : factura_linia / fact_rels
Repo -> Sif : factura_rectificacio
Repo -> Sif : factura_registres
Repo -> Sif : factura_documents
Repo -> Sif : payment_transaction
Repo -> Sif : payment_allocation
Repo -> Sif : enrollment_fund_movement
Repo -> Sif : credit_balance
Repo -> Sif : errors_verifactu
Service --> Api : UC042-SIF-ECONOMY-V1
Api --> EconomyUi : read model
EconomyUi --> UI : resum + factures + moviments + saldo + incidències

note right of Repo
Només SELECT.
No UPDATE/INSERT/DELETE.
end note

note bottom of EconomyUi
L'àrea econòmica és read-only.
Les mutacions obren fluxos SIF específics.
end note
@enduml
```

## 7. Seqüència FINAL · consulta econòmica

```plantuml
@startuml
title UC-042 FINAL | Seqüència de lectura econòmica

actor Operador
participant Browser
participant "Proxy intranet" as Proxy
participant "SifInternalApiClient" as Client
participant "API SIF" as Api
participant "StudentEconomyQueryService" as Service
participant "StudentEconomyReadRepository" as Repo
database "Legacy" as Legacy
database "SIF" as Sif

Operador -> Browser : obre/selecciona alumne
Browser -> Proxy : POST id_insc
Proxy -> Proxy : validar sessió + same-origin
Proxy -> Client : actor/rols resolts
Client -> Api : request signada HMAC
Api -> Api : timestamp + request id + rol
Api -> Service : view(actor, id_insc)
Service -> Repo : resolveStudent()
Repo -> Legacy : SELECT inscripció
Service -> Repo : findEnrollments()
Repo -> Legacy : SELECT inscripcions del subjecte
Service -> Repo : findInvoiceUuidsForEnrollments()
Repo -> Sif : factura_linia + fact_rels
Service -> Repo : expandRectificationClosure()
Repo -> Sif : factura_rectificacio
Service -> Repo : factures / registres / documents
Repo -> Sif : SELECT
Service -> Repo : allocations / payments / funds / credits / incidents
Repo -> Sif : SELECT
Service -> Service : calcular resum canònic
Service --> Api : read model
Api --> Proxy : JSON no-store
Proxy --> Browser : JSON
Browser -> Browser : renderitzar àrea econòmica
@enduml
```

## 8. Activitat FINAL · frontera de mutacions

```plantuml
@startuml
title UC-042 FINAL | Consulta versus operació econòmica
start
:Obrir fitxa alumne;
:Carregar read model econòmic SIF;
:Mostrar inscripcions, factures, cobrament, saldo, moviments, AEAT i incidències;

if (L'usuari només consulta?) then (Sí)
  :No mutar cap dada;
else (No)
  if (Canvi de curs?) then (Sí)
    :Obrir flux SIF de canvi de curs;
  elseif (Baixa?) then (Sí)
    :Obrir flux SIF de baixa i decisió econòmica;
  elseif (Registrar cobrament?) then (Sí)
    :Obrir flux SIF de pagament;
  elseif (Aplicar saldo?) then (Sí)
    :Obrir flux SIF de compensació/saldo;
  elseif (Devolució?) then (Sí)
    :Obrir flux SIF de devolució;
  elseif (Rectificació?) then (Sí)
    :Obrir flux SIF de rectificació;
  endif

  :Preview server-side;
  :Autorització + idempotència;
  :Confirmar al servei SIF corresponent;
  :Rellegir read model UC-042;
endif

stop
@enduml
```

**Important:** el diagrama defineix la frontera final. En aquest tall no s'han implementat des d'aquesta nova targeta tots els botons/orquestradors de les sis mutacions. Els serveis existents es reutilitzen; els adaptadors/UI que encara faltin queden **PENDENTS**, no es simulen amb camps legacy.

## 9. Permisos i seguretat

La nova consulta aplica:

- POST;
- sessió d'intranet;
- `same-origin`;
- actor i rols resolts al servidor amb `SifAuthenticatedActor`;
- HMAC server-to-server;
- timestamp i anti-replay de `InternalApiAuthenticator`;
- allowlist de rols `SIF_STUDENT_ECONOMY_READ_ROLES`;
- fail-closed si no hi ha rols configurats;
- resposta `no-store`;
- cap secret al navegador.

La UI no pot tornar a editar lliurement `#dades-pagament` quan `SIF_UC042_ECONOMY_UI_ENABLED=1`.

## 10. Feature flags i configuració

### SIF

- `SIF_STUDENT_ECONOMY_READ_ROLES`;
- `SIF_INTERNAL_STUDENT_ECONOMY_SIGNED_PATH` (default `/api/students/economy.php`);
- credencial HMAC comuna `SIF_INTERNAL_API_KEY_ID` / `SIF_INTERNAL_API_SECRET`.

### Intranet

- `SIF_UC042_ECONOMY_UI_ENABLED=1`;
- `SIF_STUDENT_ECONOMY_API_URL`;
- `SIF_INTERNAL_STUDENT_ECONOMY_SIGNED_PATH`;
- credencial HMAC server-side.

## 11. Proves

### 11.1. Prova d'integració creada

`StudentEconomyQueryServiceTest` cobreix amb dades sintètiques:

- dues inscripcions del mateix subjecte;
- factura original;
- cobrament;
- rectificativa;
- document PDF;
- ledger d'inscripció;
- saldo;
- incidència;
- relació original ↔ rectificativa;
- QR;
- resum facturat/cobrat/pendent/saldo;
- absència d'`idpag` a la projecció de pagament;
- invariància de recomptes abans/després de la consulta;
- fail-closed de rols.

### 11.2. Prova de frontera creada

`StudentEconomyIntranetBoundaryTest` comprova estàticament:

- feature flag explícit;
- proxy de consulta SIF;
- bloqueig de l'edició legacy;
- absència de crides als endpoints legacy de mutació econòmica des de la nova UI;
- actor/rol derivats de sessió;
- client HMAC dedicat;
- endpoint/service/repository read-only;
- presència de les taules econòmiques canòniques al repository.

### 11.3. Què no s'ha verificat encara

En aquest tall **no s'ha executat** la suite contra una BD MySQL `sif_test*`, ni s'ha activat la feature en preproducció.

Per tant:

- proves escrites: **IMPLEMENTAT**;
- contracte revisat al codi: **VERIFICAT ESTÀTICAMENT**;
- execució MySQL: **PENDENT**;
- navegador/preproducció: **PENDENT**;
- producció: **PENDENT**.

## 12. Matriu DOCUMENTAT / IMPLEMENTAT / VERIFICAT / PENDENT

| Capacitat | DOCUMENTAT | IMPLEMENTAT | VERIFICAT | PENDENT |
| --- | --- | --- | --- | --- |
| Inscripcions conjuntes | Sí | Sí | Estàtic | MySQL + PRE |
| Situació econòmica global | Sí | Sí | Estàtic | MySQL + PRE |
| Facturat / cobrat / pendent | Sí | Sí | Estàtic | casos reals + reconciliació PRE |
| `credit_balance` | Sí | Sí | Estàtic | execució test/PRE |
| `payment_transaction` | Sí | Sí | Estàtic | execució test/PRE |
| `payment_allocation` | Sí | Sí | Estàtic | execució test/PRE |
| `enrollment_fund_movement` | Sí | Sí | Estàtic | execució test/PRE |
| Factures normals | Sí | Sí | Estàtic | execució test/PRE |
| `EMESA_ABANS_COBRAMENT` | Sí | Sí | Estàtic | execució test/PRE |
| Rectificatives | Sí | Sí | Estàtic | execució test/PRE |
| Original ↔ rectificatives | Sí | Sí | Estàtic | cadena múltiple en PRE |
| Estat cobrament | Sí | Sí | Estàtic | reconciliació amb casos PRE |
| Estat AEAT | Sí | Sí | Estàtic | resposta AEAT real no forma part d'aquest tall |
| PDF | Sí | Sí, via metadata + proxy existent | Estàtic | storage PRE |
| QR AEAT | Sí | Sí | Estàtic | round-trip/runtime PRE |
| Incidències relacionades | Sí | Sí | Estàtic | dades PRE |
| Bloqueig d'edició econòmica legacy | Sí | Sí darrere flag | Contracte estàtic | navegador PRE |
| Canvi de curs des de la nova àrea | Sí com a frontera | Parcial: flux SIF existent, no targeta final completa | No | integrar launcher/UX final |
| Baixa des de la nova àrea | Sí com a frontera | Parcial | No | integrar launcher/UX final |
| Pagament des de la nova àrea | Sí com a frontera | Parcial | No | integrar launcher/UX final |
| Saldo/compensació des de la nova àrea | Sí com a frontera | Parcial | No | integrar launcher/UX final |
| Devolució des de la nova àrea | Sí com a frontera | Parcial | No | integrar launcher/UX final |
| Rectificació des de la nova àrea | Sí com a frontera | Parcial: flux SIF existent | No en aquesta pantalla | integrar launcher/UX final |

## 13. Pendents prioritzats

### P0 · abans d'activar la feature

1. Executar `StudentEconomyQueryServiceTest` i `StudentEconomyIntranetBoundaryTest` en la suite oficial.
2. Verificar que el servidor de la intranet pot arribar per HTTPS a `SIF_STUDENT_ECONOMY_API_URL`.
3. Configurar rols read-only i HMAC sense fallback permissiu.
4. Provar un alumne sintètic amb múltiples inscripcions, factura original, rectificativa, saldo i devolució.
5. Confirmar que el resum legacy queda visualment secundari/no editable i que cap handler posterior el reactiva.

### P1 · completar la refactorització funcional

1. Afegir launchers explícits des de la zona econòmica als fluxos SIF de canvi de curs, baixa, pagament, saldo, devolució i rectificació.
2. Després d'una operació confirmada, refrescar sempre `UC042-SIF-ECONOMY-V1`.
3. Eliminar progressivament del modal actual la presentació econòmica redundant.
4. Revisar els endpoints legacy `guardarDadesPagament_ConsultaInformacio.php` i `guardarEnviarDadesPagament_ConsultaInformacio.php`: han de quedar fora del flux normal i, abans del cutover definitiu, bloquejats server-side o retirats.
5. Separar definitivament dins l'edició mixta d'inscripció les accions acadèmiques, consentiment, baixa i economia.

### P2 · evidència

- captures anonimitzades PRE;
- resposta JSON del read model amb dades sintètiques;
- resultats de test;
- verificació de permisos amb actor autoritzat/no autoritzat;
- prova de no mutació;
- prova de descàrrega PDF;
- prova de QR en runtime;
- traça d'una rectificativa i una devolució completes.

## 14. Criteri de tancament

L'àrea econòmica d'UC-042 es podrà declarar tancada quan:

1. el read model SIF passi proves MySQL i preproducció;
2. la feature estigui desplegada i validada amb permisos reals;
3. els camps econòmics legacy no puguin alterar el negoci per cap camí actiu de `Mostrar alumne`;
4. totes les mutacions de la fitxa derivin al flux SIF corresponent;
5. el refresc posterior mostri exactament l'estat persistit;
6. factures, rectificatives, cobrament, saldo, documents, AEAT i incidències siguin reconciliables des de la mateixa fitxa;
7. es conservi evidència de proves i cutover.

**Estat al 04/10/2026:** backend de lectura unificada + frontera d'intranet + primera UI canònica **IMPLEMENTATS**; verificació estàtica **FETA**; execució MySQL, PRE i integració completa dels launchers de mutació **PENDENTS**.
