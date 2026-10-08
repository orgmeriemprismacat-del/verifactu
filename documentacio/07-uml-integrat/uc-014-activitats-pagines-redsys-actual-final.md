# UC-014 — Diagrames d'activitat ACTUAL i FINAL per pàgina i apartat

**Data d'auditoria/revalidació:** 08/10/2026  
**Compliment RM-037:** aquest document separa pàgines, apartats i processos servidor. Les capçaleres, cookies i components comuns no es reclasifiquen com UC-014.

## 0. Superfícies i apartats

| ID | Pàgina/procés | Apartats UC-014 |
| --- | --- | --- |
| P-CUR-01 | `pagina_confirmacio_inscripcio_automatic.php` + AJAX + `LegacyPaymentToken` + `PagamentCursAutomatic::mostrarPaginaConfirmacio()` + `mostrarConfirmacioInscripcioAutomatic.min.js` | A link `confirmation`; B càrrega/AJAX; C estat/preu; D validació UX; E targeta/transferència |
| P-CUR-02 | `pagina_pagament_automatic.php` + AJAX + `LegacyPaymentToken` + `PagamentCursAutomatic::mostrar()` + `CourseCheckoutToken` + `mostrarPagamentAutomatic.min.js` | A link `payment`; B dades curs; C pendent; D token checkout; E targeta/transferència; F fraccionat |
| P-CUR-03 | `pagina_efectuar_pagament_automatic.php` + `CourseCheckoutToken` + `JasomNovicePaymentGate` + `mostrarEfectuarPagamentAutomatic.js` | A POST tokenitzat; B verificació `IDPAG+ID_INSC`; C gate BD; D DS_ORDER fallback / intenció candidat; E imports; F formulari Redsys |
| P-CUR-04 | Redsys + `realitzaPagamentAutomatic.php` | A recepció; B validació; C factura; D cobrament/fracció; E correus/estat |
| P-CUR-05 | `respostaOkPagamentAutomatic.php` / `respostaKoPagamentAutomatic.php` + JS OK/KO | A retorn navegador; B missatge; C consulta estat real FINAL; D JS només presentacional |
| P-CUR-06 | SIF asíncron | A intenció; B callback; C cua; D worker; E factura/cobrament; F `EXTERNAL_ALLOCATION`; G sync/outbox |

## 1. P-CUR-01 — Confirmació d'inscripció

### 1.1 ACTUAL

```plantuml
@startuml
title P-CUR-01 ACTUAL | Confirmació d'inscripció
start
:Carregar pàgina;
:`mostrarConfirmacioInscripcioAutomatic.min.js` extreu `keyEncr`;
:`LegacyPaymentToken::decode(..., confirmation)` valida GCM+purpose (o compat v1);
:AJAX omple el contenidor;
:PagamentCursAutomatic recupera inscripció per IDPAG;
:Recupera curs/edició;
:Calcula A_PAGAR - PAGAMENT;
if (Curs JASOM?) then (Sí)
  :Consulta recent_titulat;
  note right
    UC-111 comparteix aquesta pantalla.
    El codi fusionat via PR #118 corregeix la inicialització
    recentTitulat (=0, no ==0).
  end note
endif
if (Import pendent?) then (Sí)
  :Decideix si mostra targeta/transferència;
else (No)
  :Mostra estat pagat;
endif
:Mostra confirmació i accions disponibles;
stop
@enduml
```

### 1.2 FINAL

```plantuml
@startuml
title P-CUR-01 FINAL | Confirmació basada en estat servidor
start
:Resoldre inscripció i actor al servidor;
:Revalidar curs/edició/places/estat comercial;
:Calcular import pendent des de moviments SIF/snapshot vigent;
if (Acció de pagament permesa?) then (Sí)
  :Mostrar import i opcions habilitades;
else (No)
  :Mostrar motiu/estat sense permetre saltar controls;
endif
:No crear factura ni CHARGE;
stop
@enduml
```

## 2. P-CUR-02 — Pàgina de pagament

### 2.1 ACTUAL

