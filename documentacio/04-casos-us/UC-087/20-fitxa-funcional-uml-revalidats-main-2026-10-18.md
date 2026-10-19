# UC-087/20 · Fitxa funcional revalidada i UML del recorregut desenvolupat (18/10/2026)

> **Estat:** fitxa i UML **reconstruïts del codi canònic** `main@2e896a69ed75921cf65d157b1264f8590341eec5` i de les PR propietàries contrastades. **PENDENT VALIDACIÓ FUNCIONAL/FISCAL I PROVES D'ENTORN.** Els diagrames documenten el recorregut de codi i els bloquejos, **no un sistema desplegat ni un GO**. No s'han validat visualment al renderer Mermaid ni executat els PHP/Node del checkout complet.
>
> **Proveniència històrica:** `documentacio-pendent-validacio/06-fitxes-funcionals/uc-087.md@dfad87e353e3d399e1d238cbb88c736f3441d921` i `documentacio-pendent-validacio/07-uml-integrat/uc-087-validar-receptor-estranger-dades-incompletes.md@b39308740b3fcaf423392663ca4de32e73f4ff83`. Eren `STRUCTURED_DRAFT_NEEDS_CASE_REVIEW` / `DISSENY/BLOQUEJANT` i afirmaven que `InvoicePayloadValidator` només comprovava nom i NIF, que no hi havia mapping NIF/IDOtro ni guards de freeze. **Aquest diagnòstic d'absència de codi queda SUPERAT PER #1063 + #1146**, però les propostes fiscals internacionals i la manca d'evidència funcional no. No es promociona literalment la fitxa ni el disseny antic.

## 1. Finalitat, actor i precondicions

**Finalitat:** comprovar i congelar la identificació del **receptor fiscal real**, incloent domicili, classificació tècnica NIF/IDOtro i dades XML/PDF necessàries, **abans** de l'emissió, sense confondre-la amb el pagador declarat ni amb els participants/beneficiaris acadèmics.

Actors funcionals: receptor o representant que facilita les dades; comprador/pagador que les confirma al checkout; operador INTRANET amb autorització; SIF com a únic emissor; Redsys com a prestador del cobrament, **no** autoritat de dades fiscals; AEAT, sistema documental i notificacions com a consumidors posteriors.

- **Acordat parcialment — DEC-UC087-DADES-FACTURACIO-2026-10-16-01:** país domicili `ES` proposat per defecte i modificable; document i país d'expedició independents del domicili. `FR + NIF` espanyol explícit **no** es classifica com IDOtro per residència. Identitat fiscal del destinatari diferent del pagador/inscrit.
- **Guard actual:** `FiscalRecipientIdentificationBoundary` admet `NIF` de nou ASCII alfanumèrics o `IDOtro` 02–06 amb país XSD explícit; `IDOtro` només pot superar el guard de runtime amb `SIF_UC087_IDOTRO_ISSUANCE_ENABLED='1'`, avui **OFF com a regla de codi** i **sense configuració de servidor verificada**.
- **Pendents fiscal/negoci:** tipus 07, valor censal NIF, validesa internacional i jurisdicció, política CP no-ES i N receptors/1 CHARGE. El catàleg XML no és validació fiscal d'una operació internacional. No s'activa el flag.
- **Precondicions operatives:** canal i actor autoritzats, scope comercial i import autoritatiu, confirmació antifalsificació CSRF/session/token o HMAC segons origen, absència de canvi sobre la mateixa intenció/UUID congelats; fiscalització central abans de les escriptures, no per l'existència d'un botó.

## 2. Dades, propietat i rutes

