# UC-116 · UML integrat vigent — Justificants documentals de descompte

**26/10/2026 · SUPERADA PER [DEC-UC020B-VALIDACIO-SENSE-REACCEPTACIO-2026-10-26-03](../../00-control/01-governanca/DEC-UC020B-VALIDACIO-SENSE-REACCEPTACIO-2026-10-26-03.md)** qualsevol transició dels diagrames anteriors que exigeixi acceptar una nova oferta, mantingui un hold indefinit o deixi el venciment sense resoldre a final de mes. La correcció de #1317 és en branca, no integrada a main. El recorregut vigent acordat és:

```mermaid
flowchart LR
    Alta["Inscripció amb IDPAG"] --> Pendent["Justificant i revisió manual"]
    Pendent --> Resultat["Aprovat o denegat amb explicació"]
    Resultat --> Projeccio["Tarifa corresponent: documental, AP o ordinària"]
    Projeccio --> Traça["Rebut WEB i finalització SIF"]
    Traça --> Checkout["Checkout ordinari autoritzat"]
    Resultat --> Termini["Tres mesos: mateix dia o últim del mes"]
    Termini --> Eliminar["Eliminació física amb traça, sempre"]
```

No hi ha una nova acceptació de l’alumne entre resultat i projecció. Si vol deixar el curs, es tramita la baixa habitual. La responsable concedeix i revoca els permisos. La resta del document conserva la fotografia dels SHA antics; no acredita la regla nova ni el desplegament. [Fitxa reconciliada](../06-fitxes-funcionals/uc-116.md) · [Evidència de la correcció](../04-casos-us/UC-020b/64-validacio-sense-reacceptacio-idpag-retencio-2026-10-26.md).

> **Tall posterior (20/10/2026):** [dossier de revalidació main i gates](../04-casos-us/UC-116/23-revalidacio-documental-main-gates-2026-10-20.md). Els diagrames de main integrat no s'han d'interpretar com a modal/editor general #1130 ni intercepció #1167 ja integrats o desplegats.

**Data:** 17/10/2026 · **Base inspeccionada:** `main@f76463b7fedddbd566518c9fcb2b9967f3ba12f6`. **Tipus:** document de disseny contrastat amb l'implementat a `main`, **no certificació de PROD ni prova E2E**.

[Fitxa funcional UC-116](../06-fitxes-funcionals/uc-116.md) · [activitats per pantalla, ACTUAL/FINAL](uc-116-activitats-pagines-justificants-actual-final.md) · [dossier tècnic UC-116](../04-casos-us/UC-116/README.md) · [decisió sobre històrics i rols](../../00-control/01-governanca/DEC-UC116-CONSULTA-HISTORIC-DESCOMPTES-2026-10-17.md).

## Convenció de lectura

- **INTEGRAT A MAIN:** codi efectivament present sota `web/`, `sif/` i `intranet/` després de les PR #1117, #1118 i #1119; cap prova de desplegament.
- **OBJECTIU / GATE PENDENT:** contracte de negoci o condició de release definida, però sense configuració i proves d'entorn acreditades.
- **LEGACY (HISTÒRIC):** codi de `original/` o `codi-drive/` observat en el tall de setembre; mai reinterpretar-lo com a funcionalitat del canal actual. Diagrames complets originals: [UML 2026-09](../../documentacio-pendent-validacio/07-uml-integrat/uc-116-custodiar-evidencies-descompte.md) (blob `8df4b9466649b469514ebeb69b143400edac9d88`) i [activitats 2026-09](../../documentacio-pendent-validacio/07-uml-integrat/uc-116-activitats-pagines-justificants-actual-final.md) (blob `9a4e58e3d8569fc72e136e150a71de493a5fa947`).

## 1. Casos d'ús, actors i límits