```plantuml
@startuml
title P-CUR-02 ACTUAL | Estat i opcions
start
:`LegacyPaymentToken::decode(..., payment)` valida el link;
:SELECT inscripcions per IDPAG;
:SELECT curs per ANY/MES/CURS;
:Calcula faltaPagar;
if (faltaPagar > 0?) then (No)
  :Mostra curs pagat;
  stop
else (Sí)
  if (Targeta habilitada?) then (Sí)
    :Renderitza formulari targeta;
  endif
  if (Transferència habilitada?) then (Sí)
    :Renderitza instruccions transferència;
  endif
  if (Fraccionat?) then (Sí)
    :Mostra pagat, pendent i import a introduir;
  endif
endif
:Emetre `CourseCheckoutToken(IDPAG, ID_INSC)` amb TTL 30 min;
:Construir action des de `UC014_COURSE_CHECKOUT_URL` i validar host esperat;
:Usuari inicia pas de confirmació TPV;
stop
@enduml
```

### 2.2 FINAL

```plantuml
@startuml
title P-CUR-02 FINAL | Opcions amb dades autoritatives
start
:Carregar estat econòmic des de SIF/ledger;
:Carregar regles comercials i elegibilitat;
if (No hi ha saldo pendent?) then (Sí)
  :Mostrar pagat i impedir nova intenció;
  stop
endif
:Calcular límits de pagament al servidor;
if (Fraccionament permès?) then (Sí)
  :Proposar imports vàlids;
else (No)
  :Fixar import pendent complet;
endif
:El navegador només selecciona una opció;
:El servidor recomputa abans de crear intenció;
stop
@enduml
```

## 3. P-CUR-03 — Confirmació i enviament a Redsys

### 3.1 ACTUAL

```plantuml
@startuml
title P-CUR-03 ACTUAL | Preparar Redsys
start
:Rebre POST idPag, checkout_token, curs, titular, email i import sol·licitat;
:Validar `CourseCheckoutToken` abans de BD;
:Contrastar IDPAG del token amb el POST;
:JasomNovicePaymentGate rellegeix inscripció;
:Contrastar ID_INSC rellegit amb el token;
:Validar saldo, FRACCIONAT, curs i estat JASOM al servidor;
if (No autoritzat?) then (Sí)
  :HTTP 409 sense formulari;
  stop
endif
:Usar import/fraccionament autoritatius;
:Crear DS_ORDER aleatori de 12 dígits [fallback ACTUAL];
:Crear MerchantURL llegat sense query funcional;
:Crear MerchantData signat amb IDPAG/import-cèntims/fraccionament;
:Crear URL OK/KO;
:Crear DS_MERCHANT_AMOUNT en cèntims deterministes;
:Crear DS_MERCHANT_MERCHANTDATA amb IDPAG/import/frac autoritatius;
:Carregar merchant code/key/terminal/gateway des d'entorn [fusionat PR #118];
:Validar `SIF_REDSYS_EXPECTED_GATEWAY_HOST` contra el host real del gateway;
:Signar petició Redsys;
:Renderitzar formulari sanejat;
if (Usuari confirma?) then (Sí)
  :POST a Redsys;
else (No)
  :Cancel·lar i tornar;
endif
stop
@enduml
```

### 3.2 FINAL

```plantuml
@startuml
title P-CUR-03 FINAL | Crear intenció abans del TPV
start
:Rebre només decisió de pagament i referència d'inscripció;
:Recarregar inscripció, preu, descompte, receptor i estat;
:Bloqueig/concurrència;
if (Dades vàlides i import > 0?) then (No)
  :Retornar error sense intenció;
  stop
endif
:Construir snapshot immutable;
:Serialitzar per CURS + ID_INSC;
:Buscar intenció activa, encara no notificada i no expirada del mateix origen;
if (Hi ha cobrament VALIDATED no PROCESSED?) then (Sí)
  :CONFLICT / esperar processament;
  stop
endif
if (Existeix una compatible?) then (Sí)
  :Reutilitzar el mateix DS_ORDER + EXPIRES_AT;
else (No)
  :Crear redsys_payment_intent nou amb EXPIRES_AT;
endif
if (Mateix DS_ORDER amb payload diferent?) then (Sí)
  :CONFLICT sense efectes;
  stop
endif
:Construir petició Redsys des de la intenció;
:MerchantURL identifica el callback sense transportar context funcional; IDPAG/import/frac viatgen dins MerchantData signat.
:Redirigir a Redsys;
stop
@enduml
```

