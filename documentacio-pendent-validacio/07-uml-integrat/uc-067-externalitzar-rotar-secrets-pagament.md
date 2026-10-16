# UC-67 · Externalitzar i rotar els secrets de pagament

<!-- graphics-pages-129:2026-10-16 -->
## Contrast gràfic i fronteres del canal · 16/10/2026

**Tall local:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** `CODI_PARCIAL`, parcial.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-067.md) · [Pàgines, permisos i fonts amb línies](../../documentacio/04-casos-us/UC-067/revisio-grafica-pagines-permisos-2026-10-16.md) · [Portada comuna](../../documentacio/04-casos-us/UC-067/README.md).

El verificador Redsys descodifica i comprova signatura amb configuració; provisió i rotació de secret requereixen contracte de claus, notificacions en trànsit i permisos de hosting no acreditats per aquesta classe.

**Frontera funcional:** Hi ha 1 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

Les classes mostren signatures i dependències tipades, sense inventar relacions entre peces compartides. La seqüència condensa el contracte del fragment citat, sense representar tots els missatges interns ni connectar automàticament totes les pàgines. L’activitat sintetitza el flux revisat; no és una traça d’execució.

### Classes · signatures locals

![UC-067 classes · contrast parcial](../../documentacio/04-casos-us/UC-067/uml/04-classes-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-067/uml/04-classes-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-067/uml/04-classes-contrast-grafic-2026-10-16.mmd).

### Seqüència · contracte parcial

![UC-067 sequencia · contrast parcial](../../documentacio/04-casos-us/UC-067/uml/05-sequencia-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-067/uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-067/uml/05-sequencia-contrast-grafic-2026-10-16.mmd).

### Activitat · flux i límits

![UC-067 activitats · contrast parcial](../../documentacio/04-casos-us/UC-067/uml/06-activitats-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-067/uml/06-activitats-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-067/uml/06-activitats-contrast-grafic-2026-10-16.mmd).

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

El verificador Redsys descodifica i comprova signatura amb configuració; provisió i rotació de secret requereixen contracte de claus, notificacions en trànsit i permisos de hosting no acreditats per aquesta classe.

