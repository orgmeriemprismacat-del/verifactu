# UC-124 · Reconciliar accés acadèmic i certificat amb baixa, deute i pagador de grup

<!-- graphics-pages-129:2026-10-16 -->
## Contrast gràfic i fronteres del canal · 16/10/2026

**Tall local:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** `CODI_PARCIAL`, parcial.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-124.md) · [Pàgines, permisos i fonts amb línies](../../documentacio/04-casos-us/UC-124/revisio-grafica-pagines-permisos-2026-10-16.md) · [Portada comuna](../../documentacio/04-casos-us/UC-124/README.md).

El lector econòmic resol inscripcions/factures/fons i el writer d'estats registra transicions; aplicar regla de Moodle/certificat segons deute, baixa i pagador de grup necessita contracte i adaptador acadèmic propis.

**Frontera funcional:** Hi ha 2 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

Les classes mostren signatures i dependències tipades, sense inventar relacions entre peces compartides. La seqüència condensa el contracte del fragment citat, sense representar tots els missatges interns ni connectar automàticament totes les pàgines. L’activitat sintetitza el flux revisat; no és una traça d’execució.

### Classes · signatures locals

![UC-124 classes · contrast parcial](../../documentacio/04-casos-us/UC-124/uml/04-classes-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-124/uml/04-classes-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-124/uml/04-classes-contrast-grafic-2026-10-16.mmd).

### Seqüència · contracte parcial

![UC-124 sequencia · contrast parcial](../../documentacio/04-casos-us/UC-124/uml/05-sequencia-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-124/uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-124/uml/05-sequencia-contrast-grafic-2026-10-16.mmd).

### Activitat · flux i límits

![UC-124 activitats · contrast parcial](../../documentacio/04-casos-us/UC-124/uml/06-activitats-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-124/uml/06-activitats-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-124/uml/06-activitats-contrast-grafic-2026-10-16.mmd).

### Cobertura dels sis tipus

| Tipus | Contrast d’aquest lot |
| --- | --- |
| Classes | Signatures i dependències tipades dels components citats, no model complet de domini. |
| Seqüència | Contracte de fragment amb mètode/línia citats, no call graph exhaustiu. |
| Activitats | Síntesi del flux i frontera de permisos; branques/pàgines completes pendents. |
| Casos d’ús | Objectiu/actors de l’antecedent conservats; rols efectius només on hi ha evidència a la matriu. |
| Estats | Estats anteriors continuen com a antecedent o FINAL; no se certifica que tots tinguin writer/transició executables. |
| Components | Fonts PHP/HTTP concretes a la matriu; una dependència no acredita un adaptador de canal complet. |

<!-- /graphics-pages-129 -->

<details>
<summary>Antecedent íntegre anterior al contrast gràfic: consultar-ne el tall i els pendents</summary>

<!-- detailed-flow-139:2026-10-16 -->
## Contrast detallat del flux · DESENVOLUPAT / FINAL

**Tall:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** CODI_PARCIAL.

El lector econòmic resol inscripcions/factures/fons i el writer d'estats registra transicions; aplicar regla de Moodle/certificat segons deute, baixa i pagador de grup necessita contracte i adaptador acadèmic propis.

