# UC-063 — Auditoria documental, traçabilitat i UML al tall main 29/10/2026

**Estat d'aquest document:** auditoria de codi i documentació per GitHub; NO equival a prova funcional ni a verificació del desplegament. **Base immòbil:** main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7 (28/10/2026 15:19 UTC). **Data de revisió:** 29/10/2026. **Veredicte abans de la PR:** DOCUMENTACIÓ PARCIAL. Aquest document és un delta canònic datat; no esborrar les fitxes històriques.

## 1. Abast i font de veritat

**UC-063: crear o reutilitzar una intenció Redsys abans del TPV.** Actor funcional: comprador/pagador; participants: servidor WEB/PAY, API interna autenticada, SIF i BD. Redsys només rep el formulari després de crear l'intent; el callback i el seu processament pertanyen a UC-003/051/052, i l'efecte fiscal a les UC emissores/cobradores. Crear la intenció **no** constitueix cobrament, factura, registre fiscal, document PDF/QR ni enviament AEAT.

Normes consultades: [AGENTS.md](../../../AGENTS.md), [protocol de decisions](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md), [registre canònic](../../../00-control/01-governanca/registre-decisions.md), [fraccionament](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md), [separació WEB/PAY](../../01-arquitectura-i-context/SEPARACIO-WWW-PAY-2026-10-11.md), [entorns](../../../sif/config/ENVIRONMENTS.md), [declaració global SIF: estat de treball](../../00-governanca-documental/02-compliment-fiscal.md). No es proposa cap regla nova ni es considera aprovada cap decisió fiscal.

**PR verificades a GitHub:** #286 (UML/documentació, merged 09/10, d12b3161); #652 (carrera d'intenció, merged 11/10, 3fcc2ce2); #875 (identitat exacta, merged 15/10, 46439fa7); #1019 (lector d'estat, merged 17/10, 8d903b28); #1151 (composició, **merged 18/10**, 69f3696f); #1153 (postmerge documental, **merged 18/10**, b1b9acfa). Les PR d'origen #852, #996, #1093 i #955 consten **closed, no merged individualment**, però els seus deltes seleccionats s'incorporaren per #1151. #976 (GRUP) i #1337 (regressions transversals) consten obertes/draft al tall de consulta i no es donen per fusionades.

**Inventari revisat en main:** 21 fitxers dins [UC-063](README.md), 15 JSON sota [evidències UC-063](../../05-proves-i-evidencies/UC-063/), runners PHP/JS sota sif/tests i migracions Redsys. Existència comprovada no és lectura exhaustiva ni execució de totes les suites. El [dossier de composició 18/10](../../../00-control/04-auditories/2026-10-18-uc063-composicio-fronts-propietaris.md) documenta procedència sense convertir les comprovacions estàtiques en proves bancàries.

## 2. Conducta contrastada, alternatives i contractes

**Precondicions:** sessió i operació comercial elegibles al canal; origen/IDPAG canònic, import EUR exacte, terminal i confirmació fiscal del checkout quan correspongui; HMAC i rol del servidor. L'import/titular del navegador no és autoritatiu. La confirmació fiscal en aquest punt és una dada comercial de preparació; no és emissió de factura.

**CURS/USOC — recorregut verificat estàticament:** web/pagina_efectuar_pagament_automatic.php i web/SifRedsysCourseIntentClient.php → POST signat a sif/public/api/redsys/course-intent.php. Aquest endpoint acota el cos a **65.536 bytes**, valida HMAC i rol PAYMENT_CHANNEL i canonitza IDPAG abans de connectar al llegat; instància RedsysCoursePaymentIntentService amb dades de l'origen autoritatiu. El servei prepara/congela la intenció a redsys_payment_intent mitjançant RedsysPaymentIntentService/RedsysPaymentIntentRepository. La WEB signa el formulari TPV amb ordre/import retornats. El retorn consulta sif/public/api/redsys/course-status.php; això no és prova de cobrament.

**PACK:** sif/public/api/redsys/intents/create.php admet PACK quan la política/flag de confirmació fiscal ho permet; RedsysGenericIntentSourceGuard impedeix utilitzar aquest fallback per obtenir noves ordres CURS/GRUP/REGAL/USOC; RedsysPackPaymentIntentService comprova el contracte de parts i la selecció de receptor compartida amb UC-088. Cal evidència d'HTTP real i paritat de flags, no se'n pressuposa activació.