```mermaid
flowchart LR
  Alumne([Alumne]) --> U1([Seleccionar dret i aportar prova])
  Alumne --> U5([Acceptar oferta després de denegació])
  Secretaria([Secretaria autoritzada]) --> U2([Llegir evidència privada])
  Secretaria --> U3([Aprovar o denegar manualment])
  Gestio([Gestió / Facturació]) --> U4([Consultar només metadades i històrics])
  Sistema([Processos WEB / SIF]) --> U6([Projectar decisió i bloquejar cobrament])
  Sistema --> U7([Notificar sense dades sensibles])
  Operador([Operador autoritzat]) --> U8([Inspeccionar i purgar amb prova])
  U1 -.->|requereix UC-107 V2| E1([Inscripció COMMITTED])
  U5 -.->|requereix identitat i consentiment| E2([Reconfirmació])
  U6 -.->|abans Redsys| E3([Guard de procedència SIF])
  U4 -.->|no concedeix| U2
  U3 -.->|no implica| E4([Cobrament ni factura])
```

**Abast de les categories:** `TIPUS_DESC=5` discapacitat, `6` família nombrosa, `7` família monoparental, `8` víctima de violència de gènere. No es demana prova sensible a totes les categories comercials. Visibilitat d'històrics 5–8 per rol autoritzat, encara sense `UC116_DOC`; no són expedients nous.

## 2. Components i fronteres de confiança

```mermaid
flowchart TB
 subgraph WEB["WEB: web/"]
   WF["Formulari curs + UC107 V2"]
   WU["uc116-submeter-justificant.php"]
   WA["uc116-acceptar-oferta.php"]
   WP["Projecció WEB + inscripcions"]
 end
 subgraph SIF["PAY/SIF: sif/"]
   H["HMAC / autenticació API interna"]
   ES["EnrollmentStager + PrivateStorage"]
   RV["Gestió d'expedient + revisió manual"]
   G["CheckoutProvenanceGuard"]
   N["Outbox / journal / retenció"]
 end
 subgraph INTRA["INTRANET: intranet/"]
   SEC["Secretaria: accés/decisió per expedient"]
   Q["Consulta: metadades/històrics"]
 end
 WF --> WU --> H --> ES --> RV
 SEC -->|ACL per acció i cas| RV
 RV --> WP
 WP --> WA
 WP --> G
 G -->|només en estat habilitat| PAY["Intenció de pagament SIF"]
 RV --> N
 WP -.->|lectura controlada| Q
 SEC -.->|no equival a permís de consulta general| Q
```

**Aïllament:** el justificant no viatja per correu ni s'allotja en URL del webroot; la ruta antiga `web/ajax/enviarImatgeCarnetInscripcio.php` està deshabilitada (HTTP 503). Només una credencial HMAC no substitueix la política de permisos sobre cada expedient. `original/` i `codi-drive/` no són canals de producció.

## 3. Model de classes de responsabilitat (visió tècnica, no DDL)

```mermaid
classDiagram
  class Uc116SifDocumentClient {
    +submitPrivately()
  }
  class DiscountEvidenceEnrollmentStager {
    +stage()
  }
  class DiscountEvidencePrivateStorage {
    +storeBytes()
    +verifyIntegrity()
  }
  class DiscountEvidenceCheckoutProvenanceGuard {
    +assertPaymentEligible()
  }
  class UC116SecretaryAccess {
    +assertEnabled()
    +assertActionAllowed()
  }
  class UC116DiscountSummaryAccess {
    +assertCanReadMetadata()
  }
  class UC116DiscountSummaryReader {
    +readByEnrollment()
    +readHistorical()
  }
  class DiscountEvidenceNoticePlan {
    +buildFromProjectedDecision()
  }
  class DiscountEvidenceRetentionGate {
    +assertPurgeAllowed()
  }
  Uc116SifDocumentClient --> DiscountEvidenceEnrollmentStager : HMAC
  DiscountEvidenceEnrollmentStager --> DiscountEvidencePrivateStorage : bytes
  UC116SecretaryAccess ..> DiscountEvidenceEnrollmentStager : expedient/ACL
  DiscountEvidenceEnrollmentStager --> DiscountEvidenceCheckoutProvenanceGuard : provenance
  DiscountEvidenceEnrollmentStager --> DiscountEvidenceNoticePlan : resultat
  DiscountEvidencePrivateStorage --> DiscountEvidenceRetentionGate : retencio
  UC116DiscountSummaryAccess --> UC116DiscountSummaryReader : ACL metadades
```

