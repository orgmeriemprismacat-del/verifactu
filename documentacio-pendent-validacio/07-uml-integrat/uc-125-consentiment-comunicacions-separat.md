# UC-125 · Gestionar el consentiment de comunicacions separat de la inscripció

<!-- graphics-pages-129:2026-10-16 -->
## Contrast gràfic i fronteres del canal · 16/10/2026

**Tall local:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** `DISSENY_PARCIAL`, parcial.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-125.md) · [Pàgines, permisos i fonts amb línies](../../documentacio/04-casos-us/UC-125/revisio-grafica-pagines-permisos-2026-10-16.md) · [Portada comuna](../../documentacio/04-casos-us/UC-125/README.md).

Capturar finalitat i estat de subscripció, processar baixa i preservar-la davant replay són requisits; la regla particular de tastet no acredita tots els canals ni permet reactivar mailing per reintent.

**Frontera funcional:** El consentiment transversal continua essent requisit. El handler de tastet actual respon 503 i no prova alta ni canvi de subscripció. La presentació InscripcioTastet no acredita un ledger de consentiment ni baixa preservada davant replay.

Les classes mostren signatures i dependències tipades, sense inventar relacions entre peces compartides. La seqüència conserva l’escenari FINAL existent amb avís de vigència; els passos pendents no es declaren implementats. L’activitat sintetitza el flux revisat; no és una traça d’execució.

### Classes · signatures locals

![UC-125 classes · contrast parcial](../../documentacio/04-casos-us/UC-125/uml/04-classes-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-125/uml/04-classes-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-125/uml/04-classes-contrast-grafic-2026-10-16.mmd).

### Seqüència · FINAL conservat

![UC-125 sequencia · contrast parcial](../../documentacio/04-casos-us/UC-125/uml/05-sequencia-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-125/uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-125/uml/05-sequencia-contrast-grafic-2026-10-16.mmd).

### Activitat · flux i límits

![UC-125 activitats · contrast parcial](../../documentacio/04-casos-us/UC-125/uml/06-activitats-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-125/uml/06-activitats-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-125/uml/06-activitats-contrast-grafic-2026-10-16.mmd).

### Cobertura dels sis tipus

| Tipus | Contrast d’aquest lot |
| --- | --- |
| Classes | Signatures i dependències tipades dels components citats, no model complet de domini. |
| Seqüència | Escenari FINAL conservat i delimitat, sense acreditació d’execució completa. |
| Activitats | Síntesi del flux i frontera de permisos; branques/pàgines completes pendents. |
| Casos d’ús | Objectiu/actors de l’antecedent conservats; rols efectius només on hi ha evidència a la matriu. |
| Estats | Estats anteriors continuen com a antecedent o FINAL; no se certifica que tots tinguin writer/transició executables. |
| Components | Fonts PHP/HTTP concretes a la matriu; una dependència no acredita un adaptador de canal complet. |

<!-- /graphics-pages-129 -->

<details>
<summary>Antecedent íntegre anterior al contrast gràfic: consultar-ne el tall i els pendents</summary>

<!-- detailed-flow-139:2026-10-16 -->
## Contrast detallat del flux · DESENVOLUPAT / FINAL

**Tall:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** DISSENY_PARCIAL.

Capturar finalitat i estat de subscripció, processar baixa i preservar-la davant replay són requisits; la regla particular de tastet no acredita tots els canals ni permet reactivar mailing per reintent.