**GRUP:** sif/public/api/redsys/group-intent.php i RedsysGroupPaymentIntentService; inclou comprovacions comercials/guàrdies compartides, però la integració global de #976 i el recorregut de desplegament del canal segueixen independents. **REGAL:** endpoint/servei presents, funcionalitat aparcada i sense GO. **WITHDRAWN_COURSE_DEBT:** figura com a tipus suportat al servei comú, no en el catàleg inicial del 09/10; no queda acreditat aquí com a checkout web complet ni es confon amb una rectificativa.

**Postcondició de creació:** fila d'intenció amb UUID_INTENT, DS_ORDER, IDPAG quan aplica, SOURCE_TYPE/SOURCE_ID, EXPECTED_AMOUNT, CURRENCY, TERMINAL, SNAPSHOT_JSON, STATUS=PENDING i EXPIRES_AT quan s'ha configurat. **No** es crea aquí cap factura, payment_transaction, hash fiscal, XML AEAT o PDF.

**Idempotència/concurrència:** sif/database/migrations/2026_06_19_000002_create_redsys_payment_intent.sql declara UNIQUE(DS_ORDER), InnoDB i col·lació utf8mb4_unicode_ci. El servei comú ja tracta recuperació de duplicat SQLSTATE 23000/1062, comparació semàntica i lectura sota bloqueig: l'afirmació antiga de la [fitxa 09/10](01-fitxa-inventari-tracabilitat.md) que no existia recuperació és **SUPERADA**. La comparació de DS_ORDER és literal perquè la col·lació de BD pot ser insensible a majúscules. El parser actual exigeix 4–12 caràcters alfanumèrics començant per 4 dígits; IDPAG és enter positiu canònic, no float/cast lliure; import en cèntims i moneda EUR. La vigència de reús és comprovada en el servei, amb tractament diferenciat del NULL SQL històric; no s'acredita en aquesta revisió la concurrència MySQL8 de dues connexions reals.

**Alternatives/errors documentats:** petició malformada o ordre/identitat incongruent → rebuig 4xx sense iniciar TPV; HMAC/rol no autoritzats → rebuig; mateixa ordre amb snapshot equivalent i PENDING vigent → reús; ordre igual amb negoci diferent, intenció retirada o venciment invàlid → conflicte/conciliació, no factura. Error de DB/bootstrap/config als endpoints CURS/genèric → 5xx amb missatge públic constant, sense exposició de secret/stack. Cancel·lació, denegació o callback tardà són processos posteriors, sota frontera de verificació bancària i journal. No s'afirma que tots aquests casos s'hagin provat per HTTP real.

## 3. Matriu de traçabilitat / diagnòstic a main

Estats: COMPLET I ACTUALITZAT significa document i codi revisats dins l'abast explícit; PARCIAL significa cobertura real però manca revisió actual completa; DESACTUALITZAT significa afirmació concreta superada; NO VERIFICABLE no és ABSENT.

| Requisit | Documentació en main | UML | Codi/BD | Prova/evidència | Estat |
| --- | --- | --- | --- | --- | --- |
| Identitat, actors i límits | README, fitxa 01 | 02 casos d'ús | web/pagina_efectuar_pagament_automatic.php | matriu T01/T12 | COMPLET I ACTUALITZAT per al límit de creació |
| Autenticació i IDPAG | README, dossier 25/26 | 02 seqüència antiga | sif/public/api/redsys/course-intent.php | run-uc063-course-intent-boundary-no-db.php; JSON 17/10 | PARCIAL: falta prova HTTPS/host |
| Ordre i import exactes | dossiers 12/16/21 i addenda actual | 02 obsolet en detalls | RedsysPaymentIntentService.php | run-uc063-generic-create-pre-sql-no-db.php | PARCIAL: runner no reexecutat en el SHA auditat |
| Reús/carrera DS_ORDER | fitxa 01 **DESACTUALITZADA**; 13/16 i addenda actual | 02 marca relectura PENDENT | RedsysPaymentIntentService.php; RedsysPaymentIntentRepository.php; UNIQUE DS_ORDER | run-uc063-mysql-races.php | PARCIAL: falta execució MySQL concurrent |
| Caducitat i recuperació | dossiers 14/17/20 | 02 transicions històriques | RedsysPaymentIntentService.php; RedsysCoursePaymentStatusService.php | run-uc063-expiry-probe.php; JSON històrics | PARCIAL: falta rerun i actualització de l'estat |
| PACK/GRUP i receptors | fitxa 01, dossiers UC-015/016/088 | 02 variants antigues | RedsysPackPaymentIntentService.php; RedsysGroupPaymentIntentService.php | Integration/RedsysPackPaymentIntentServiceTest.php; Group...Test.php | PARCIAL: #976/flags/entorn |
| Callback/worker separats | README, dossier UC-003/051 | 02 posterior | RedsysCallbackService.php, RedsysCallbackWorker.php | run-uc063-signed-status-probe.php | PARCIAL: NO E2E |
| Comptabilitat/factura/AEAT no abans del callback | README; DEC-FRAC; contractes SIF compartits | 02 límits | creació només redsys_payment_intent; altres UC efectuen emissió | cap prova E2E de tot el recorregut | PARCIAL: compliment final és responsabilitat SIF global |
| Seguretat i traça de fallades | dossier 25/26 | 02 parcial | endpoints 4xx/5xx, HMAC, preflight | JSON API/preflight 17/10 | PARCIAL: execució real pendent |
| Estat i font de versió | README (18/10), aquesta addenda (29/10) | 02 (09/10) | status reader a main: blob **bb406577e1cc4f5715a43c913af44b7815176769** | evidències antigues de blob diferent | DESACTUALITZAT el valor de blob 9382c591 del README |
| Dades/relacions persistents | fitxa 01 i migració | 02 esquema conceptual | redsys_payment_intent; notifications; queue; journal, retired | SQL versionat i tests sense BD real | PARCIAL: diagrama físic/FK no acreditat |