**Implementació al repositori:** el pont candidat ja crea/reutilitza la intenció mitjançant `SifRedsysCourseIntentClient`. El POST final exigeix `CourseCheckoutToken` curt vinculat a `IDPAG + ID_INSC`; `UC014_COURSE_CHECKOUT_URL`, callback/returns/API interna i gateway es validen contra hosts esperats. La MerchantURL SIF exigeix `SIF_REDSYS_COURSE_CUTOVER_ENABLED=1`, `SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=1` i `SIF_REDSYS_CALLBACK_URL` HTTPS. Amb `cutover=1/drain=0` es bloquegen nous checkouts però es mantenen callbacks llegats en vol; `cutover=0/drain=1` és INVALID i falla en runtime; amb `cutover=0/drain=0` es conserva el circuit de transició/rollback. El tall d'entorn continua **PENDENT D'ACREDITAR**.

## 4. P-CUR-04 — Callback servidor

### 4.1 ACTUAL

```plantuml
@startuml
title P-CUR-04 ACTUAL | Callback monolític
start
:Rebre només POST Redsys signat;
:Decodificar MerchantParameters;
:Carregar clau Redsys des d'entorn [fusionat PR #118];
:Calcular i comparar signatura amb hash_equals;
:Extreure IDPAG/import/frac de Ds_MerchantData signat;
:Usar Ds_Order signat i comparar Ds_Amount amb l'import-cèntims de MerchantData;
:Validar Ds_Currency=978, Ds_Terminal i Ds_MerchantCode contra entorn;
:Validar Ds_Response com a codi numèric abans de classificar-lo;
:Rebutjar divergència amb IDPAG/order del query legacy si existeix;
if (Validació falla?) then (Sí)
  :HTTP 400 sense factura ni correu;
  stop
endif
:Llegir Ds_Response;
if (Ds_Response autoritzat?) then (Sí)
  :SELECT inscripció per IDPAG;
  :SELECT curs;
  :Preparar avisos legacy per enviar només post-COMMIT;
  :Calcular factura_relacionada;
  :Calcular ordre fiscal amb últim+1;
  :INSERT factures;
  :UPDATE PAGAMENT/FACTURA_RELACIONADA;
  if (pagat complet?) then (Sí)
    :UPDATE DATA PAG;
  endif
  if (fraccionat?) then (Sí)
    :UPDATE FRACCIO;
  endif
  :COMMIT de la transacció BD;
  :Alliberar named lock global;
  :Executar correus legacy diferits; si SMTP falla, registrar error sense rollback;
else (No)
  :Camí de denegació/error;
endif
stop
@enduml
```

### 4.2 FINAL

```plantuml
@startuml
title P-CUR-04 FINAL | Callback només valida i encola
start
:Rebre notificació Redsys;
:Validar signatura criptogràfica;
:Localitzar intenció per DS_ORDER;
:Comparar import, moneda, terminal i identitat;
if (Callback autoritzat arriba amb intenció CURS expirada?) then (Sí)
  :Persistir/reutilitzar notificació REVIEW;
  :Obrir/reutilitzar incidència REDSYS_CALLBACK_LATE_AUTHORIZED;
  :Bloquejar nous checkouts del mateix SOURCE_ID;
  :No encolar ni facturar;
  :Retornar HTTP tècnic idempotent;
  stop
endif
if (No coincideix?) then (Sí)
  :Registrar incidència;
  :No facturar ni registrar CHARGE;
  stop
endif
:Persistir/reutilitzar notificació VALIDATED només si l'intent és vigent;
:Encolar/reutilitzar job només per VALIDATED;
:Retornar HTTP tècnic;
:Cap factura al procés HTTP del callback;
stop
@enduml
```

## 5. P-CUR-05 — Retorn del navegador

### 5.1 ACTUAL

```plantuml
@startuml
title P-CUR-05 ACTUAL | OK/KO navegador
start
:Redsys redirigeix a URL OK o KO;
if (OK?) then (Sí)
  :Mostrar "pagament registrat correctament";
else (No)
  :Mostrar pagament denegat/error;
endif
stop
@enduml
```

### 5.2 FINAL