**Correspondència amb la fitxa:** `UC67-FLOW-001`, `UC67-COMP-001`, `UC67-FISC-001`, `UC67-FIN-001`.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-067.md) · [Traça de canvis](../../documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

**Lectura de l’UML conservat:** contrast de flux textual i components acotat a les fonts citades. Les classes conceptuals, les fletxes i els apartats ACTUAL/FINAL antics continuen requerint revisió per acció; aquesta correspondència no valida íntegrament tots els diagrames.
<!-- /detailed-flow-139 -->

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-067.** Carregar secrets de l'entorn i verificar signatura no acredita rotació segura al hosting. Cal conservar una política de claus compatible amb notificacions en trànsit.
> [Contrast funcional i components al tall local](../../documentacio/04-casos-us/UC-067/revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Objectiu original:** cap clau Redsys ni credencial al codi/webroot; secret protegit i rotació provada. **Estat [PENDENT/BLOQUEJANT] del cicle complet.** La configuració existent llegeix el secret des de l'entorn, però no prova que el desplegament real el guardi amb permisos adequats ni que es pugui rotar sense rebutjar callbacks vàlids.

## Evidència revisada

`sif/config/sif.php` obté `SIF_REDSYS_MERCHANT_KEY` amb `getenv()`, així com DSN/usuaris/passwords de BD i ruta/password del P12 AEAT. `sif/public/api/redsys/callback.php` construeix `RedsysSignatureValidator` amb la clau carregada i comprova la signatura **abans** de lliurar el callback a `RedsysCallbackService`; aquest últim consulta la intenció `DS_ORDER`, valida import/divisa/terminal i crea notificació/job idempotents. `RedsysSignatureValidator` utilitza la **clau que rep al constructor**: no s'ha acreditat en aquesta classe un `key_id`, una finestra de coexistència de claus ni un circuit de rotació. Cap secret real s'ha llegit o exposat en aquesta fitxa.

## Contracte operatiu de rotació

| Fase | Regla |
| --- | --- |
| Inventariar | Identificar secret Redsys del comerç/terminal i entorn, usuaris/passwords SIF i llegat, certificat AEAT i clients/workers que depenen de cadascun. Una clau de preproducció **no** autoritza operacions de producció. |
| Custodiar | Referència opaca en magatzem/variable d'entorn protegit, fitxers fora de webroot, permisos mínims i registre de qui pot llegir-la. No guardar valor a Git, `sif_audit_event`, traça d'error, screenshot, payload de callback o PR. |
| Preparar Redsys | Coordinar versió de clau i data efectiva amb el proveïdor; establir política **aprovada** per validar notificacions d'intencions creades abans del canvi. No afegir «acceptar qualsevol de les dues claus» indefinidament ni suposar que el validador PHP actual ja ho fa. |
| Activar | Canviar referència/configuració als punts d'entrada i workers afectats, verificar handshake/signatura de prova, mantenir `DS_ORDER` i `UUID_INTENT` originals. No reemetre factura ni crear `CHARGE` perquè ha canviat la clau. |
| Tancar finestra | Revocar credencial antiga quan no queda trànsit legítim pendent, auditar el canvi per hash/fingerprint i actor **sense valor secret**, provar rollback segur davant error de signatura i actualitzar UC-38/39. |
| Error de callback | Una signatura invàlida **no es converteix en ingrés confirmat** ni s'accepta sense comprovació per «no perdre el pagament». Si hi ha cobrament bancari real però notificació rebutjada durant la rotació, obrir conciliació UC-82. |

### Flux objectiu

1. Gestió tècnica prepara inventari de secrets, entorns, clients i notificacions/ordres TPV en vol; registrar versió i fingerprint no reversible, actor i pla de tall.
2. Provisionar secret nou en magatzem protegit, assegurar que `config/sif.php` i el callback el llegeixen segons entorn i desplegament actual; verificar permisos i que cap error mostra la clau.
3. Validar notificacions de proves i definit política explícita de coexistència o tall per ordres antigues; **l'actual `RedsysSignatureValidator` no implementa per si sol selecció de claus per ordre**.
4. Coordinar activació dels productors de pagament i receptors de callbacks, monitorar errors/duplicats; en incertesa, recuperar l'estat real de Redsys/banc abans de crear cap moviment.
5. Registrar prova d'activació, revocar clau anterior i comprovar que retries de callbacks ja validats es processen amb la mateixa notificació/job; la rotació no canvia la cadena fiscal.

**Proves:** clau absent/incorrecta, secret exposat per log, callback d'ordre antiga després de rotació, dues instàncies amb claus distintes, replay, `DS_ORDER` conegut però import no coincident, timeout bancari amb resposta signada rebutjada, rollback sense doble `CHARGE`.

### 1.1. Rotació de Redsys amb ordres ja iniciades i callbacks en vol

**El fitxer PHP disposa d'una sola clau en la verificació.** `sif/public/api/redsys/callback.php` instancia `RedsysSignatureValidator` amb la clau carregada de `SIF_REDSYS_MERCHANT_KEY`; el constructor de `RedsysSignatureValidator` rep **un únic `merchantKey`**, deriva la signatura a partir de `Ds_Order` i compara valors amb `hash_equals()`. El `payload_hash` de la notificació és el hash dels `MerchantParameters`, **no** un identificador de versió de secret. El codi inspeccionat no consulta `redsys_payment_intent` per triar la clau abans de validar ni registra un `KEY_ID` associat a la transacció. Substituir la variable d'entorn mentre hi ha operacions pendents pot afectar callbacks d'ordres creades anteriorment, però **no es pot afirmar** sense contrastar amb el proveïdor quina clau signarà cada notificació.

**Inventari de l'activació que cal preparar.** Abans de rotar, obtenir per **comerç/terminal/entorn** la clau efectiva dels processos reals, la configuració acordada amb Redsys, els `DS_ORDER` pendents i les notificacions `VALIDATED/QUEUED/PROCESSING`. Les notificacions **ja verificades i persistides** han de poder completar el worker amb la seva evidència original sense tornar a inventar un cobrament; les peticions HTTP noves amb signatura desconeguda no es poden donar per pagades només per trobar un `DS_ORDER` local. La coexistència temporal de versions és **contracte i implementació pendents**, no una opció implícita del constructor PHP.

**Error de signatura després del tall: canal d'incidència, no bypass.** Si la nova clau rebutja un callback que el banc afirma haver tramitat, registrar l'intent i la causa sense valors secrets, comprovar l'ordre i els diners a una font independent i derivar a UC-82/81. No desactivar `hash_equals`, substituir la signatura pel valor esperat, aceptar sense verificar el `MerchantParameters` original ni generar una factura per compensar la fallada. Si l'ingrés existeix i es reconcilia, conservar `DS_ORDER`, `UUID_PAYMENT` i factura prèvia quan n'hi ha; el reintent de notificació ha d'evitar duplicar l'efecte.

**Secret actiu en diferents processos.** La verificació del callback i els productors del formulari TPV poden executar-se amb configuració/cache diferents durant un desplegament parcial. L'evidència de rotació ha d'indicar **instant i versió efectiva per procés**, env/terminal, prova de callback de l'entorn correcte i criteri de retirada de la clau antiga; el valor de la clau queda **fora** de Git, observabilitat i del manifest d'evidències. Una prova de preproducció no garanteix que el servidor productiu llegeixi la mateixa referència ni que el callback de producció estigui habilitat.

### 1.2. Proves d'ordres en vol durant la rotació (no executades)

| ID | Escenari | Resultat exigible |
| --- | --- | --- |
| CL-67-01 | `DS_ORDER` pendent és anterior al canvi, callback arriba després | Signatura verificada segons política de versions comprovada; si falla, conciliació externa sense bypass. |
| CL-67-02 | Notificació validada/en cua abans de rotar, worker l'executa després | Mateixa evidència `DS_ORDER` i idempotència; cap segon CHARGE per canvi de clau. |
| CL-67-03 | Dos processos callback serveixen claus diferents per desplegament parcial | Divergència d'entorn/versió visible, alertada i resolta sense acceptació de signatura falsa. |
| CL-67-04 | Callback amb `DS_ORDER` coneguda i signatura invàlida | No acceptar ingrés pel sol identificador; incident i consulta bancària quan pertoqui. |
| CL-67-05 | Secret accidentalment inclòs en evidència/log d'activació | Redacció i resposta d'exposició; cap còpia del valor en auditoria o PDF. |
| CL-67-06 | Proves del nou secret només a preproducció | Producció manté estat no verificat fins a prova pròpia de runtime/canal. |

## UML de casos d'ús

```plantuml
@startuml
left to right direction
actor "Responsable seguretat" as S
actor "Operador TPV" as T
rectangle "SIF · rotació secrets" {
 usecase "UC-67\nExternalitzar i rotar secrets" as Main
 usecase "Inventariar clients, entorns i claus" as Inv
 usecase "Provisionar clau nova sense exposar-la" as Store
 usecase "Validar callbacks durant el canvi" as Check
 usecase "Revocar clau antiga i auditar resultat" as Revoke
}
S --> Main
T --> Check
Main ..> Inv : <<include>>
Main ..> Store : <<include>>
Main ..> Check : <<include>>
Main ..> Revoke : <<include>>
@enduml
```

### Vista de casos d’ús per a GitHub (Mermaid)

```mermaid
flowchart LR
  actor_0["Responsable seguretat"]
  actor_1["Operador TPV"]
  subgraph SIF_BOX["SIF · rotació secrets"]
    uc_0(["UC-67<br/>Externalitzar i rotar secrets"])
    uc_1(["Inventariar clients, entorns i claus"])
    uc_2(["Provisionar clau nova sense exposar-la"])
    uc_3(["Validar callbacks durant el canvi"])
    uc_4(["Revocar clau antiga i auditar resultat"])
  end
  actor_0 --> uc_0
  actor_1 --> uc_3
  uc_0 -.->|include| uc_1
  uc_0 -.->|include| uc_2
  uc_0 -.->|include| uc_3
  uc_0 -.->|include| uc_4
```

## UML de classes

```mermaid
classDiagram
class PaymentSecretRotationService {
 <<DISSENY: no acreditat>>
 +prepare(environment,scope) plan
 +activateApproved(plan) result
 +revokePrevious(plan) result
}
class ProtectedSecretProvider {
 <<DISSENY: desplegament real no acreditat>>
 +resolve(reference,environment) secret
}
class RedsysSignatureValidator {
 <<PHP existent: una clau al constructor>>
 +decodeAndVerify(request,context) array
}
class RedsysCallbackService {
 <<PHP existent: valida intenció després de signatura>>
 +receiveCallback(db,payload,signatureValid) array
}
PaymentSecretRotationService --> ProtectedSecretProvider : referència de clau
PaymentSecretRotationService ..> RedsysSignatureValidator : prova de versió per ordre pendent
RedsysSignatureValidator ..> RedsysCallbackService : dades verificades
```

## UML de seqüència — callback antic després de rotació (DISSENY/PARCIAL)

```mermaid
sequenceDiagram
actor S as Responsable seguretat
participant R as PaymentSecretRotationService [DISSENY]
participant K as ProtectedSecretProvider [DISSENY]
participant V as RedsysSignatureValidator [PHP]
participant C as RedsysCallbackService [PHP]
participant B as Conciliació banc/Redsys [pendent]
S->>R: Proposar clau nova per comerç/entorn
R->>K: Provisionar referència nova amb permisos
R->>R: Validar política aprovada per ordres anteriors
S->>R: Activar canvi coordinat
R->>V: Carregar clau aplicable al callback [selecció pendent]
alt La signatura de callback antic no es pot verificar
 V-->>R: Rebuig sense CHARGE
 R->>B: Cercar cobrament real i obrir incidència si escau
else Signatura vàlida i intenció coherent
 V->>C: receiveCallback(payload,signatureValid=true)
 C-->>R: Notificació/job original o reutilitzat
end
R->>K: Revocar secret antic segons finestra verificada
Note over R,V: El validador PHP actual no tria versions de clau per DS_ORDER.
```

## Traçabilitat

[UC-67 original](../06-fitxes-funcionals/uc-067.md) · [UC-38 config/certificat](uc-038-configurar-sif-certificat.md) · [UC-77 AEAT](uc-077-operar-enviament-aeat-retry-dead-letter.md) · [UC-82 conciliació](uc-082-reconciliar-sif-bd-llegada.md) · [config/sif.php](../../sif/config/sif.php) · [RedsysSignatureValidator](../../sif/src/Service/RedsysSignatureValidator.php) · [Callback web](../../sif/public/api/redsys/callback.php) · [RedsysCallbackService](../../sif/src/Service/RedsysCallbackService.php).


</details>