### Cobertura funcional (15 controls)

Regla reproduïble: un control només compta com a complet quan disposa de descripció aplicable al tall del 29/10 i referència verificable en codi; una fitxa antiga no es considera completa per mera existència. A **main abans d'aquesta addenda**, 4/15 complets (**26,7%**): (1) ID/nom/objectiu, (2) actors i límits, (10) dependències UC, (12) inventari de casos límit. Els altres 11 són **parcials o desactualitzats**, especialment pre/postcondicions per variants, flux principal i alternatius, errors, regles, entrades/sortides, estats, acceptació viva, matriu de proves, estat al nou HEAD i rutes de codi. **No és un percentatge de línies escrites, ni de desenvolupament, ni de proves superades.** Aquesta addenda corregeix diverses mancances però resta **NOMÉS EN PR** fins que s'integri.

## 4. UML actualitzat de frontera, sense substituir l'històric

El [dossier UML 09/10](02-uml-actual-final.md) conté **10 blocs Mermaid en blocs de codi Mermaid**: casos, activitats, seqüències, classes, estats, components. El format és mantenible i existeix a main. **El mapa ACTUAL_DESENVOLUPAT i la seqüència que encara assenyala com a pendent la recuperació del duplicat no són vigents per al main auditat**; conservar el document com a comparació ACTUAL/FINAL històrica, no com a descripció executable actual. Aquests set diagrames sintètics descriuen només el perímetre verificat; no certifiquen el desplegament ni tots els camins de GRUP/REGAL.

### 4.1 Casos d'ús i frontera

~~~mermaid
flowchart LR
  U["Comprador/pagador"] --> BUY["UC-014/015/016/019: preparar compra"]
  BUY --> I["UC-063: crear o reutilitzar intenció"]
  WEB["Servidor WEB/PAY"] --> I
  I --> BANK["Presentar formulari TPV Redsys"]
  BANK --> C["UC-003/051/052: callback i worker"]
  C --> BILL["UC-002/004/005: cobrament i factura quan pertoqui"]
  BILL --> AEAT["SIF fiscal compartit: registre/QR/AEAT"]
~~~

### 4.2 Activitat de creació (errors i branques)

~~~mermaid
flowchart TD
  A(["Inici checkout"]) --> B["Validar sessió i operació a WEB"]
  B --> C{"Elegible i confirmació fiscal?"}
  C -- No --> H["Bloquejar, sense TPV"]
  C -- Sí --> D["POST intern HMAC, rol i entrada canònica"]
  D --> E{"Origen?"}
  E -- CURS/USOC --> F["Revalidar context i saldo"]
  E -- PACK --> P["Revalidar pack i receptor"]
  E -- GRUP --> G["Revalidar grup i pagaments"]
  E -- REGAL --> R["Verificar regal; canal sense GO"]
  F --> I["Congelar intent PENDING"]
  P --> I
  G --> I
  R --> I
  I --> J{"DS_ORDER i snapshot congruents?"}
  J -- No --> H
  J -- Sí --> K["Retornar UUID/DS_ORDER/import/terminal"]
  K --> L["Signar formulari del TPV"]
  L --> Z(["UC-063 acaba; NO hi ha CHARGE"])
  H --> X(["Conflicte/error, sense cobrament"])
