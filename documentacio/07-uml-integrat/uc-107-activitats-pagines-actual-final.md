# UC-107 · Diagrames d'activitat ACTUAL / FINAL per pàgina i acció

**Baseline:** `main@2d96380637cbbe4161d45033ea33ce8bbbc0ec27` · 18/10/2026.  
**ACTUAL històric:** antic codi WEB; **FINAL en codi:** flux integrat al repositori, **no** qualificat en hosting.  
**Representació:** flowchart Mermaid per activitat, amb les bifurcacions de decisió, error i recuperació que el PHP documenta. Les cinc vies WEB i les dues vies autenticades de recuperació són **superfícies diferents**, no un únic botó genèric.

## 1. Matriu de superfícies

| ID | Superfície / operació | ACTUAL històric | FINAL en codi a main | Gate d'entorn pendent |
| --- | --- | --- | --- | --- |
| A107-01 | `web/ajax/inscripcioDuplicada.php` | Consulta anònima visible per DNI | Endpoint retirat 410, POST writer decideix | Privadesa real HTTP |
| A107-02 | Alta CURS, `enviarInscripcio.php` | POST amb precheck insuficient | Mutex + rebut individual + journal i V2 | MySQL/SMTP/checkout |
| A107-03 | Alta USOC, `enviarInscripcioAfiliat.php` | Mateixa llacuna concurrent, altres guards de tarifa | Idèntic guard acadèmic, política USOC independent | USOC/pricing/fiscal |
| A107-04 | Alta TALLER, `enviarInscripcioTaller.php` | Check històric sense exclusió atòmica universal | Mutex + rebut + V2 `TALLER` | Ruta PAY taller |
| A107-05 | PACK, `enviarInscripcioPack.php` | Idpag producte compartit, sense mutex membre equivalent | Locks ordenats + claim atòmic multirow | Product replay/SMTP/Pay |
| A107-06 | GRUP, `web/DescompteGrup.php` | Diversos inscrits, mateix idpag | Locks membres + comprovació de tots els rebuts | Repartiment/recuperació grup |
| A107-07 | `intranet-alumne/.../obtenirUrlConfirmacio.php` | No existia recuperació privada V2 verificable per identitat estable | Sessió + sesskey + binding VERIFIED + HMAC | Binding real i flag |
| A107-08 | `intranet/confirmacio-matricula.php` | No existia ruta V2 auditada independent | Sessió/rol/CSRF + verificació humana + HMAC | Procediment de verificació |
| A107-09 | CLI `reconcile-uc107-receipt.php` | Sense recuperació de rebut UC107 | Diagnòstic read-only + abort explícit DEV/PRE | Evidència d'absència d'efectes |

## 2. A107-01 · Precheck WEB de duplicació

### ACTUAL històric

```mermaid
flowchart TD
 A[Formulari llegat] --> B[GET /ajax/inscripcioDuplicada.php]
 B --> C[Consultar inscripcions pel document i edició]
 C --> D{Hi ha un estat 0 o 1?}
 D -- Sí --> E[Informar coincidència al navegador]
 D -- No --> F[Continuar POST, sense lock compartit]
 E --> G[Possible revelació a tercers]
 F --> H[Risc de cursa entre dos POST]
```

### FINAL en codi

```mermaid
flowchart TD
 A[Qualsevol petició al precheck retirat] --> B[HTTP 410, no-store]
 B --> C[No retorna existència ni dades acadèmiques]
 C --> D[El POST de matrícula aplica la regla 0/1 sota lock servidor]
```

## 3. A107-02 · Alta ordinària CURS

```mermaid
flowchart TD
 A[POST enviarInscripcio.php amb requestToken] --> B[Validar origen, dades i guards comercials]
 B --> C[Adquirir GET_LOCK acadèmic WEB]
 C --> D{Lock disponible i mateixa BD?}
 D -- No --> X[Aturar i revisar, cap alta]
 D -- Sí --> E[Rebut.begin: replay privat]
 E --> F{Existeix rebut original vàlid?}
 F -- Sí --> G[Validar mateix payload, canal, ID_INSC i IDPAG]
 G --> H{Concorda tot?}
 H -- No --> X
 H -- Sí --> I[Retornar token de la mateixa inscripció]
 F -- No --> J[Comprovar matrícula activa 0/1 sota lock]
 J --> K{Duplicada?}
 K -- Sí --> X
 K -- No --> L[Revalidar admissió i preu]
 L --> M[Rebut STARTED + journal UC106]
 M --> N[Reservar IDPAG i acreditar ID_RESERVED]
 N --> O[INSERT inscripcions + rebut COMMITTED en transacció]
 O --> P{COMMIT i prova de persistència?}
 P -- No o incert --> X
 P -- Sí --> Q[Journal PERSISTED, alliberar lock]
 Q --> R[Enllaç de confirmació V2 COURSE]
```

