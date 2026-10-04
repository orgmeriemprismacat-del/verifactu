# UC-78 · Generar i custodiar PDF, QR i XML fiscals

**Objectiu del catàleg:** job de generació, versió, fitxer privat, hash, estat i incidència. **Estat [IMPLEMENTAT EN CODI / PENDENT EVIDÈNCIA D'ENTORN]:** aquesta branca implementa enqueue, worker, stale recovery/lease, ownership per número d'intent, verificació del snapshot fiscal immutable, renderer real PDF/QR/XML, URL VERI*FACTU AEAT, QR nivell M, símbol de 30–40 mm, zona blanca mínima de 2 mm (6 mm per defecte), `QR tributario:`, `VERI*FACTU`, decodificació exacta del QR abans de publicar, escriptura privada atòmica, hash SHA-256 calculat després de rellegir els bytes finals, finalització `READY` i incidència idempotent `DOCUMENT_JOB_EXHAUSTED` en error terminal. Queda pendent conservar evidència d'execució a preproducció amb els binaris reals `qrencode` i `zbarimg`.

## 1. Fonts i separació d'artefactes

`DocumentRepository::registerDocument(PDO,uuidFactura,type,path,contents)` admet els tipus `PDF`, `XML` o `QR`, calcula `sha256(contents)` i insereix `UUID_FACTURA,TIPUS,PATH_FITXER,HASH_FITXER,ESTAT='CREATED'` a `factura_documents`. **No escriu cap fitxer a `path`** ni comprova l'existència, permisos o integritat del fitxer allà emmagatzemat. Per tant, una fila `CREATED` és només metadada, **no prova que existeixi el PDF/QR/XML llegible**.

La migració defineix `document_job` amb UUID, tipus, idempotència, versió, estat, intents, lock i resultat. **En aquesta branca ja s'han acreditat productor i consumidor de jobs:** `DocumentJobRepository`, `FiscalDocumentJobProcessor`, `InvoiceDocumentSnapshotRepository` i `PrivateDocumentWriter`. El renderer concret continua desacoblat darrere `FiscalDocumentRendererInterface`, però ja existeix `NativeFiscalDocumentRenderer` com a implementació executable de producció. `EvidenceStore` de `sif/src/Aeat` sí que desa **fitxers privats de petició/resposta de transport AEAT**, però això **no equival** a la custòdia del PDF/QR/ XML fiscal destinat al receptor.

## 2. Fitxa funcional específica

| Unitat | Contracte |
| --- | --- |
| Origen immutable | `UUID_FACTURA`, `NUM_VISIBLE`, tipus fiscal, línies, total/receptor i `factura_registres` adequat, hash, estat i versió del generador. No reconstruir un document emès llegint preus o dades mestres **vigents** del curs. |
| PDF | `NativeFiscalDocumentRenderer` genera bytes PDF locals des del snapshot fiscal immutable, dibuixa a la primera pàgina la mateixa matriu QR que ha passat la verificació de decodificació i inclou `QR tributario:` i `VERI*FACTU`. El renderer falla de forma explícita si la factura excedeix la capacitat actual d'una pàgina, en lloc de publicar un document truncat. |
| QR | URL oficial VERI*FACTU amb `nif`, `numserie`, `fecha`, `importe`, RFC3986/UTF-8; paràmetres textuals restringits a ASCII imprimible segons l'especificació 0.5.0. `qrencode` genera nivell M sense marge intern; el renderer aplica zona blanca física independent, genera PNG i exigeix que `zbarimg` decodifiqui exactament la mateixa URL abans de publicar. |
| XML | Diferenciar XML de tramesa AEAT, XML de factura electrònica al destinatari (UC-123) i metadada `factura_documents.TIPUS=XML`. No afirmar que un XML arbitrari compleix tots els formats pel simple fet de registrar-lo. |
| Custòdia | El worker desa bytes via `PrivateDocumentWriter`, evita traversal/symlink, exigeix arrel fora del document root públic, publica atòmicament amb permisos privats, rellegeix el fitxer final i deriva d'aquesta relectura el SHA-256 canònic que es registra a `factura_documents` i `document_job`. |
| Idempotència | Per factura + tipus + versió del generador i contingut fiscal concret; un retry després de timeout reusa artefacte vàlid o verifica si el storage ja té la mateixa sortida. No crear 2 PDFs «originals» contradictoris per la mateixa factura i versió. |
| Estat econòmic i fiscal | Generar document no crea `CHARGE/REFUND`, no reemeteix factura i **no acredita enviament/acceptació AEAT**. UC-77/123/80 governen respectivament transport fiscal, lliurament electrònic i consulta autoritzada. |

### Flux objectiu

1. **Implementat per UC-004:** després de persistir/reutilitzar la factura, programar/reutilitzar un `document_job` PDF idempotent per UUID + versió, sense tornar a llegir `A_PAGAR` per generar una altra factura.
2. El worker reclama/reintenta el job i llegeix el snapshot `ALTA` mitjançant `InvoiceDocumentSnapshotRepository`, que recalcula `HASH_FACT` abans del renderer. `NativeFiscalDocumentRenderer` només genera quan existeix el snapshot AEAT oficial; abans de reclamar feina, el worker executa un round-trip real d'encode/decode del toolchain QR.
3. Escriu els bytes fora de l'àrea pública, comprova que el fitxer es pot tornar a llegir i compara SHA-256, aleshores crida `DocumentRepository::registerDocument()` amb el contingut real, `PATH_FITXER` opac i referència de job.
4. Marca `document_job` complet **només després de verificar bytes i metadada**. Si només existeix fila a `factura_documents` però ha fallat la persistència real, conservar error/reintent; no presentar «document llest».
5. Si es descobreix error fiscal del contingut original, UC-74 classifica la correcció del registre/document; **no** substituir de forma opaca un PDF previ deixant el mateix hash/metadada.
6. Exposar l'artefacte per UC-80 o enviar-lo per UC-123/79 sota permís específic, amb traça d'accés/lliurament separada.

**Proves en codi:** cobertura del builder URL RFC3986, mida 30–40 mm, zona blanca mínima, renderitzat PDF/QR/XML des de snapshot immutable, PNG amb signatura correcta, presència de `QR tributario:` i `VERI*FACTU`, rebuig si la decodificació no coincideix amb la URL esperada, storage privat/immutabilitat, traversal, relectura/hash i worker duplicat/reintents. **Evidència encara pendent:** executar la suite i el worker a `sif_test`/preproducció amb `qrencode`, `zbarimg`, `proc_open` i el storage privat reals i conservar resultat/artefactes.

### 2.1. Document real de la factura prèvia i consulta segons receptor

**Del PDF llegat a l'artefacte SIF.** La pantalla `/alumnes/genera-factura-abans-pagar/` permet seleccionar inscripcions del mateix curs/edició, triar un responsable, emetre un número visible i demanar previsualització a `mostraPrevFactura_Factures.php` o descàrrega a `descarregaFactura.php`; el generador històric `generaFactura($id,true)` usa dades que poden haver canviat després d'emetre. En l'adaptació, el **PDF de factura SIF** ha de procedir del snapshot de factura i línies **ja confirmades** i quedar custodiat per `UUID_FACTURA`, versió i hash de bytes; no pot ser una mera exportació del preu `A_PAGAR` actual de la inscripció.

**Condició per dir «PDF disponible».** `DocumentRepository::registerDocument()` calcula `HASH_FITXER` sobre `contents` i insereix `ESTAT=CREATED`, però **no escriu ni torna a llegir** l'arxiu de `PATH_FITXER`. El job final (pendent) ha de verificar que els bytes reals del storage privat corresponen a l'UUID, tipus, versió i hash abans de publicar `READY` a la pantalla o habilitar adjunt/enllaç segur. Un `CREATED` amb fitxer absent és una incidència de custòdia, no una factura «no emesa» ni permís per generar una altra A/R.

**QR i XML no intercanviables.** Un QR incorporat al PDF i un artefacte `TIPUS=QR` poden tenir representacions diferents; cal registrar el tipus, contingut, versió i correspondència amb el registre fiscal efectiu. L'XML SOAP de `AeatTransport` prova una **petició de remissió**, no un fitxer XML de factura electrònica destinat al receptor (UC-123). No presentar l'existència d'una resposta AEAT com si hagués generat els tres documents ni convertir automàticament `E_FACT=1` en «XML lliurat».

**Control del destinatari.** En factura individual, el receptor autoritzat pot consultar el seu PDF/QR si és realment disponible; en factura de grup emesa a empresa, els participants poden veure informació administrativa mínima, **no** el document complet del responsable. La ruta no exposa `PATH_FITXER` públic ni confia en un UUID conegut com a prova de permís (UC-07/80).

### 2.2. Proves addicionals d'artefacte i receptor (no executades)

| ID | Escenari | Resultat exigible |
| --- | --- | --- |
| AR-78-01 | Descarregar PDF de factura SIF després de canviar dades mestres del receptor | Bytes/hash del document original inalterats. |
| AR-78-02 | Fila `CREATED` sense arxiu físic | Incidència, no resposta de descàrrega ni nou número de factura. |
| AR-78-03 | Factura prèvia emesa, PDF pendent | Número/estat real disponibles, document en cua i correu documental no avançat. |
| AR-78-04 | SOAP AEAT amb XML present, XML de lliurament electrònic absent | No declarar lliurament al receptor pel sol XML de transport. |
| AR-78-05 | Alumne demana document complet d'un grup pagat per empresa | Denegar PDF complet si no n'és receptor o autoritzat. |

## 3. UML de casos d'ús

```plantuml
@startuml
left to right direction
actor "Worker de documents" as W
actor "Gestió autoritzada" as G
rectangle "SIF · custòdia de documents" {
 usecase "UC-78\nGenerar i custodiar PDF/QR/XML" as Main
 usecase "Llegir factura fiscal immutable" as Snapshot
 usecase "Generar i validar bytes" as Generate
 usecase "Desar privat i verificar hash" as Storage
 usecase "Registrar metadada i job" as Metadata
 usecase "Obrir incidència si no és íntegre" as Incident
}
W --> Main
G --> Incident
Main ..> Snapshot : <<include>>
Main ..> Generate : <<include>>
Main ..> Storage : <<include>>
Main ..> Metadata : <<include>>
Incident ..> Main : <<extend>> (fallada)
@enduml
```

### Vista de casos d’ús per a GitHub (Mermaid)

```mermaid
flowchart LR
  actor_0["Worker de documents"]
  actor_1["Gestió autoritzada"]
  subgraph SIF_BOX["SIF · custòdia de documents"]
    uc_0(["UC-78<br/>Generar i custodiar PDF/QR/XML"])
    uc_1(["Llegir factura fiscal immutable"])
    uc_2(["Generar i validar bytes"])
    uc_3(["Desar privat i verificar hash"])
    uc_4(["Registrar metadada i job"])
    uc_5(["Obrir incidència si no és íntegre"])
  end
  actor_0 --> uc_0
  actor_1 --> uc_5
  uc_0 -.->|include| uc_1
  uc_0 -.->|include| uc_2
  uc_0 -.->|include| uc_3
  uc_0 -.->|include| uc_4
  uc_5 -.->|extend| uc_0
```

## 4. UML de classes — cua PHP implementada i worker pendent

```mermaid
classDiagram
class FiscalDocumentJobService {
 <<DISSENY: worker no acreditat>>
 +process(uuidJob) result
 +retry(uuidJob) result
}
class DocumentJobRepository {
 <<DISSENY: document_job definit a SQL>>
 +claim(db,uuidJob) job
 +finish(db,job,documentId,hash) result
}
class FiscalDocumentGenerator {
 <<DISSENY: versió/plantilla pendents>>
 +generate(invoice,record,type,version) bytes
}
class ProtectedDocumentStorage {
 <<DISSENY: no acreditat>>
 +writeAndVerify(bytes) storageRef
}
class DocumentRepository {
 <<PHP existent: NOMÉS metadada>>
 +registerDocument(db,uuidFactura,type,path,contents) array
}
FiscalDocumentJobService --> DocumentJobRepository : job
FiscalDocumentJobService --> FiscalDocumentGenerator : bytes de factura immutable
FiscalDocumentJobService --> ProtectedDocumentStorage : fitxer privat
FiscalDocumentJobService --> DocumentRepository : hash i fila fiscal
```

## 5. UML de seqüència — fitxer absent malgrat metadada (DISSENY/PARCIAL)

```mermaid
sequenceDiagram
autonumber
actor W as Worker
participant J as FiscalDocumentJobService [DISSENY]
participant DB as document_job [SQL]
participant G as FiscalDocumentGenerator [DISSENY]
participant S as ProtectedDocumentStorage [DISSENY]
participant R as DocumentRepository [PHP]
W->>J: process(UUID_JOB)
J->>DB: Reclamar job i llegir UUID_FACTURA + versió
J->>G: Generar i validar PDF/QR/XML del registre immutable
G-->>J: Bytes i tipus validats
J->>S: writeAndVerify(bytes) i relectura privada
alt Storage falla o hash difereix
 S-->>J: Error sense confirmació
 J->>DB: ERROR/RETRY i prova, no declarar CREATED usable
else Storage confirma bytes i hash
 S-->>J: STORAGE_KEY i hash verificat
 J->>R: registerDocument(db,uuidFactura,type,path,contents)
 R-->>J: HASH_FITXER i fila CREATED
 J->>DB: Vincular FACTURA_DOCUMENT_ID i completar job
end
Note over S,R: registerDocument() no escriu bytes, la custòdia real és disseny pendent.
```

## 6. Traçabilitat

[UC-78 original](../06-fitxes-funcionals/uc-078.md) · [UC-36 documents](uc-036-generar-consultar-documents.md) · [UC-55 custòdia](uc-055-custodiar-reintentar-documents.md) · [UC-77 AEAT](uc-077-operar-enviament-aeat-retry-dead-letter.md) · [UC-123 lliurament electrònic](uc-123-lliurar-factura-electronica.md) · [DocumentRepository](../../sif/src/Repository/DocumentRepository.php) · [EvidenceStore AEAT](../../sif/src/Aeat/EvidenceStore.php) · [Esquema document_job](../../sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql).

## Actualització d'implementació · 2026-10-04

S'ha afegit un renderer executable `NativeFiscalDocumentRenderer` i el worker `sif/scripts/run-document-worker.php`. Quan existeix snapshot AEAT oficial s'encuen de forma idempotent PDF, QR i XML.

El QR es genera localment amb `qrencode`, nivell M i mida configurada entre 30 i 40 mm; la URL usa RFC3986 i els quatre paràmetres VERI*FACTU. El PNG es torna a decodificar amb `zbarimg` i s'exigeix coincidència exacta abans de publicar-lo. El PDF dibuixa la mateixa matriu QR verificada i inclou `QR tributario:` i `VERI*FACTU`. `PrivateDocumentWriter` escriu en storage privat, rellegeix bytes i comprova SHA-256 abans de registrar `READY`.

Dependències pendents de demostrar a l'entorn real: presència/versions de `qrencode` i `zbarimg`, `proc_open` habilitat i storage privat configurat fora del document root. El worker fa ara un preflight de round-trip QR abans de reclamar jobs i cada QR real torna a passar per decodificació exacta abans de ser publicat. Per tant, el bloc queda **implementat en codi / pendent únicament d'evidència d'entorn i validació visual de mostra**.