**Correspondència amb la fitxa:** `UC125-FLOW-001`, `UC125-COMP-001`, `UC125-FISC-001`, `UC125-FIN-001`.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-125.md) · [Traça de canvis](../../documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

**Lectura de l’UML conservat:** contrast de flux textual i components acotat a les fonts citades. Les classes conceptuals, les fletxes i els apartats ACTUAL/FINAL antics continuen requerint revisió per acció; aquesta correspondència no valida íntegrament tots els diagrames.
<!-- /detailed-flow-139 -->

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-125.** La regla específica de mailing del tastet no s'extrapola a tota inscripció. El retry d'una mateixa petició no ha de reactivar una baixa posterior de comunicacions.
> [Contrast funcional i components al tall local](../../documentacio/04-casos-us/UC-125/revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

## Precisió UC-108 · 29/09/2026

UC-125 continua governant **estat de subscripció, baixa, supressió, cronologia i reactivació**. Però per al cas concret UC-108, la regla vigent és: **l'alta al tastet gratuït comporta alta obligatòria al mailing com a condició comercial, sense selector Sí/No; la persona es pot donar de baixa posteriorment**. Un retry de la mateixa request no pot reactivar una baixa. El cas tastet A → baixa → tastet B continua obert. Aquesta excepció funcional específica del UC-108 no s'ha d'extrapolar a altres vies de subscripció.


**Decisions confirmades el 25/09/2026:** (DEC-108-03m) es pot tornar a renovar si la persona ho demana, tot i que la usuària indica que això no passa habitualment; no s’ha establert un màxim numèric ni una renovació automàtica. (DEC-108-01a) la identificació per comprovar repetició del tastet és el **DNI**, conjuntament amb el tastet. (DEC-108-07) avisos de tastets i butlletí general pertanyen a **la mateixa subscripció**; no dissenyar dues subscripcions independents per aquests dos noms. Els avisos operatius d’accés/renovació continuen independents de l’opció comercial.

**Objectiu canònic:** alta, confirmació, denegació, canvi i retirada amb finalitat, canal, abast, versió del text, font, data i evidència. **Cap alta acadèmica, factura, compra o tastet gratuït acredita automàticament consentiment de comunicacions comercials.** Bloquejant de la fitxa original: finalitats, canals, textos/versionats, doble confirmació, caducitat i mecanismes de retirada.

## 1. Evidència del repositori i decisions pendents

**Contrast amb `main` (22/09/2026):** la [migració 000006](../../sif/database/migrations/2026_09_16_000006_add_cross_system_control_tables.sql#L5-L53) **sí defineix `communication_consent` i `communication_consent_event`**, amb subjecte/finalitat/canal/versió del text, estat i evidència hash de l'event. Per tant, és incorrecte mantenir la conclusió històrica que falta l'esquema. **SQL definit ≠ migració aplicada ≠ repositori/servei escrit ≠ consentiment vigent**: no s'ha acreditat en aquesta revisió un coordinador executable a `sif/src/Service` o un adaptador complet a la plataforma de mailing. Els camps `inscripcions.CORREU` i `factura.BILLING_EMAIL` són dades de contacte, no la prova de la decisió del titular.

UC-108 és una excepció específica: l'alta gratuïta comporta alta al mailing, amb baixa posterior; UC-120 tracta dades personals vigents i propagació, però canviar una adreça de correu **no equival** a donar d'alta de nou una finalitat de comunicació que s'havia denegat o retirat.

## 2. Fitxa funcional específica

| Element | Contracte |
| --- | --- |
| Actors | Persona titular, representant acreditat quan correspongui, operació de màrqueting/atenció autoritzada i adaptador de comunicacions. |
| Identitat | Subjecte canònic UC-126, `ID_INSC` i `UUID_OPERATION` només com a referències **d'origen** de la recollida, correu/canal verificat i prova que l'opció va correspondre a la persona. No reutilitzar `IDPAG` com a identitat del titular. |
| Decisió | La migració 000006 defineix **`PURPOSE_CODE`, `CHANNEL`, `SCOPE_CODE`, `NOTICE_VERSION`, `SOURCE_SYSTEM`, `CAPTURED_AT`, `STATUS`, `CURRENT_EVENT_UUID`** a `communication_consent`, i `ACTION`, `RESULT`, `EVIDENCE_HASH`, `ACTOR_TYPE/ID`, `CORRELATION_ID` i dates a `communication_consent_event`. El servei PHP i la verificació de l'estat al destí continuen pendents d'acreditar; no deduir consentiment confirmat de l'existència d'una fila. |
| Independència | El consentiment comercial es registra per finalitat/canal segons política acordada; una notificació operativa del curs o un document fiscal poden seguir un circuit diferent i **no s'han de tractar com a acceptació comercial**. |
| Consulta/retirada | L'opció vigent s'obté d'una cronologia d'events ordenats amb control d'identitat; retirada i denegació no esborren la prova de l'opció anterior, però impedeixen els futurs enviaments de la finalitat retirada quan la integració funcioni. |
| Economia i factura | `CHARGE`, `REFUND`, `payment_action_event` i dades de factura **no canvien** amb la decisió de mailing; cap canvi d'estat acadèmic ni fiscal derivat d'una retirada. |

### Flux objectiu i variants

1. El canal de compra, tastet o intranet mostra el text **concret versionat** i permet registrar per separat la decisió pertinent. No marcar l'opció comercial a partir del fet d'enviar el formulari o pagar.
2. Un gestor **pendent** valida identitat, finalitat i canal, registra event amb opció/instant/origen i crea o reusa la prova del mateix `REQUEST_ID` sense duplicar canvis.
3. Si la política exigeix doble confirmació, no marcar l'opció com a plenament confirmada fins a comprovar el pas de verificació. Per al formulari del tastet, **DEC-108-04b ja acorda alta directa amb Sí explícit i persistència satisfactòria, sense segon correu/enllaç de confirmació**. Per a les altres vies, necessitat, termini i mecanisme continuen pendents de la política específica; no generalitzar la regla del tastet.
4. Propagar decisió al sistema de comunicació per la mateixa clau de persona+finalitat+canal; només informar «sincronitzat» quan el destí l'ha confirmat. Si falla, deixar incidència/reintent idempotent.
5. En retirada, registrar nou event vinculat a l'anterior, revocar futurs enviaments de la finalitat/canal pertinents i comprovar que les cues pendents no tornen a marcar el contacte com a actiu per una sincronització antiga.
6. Si la persona canvia email o es detecta duplicat de subjecte, UC-126 resol titularitat abans d'unificar historials; no traslladar un consentiment antic a una persona diferent per coincidència de correu.
7. L'alta acadèmica, factura i document fiscal continuen intactes encara que la persona no autoritzi comunicacions comercials.

| Prova pendent | Resultat a exigir |
| --- | --- |
| Alta a tastet amb opció `NO` | Accés acadèmic possible segons regla de curs; cap subscripció comercial implícita. |
| Compra amb email compartit de dues persones | No atribuir a totes dues l'elecció feta per una. |
| Doble clic i reintent després d'error | Un sol event lògic per petició equivalent i estat de propagació coherent. |
| Retirada mentre hi ha enviament pendent | No reactivar finalitat per una resposta tardana; guardar resultats reals per destinació. |
| Canvi d'email | Conservar autoria i àmbit del consentiment amb subjecte acreditat, no amb string d'email com a única clau. |

**Pendents de tancament:** política de finalitats/canals/abast i textos, identificador canònic, consentiment representat i proves, custòdia/retenció, servei i repositori d'events, connector de comunicacions i proves de concurrència/privacitat.

### 2.1. Punts d'entrada de mailing documentats i límit de la confirmació

**Circuit contrastat amb els scripts reals de `main` (22/09/2026).** [`web-actual/ajax/mailing.php`](../../codi-drive/web-actual/ajax/mailing.php#L5-L24) consulta `mailing` i mostra Sí/No si l'email no hi consta; [`mailingNou.php`](../../codi-drive/web-actual/ajax/mailingNou.php#L9-L57) desa una sol·licitud a `subscriptors` i envia un missatge amb enllaç de confirmació; [`inscripcio_mailing.php`](../../codi-drive/web-actual/ajax/inscripcio_mailing.php#L5-L39) torna a consultar el correu i ofereix Sí/No. Els tres scripts **sí són presents a main**. Ni la consulta per email ni l'enviament d'un link acrediten per si sols la confirmació efectiva, la versió del text, finalitat, subjecte, retirada o cronologia consolidada; cal comprovar també el destí real de confirmació i el codi desplegat. El tastet [UC-108](uc-108-tastet-repte-gratuit.md) fixa `mailingBD=1` i incorpora el correu si no existia. **En UC-108 aquesta alta és funcionalment obligatòria segons DEC-108-04**, però el mecanisme actual continua incomplet perquè no acredita idempotència, baixa/supressió, historial ni política de reentrada després d'una baixa.

**Alta de curs, tastet i avisos necessaris.** UC-108 permet accés a un tastet gratuït amb opció de mailing negativa; UC-109 identifica una inscripció subvencionada amb finançador, que tampoc implica alta comercial. Un avís de pagament, inici de curs, anul·lació d'edició o disponibilitat del document fiscal és una **comunicació operativa vinculada a un fet**, no una alta de mailing comercial. La notificació UC-43/49/58 ha de verificar destinatari i finalitat al seu propi circuit; l'opció de màrqueting no ha d'impedir per si sola una comunicació operativa que correspongui, ni autoritzar anuncis a partir de l'enviament d'una factura.

**Identitat i canvis de contacte.** `inscripcions.CORREU`, `entitats_resp.CORREU` i `factura.BILLING_EMAIL` poden ser iguals o diferents per a participant, gestor i receptor fiscal. La subscripció s'ha de vincular a **subjecte i abast acreditats**, no al primer registre retornat per l'email ni a `IDPAG` compartit. Si es modifica el correu operatiu UC-120 o el responsable d'empresa UC-41, no recuperar automàticament una opció comercial retirada, no enviar un missatge promocional a un tercer per heretar l'email i no traspassar permís de consulta del PDF.

**Prova de la retirada i cues antigues.** `notification_outbox` registra propostes de lliurament però **no substitueix un ledger de decisions de consentiment**. Una retirada efectiva ha d'impedir que una campanya pendent es lliuri per un snapshot antic; si un correu s'havia enviat realment abans, conservar l'event d'enviament en l'auditoria sense afirmar que s'ha pogut recuperar aquell missatge. La regla de consentiment, text i canal vigents s'ha de comprovar abans del transport quan correspon. Les finalitats, textos i model d'events exactes continuen **pendents d'aprovació i implementació**; no donar per feta una cancel·lació externa només per escriure una fila local.

### 2.2. Proves complementàries dels canals documentats (no executades)

| ID | Escenari | Resultat exigible |
| --- | --- | --- |
| CM-125-01 | `mailingNou.php` desa una sol·licitud a `subscriptors` i envia l’enllaç, però no consta confirmació | Sol·licitud identificada; no declarar subscripció confirmada per haver enviat un correu. `inscripcio_mailing.php` consulta l’opció; aquesta prova no aplica a l’alta directa del tastet DEC-108-04b. |
| CM-125-01a | Formulari del tastet amb Sí explícit; persistència comercial correcta o fallida | Alta directa sense segon correu només si la persistència té èxit; si falla, informar del resultat comercial sense anul·lar la petició acadèmica. Vegeu TG-108-02a. |
| CM-125-02 | Inscripció a tastet gratuït amb opció comercial negativa | Alta/accés acadèmic segons regla, cap subscripció promocional implícita. |
| CM-125-03 | `CORREU` coincideix per alumne i gestor d'una entitat | Dos subjectes/abasts; no compartir automàticament decisió ni accés documental. |
| CM-125-04 | Retirada amb campanya comercial ja pendent a l'outbox | Revalidar l'opció vigent i impedir l'enviament pendent d'aquella finalitat. |
| CM-125-05 | Canvi de correu després d'una retirada | Conservació de la decisió per subjecte/abast; no reactivació per l'email nou. |
| CM-125-06 | Enviar factura o avís operatiu a persona no subscrita | Validar destinatari i finalitat operativa sense crear una subscripció comercial. |

## 3. UML de casos d'ús

```plantuml
@startuml
left to right direction
actor "Titular" as A
actor "Gestió autoritzada" as G
actor "Plataforma de comunicacions" as M
rectangle "Consentiment independent del SIF" {
 usecase "UC-125\nGestionar consentiment" as Main
 usecase "Registrar text, finalitat i opció" as Record
 usecase "Confirmar si política ho exigeix" as Verify
 usecase "Retirar i aturar futurs enviaments" as Withdraw
 usecase "Propagar estat per canal" as Sync
}
A --> Main
G --> Main
M --> Sync
Main ..> Record : <<include>>
Verify ..> Main : <<extend>> (confirmació requerida)
Withdraw ..> Main : <<extend>> (retirada)
Main ..> Sync : <<include>> (decisió registrada)
@enduml
```

### Vista Mermaid del cas d’ús

```mermaid
flowchart LR
  a_0["Titular"]
  a_1["Gestió autoritzada"]
  a_2["Plataforma de comunicacions"]
  subgraph SIF_BOUNDARY["Consentiment independent del SIF"]
    u_0(["UC-125<br/>Gestionar consentiment"])
    u_1(["Registrar text, finalitat i opció"])
    u_2(["Confirmar si política ho exigeix"])
    u_3(["Retirar i aturar futurs enviaments"])
    u_4(["Propagar estat per canal"])
  end
  a_0 --> u_0
  a_1 --> u_0
  a_2 --> u_4
  u_0 -.->|include| u_1
  u_2 -.-> u_0
  u_3 -.-> u_0
  u_0 -.->|include| u_4
```

## 4. UML de classes — contracte pendent, no facturació

```mermaid
classDiagram
class CommunicationConsentService {
 <<DISSENY: no acreditat>>
 +recordChoice(subject,purpose,channel,choice,textVersion) result
 +withdraw(subject,purpose,channel,requestId) result
}
class ConsentEventRepository {
 <<DISSENY: migració 000006 definida; repositori PHP no acreditat>>
 +append(db,event) uuid
 +currentState(db,subject,purpose,channel) state
}
class CommunicationPlatformGateway {
 <<DISSENY: connector no acreditat>>
 +applyChoice(subject,purpose,channel,state) result
}
class CanonicalIdentityResolver {
 <<DISSENY: UC-126 pendent>>
 +resolve(externalIds) subject
}
CommunicationConsentService --> ConsentEventRepository : cronologia
CommunicationConsentService --> CommunicationPlatformGateway : estat sincronitzat
CommunicationConsentService --> CanonicalIdentityResolver : titular
```

## 5. UML de seqüència — inscripció amb negativa i retirada posterior (DISSENY)

```mermaid
sequenceDiagram
autonumber
actor A as Participant
participant UI as Checkout/tastet
participant C as CommunicationConsentService [DISSENY]
participant R as ConsentEventRepository [DISSENY]
participant M as CommunicationPlatformGateway [DISSENY]
participant Acad as Alta acadèmica independent
A->>UI: Inscriure'm i indicar NO a mailing
UI->>Acad: Processar alta acadèmica segons UC-108/106
UI->>C: recordChoice(subject,purpose,channel,NO,textVersion)
C->>R: append(NO,origen,instant,versió)
C->>M: applyChoice(NO) al canal
M-->>C: Resultat o incidència de propagació
C-->>A: Opció enregistrada, independent de matrícula/factura
opt Persona havia consentit una altra finalitat i ara la retira
 A->>C: withdraw(subject,finalitat,canal,requestId)
 C->>R: append(WITHDRAWN,referència a decisió anterior)
 C->>M: Desactivar futurs enviaments d'aquella finalitat
end
Note over C,M: No hi ha connector ni model d'events acreditats al PHP SIF consultat.
```

## 6. Traçabilitat

[UC-125 original](../06-fitxes-funcionals/uc-125.md) · [UC-108 tastet gratuït](uc-108-tastet-repte-gratuit.md) · [UC-120 canvi de contacte](uc-120-canvi-dades-personals-propagacio.md) · [UC-126 conflicte d'identitat original](../06-fitxes-funcionals/uc-126.md) · [UC-49 enviament documental original](../06-fitxes-funcionals/uc-049.md) · [Esquema de cicle comercial](../../sif/database/migrations/2026_09_16_000005_add_operation_lifecycle_tables.sql).

**Límit de revisió:** SQL 000006 i scripts llegats disponibles al GitHub `main`, però sense prova en BD, consentiment real de les persones, confirmació externa o desplegament. [Auditoria lot 01](00-auditoria-casos-pendents-lot-01-2026-09-22.md).

## 7. Edició de INSC_MAILING des de la intranet — traça del control operatiu

**Punt d'entrada real identificat:** la pantalla [`Alumnes / Consulta - Modifica`](00-captures-auditoria-alumnes-consulta-modifica-2026-09-22.md#9-edició-del-modal-dinscripció-i-notificació-de-pagament--contrast-de-codi) mostra el camp `INSC MAILING` en el modal d'informació, i [JS `alumnes-mostrar-alumne.js` L1096–1165](../../codi-drive/intranet-actual/js/alumnes-mostrar-alumne.js#L1096-L1165) permet editar-lo juntament amb contacte, estat acadèmic i certificat. El [wrapper de desament](../../codi-drive/intranet-actual/ajax/alumnes/guardarDadesPersonals_ConsultaInformacio.php) el rep com `mailing` per GET i [`Intranet::guardarDadesPersonals_modalsresultatCerca()` L7473–7510](../../codi-drive/intranet-actual/Intranet.php#L7473-L7510) actualitza directament el camp de `inscripcions`, sense registrar al mateix mètode origen, propòsit, text acceptat, data de prova, revocació o confirmació per canal. **No afirmar que el valor llegat és una acceptació comercial acreditada**, ni que el fet d'editar-lo executa una revocació/alta a totes les plataformes de mailing.

**Flux FINAL:** un canvi de consentiment necessita una acció diferenciada de l'edició ordinària del perfil, subjecte i finalitat definits, prova d'acceptació o retirada, event immutable a `communication_consent_event` quan el servei existeixi, propagació amb resultat per plataforma i controls contra duplicats i ús d'un correu compartit. La mera alteració de `INSC_MAILING` no ha de reescriure historial ni activar enviaments si no hi ha evidència vàlida. **T-125-INTRA-01:** marcar manualment mailing sense prova comercial no fa subscripció externa; **T-125-INTRA-02:** revocar amb una altra inscripció/identitat homònima no altera consentiments d'altri; **T-125-INTRA-03:** fallada de propagació queda pendent i reintentable. Tests no executats; els scripts de mailing i les taules SQL existents no demostren que aquesta edició de la intranet ja hi estigui integrada.

## 8. Dues accions diferents a la fitxa de l'alumne: mailing i avís operatiu de pagament

[Matriu exhaustiva de la pantalla, AL-12 i AL-15](01-tancament-documental-pantalla-alumnes-consulta-modifica-2026-09-23.md) documenta dues operacions que **no es poden equiparar**. L'edició ordinària de la inscripció envia `mailing` per GET a [`guardarDadesPersonals_ConsultaInformacio.php`](../../codi-drive/intranet-actual/ajax/alumnes/guardarDadesPersonals_ConsultaInformacio.php), que escriu `INSC_MAILING` amb altres camps acadèmics i personals; el mètode no registra una prova separada de consentiment comercial en aquesta acció. «Desar i enviar» dades de pagament és, en canvi, una **comunicació operativa de fraccionament/recordatori**: [`guardarEnviarDadesPagament_ConsultaInformacio.php`](../../codi-drive/intranet-actual/ajax/alumnes/guardarEnviarDadesPagament_ConsultaInformacio.php) escriu primer el resum de pagament i intenta enviar després un missatge a alumne/còpia interna. **Ni canviar el flag llegat acredita alta publicitària, ni l'avís de pagament és prova d'acceptació comercial**. Flux final: consentiment, retirada, propòsit i persona per UC-125; comunicacions operatives per cas de pagament independent, amb estat d'enviament i resultat separats de l'UPDATE. T-125-INTRA-04: editar dada administrativa amb `mailing=1` sense evidència no genera subscripció; T-125-INTRA-05: «desar i enviar» recordatori no afegeix contacte a cap llista comercial; proves no executades.


### Contrast de les respostes amb el codi disponible — 25/09/2026

**Contrast amb codi abans de preguntar:** `web-actual/ajax/buscarSiHaRealitzatElTastet.php:20` consulta `CURS=? AND DNI=? AND INSC_CURS=1`; acredita el criteri DNI+tastet, però no una consulta del venciment real al campus. `web-actual/ajax/enviarInscripcioTastet.php:213,255–269` força mailing a 1 i consulta/insereix `mailing`: la persistència llegida no respecta encara l’opció No acordada. `Tastets.php:200–239` i `js1619773569/mostrarTastets.min.js:238–259` conserven textos i controls de xerrades/dues opcions: són una discrepància de la còpia, no motiu per tornar a preguntar si el negoci vol dues subscripcions. La decisió 07 és única; resta adequar el codi i comprovar els consumidors reals.

La resta de l’autenticació i l’accés segur a la confirmació no es dedueix només de conèixer el DNI. No s’ha accedit al campus ni s’han enviat correus.


</details>