El checkout i l'eventual `UC116`/descompte tenen comprovacions pròpies: aquest flux no crea factures ni es fa servir per inferir estat de pagament.

## 4. A107-03 · Alta USOC / afiliat

```mermaid
flowchart TD
 A[POST enviarInscripcioAfiliat.php] --> B[Comprovar requisits USOC i camps comercials]
 B --> C[Adquirir mateix mutex DNI/CURS/ANY/MES]
 C --> D{Capacitat del mateix POST?}
 D -- Replay provat --> E[Mateix comprovant COURSE, cap alta]
 D -- Conflicte --> X[REVIEW o duplicat, cap efecte nou]
 D -- Nova --> F[Rellegir inscripcions 0/1 i validar tarifa]
 F --> G{Elegible?}
 G -- No --> X
 G -- Sí --> H[STARTED, UC106 journal i IDPAG reservat]
 H --> I[Persistir matrícula i snapshots USOC del writer]
 I --> J[Validar rebut amb ID_INSC/IDPAG exactes]
 J --> K{Commit acreditat?}
 K -- Sí --> L[Journal PERSISTED + COURSE V2]
 K -- No o incert --> X
```

L'import/pagador USOC i la facturació doble són responsabilitats UC-013/UC-019, no una segona definició del predicat de duplicat.

## 5. A107-04 · Alta TALLER

```mermaid
flowchart TD
 A[POST enviarInscripcioTaller.php] --> B[Validar taller/edició i dades d'admissió]
 B --> C[Lock acadèmic de la mateixa WEB]
 C --> D[Rebut.begin per TALLER]
 D --> E{Resultat}
 E -- Replay íntegre --> F[Reutilitzar TALLER V2 per ID original]
 E -- Conflicte/duplicat --> X[Error neutre/revisió]
 E -- Nou i elegible --> G[STARTED + journal UC106]
 G --> H[Reservar IDPAG una sola vegada]
 H --> I[INSERT taller i rebut COMMITTED]
 I --> J{Commit i confirmació acreditats?}
 J -- No --> X
 J -- Sí --> K[Alliberar lock i URL PAY taller per fragment]
```

El scope `TALLER` és criptogràficament separat de `COURSE`.

## 6. A107-05 · PACK amb diversos cursos

```mermaid
flowchart TD
 A[POST enviarInscripcioPack.php] --> B[Replay/guards del producte PACK]
 B --> C{Repetició acreditada del producte?}
 C -- Sí --> D[Retornar resultat de producte]
 C -- No --> E[Construir totes les claus acadèmiques]
 E --> F{Clau duplicada dins del mateix pack?}
 F -- Sí --> X[Abortar lot]
 F -- No --> G[Ordenar locks i adquirir tots]
 G --> H[Comprovar idèntica connexió mysqli]
 H --> I[INSERT múltiple STARTED atòmic]
 I --> J[Reservar un IDPAG compartit]
 J --> K[Completar cada matrícula amb ID_INSC diferent]
 K --> L{Tots els rebuts verificats i commit correcte?}
 L -- No --> X
 L -- Sí --> M[confirmPersisted últim ID + alliberar locks]
 M --> N[Retornar confirmació del PACK]
```

Un component del PACK no té token individual alternatiu creat per UC107.

## 7. A107-06 · GRUP amb múltiples participants