~~~

### 4.3 Seqüència CURS real, no seqüència d'emissió fiscal

~~~mermaid
sequenceDiagram
  actor U as Comprador
  participant W as WEB/PAY
  participant A as API SIF course-intent
  participant S as RedsysCoursePaymentIntentService
  participant G as RedsysPaymentIntentService
  participant D as BD sif_dev (lògica)
  participant B as Redsys TPV
  U->>W: Confirmar pagament
  W->>W: Validar context, preu i confirmació
  W->>A: POST HMAC / course-intent
  A->>A: Autenticar PAYMENT_CHANNEL i IDPAG
  A->>S: createForPayCheckout
  S->>G: create / reuse segons context
  G->>D: SELECT/INSERT + control UNIQUE/lock
  alt reús equivalent vigent
    D-->>G: intenció PENDING existent
  else col·lisió divergent o error
    D-->>G: conflicte o error
  end
  G-->>S: intenció o error
  S-->>A: resposta
  A-->>W: JSON resposta (validació de camps a WEB)
  W->>B: Formulari signat amb DS_ORDER
  Note over W,B: Cap pagament confirmat ni factura en aquest punt
~~~

### 4.4 Estats: no confondre taula d'intencions amb la cua

~~~mermaid
stateDiagram-v2
  [*] --> PENDING: nova intenció
  PENDING --> PENDING: reús equivalent i vigent
  PENDING --> CANCELLED: retirada verificada (camins especialitzats)
  PENDING --> Posterior: callback comprovat per UC-003
  CANCELLED --> Revisio: callback tardà o evidència bancària incoherent
  Posterior --> Revisio: desajust de notificació/worker
  note right of Posterior
    Posterior i Revisio són estats conceptuals
    de processos dependents; NO es declaren
    valors SQL de redsys_payment_intent
  end note
~~~

### 4.5 Components i responsabilitat

~~~mermaid
flowchart LR
  W["WEB: pàgina + SifRedsysCourseIntentClient"]
  A["SIF: API interna HMAC"]
  O["Orquestrador CURS/PACK/GRUP/REGAL"]
  G["RedsysPaymentIntentService"]
  R["RedsysPaymentIntentRepository"]
  D[("redsys_payment_intent")]
  C["UC-003: callback/worker"]
  W --> A --> O --> G --> R --> D
  C -. "consulta i correlació posteriors" .-> D
~~~

### 4.6 Dades / relacions lògiques (no afirmar FK física)