| Camp / artefacte | Origen i tractament | Persistència / ús |
| --- | --- | --- |
| `billing.name`, `billing.nif` | Receptor fiscal declarat, no participant ni titular Redsys presumit | Congelat al snapshot de factura; AEAT NIF/IDOtro |
| `billing.address,cp,city,province,country` | País `ES` inicial modificable; província ES exigida; no-ES opcional però XML-safe | Snapshot immutable i PDF; `country` **no** classifica document |
| `billing.id_type,id_country` | Classificació explícita quan pertoca; NIF sense país emissor IDOtro; 02–06 amb país XSD | Choice AEAT; flag IDOtro fail-closed |
| `billing.email` | Camp operatiu checkout, no dada del choice AEAT | Avisos només quan el circuit autoritzat ho permet |
| `payer.name,document,source` | Declaració separada `PAY_CHECKOUT_DECLARED` | Intenció/rebut, no reemplaça receptor ni prova titular bancari |
| Consentiment `CSRF,nonce,confirmed_at` | Sessió privada PAY amb scope i caducitat | Permet exigir coincidència immutable en intenció; no constitueix pagament |
| `UUID_FACTURA`, `fiscal_snapshot`, registre | Només SIF en transacció; AEAT fields generats centralment | `factura`, `factura_linia`, `factura_registres`, `fiscal_chain_state`, `fiscal_queue` |
| PDF/QR / `document_job` | Consumidor del snapshot, no font original | Custòdia privada, metadades, integritat, lectura signada amb gates |