```mermaid
flowchart TD
 A[web/DescompteGrup.php] --> B[Validació de grup i membres]
 B --> C[Normalitzar DNI/CURS/ANY/MES de cada membre]
 C --> D[Ordenar/adquirir locks acadèmics]
 D --> E{Connexió i membres íntegres?}
 E -- No --> X[Revisió sense reintentar cegament]
 E -- Sí --> F[STARTED atòmic per tots]
 F --> G[IDPAG únic de responsable/grup]
 G --> H[INSERT membre + completeReceipt per cada ID_INSC]
 H --> I{IDs únics, tots completats i últim ID correcte?}
 I -- No --> X
 I -- Sí --> J[Commit del producte i ACK del lot]
 J --> K[Alliberar locks i confirmació pròpia de GRUP]
```

Dues files de persones legítimes comparteixen `IDPAG`; això no defineix duplicitat.

## 8. A107-07 · Alumne Moodle: recuperació V2

```mermaid
flowchart TD
 A[Alumne amb sessió Moodle] --> B[POST obtenirUrlConfirmacio.php + sesskey]
 B --> C{Sessió, mètode i mateix origen correctes?}
 C -- No --> X[403/405 o error neutre]
 C -- Sí --> D[assertBoundEnrollment amb Moodle origin + ID estable]
 D --> E{Binding individual VERIFIED?}
 E -- No --> Y[409: acudir a Secretaria]
 E -- Sí --> F[Client HMAC PORTAL al WEB del mateix entorn]
 F --> G{HMAC/TLS/flag i BD correctes?}
 G -- No --> X
 G -- Sí --> H[WEB torna a verificar binding FOR UPDATE]
 H --> I[Registre audit de REQUEST_HASH i hash bearer]
 I --> J[Commit abans de tornar URL]
 J --> K[PAY COURSE/TALLER en fragment uc107v2]
```

Mai inferir identitat amb `WEB.USUARI = Moodle.username`; no es crea matrícula, factura ni cobrament.

## 9. A107-08 · Secretaria: recuperació V2 independent

```mermaid
flowchart TD
 A[Operador autenticat a Intranet] --> B[Obrir confirmacio-matricula.php]
 B --> C[Permisos reals + rol configurat + CSRF]
 C --> D{Autoritzat?}
 D -- No --> X[Denegació i cap token]
 D -- Sí --> E[Verificar titular i indicar referència de cas]
 E --> F{verified i referència vàlids?}
 F -- No --> X
 F -- Sí --> G[Client HMAC SECRETARIA separat]
 G --> H[WEB valida actor/rol, matrícula 0/1, IDPAG individual]
 H --> I[Audit únic i COMMIT, no guardar token en clar]
 I --> J[Retornar URL PAY V2 a l'operador]
```

El procés humà d'identitat és **pendent de ratificació operativa**; el diagrama és el cablejat de codi, no evidència d'una verificació ja feta.

## 10. A107-09 · Reconciliar una operació incerta DEV/PRE

```mermaid
flowchart TD
 A[CLI operador amb hash del rebut] --> B{Entorn DEV o PRE i schema WEB correcte?}
 B -- No --> X[Refusar]
 B -- Sí --> C[Comprovar InnoDB + lock]
 C --> D[Rellegir rebut FOR UPDATE i matrícula/journal UC106]
 D --> E[Comprovar siblings, IDPAG, absència d'activitat]
 E --> F{read-only?}
 F -- Sí --> G[Rollback i diagnòstic sense dades sensibles]
 F -- No --> H{Commit-abort explícit i elegible?}
 H -- No --> X
 H -- Sí --> I[UPDATE RECONCILED_ABORTED + resolució]
 I --> J[COMMIT, release lock]
```

**Aclariment funcional:** `--commit-abort` no és una cancel·lació de pagament, devolució o baixa acadèmica. Només retira, sota comprovacions estrictes, un intent UC107 sense matrícula acreditada.

## 11. Cobertura i límits

S'han separat les **nou** superfícies perquè un diagrama únic no amagui guards, models de persistència, autorització o propietaris diferents. No es dibuixen com implementats l'E2E Redsys, AEAT, la reparació de REGAL/BESCANVIA aparcada, l'alta manual d'Intranet o una conversió automàtica de V1 a V2.

[Fitxa funcional](../06-fitxes-funcionals/uc-107.md) · [cas d'ús](uc-107-detectar-inscripcio-duplicada.md) · [classes](uc-107-classes-actual-final.md) · [seqüències](uc-107-sequencies-actual-final.md) · [estats i dades](uc-107-estats-dades-components.md). `UC107-FIN-01..17` segueixen **PENDENT · FINAL**.