**Precisió de notació:** les operacions del diagrama són **responsabilitats conceptuals**, no signatures PHP verificades literalment; les classes nomenades són referències de codi/dossiers, i una fletxa no implica injecció directa ni mètode específic. La vista real de dades i migracions és independent d'aquest esquema.

## 4. Seqüència principal — alta, custòdia, revisió i cobrabilitat

```mermaid
sequenceDiagram
  autonumber
  actor A as Alumne
  participant W as WEB / UC107
  participant Up as Endpoint upload UC116
  participant S as SIF expedient privat
  participant Sec as Secretaria
  participant Proj as Projecció WEB
  participant Pay as Checkout PAY
  A->>W: Selecciona TIPUS_DESC 5-8 i confirma matrícula
  W-->>A: COMMITTED + enllaç V2/requestToken
  A->>Up: Fitxer i vincle original
  Up->>Up: Validar POST, mida, MIME real, no cobrament
  Up->>S: Petició autenticada HMAC
  S->>S: Vincular matrícula, bytes privats, hash, grants
  S-->>W: Expedient pendent de revisió
  Sec->>S: Llegir bytes (READ) amb ACL per cas
  Sec->>S: Decidir (DECIDE) amb ACL i traça
  alt Aprovat
    S->>Proj: Treball de projecció APROVAT
    Proj->>Proj: Aplicar si condicions verificades
  else Denegat
    S->>Proj: Treball de projecció DENEGAT
    Proj->>Proj: Nova oferta AP o ordinària, sense cobrar
    Proj-->>A: Reconfirmació privada requerida
    A->>W: Acceptació expressa de la nova oferta
    W->>S: Revalidació de denegació i procedència
  else Error o pendent
    S-->>Proj: PENDING / incidència recuperable
    Note over Pay: Pagament bloquejat
  end
  W->>Pay: Sol·licitud posterior de checkout
  Pay->>S: Validar procedència documental sota lock
  alt Coherent i elegible
    S-->>Pay: Autorització de continuar checkout
  else Falta decisió/projecció/acceptació
    S-->>Pay: Bloqueig fail-closed
  end
```

**No s'emet factura ni es fa CHARGE** durant la validació o per mostrar l'oferta. Les integracions UC-020/UC-107 i les invariants fiscals es regeixen pels seus contractes; la validació d'un descompte després de factura no autoritza modificar-la retrospectivament.

## 5. Seqüència alternativa — fallades i recuperació

```mermaid
sequenceDiagram
  actor A as Alumne
  participant W as WEB
  participant S as SIF
  participant Sec as Secretaria
  participant Out as Outbox/retenció
  A->>W: Alta UC107
  W-->>A: COMMITTED
  A->>W: Pujada de prova
  alt Fitxer no admès o error de transport
    W-->>A: Error segur, matrícula conservada
    Note over W,S: Sense marcat de custòdia ni cobrament
  else Doble petició mateixa matrícula/evidència
    W->>S: Retriable i vinculada
    S-->>W: Mateix resultat o conflicte idempotent
  else Recepció vàlida
    W->>S: Expedient + hash
    Sec->>S: Revisió manual
    alt Projector no disponible
      S->>S: Treball durable pendent
      Note over W,S: Oferta/preu WEB no aplicat
    else SMTP ambigu
      S->>Out: Journal amb estat no definit
      Note over Out: No reenviar a cegues
    else Retenció amb data/hold indeterminat
      S->>Out: Bloqueig de purga, dry-run/inspecció
    end
  end
```

## 6. Estats de negoci: conceptuals vs estats persistits

```mermaid
stateDiagram-v2
  [*] --> MatriculaCommitted
  MatriculaCommitted --> PendentProva: document encara no confirmat
  PendentProva --> Custodiada: prova privada verificada
  PendentProva --> PendentProva: error recuperable
  Custodiada --> PendentRevisio: Secretaria
  PendentRevisio --> Aprovada: decisió manual
  PendentRevisio --> Denegada: decisió manual
  Aprovada --> ProjeccioPendent: treball WEB
  Denegada --> ProjeccioPendent: treball WEB
  ProjeccioPendent --> Aplicada: aprovada projectada
  ProjeccioPendent --> OfertaPendent: denegada projectada
  OfertaPendent --> Acceptada: reconfirmació expressa
  Aplicada --> ElegibleCheckOut: guard SIF
  Acceptada --> ElegibleCheckOut: guard SIF
  PendentRevisio --> Bloquejada: sense decisió
  ProjeccioPendent --> Bloquejada: incoherent o pendent
  OfertaPendent --> Bloquejada: sense acceptació
```