```plantuml
@startuml
title P-CUR-05 FINAL | UX no autoritativa
start
:Redsys retorna el navegador;
:Consultar estat real per DS_ORDER/intent;
if (Intenció expirada sense notificació?) then (Sí)
  :Mostrar REVIEW / necessita comprovació;
else (No)
if (Worker ja ha confirmat cobrament?) then (Sí)
  :Mostrar pagament confirmat;
else (No)
  if (Denegat/invalidat?) then (Sí)
    :Mostrar denegació real;
  else (Pendent)
    :Mostrar "pagament en comprovació";
  endif
endif
endif
:No crear ni corregir factura des del retorn navegador;
stop
@enduml
```

**Implementació al repositori:** `respostaOkPagamentAutomatic.php` i `respostaKoPagamentAutomatic.php` deleguen a `CoursePaymentReturnStatus`, que consulta per HMAC `SifRedsysCourseStatusClient` → `POST /api/redsys/course-status.php` → `RedsysCoursePaymentStatusService`. Els estats exposats són `PENDING`, `PROCESSING`, `CONFIRMED`, `REJECTED` i `REVIEW`; `CONFIRMED` exigeix job `PROCESSED` amb `UUID_FACTURA` i `UUID_PAYMENT`. Si la consulta SIF no està activa o falla, el retorn queda `UNVERIFIED/PENDING` i no afirma èxit.

**Verificació:** `RedsysCoursePaymentStatusServiceTest` i `RedsysCourseReturnBoundaryTest` han passat als tres workflows del PR #55. **Desplegament/preproducció real:** no acreditats.

## 6. P-CUR-06 — Worker SIF

### 6.1 ACTUAL

No existeix equivalent llegat separat: les responsabilitats es concentren en el callback.

### 6.2 FINAL

```plantuml
@startuml
title P-CUR-06 FINAL | Worker SIF
start
:claimNext() amb lock;
if (Hi ha job?) then (No)
  stop
endif
:Dispatcher resol sourceType=CURS;
:Carregar snapshot de la intenció;
:LegacyCourseInvoicePayloadBuilder.build();
:RedsysInvoicePayloadBuilder exigeix VALIDATED;
:Consultar invoice_before_payment_coverage per relació INSCRIPCIO;
if (Factura UC-004 prèvia?) then (Sí)
  :PaymentService.registerPayment sobre UUID_FACTURA existent;
  :No crear segona factura ni nou registre fiscal;
else (No)
  :InvoiceService.issueInvoice();
  if (idempotència reutilitza resultat?) then (Sí)
    :Retornar UUIDs existents;
  else (No)
    :Crear factura/línies/registre/cua AEAT;
    :Crear payment_transaction/allocation;
  endif
endif
:CourseEnrollmentFundAllocationService valida CHARGE + payment_allocation + línia + saldo disponible;
:Crear/reutilitzar enrollment_fund_movement EXTERNAL_ALLOCATION per DS_ORDER + ID_INSC;
if (Falla atribució quantitativa?) then (Sí)
  :Retry/incidència sense projectar pagament al llegat;
  stop
endif
:CourseLegacyPaymentSyncService projecta PAGAMENT/DATA PAG/M→1;
if (Falla sync llegada?) then (Sí)
  :Registrar incidència/retry sense refacturar;
  stop
endif
:CoursePaymentNotificationService crea/reutilitza outbox CURS;
note right
  Això només acredita una ordre durable PENDING.
  El worker/transport d'email és UC-58 i continua pendent.
end note
if (Falla l'enqueue?) then (Sí)
  :Retry/incidència sense segona factura ni CHARGE;
  stop
endif
:Marcar job PROCESSED;
stop
@enduml
```

## 7. Apartats transversals i variants

### 7.1 Pagament parcial

```plantuml
@startuml
title UC-014 | Fraccionament FINAL
start
:Llegir total contractual i suma de `payment_transaction` CONFIRMED per IDPAG;
:Calcular pendent;
:Validar import nou > 0 i <= pendent;
:Crear intenció pel tram;
:Callback validat crea un CHARGE immutable;
:Persistir CHARGE amb IDPAG + `payment_allocation` a factura + relació INSCRIPCIO(ID);
:Crear/reutilitzar `EXTERNAL_ALLOCATION` a `enrollment_fund_movement` per DS_ORDER + ID_INSC;
:Recalcular estat PAID/PARTIALLY_PAID;
:No sobreescriure l'històric de cobraments;
stop
@enduml
```