~~~mermaid
erDiagram
  redsys_payment_intent {
    string UUID_INTENT PK
    string DS_ORDER UK
    int IDPAG
    string SOURCE_TYPE
    string SOURCE_ID
    decimal EXPECTED_AMOUNT
    string CURRENCY
    string TERMINAL
    json SNAPSHOT_JSON
    string STATUS
    datetime EXPIRES_AT
  }
  redsys_notifications {
    int ID PK
    string DS_ORDER
    string STATUS
  }
  redsys_callback_queue {
    int ID PK
    string UUID_INTENT FK
    int NOTIFICATION_ID FK
    string STATUS
  }
  payment_transaction {
    string DS_ORDER
  }
  redsys_payment_intent ||..o{ redsys_notifications : "correlacio logica DS_ORDER"
  redsys_payment_intent ||--o{ redsys_callback_queue : "FK UUID_INTENT"
  redsys_notifications ||--o| redsys_callback_queue : "FK NOTIFICATION_ID UNIQUE"
  redsys_payment_intent ||..o{ payment_transaction : "correlacio logica DS_ORDER"
~~~

**NOTA ER:** les dues relacions marcades `FK` són claus foranes definides per la migració de `redsys_callback_queue`: `UUID_INTENT` a `redsys_payment_intent` i `NOTIFICATION_ID` a `redsys_notifications` (aquesta darrera és UNIQUE). Les altres relacions són **lògiques** per DS_ORDER, no FKs comprovades ni cardinalitats obligatòries. La cua **no té DS_ORDER propi** al DDL base. Cal contrastar les taules efectives al MySQL de desplegament. No es necessita nou diagrama de desplegament específic: utilitzar el contracte transversal d'entorns. Els diagrames estan versionats com a font; **no** s'ha executat un renderitzador Mermaid ni una validació sintàctica automatitzada en aquesta auditoria.

### 4.7 Classes i dependències PHP actuals

Aquest setè diagrama és un **diagrama de classes** de les dependències dels constructors PHP del SHA auditat. Es diferencia del diagrama de components (4.5): no hi apareixen mètodes ni classes només proposats.

~~~mermaid
classDiagram
  class RedsysPaymentIntentService {
    +create(db, input) array
    +createRecipientScoped(db, input) array
  }
  class RedsysCoursePaymentIntentService {
    +createForPayCheckout(sifDb, legacyDb, input, ttl) array
  }
  class RedsysPackPaymentIntentService {
    +create(db, input) array
    +createRecipientScoped(db, input, snapshot) array
  }
  class RedsysGroupPaymentIntentService {
    +create(sifDb, legacyDb, input) array
  }
  class RedsysGiftPaymentIntentService {
    +create(sifDb, legacyDb, input) array
  }
  class RedsysPaymentIntentRepository {
    +findByDsOrder(db, order, forUpdate)
    +insert(db, intent) array
  }
  class RedsysCoursePaymentStatusService {
    +status(db, order, idpag) array
  }
  class RedsysNotificationRepository
  class RedsysCallbackQueueRepository
  RedsysCoursePaymentIntentService --> RedsysPaymentIntentService : intencions
  RedsysPackPaymentIntentService --> RedsysPaymentIntentService : intencions
  RedsysGroupPaymentIntentService --> RedsysPaymentIntentService : intencions
  RedsysGiftPaymentIntentService --> RedsysPaymentIntentService : intencions
  RedsysPaymentIntentService --> RedsysPaymentIntentRepository : persistencia
  RedsysCoursePaymentStatusService --> RedsysPaymentIntentRepository : lectura
  RedsysCoursePaymentStatusService --> RedsysNotificationRepository : notificacions
  RedsysCoursePaymentStatusService --> RedsysCallbackQueueRepository : cues
~~~

El model omet dependències comercials auxiliars per llegibilitat; són al [catàleg tècnic de constructors i fronteres](28-contractes-tecnics-estats-i-dades-2026-10-29.md#1-fronteres-responsabilitats-i-components-reals). El \`classDiagram\` és codi versionable i **no prova** l'execució o cobertura de les classes.

## 5. Fiscalitat SIF / requisits externs

**Classificació: impacte fiscal INDIRECTE.** L'intent és un prerequisit d'un eventual pagament però no és una factura ni un registre fiscal. Per tant, **NO APLICABLE DIRECTAMENT** a UC-063: numeració/sèries fiscals, hash/encadenament de registres de facturació, XML AEAT, PDF/QR, anul·lacions de registres i factures rectificatives. Els processos **sí són exigibles quan s'emet una factura al SIF global**; comprovar-los en les UC de cobrament/emissió i [dossier AEAT](../../06-compliment-aeat/README.md), sense duplicar implementació ni tests.

**Regla legal del sistema, no d'una UC:** RD 1007/2023, articles 7–13; Ordre HAC/1177/2024 i especificacions vigents; [BOE consolidat RD](https://www.boe.es/buscar/act.php?id=BOE-A-2023-24840), [BOE ordre](https://www.boe.es/buscar/act.php?id=BOE-A-2024-22138), [AEAT informació tècnica](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/informacion-tecnica.html). El compliment requereix examinar la versió real del sistema i modalitat aplicada; la **declaració responsable és de producte SIF**, no una declaració separada per UC. L'índex de compliment actual referencia un [esborrany històric de declaració](../../../documentacio-pendent-validacio/01-compliment-aeat/declaracio-responsable-sif-prisma.md) **no signat ni acreditat com a final**, amb control de versió encara pendent. El registre d'esdeveniments regulat és obligatori en modalitat NO VERI*FACTU segons el règim aplicable, no es pot exigir indiscriminadament a ambdues modalitats. Seguir la [FAQ AEAT](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/caracteristicas-requisitos-sif-registro-eventos_.html).

**Decisió interna, no obligació legal específica d'UC-063:** identitat exacta, idempotència d'ordre, HMAC intern, retries, estat REVIEW i matriu UML. Són controls de qualitat, seguretat i traçabilitat per evitar errors econòmics i fiscals posteriors; no confondre'ls amb la declaració responsable o els registres exigits per l'AEAT.

## 6. Proves, incoherències i pendents executables

**Tests existents:** Integration/RedsysPaymentIntentTest.php i variants CURS/PACK/GRUP/REGAL; runners run-uc063-offline.php, run-uc063-generic-create-pre-sql-no-db.php, run-uc063-mysql-races.php i fronteres HTTP/status/preflight. Hi ha **15 JSON històrics** a les evidències UC-063; exemple: 12 PASS / 0 FAIL en PHP 8.4.24 per a la frontera sintètica course-intent del 17/10, sense MySQL ni HMAC de hosting. Cap execució d'aquestes suites al SHA 6a92f061 queda certificada per aquesta auditoria; la CI anterior reportà jobs sense passos. [Matriu T01–T20 original](03-proves-i-riscos.md) és inventari de casos, **no matriu de resultats vigent**.

**Incoherències materials confirmades:**
1. Fitxa 01 (09/10): afirma que falta gestionar la UNIQUE DS_ORDER → el servei actual ja té tractament de 23000/1062; text antic **DESACTUALITZAT**.
2. Fitxa 01 i UML 02 situen la pantalla/client CURS actual en codi-drive i deixen promoció com a final → els executables canònics existeixen a web/; **DESACTUALITZAT**.
3. UML 02 representa rellegir després d'INSERT duplicat com a [PENDENT] → avui és codi al servei; **DESACTUALITZAT**.
4. README postmerge identifica el lector status com a blob 9382c591 → al SHA auditat el blob és **bb406577e1cc4f5715a43c913af44b7815176769**; falta reconciliar versions/evidència.
5. Matriu 03 del 09/10 tracta tests i PR antigues com a pendents sense distingir els merges posteriors; necessita actualització de procedència i nova execució. No inferir que un runner PHP versionat hagi passat CI.
6. La documentació compartida de compliment està classificada i en part esborrany; no hi ha evidència de declaració global signada ni de desplegament real. Això **no significa** que UC-063 hagi d'emetre’n una pròpia.

**Pendents prioritzats (sense canviar comportament funcional en aquesta PR):** (P1) revisar/reexecutar matriu T01–T20 amb MySQL8 i proves de carrera per SHA; (P1) contracte HTTP HMAC/IDPAG/terminal i sandbox Redsys, retorn privat, callbacks tardans i reconciliació; (P1) revalidar l'aportació independent #976 al circuit GRUP i el nou lector status; (P2) actualitzar fitxa 01, UML 02 i matriu 03 perquè remetin explícitament a aquest tall sense contradiccions; (P2) verificar DDL real/flags/hosting per entorn, sense executar migracions sobre dades reals en una auditoria documental; (P2) enllaçar la UC a la versió final i declaració responsable del SIF quan el paquet global sigui aprovat.

## 6.1 Annexos tècnics i de verificació actuals

- [Contractes tècnics API, idempotència, estats, transaccions i DDL](28-contractes-tecnics-estats-i-dades-2026-10-29.md).
- [Matriu vigent T01–T20 amb codi, test, evidència i pendent explícit](29-matriu-acceptacio-tracabilitat-2026-10-29.md).
- Els documents 01/02/03 són històrics i es conserven amb marques de vigència. No usar els seus SHA del 09/10 per acreditar el codi del 29/10.

## 7. Estat i tancament separat

- **DOCUMENTAT a main pre-PR:** PARCIAL, amb material abundant però baselines antics contradictoris.
- **DOCUMENTAT en aquesta branca:** addenda auditada i diagrames nous **PREPARATS**, pendents de revisió/PR i sense substituir les peces històriques.
- **IMPLEMENTAT en main:** nucli UC-063 i fronts seleccionats de #1151 confirmats per GitHub; no significa totalitat dels canals dependents.
- **PROVAT:** només evidència històrica local amb versions/abast acotats; **no executat al SHA auditat**.
- **VERIFICAT en DEV/PRE/PROD / DESPLEGAT:** **NO VERIFICABLE** en aquesta auditoria.
- **VEREDICTE DEL MAIN AUDITAT ABANS DE LA PR: PARCIAL. VEREDICTE DEL PAQUET DOCUMENTAL DE LA PR: PREPARADA EN BRANCA** (amb els annexos 28/29, el nou mapa UML i marques explícites d'històric; integrar-la és una acció diferent). Les verificacions MySQL/TPV/E2E i la versió global de declaració SIF queden **documentades com a pendents**, no declarades superades. No autoritzar merge, migracions, flags, FTP, TPV ni AEAT pel simple fet de publicar aquest document.