Els noms d'aquesta màquina d'estats són **etiquetes explicatives**, NO `ENUM` SQL. Per a denegació projectada es documenta `AWAITING_RECONFIRMATION`; altres estats concrets han de comprovar-se al codi/migracions abans d'usar-los en consultes. La purga és un **cicle documental separat** de la cobrabilitat.

## 7. Dades i traçabilitat

```mermaid
erDiagram
  WEB_INSCRIPCIONS ||--o{ REBUT_UC107 : "ID_INSC i IDPAG"
  REBUT_UC107 ||--o| VALIDACIO_SIF : "vincle autenticat"
  VALIDACIO_SIF ||--o{ EVIDENCIA_SIF : "hash i storage ref"
  VALIDACIO_SIF ||--o{ DECISIO_I_FEINA : "actor i versio"
  DECISIO_I_FEINA ||--o{ PROJECCIO_WEB : "estat"
  PROJECCIO_WEB ||--o{ ACCEPTACIO_WEB : "si denegada"
  VALIDACIO_SIF ||--o{ JOURNAL_RETENCIO : "hold / purga"
```

Aquesta ERD és **lògica**, no afirma claus foranes inter-BD ni noms físics de taules com `REBUT_UC107`; els noms físics principals són `inscripcions`, `discount_validation`, `discount_evidence` i les taules dels journals/projeccions indicades als [dossiers 09–20](../04-casos-us/UC-116/README.md). Les migracions preparades requereixen verificació d'esquema real, especialment `inscripcions` en **InnoDB**.

## 8. Matriu ACTUAL, OBJECTIU i GAP

| Peça | Codi integrat a main | Deute verificable |
| --- | --- | --- |
| Pàgina de descomptes i formulari WEB | Render informatiu, preflight MIME, alta V2 i pujada privada | Dades, JS i tests navegador en entorn real |
| Custòdia i revisió | API SIF, storage privat, grants/decisió i revisió Secretaria | Permisos físics, MySQL, flags DEV/PRE, proves amb rol real |
| Projecció i acceptació | Codi de projector, oferta i acceptació; guard abans de Redsys | E2E econòmic, idempotència real i configuració |
| Consulta de metadades | Lectura per ID i històric WEB 5–8, ACL rol/sessió | Cercador/modal/editor general d'Intranet és front separat incomplet |
| Retenció, notificació i operació | Scripts i journals preparats amb barreres conservadores | Prova de purga física, SMTP i runbook; PROD tancat |
| Política de prova documental i final de mes | Decisions de principi documentades | Document exacte per categoria, excepcions i càlcul de final de mes pendents |

## 9. Proves de conformitat dels diagrames (NO EXECUTADES aquí)

- Contracte WEB `COMMITTED` abans de l'upload, validació real del MIME, 2 MiB, absència d'enllaços públics i coherència UC107.
- ACL `READ` vs `DECIDE`; Gestió/Facturació només metadades, no bytes; sessions i CSRF revalidats.
- Retriables i concurrència: mateix vincle, zero dobles altes, zero doble acceptació/cobrament.
- Denegació, projecció, nova oferta i consentiment explícit; Redsys segueix bloquejat fins a guard favorable.
- Històrics sense `UC116_DOC` llegibles només pels rols admesos, mai cobrables per aquest fet.
- SMTP ambigu, purga dry-run, hold, integritat/restauració i situació de data final de mes no resolta.
- Comprovar SQL, Apache, DEV/PRE, missatges i assets. `main` i documents revisats **no impliquen prova ni GO**.

**Superació documental:** les frases `IMP NO COMPLETA` de la fitxa/UML de setembre continuen arxivades només com a descripció del baseline `e71958b...`; per al tall d'octubre és correcte `NUCLI INTEGRAT / CANAL GENERAL PARCIAL / VERIFICACIÓ I DESPLEGAMENT PENDENTS`.