### 7.2 Callback duplicat

```plantuml
@startuml
title UC-014 | Duplicat FINAL
start
:Arriba callback DS_ORDER X;
:Buscar notificació/intenció;
if (Equivalent?) then (Sí)
  :Reutilitzar notificació/job/factura/pagament/EXTERNAL_ALLOCATION;
  :Si era callback tardà, reutilitzar REVIEW + incidència sense job;
  :No crear segon ingrés ni segon moviment de fons;
else (No)
  :CONFLICT + incidència;
endif
stop
@enduml
```

### 7.3 Sincronització acadèmica fallida

```plantuml
@startuml
title UC-014 | Sync acadèmica FINAL
start
:Factura i CHARGE ja confirmats;
:Intentar actualitzar estat acadèmic/llegat;
if (Èxit?) then (Sí)
  :Marcar sincronització completada;
else (No)
  :Registrar incidència recuperable;
  :Reintentar la sincronització;
  :No emetre segona factura ni segon CHARGE;
endif
stop
@enduml
```

**Evidència A14-17 — revalidada 08/10/2026:** històricament, `CourseEnrollmentFundAllocationServiceTest` i `RedsysCourseEndToEndSimulatedTest` van quedar coberts al PR #95 amb **841 passed / 0 failed**. El PR #227 amplia el contracte: factura UC-004 prèvia reutilitzada sense segona factura i una mateixa línia de 120 pot absorbir dos Redsys de 50+70 mitjançant `payment_allocation` i `EXTERNAL_ALLOCATION` separats. La nova cobertura està **implementada però pendent d'execució efectiva** perquè GitHub Actions continua sense runner.

## 8. Cobertura i límits

- Els JS de confirmació, pagament, efectuar pagament i retorn OK/KO **s'han localitzat i contrastat** a `codi-drive/web-actual/js1619773569/`; la traça JS deixa de ser pendent.
- El runtime productiu no s'ha inspeccionat; les correccions 02/10 són de repositori i necessiten CI + desplegament/evidència d'entorn.
- UC-111 comparteix branques de la pantalla de pagament; aquesta fitxa només en deixa la dependència, no redefineix les seves regles.
- Taller i jornada continuen a UC-014a/014b.


## 9. Estat 08/10/2026

- **DOCUMENTAT:** P-CUR-01..06 ACTUAL/FINAL, inclosos AJAX i JS reals.
- **IMPLEMENTAT:** PHP/JS ACTUAL, gate autoritatiu, pont candidat, SIF asíncron, `EXTERNAL_ALLOCATION` per inscripció, sync, outbox i retorn autoritatiu; hardening del fallback fusionat via PR #118.
- **VERIFICAT:** E2E intern/cutover/retorn/outbox al PR #79, fund allocation al PR #95 (841/0 + quatre workflows verds) i hardening ACTUAL fusionat i gate selectiu UC-014 125/0 al PR #119; PR #153 recrea i amplia el gate sobre `main`.
- **PENDENT:** reexecució efectiva del gate sobre el `main` actual, acreditar/retirar la idempotència del fallback legacy, Redsys real de preproducció, configuració de `UC014_COURSE_CHECKOUT_HMAC_SECRET`/checkout URL/hosts, rotació de secrets, cutover i delivery UC-58.

Vegeu [inventari executable PHP/JS](uc-014-inventari-codi-php-js-actual-final-2026-10-02.md) i [auditoria exhaustiva 02/10](uc-014-auditoria-tracabilitat-2026-10-02.md).


## 10. Activitat transversal — drain i cutover

```plantuml
@startuml
title UC-014 | Drain de sessions TPV abans del cutover
start
if (cutover=0 and drain=1?) then (Sí)
  :Configuració INVALID -> fail closed;
  stop
endif
if (cutover=0?) then (Sí)
  :Flux NORMAL / rollback disponible;
  stop
endif
if (drain confirmat?) then (No)
  :Bloquejar nous checkouts;
  :Mantenir callback legacy pels pagaments en vol;
  :Verificar que no queden sessions pendents;
  stop
else (Sí)
  :Checkout candidat usa MerchantURL SIF;
  :Checkout ACTUAL -> 410;
  :Callbacks legacy -> 410;
  stop
endif
@enduml
```