**Correspondència amb la fitxa:** `UC124-FLOW-001`, `UC124-COMP-001`, `UC124-FISC-001`, `UC124-FIN-001`.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-124.md) · [Traça de canvis](../../documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

**Lectura de l’UML conservat:** contrast de flux textual i components acotat a les fonts citades. Les classes conceptuals, les fletxes i els apartats ACTUAL/FINAL antics continuen requerint revisió per acció; aquesta correspondència no valida íntegrament tots els diagrames.
<!-- /detailed-flow-139 -->

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-124.** Ja hi ha writer d'estats i lectura econòmica. No acrediten la regla universal de certificat/accés per baixa, deute o pagador de grup; la política s'ha de conservar pendent on manca.
> [Contrast funcional i components al tall local](../../documentacio/04-casos-us/UC-124/revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Objectiu canònic:** l'estat d'inscripció, l'accés Moodle, el dret al certificat i l'estat econòmic són dimensions **diferents** que s'han de relacionar mitjançant decisions i esdeveniments identificables. **Bloquejant del catàleg:** quines combinacions de baixa, deute, pròrroga, pagador de grup i superació permeten accés i certificat. La fitxa no inventa una regla automàtica de bloqueig per impagament.

## 1. Evidència executable i dades disponibles

`LegacySyncService::syncAfterSifSuccess()` recorre relacions `INSCRIPCIO` de la factura i invoca `LegacySyncRepository::syncInscripcioSummary()`. Aquest repositori actualitza **`FACTURA_RELACIONADA` i `OBSERVACIONS`** de la taula llegada `inscripcions` amb número, estat de cobrament i UUID de factura. **No modifica ni verifica matrícula Moodle, accés, baixa o certificat.** A més, `OBSERVACIONS` rep text concatenat: aquest text no és un ledger quantitatiu de saldo ni una prova que l'estat acadèmic s'hagi sincronitzat.

La migració de cicle d'operació defineix `academic_economic_state_event` amb `ENROLLMENT_KEY`, `UUID_OPERATION`, `PARTICIPANT_PARTY_KEY`, `ACTION/RESULT`, estats acadèmic i d'accés **abans/després**, `ECONOMIC_STATE_SNAPSHOT` i hash, `RULE_VERSION`, actor, motiu, `CORRELATION_ID` i `CAUSATION_ID`. **No s'ha acreditat** un servei PHP que ompli aquests events ni un adaptador Moodle al SIF revisat. El camp de snapshot econòmic no substitueix `payment_transaction` ni les assignacions per factura/inscripció.

## 2. Fitxa específica

| Situació | Contracte |
| --- | --- |
| Actors | Alumne, gestió acadèmica, responsable de cobrament/empresa de grup i operador de Moodle/certificació amb permisos propis. |
| Identificadors | `ID_INSC` o `ENROLLMENT_KEY`, persona canònica, curs/edició, ID usuari/aula/matrícula Moodle, `UUID_OPERATION`, factura/es i pagaments reals, pagador i receptor fiscal. No deduir equivalència només de correu o `IDPAG`. |
| Dimensions independents | Inscripció activa/baixa, curs superat, accés actiu/suspès/caducat, certificat pendent/emès, factura pendent/pagada i situació de deute, pròrroga o empresa responsable. Els noms d'estat Moodle i la matriu de transicions **no estan definits pel PHP SIF**. |
| Font econòmica | Consultar factures, `payment_allocation`, `payment_transaction`, crèdits i el ledger individual **proposat** abans de concloure que la quota de la persona està cobrada. Una factura d'empresa pot estar pendent sense que l'alumne en sigui el pagador. |
| Regla de decisió | La matriu d'accés/certificat per combinació d'estats requereix aprovació de gestió acadèmica i cobraments; **no** bloquejar o emetre certificats automàticament a partir de `ESTAT_COBRAMENT` de la factura. |
| Persistència | Event d'estat acadèmic/econòmic amb abans/després, hash de la fotografia de deute i versió de regla, més resultat verificat en llegat/Moodle. La taula existeix com a **SQL**, no com a writer PHP acreditat. |
| Efecte fiscal i monetari | Activar/revocar accés o certificat **no emet factura, `CHARGE` ni `REFUND`**. Baixa o devolució real deriva a UC-72/28/74 amb import/titular originals; l'estat acadèmic no esborra un cobrament anterior. |

### Flux objectiu i alternatives

1. Reunir estat de la inscripció, matrícula i progrés Moodle, certificat existent, responsable del grup i situació de deute **per origen i per inscrit**. Comprovar identitat UC-126 i correspondència d'aula UC-129 abans de canviar cap accés.
2. Previsualitzar **per persona** la decisió segons matriu de regles versionada: baixa sense ingrés; baixa amb ingrés real; grup amb pagador empresa; pròrroga; superació amb deute pendent. Si no hi ha política aprovada, deixar revisió manual, no aplicar un bloqueig arbitrari.
3. Persistir petició/resultat i, quan la matriu existeixi, `academic_economic_state_event` amb snapshot econòmic correlacionat. L'escriptura del SQL és **disseny**, no comportament PHP actual acreditat.
4. Executar canvi d'accés o certificat **només després** de verificar la decisió; desar resultat per destinació i no afirmar èxit perquè s'ha anotat `OBSERVACIONS`.
5. Si hi ha baixa, canvi de curs o reassignació, coordinar UC-71/72/105 i mantenir l'únic ingrés bancari i les atribucions de diners per inscrit, sense crear ni eliminar un `CHARGE`.
6. Conciliar posteriorment SIF/llegat/Moodle/certificació. Si un sistema falla, deixar incidència amb mateixa correlació, repetir **només** l'efecte pendent i no revocar de nou un certificat ja processat.

**Proves concretes pendents:** alumne supera curs però paga l'empresa amb retard; grup pagat amb una inscripció de baixa; pròrroga activa; certificat ja emès; desconnexió Moodle; reintent de baixa; accés correcte però deute llegat erroni; permisos de consulta de factura d'empresa.

### 2.1. Reclamacions llegades amb i sense certificat i accés a regularitzar

**Classificacions que ja utilitza la intranet.** El diccionari `consultesBD_Web` de `Intranet.php` inclou, entre d'altres, `cnsAlumnClaimAlumnNoCertMoros`, `cnsAlumnClaimAlumnCertMoros` i `cnsAlumnClaimEntMoros`. El circuit llegat distingeix, doncs, **alumnat morós amb/sense certificat i entitats amb deute** a les consultes de reclamació. Aquestes claus no especifiquen per si soles el criteri que permet obtenir, suspendre o retirar un certificat, ni demostren que la BD Moodle i la BD fiscal comparteixin una mateixa transició. La política d'accés, expedició i reclamació per estat continua pendent de formalitzar a UC-95/96.

**Una persona amb deute ha de poder regularitzar-lo.** Els procediments de `Consulta - Modifica alumne` indiquen expressament que **no s'ha de bloquejar la possibilitat de pagar a qui és morós**. Quan una factura és d'empresa i cobreix N participants, el canal individual no ha de recuperar una URL pròpia desactivada: oferir informació mínima d'estat i derivar a la via autoritzada del pagador. **Accés al curs** i **accés al pagament** són permisos diferents; la baixa operativa `INSC_CURS` i els camps `reclamat/data_reclamacio` no demostren per si sols deute individual bancari ni un mandat d'anul·lar la factura d'empresa.

**Certificat ja emès i ingrés tardà.** Si existeix certificat, conservar-ne l'evidència abans de decidir qualsevol canvi d'accés o de titulació; no eliminar-lo com a efecte indirecte d'una consulta de morositat. Si una transferència/TPV ha confirmat `UUID_PAYMENT` però l'antic `PAGAMENT` o la matrícula Moodle segueixen pendents, separar: (1) reconciliació fiscal/econòmica UC-53/82, (2) estat d'inscripció i regla de certificat UC-95/124 i (3) actualització efectiva del destí UC-129. **El pagament de factura de grup no és una imputació individual acreditada** si falta el repartiment per `ID_INSC`.

**Baixa acadèmica i baixa econòmica no són la mateixa acció.** Els writers llegats `updClaimDonarBaixa` i `updInscCursBaixaiMoros` són punts d'actualització operativa amb impacte acadèmic; una baixa no crea automàticament una rectificativa, un saldo o una devolució. Un reintent de sincronització de la baixa/certificat conserva `UUID_FACTURA` i `UUID_PAYMENT` originals, consulta el resultat al destí i reexecuta únicament el canvi acadèmic encara pendent.

### 2.2. Proves addicionals de certificació i reclamació (no executades)

| ID | Escenari | Resultat exigible |
| --- | --- | --- |
| AC-124-01 | Alumne morós classificat per `cnsAlumnClaimAlumnCertMoros` | Consultar certificat ja existent i regla aprovada; no revocar-lo automàticament. |
| AC-124-02 | Alumne morós sense certificat amb factura d'empresa pendent | Separar responsabilitat del pagador, estat acadèmic i elegibilitat del certificat. |
| AC-124-03 | Pagament real SIF però `PAGAMENT` llegat segueix 0 | Reparar només el resum/accés pendent, cap segon cobrament. |
| AC-124-04 | Baixa de participant de grup amb ingrés únic de l'empresa | Decisió individual d'accés i econòmica; cap `REFUND` al participant per defecte. |
| AC-124-05 | Estudiant morós vol regularitzar i no té URL individual vàlida | Via de pagament del titular autoritzat disponible; no desbloquejar URL coberta per factura d'empresa. |
| AC-124-06 | Baixa acadèmica confirmada i expedient fiscal encara pendent | Mostrar les dues fases separadament, sense donar l'operació sencera per resolta. |

## 3. UML de casos d'ús

```plantuml
@startuml
left to right direction
actor "Gestió acadèmica" as G
actor "Cobraments / empresa pagadora" as C
actor "Moodle / certificació" as M
rectangle "SIF · estat acadèmic i econòmic" {
 usecase "UC-124\nReconciliar accés i certificat" as Main
 usecase "Verificar inscripció, deute i pagador" as Review
 usecase "Decidir accés amb regla versionada" as Decide
 usecase "UC-129\nSincronitzar matrícula Moodle" as Sync
 usecase "Registrar canvi amb evidència" as Audit
}
G --> Main
C --> Review
M --> Sync
Main ..> Review : <<include>>
Main ..> Decide : <<include>>
Main ..> Audit : <<include>>
@enduml
```

### Vista Mermaid del cas d’ús

```mermaid
flowchart LR
  a_0["Gestió acadèmica"]
  a_1["Cobraments / empresa pagadora"]
  a_2["Moodle / certificació"]
  subgraph SIF_BOUNDARY["SIF · estat acadèmic i econòmic"]
    u_0(["UC-124<br/>Reconciliar accés i certificat"])
    u_1(["Verificar inscripció, deute i pagador"])
    u_2(["Decidir accés amb regla versionada"])
    u_3(["UC-129<br/>Sincronitzar matrícula Moodle"])
    u_4(["Registrar canvi amb evidència"])
  end
  a_0 --> u_0
  a_1 --> u_1
  a_2 --> u_3
  u_0 -.->|include| u_1
  u_0 -.->|include| u_2
  u_0 -.->|include| u_4
```

## 4. UML de classes: resum llegat real i coordinació pendent

```mermaid
classDiagram
class AcademicEconomicReconciliationService {
 <<DISSENY: no acreditat>>
 +preview(enrollmentKey) decision
 +apply(enrollmentKey,ruleVersion) result
}
class AcademicEconomicStateEventRepository {
 <<DISSENY: SQL definit>>
 +append(db,event) result
}
class AcademicMoodleGateway {
 <<DISSENY: no acreditat>>
 +readEnrollment(person,course) state
 +applyAccessDecision(command) result
}
class LegacySyncService {
 <<PHP existent: només resum fiscal>>
 +syncAfterSifSuccess(legacyDb,relations,uuidFactura,numVisible,estatCobrament) void
}
class LegacySyncRepository {
 <<PHP existent>>
 +syncInscripcioSummary(legacyDb,idInsc,facturaRelacionada,uuidFactura,numVisible,estatCobrament) void
}
AcademicEconomicReconciliationService --> AcademicEconomicStateEventRepository : traça abans/després
AcademicEconomicReconciliationService --> AcademicMoodleGateway : accés i certificat
LegacySyncService --> LegacySyncRepository : FACTURA_RELACIONADA / OBSERVACIONS
```

## 5. UML de seqüència — baixa d'una inscripció de grup (DISSENY/PARCIAL)

```mermaid
sequenceDiagram
autonumber
actor G as Gestió
participant S as AcademicEconomicReconciliationService [DISSENY]
participant Fiscal as Factures i pagaments SIF
participant Events as academic_economic_state_event [SQL]
participant M as AcademicMoodleGateway [DISSENY]
participant L as Inscripcions Prisma llegades
G->>S: Revisar baixa d'un participant amb pagador empresa
S->>Fiscal: Llegir factura grup, titular, CHARGE real i atribució individual
S->>M: Llegir matrícula, accés, superació i certificat
S->>L: Llegir ID_INSC i estat acadèmic
S-->>G: Previsualització sense equiparar deute empresa amb deute alumne
G->>S: Aplicar decisió acadèmica/econòmica aprovada
S->>Events: append(abans,després,hash econòmic,regla,actor)
S->>M: Aplicar canvi d'accés autoritzat
alt Moodle no confirma
 M-->>S: Error
 S-->>G: Incidència de sincronització, sense inventar pagament
else Canvi confirmat
 M-->>S: Estat nou verificat
 S-->>G: Resultat separat de factura i moviment bancari
end
Note over S,M: Coordinador i adaptador Moodle NO acreditats al PHP SIF consultat.
```

## 6. Traçabilitat

[UC-124 original](../06-fitxes-funcionals/uc-124.md) · [UC-129 matrícula Moodle original](../06-fitxes-funcionals/uc-129.md) · [UC-72 baixa](uc-072-registrar-baixa-decisio-economica.md) · [UC-105 reassignació](uc-105-reassignar-repartir-pagament.md) · [UC-95 deute acadèmic original](../06-fitxes-funcionals/uc-095.md) · [LegacySyncService](../../sif/src/Service/LegacySyncService.php) · [LegacySyncRepository](../../sif/src/Repository/LegacySyncRepository.php) · [Esquema d'events](../../sif/database/migrations/2026_09_16_000005_add_operation_lifecycle_tables.sql) · [Traça individual de diners](00-revisio-moviments-inscripcions.md).


## 7. Traça real de la pantalla de consulta i descàrrega de certificats

**Punt d'entrada real:** [fitxa alumne i els diagrames AL-CERT actual/final](00-captures-auditoria-alumnes-consulta-modifica-2026-09-22.md#7-cerca-avançada-dades-personals-observacions-i-certificats--contrast-sense-captures-noves), [`alumnes-mostrar-alumne.js` L881–900 i L2327–2487](../../codi-drive/intranet-actual/js/alumnes-mostrar-alumne.js#L2327-L2487), `mostraModalConsultaCertificat.php` (handler citat històricament, no localitzat en aquesta ruta al checkout revalidat el 16/10) i `mostrarCertificat.php` (handler citat històricament, no localitzat en aquesta ruta al checkout revalidat el 16/10).

**ACTUAL verificat per lectura de codi:** una icona de certificat digital o de cursant obre el modal per `idInsc`; [`Intranet::modalConsultaCertificat_resultatCerca()` L9892–9938](../../codi-drive/intranet-actual/Intranet.php#L9892-L9938) construeix `INSCRIT` o variants `DIGITAL/PAPER/SOBRE`; [`generaCertificat()` L9955–10320](../../codi-drive/intranet-actual/Intranet.php#L9955-L10320) prepara HTML, consulta dades acadèmiques i, si es demana descarregar, renderitza PDF temporal i retorna un nom generat amb identificació de persona/curs. La vista/preview no acredita per si mateixa que la matrícula, superació, deute i pagador s'hagin reconciliat amb l'estat SIF; **el mètode llegat de renderització no constitueix el servei de conciliació UC-124**.

**FINAL proposat, sense imposar un bloqueig per impagament no acordat:** abans d'habilitar una modalitat de certificat, consultar inscripció, progrés/acreditació i la política acadèmica/econòmica **que estigui aprovada**; si manca decisió, marcar revisió pendent en lloc de deduir automàticament prohibició per una factura d'empresa impagada. Autoritzar consulta/descàrrega per objecte al servidor, servir PDF des de magatzem privat amb nom opac, registrar lliurament i no modificar factura, saldo ni cobrament per generar un certificat.

**Incidència separada de privacitat:** l'arbre públic del repositori inclou un volum notable d'arxius de certificat generat amb identificador personal al nom. No s'han obert arxius de tercers ni s'han reproduït identitats; [registre d'incidència documental](00-captures-auditoria-alumnes-consulta-modifica-2026-09-22.md#8-incidència-de-protecció-de-dades-detectada-al-repositori-sense-reproduir-cap-document). Retirar dades personals de la vista actual no neteja l'historial de Git ni les còpies publicades: cal revisar-ho pel canal intern corresponent. Aquesta incidència no prova que el servei de certificació de producció tingui el mateix contingut o les mateixes condicions d'accés que el repositori.

**Proves pendents:** UC124-C1 cursant vs superat; C2 certificat ja existent; C3 certificat amb grup/pagador diferent; C4 baixa i canvi de curs; C5 accés al `idInsc` d'una altra persona; C6 generació/descàrrega i neteja després d'error; C7 PDF sense identificadors al nom públic. Cap prova executada ni decisió de bloqueig acadèmic nova en aquest lot.



</details>