| Canal / pàgina | Ruta de PAY (clau de `sif/config/pay-web-routes.php`) | Classe confirmació |
| --- | --- | --- |
| CURS | `POST confirmarFacturacioAuto` → `pagina_confirmar_facturacio_automatic.php` | `CourseBillingConfirmation` |
| GRUP | `POST confirmarFacturacioGrup` → `pagina_confirmar_facturacio_grup.php` | `GroupBillingConfirmation` |
| REGAL | `POST confirmarFacturacioRegal` → `pagina_confirmar_facturacio_regal.php` | `GiftBillingConfirmation` |
| PACK | `POST confirmarFacturacioPack` → `pagina_confirmar_facturacio_pack.php` | `PackBillingConfirmation`, **GAP de pantalla/POST i versió main antiga** |
| INTRANET | UC004-V2 HMAC → SIF (front #1125) | Codi integrat, però **7 HTTP 503**, sense entrada activada |

Les rutes són claus **relatives** en el router, no URLs públiques verificades. `sif/public/pay-web.php` resol amb `PayWebRouter` i arrel privada; el manifest de `#1166` inclou les quatre dependències `web/inc/uc087/*` sense col·lisions. Intencions SIF `sif/public/api/redsys/{course-intent,group-intent,gift-intent}.php`; factura `sif/public/api/factures/issue.php`; consulta/document privat `sif/public/api/documents/download.php`. No assumir habilitació de flags de canal, disponibilitat HTTP, xarxa o secrets.

## 3. Diagrama de casos d'ús — codi i decisions

```mermaid
flowchart LR
    U["Receptor / comprador"] --> C(["UC-087 Confirmar receptor fiscal"])
    O["Operador INTRANET"] --> C
    C --> S(["Separar receptor i pagador"])
    C --> G(["Classificar NIF o IDOtro"])
    C --> P(["Comprovar postal i Unicode XML"])
    C --> I(["Congelar receptor abans d'emetre"])
    I --> AE(["Registrar AEAT des del snapshot"])
    I --> PDF(["Generar PDF/QR del snapshot"])
    G --> OFF{"IDOtro fiscalment autoritzat?"}
    OFF -->|No| REVIEW(["409 Revisió administrativa"])
    OFF -->|Sí, només amb autorització futura| I
    C --> PACK(["PACK: transport/correcció pendent #1006"])
    I --> RECT(["Error postemissió: rectificació sense UPDATE"])
    classDef blocked fill:#f4eeee,stroke:#b76565,color:#522;
    class REVIEW,PACK blocked;
```

La branca "Sí" representa **una condició de política futura**, no un flux avui autoritzat. L'emissió només és possible després de tots els controls; el diagrama no afirma que tots els canals comercialment estiguin oberts.

## 4. Diagrama de classes — implementació observada

```mermaid
classDiagram
    class FiscalRecipientIdentificationBoundary {
        +normalizeForCheckout(billing)
        +toAeatIdentifier(billing)
        +assertReadyToIssue(billing)
    }
    class AeatRecipientCountryCatalog {
        +allows(country)
    }
    class CourseBillingConfirmation {
        +begin(scope,token,payer)
        +confirm(scope,token,csrf,billing)
        +requireConfirmed(scope,token,nonce)
    }
    class CourseBillingConfirmationPolicy {
        +normalize(confirmation)
        +assertSameFrozen(snapshot,confirmation)
    }
    class InvoicePayloadValidator {
        +validate(payload)
    }
    class FiscalSnapshotFactory {
        +freeze(payload,number,date)
        +assertCompleteRecipientBeforeRegistration(payload)
    }
    class InvoiceRepository {
        +createInvoiceGraph(db,payload,seq,chain)
    }
    class RegistrationSnapshot {
        +invoice(db,chain,snapshot,date)
    }
    class FiscalMapper {
        +map(snapshot)
    }
    class VerifactuFiscalPdfRenderer {
        +render(snapshot,job)
    }
    CourseBillingConfirmation ..> FiscalRecipientIdentificationBoundary : copia pura WEB
    CourseBillingConfirmationPolicy --> FiscalRecipientIdentificationBoundary
    FiscalRecipientIdentificationBoundary --> AeatRecipientCountryCatalog
    InvoicePayloadValidator --> FiscalRecipientIdentificationBoundary
    InvoiceRepository --> FiscalSnapshotFactory
    InvoiceRepository --> RegistrationSnapshot
    FiscalSnapshotFactory --> FiscalRecipientIdentificationBoundary
    RegistrationSnapshot --> FiscalMapper
    FiscalMapper --> FiscalRecipientIdentificationBoundary
    VerifactuFiscalPdfRenderer ..> FiscalMapper : paritat immutable, no invoca mapper
```

Aquesta és una **vista de dependències rellevants**, no totes les propietats/constructors. La dependència entre renderer i mapper representa paritat de contracte AEAT, **no una crida al mapper des del render**. Les classes WEB/PAY que representen la frontera SIF són còpies revisades de mateix blob, no `require` entre servidors.

## 5. Seqüència actual — confirmació i emissió protegida

```mermaid
sequenceDiagram
    actor U as Receptor o comprador
    participant W as Pàgina PAY
    participant C as Confirmador sessió PAY
    participant P as Política signada SIF
    participant V as InvoicePayloadValidator
    participant R as InvoiceRepository
    participant F as FiscalSnapshotFactory
    participant A as RegistrationSnapshot/FiscalMapper
    participant DB as MySQL SIF
    participant D as Document job/PDF/QR

    U->>W: Formulari fiscal i pagador declarat
    W->>C: confirm(token,csrf,billing)
    C->>C: Comprovar sessió, scope i CSRF
    alt Tipus/país incomplet o XML invàlid
        C-->>W: Error de validació 422 en canals amb recuperació
        W-->>U: Corregir i reconfirmar, nou nonce
    else IDOtro amb flag OFF
        C-->>W: Bloqueig 409, secretaria
    else NIF explícit i dades completes
        C-->>W: billing congelat + nonce
        Note over W,P: Intenció PAY→SIF signada. No hi ha cobrament fins al flux Redsys autoritzat
        W->>P: Confirmació signada i snapshot de confiança
        P->>P: Revalidació i coincidència de receptor/pagador
        P->>V: validate(payload)
        V->>V: AEAT field injection no, identitat i imports
        V->>R: Emetre idempotent dins transacció fiscal
        R->>F: freeze abans d'INSERT
        F->>F: postal + Unicode + identificació
        R->>A: invoice abans de llegir la cadena
        A->>DB: Llegir cadena fiscal després del guard
        A-->>R: Registre AEAT des del frozen snapshot
        R->>DB: INSERT factura, línies, registre, cua, relacions; commit
        DB-->>R: UUID i ordre fiscal
        R-->>P: Resultat idempotent
        P-->>W: Estat de factura/pagament segons circuit
        DB-->>D: Job documental (consum posterior)
        D->>D: Validar paritat PDF/AEAT, custòdia immutable
    end
```

**Límit de seqüència:** és una **composició de punts de codi** del contracte WEB/PAY/SIF i l'emissió, no una prova E2E ni una afirmació que cada checkout invoqui l'emissió síncronament. Redsys/callback/worker i transaccions concretes depenen de cada UC; `#856` multireceptor encara no autoritza N factures/1 CHARGE.

## 6. Activitats per pantalla i gestió d'errors

### CURS / GRUP / REGAL — pàgina PAY

```mermaid
flowchart TD
    A["POST protegida i token/scope comercial"] --> B{"Token, sessió i CSRF correctes?"}
    B -->|No| X["Denegació; no exposar recuperació de dades"]
    B -->|Sí| C["Revocar consentiment anterior en correcció"]
    C --> D["Normalitzar text, país i document fiscal"]
    D --> E{"Resultat"}
    E -->|422 de camp| R["Mostrar 422 editable al mateix scope i CSRF"]
    E -->|409 IDOtro OFF| H["Bloqueig i revisió humana"]
    E -->|Vàlid| F["Crear nonce + confirmació congelada"]
    F --> G["Enviar a la preparació PAY/SIF signada"]
```

CURS, GRUP i REGAL incorporen transport de `billing_id_type` i `billing_id_country` a main per #1160. **Revisió estàtica:** la implementació respectiva és al repositori; prova navegador/sessió no executada.

### PACK — dues fotografies de codi diferents

```mermaid
flowchart TD
    A["PACK main: entrada POST"] --> B["Només 8 camps base; manquen id_type i id_country"]
    B --> C["PackBillingConfirmation main"]
    C --> D["Normalitza abans de CSRF; no revoca nonce si falla"]
    D --> E["Pàgina retorna 409 genèric per qualsevol error"]
    E --> F["GAP fiscal explícit; #1006 és propietària"]
    G["#1006 branca"] --> H["Ja ordena CSRF abans de validació"]
    H --> I["Ja revoca nonce del mateix IDPAG"]
    I --> J["Pantalla i POST encara pendents de corregir"]
```

Els tres problemes inicials de pantalla/transport i els dos de sessió a main es detallen a [UC087/19](19-auditoria-recorregut-main-2026-10-18.md) i [l'evidència](../../05-proves-i-evidencies/UC-087/2026-10-18-reauditoria-main-independent.json). **La branca #1006 ja resol l'ordre de CSRF i la revocació**, però no el frontend fiscal complet. No duplicar fitxers propietaris.

### INTRANET UC004 / factura manual

Entrades d'UC069 romanen **7× HTTP 503** encara que el codi HMAC/confirmació es trobi a main. La ruta manual passa pel builder i per `InvoicePayloadValidator`/freeze central quan s'emet, sense ometre el guard fiscal; això **no** demostra disponibilitat de la UI d'operador. Cap activació en aquesta UC.

### Enduriment preventiu pre-PDO en aquesta PR (encara no a main)

La ruta d'emissió directa o snapshot preconstruït pot conservar `billing.id_type` no canònic: el mapper AEAT reconeix `nif` com a `NIF`, però el renderer del PDF compara la classificació fiscal congelada exactament. **Codi nou de la PR d'auditoria:** `FiscalSnapshotFactory::assertCompleteRecipientBeforeRegistration` rebutja `id_type` explícit no canònic abans de `freeze` i abans de `RegistrationSnapshot::previous(PDO)`. No canvia la captura WEB ni interpreta un document estranger; preserva F2 i IDOtro OFF. [Traça i blobs exactes al dossier 19](19-auditoria-recorregut-main-2026-10-18.md).

**Extensió addicional IDOtro sense activar-lo:** el mapatge AEAT elimina espais perifèrics del document estranger, mentre que el PDF compara el document congelat sense aquests canvis. El nou guard exigeix `billing.nif` exactament canònic si `id_type` és `02..06`, amb validació anterior al freeze/registre. No canvia el gate OFF ni decideix quins documents internacionals s'admeten.

**Frontera postal també anticipada en #1179:** `InvoicePayloadValidator` crida ara `FiscalSnapshotFactory::assertCompleteRecipientBeforeRegistration` després de confirmar els camps de receptor, per impedir que una F1/rectificativa sense adreça/CP/ciutat/país, província ES o text XML-safe arribi a la transacció ordinària. Es preserva la comprovació final a `freeze` i `RegistrationSnapshot` per als payloads preconstruïts. S'han preparat 7 regressions negatives postals al validador i 1 positiva ES, **NO EXECUTADES**. El total de la PR és **45 assercions noves (42 negatives + 3 positives)**.

**Frontera pretransacció nova:** `InvoicePayloadValidator` reutilitza `FiscalSnapshotFactory::assertCanonicalRecipientForDocument` abans de qualsevol normalització de `nif`, detectant els set valors d'identificació no canònica abans de `InvoiceService::createOrReuseInvoice`. Freeze i registre conserven la segona barrera per a snapshots directes. No modifica el mode OFF d'IDOtro ni valida la seva aprovació tributària.

**Precisió sobre SQL:** «pre-PDO» en aquest dossier vol dir **abans de la lectura de cadena dins `RegistrationSnapshot::invoice` i abans dels INSERT fiscals**. Per a altres errors i snapshots directes, la transacció d'`InvoiceService` pot haver obert PDO, fet SELECT/locks i reservat seqüència abans del `freeze`; la reversió d'aquests efectes en error és una **prova MySQL/rollback ajornada**, no una evidència PASS. [Seqüència exacta i límits](19-auditoria-recorregut-main-2026-10-18.md).

**Proves afegides però ajornades:** **50 assertions negatives i 5 positives** al runner `sif/tests/run-uc087-issuance-boundaries-no-db.php`: 4 valors `id_type` no canònics i 3 identificadors estrangers amb espais/tabs als extrems, cadascun per `InvoicePayloadValidator` pretransacció, `freeze` i `RegistrationSnapshot` abans del seu PDO. Les inspeccions estàtiques han donat 16/16 PASS a la barrera compartida i 12/12 PASS a l'anticipació de dades postals, sense execució PHP; **PHP, HTTP, E2E i proves d'entorn NO EXECUTADES**. És codi candidat en #1179, **no** a main.

**Prova directa de l'API SIF, ajornada:** el mateix runner instancia `InvoiceService::issueInvoice()` amb un `TransactionRunner` sobre un PDO sintètic que rebutja qualsevol `beginTransaction`/`prepare`. Hi ha 14 errors 422 esperats (4 tipus, 3 IDOtro, 7 postals) que han de ser rebutjats **abans de començar la transacció**. El codi de producció no executa cap simulació. Aquestes 14 assercions se sumen a les 31 preparades prèviament: **55 noves (50 negatives i 5 positives), totes NO EXECUTADES**. El control estàtic de l'ordre i el doble PDO és 14/14 PASS, però no acredita execució PHP. El rollback MySQL queda independent i ajornat a #1150.

**Límit de receptor AEAT revalidat 19/10, encara en candidata:** mentre el formulari i la política signada WEB/PAY admeten 150 caràcters al **receptor fiscal**, `FiscalMapper::billing` només admet 120 a `NombreRazon`. El guard de `FiscalSnapshotFactory.php@ca406c3` comprova 120 **caràcters Unicode, no bytes**, durant validació inicial, congelació i registre final de F1/rectificatives. Les 10 noves assercions del runner `@4265dfc` (121 ASCII/accentuats als quatre punts i dos positius de 120) eleven el total de #1179 a **55 (50 negatives, 5 positives), NO EXECUTADES**; revisió estàtica 13/13 PASS. #945 té la correcció de la confirmació signada i UI com a dependència abans de Redsys; #1006 és propietària de PACK. La comprovació central no autoritza cap document estranger ni prova E2E, i el comportament F2 preexistent es conserva.

**Excepció F2 aclarida (19/10/2026):** factura simplificada sense `Destinatarios` no exigeix país/identificació estrangera ni adreça postal completa, però el mapper AEAT ja comprova el límit de **120 caràcters Unicode** si el receptor té un nom informat. Per això la candidata #1179 comprova ara aquest límit abans del retorn simplificat, sense canviar la resta de l'excepció històrica. El runner s'ha corregit perquè `RegistrationSnapshot` s'inicialitzi abans de les proves de longitud. Ha incorporat **8 rebutjos + 4 positius F2**; sumats als altres casos són **67 assercions preparades (58 negatives, 9 positives), NO EXECUTADES**, amb 14/14 inspeccions estàtiques de cobertura F2 PASS. [Dossier amb SHA exactes](19-auditoria-recorregut-main-2026-10-18.md). La verificació real F2/PDF/AEAT continua ajornada.

**Revalidació F2 sense domicili (19/10/2026):** als exemples preparats es conserva un `billing` F2 amb **nom i NIF només**: sense CP, país, adreça, província o `id_type`. La candidata no obliga camps nous a la factura simplificada. El nom de 120 caràcters (`A` o `É`) supera el validador i el freeze; amb 121 es prepara rebuig abans de transacció, al freeze i al registre segons la via. **10 assertions addicionals**, no executades, sobre runner `@0775102a`; total 77 assertions noves preparades (64 negatives, 13 positives). 12/12 inspeccions estàtiques PASS només per al bloc F2 escàs.

**Dependència PACK actualitzada:** la candidata `#945@daa7bdfb` de pantalla PACK ja incorpora una part de la captura `id_type/id_country` i 422, però el HEAD propietari #1006 conserva la pantalla antiga i disposa de la sessió avançada per IDPAG. Cal reconciliar **selectivament** aquests canvis i les còpies WEB actuals, no atribuir-los a `main`. Coordinació enviada a #1006, comentari #6262084567; no hi ha fusió ni prova de navegador.

## 7. Estat de la identificació i recuperació

```mermaid
stateDiagram-v2
    [*] --> Captura
    Captura --> Invalid: 422 / dades o format no representables
    Invalid --> Captura: Edició i nova confirmació autoritzada
    Captura --> Bloquejat: 409 / IDOtro OFF
    Bloquejat --> Revisio: Secretaria i política fiscal pendent
    Captura --> Confirmat: NIF i dades vàlides
    Confirmat --> Congelat: Intenció signada acceptada
    Congelat --> Facturat: Emetre una sola vegada segons idempotència
    Congelat --> Conciliacio: Conflicte de snapshot o cobrament ja existent
    Facturat --> DocumentEnCua: Postcommit
    DocumentEnCua --> DocumentDisponible: PDF/QR custodiat i paritat verificada
    DocumentEnCua --> Incidencia: Error/reintent/lease
    Incidencia --> DocumentEnCua: Recuperació idempotent
    Facturat --> Rectificativa: Correcció fiscal justificada
    note right of Bloquejat
        No transició automàtica a Facturat
        sense decisió fiscal explícita
    end note
```

Estats del **model funcional**, no valors literals d'una única columna MySQL ni una nova màquina d'estats runtime. La rectificativa no edita la factura original; un nou identificador fiscal no reescriu una ordre Redsys congelada.

## 8. Traçabilitat de proves i criteris de tancament

| Referència | Verificació | Resultat d'aquest tall |
| --- | --- | --- |
| Guard, XSD països, mapping F1/F2/R1/R3/R4, Unicode | `sif/tests/run-uc087-{recipient,country-xsd,aeat-mapper,issuance-boundaries,xml-text,unicode-presence}-*.php` segons nom exacte del repositori | Codi a main; **NO EXECUTAT en checkout complet** |
| WEB CURS/GRUP/REGAL | `web/tests/uc087_checkout_identity_test.php`, `uc087_uc128_three_checkout_static.cjs` i proves UC014/017 | Existents, **NO REEXECUTADES en aquest HEAD** |
| PACK | Proves CSRF/nonce per IDPAG de #1006 més POST/camps i recuperació 422 | **5 FALLADES DE COBERTURA ESTÀTICA a main** (2 resoltes només en branca); tests PHP/E2E no executats |
| PDF/QR/rectificació i custòdia | Runners UC087 PDF i rectificació, + tests propietaris #1170/#1172/#1177 | Codi a main, entorn **NO EXECUTAT** |
| Integritat/HTTP/AEAT | MySQL 8, idempotència/rollback/concurrència, XSD XML complet, 7×503, Redsys HMAC, AEAT TEST, SMTP si aplica, PDF òptic final, custòdia i host | **AJORNAT expressament — issue #1150** |

Per donar per **desenvolupada** UC087 dins un perímetre s'exigeix codi real integrat, dependències físiques i cap defecte de codi confirmat no atribuït. Per donar per **verificada o desplegada** s'exigeixen proves de l'entorn autoritzat amb versions/SHAs físics, permisos, configuració i evidència; això és una fase diferent. **No es dóna per acabada la UC global**.

**Fonts:** [decisió UC087](../../../00-control/01-governanca/DEC-UC087-DADES-FACTURACIO-2026-10-16.md), [registre](../../../00-control/01-governanca/registre-decisions.md), [dossier auditoria UC087/19](19-auditoria-recorregut-main-2026-10-18.md), [#1006 PACK](https://github.com/orgmeriemprismacat-del/verifactu/pull/1006), [#1150 verificacions ajornades](https://github.com/orgmeriemprismacat-del/verifactu/issues/1150), [#1160 WEB/PAY](https://github.com/orgmeriemprismacat-del/verifactu/pull/1160), [#1146 SIF](https://github.com/orgmeriemprismacat-del/verifactu/pull/1146).
