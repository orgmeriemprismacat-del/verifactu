# UC-91 · Aplicar un descompte de grup per trams

**Objectiu original:** deixar congelats tram aplicat, nombre de participants, preu unitari i **descompte de cada línia**. **Estat [PARCIAL — TRAM INICIAL IMPLEMENTAT A PR #210].** L'emissió/cobrament inicial de grup ja reconstrueix i congela la regla històrica; continua pendent la política de repricing quan la composició canvia després d'haver creat una intenció o factura.

## Evidència PHP: què fa realment

`GroupPaymentGate` i `LegacyGroupSnapshotRepository` reconstrueixen el tram abans del constructor fiscal. Exigeixen una sola edició/`ID_PREU`, recuperen `preu.IMPORT` i una única fila compatible de `descomptes_grup` a la finestra històrica `DATA_INSC`, validen el nombre de participants i exigeixen que cada `A_PAGAR` coincideixi amb el preu unitari congelat. El snapshot conserva `IMPORT_BASE`, `DESC_IMPORT`, `TOTAL`, tram, vigències i `rule_hash`. `LegacyGroupInvoicePayloadBuilder::lineAmounts()` comprova també en cèntims `base - discount = total`.

`InvoiceRepository::insertLines()` sí que guarda `DESC_ORIGEN/MODE/PCT/IMPORT/TEXT_VISIBLE/MOTIU_INTERN`; `fact_rels` relaciona els participants amb la factura però **no conserva euros cobrats per `ID_INSC`**. Els camps de factura no es recalculen quan algú es dona de baixa després d'emetre: cal classificar l'impacte real.

## Casos de decisió específics

| Fet | Regla de tram i diner |
| --- | --- |
| Alta abans de pagar amb nombre de persones provisional | Comprovar política versionada, membres realment acceptats, curs/edició i venciment de l'oferta; congelar `n`, tram, base i preu net **de cada `ID_INSC`** abans de generar `DS_ORDER`. |
| Tram creuat per incorporar una nova persona | Si cap factura s'ha emès ni s'ha creat intenció, regenerar l'oferta completa amb nova acceptació; amb una intenció TPV ja existent, nova versió i ordre, no canviar el snapshot de `DS_ORDER` original. |
| Grup facturat/cobrat i participant que es dona de baixa | Conservar `UUID_FACTURA`, `UUID_PAYMENT` i descomptes originals; determinar si la política acordada exigeix recalcular els restants. Si canvia el deute real, UC-74/90/105 decideixen documents i moviments **per persona**, no una edició global silenciosa. |
| Responsable paga una factura per quatre inscrits | Una sola entrada externa `CHARGE` i quatre preus nets de línia **no impliquen quatre cobraments independents**. El ledger individual implementat atribueix import real sense multiplicar diners. |
| Participació compartida i percentatges | Regles d'elegibilitat, arrodoniment, incompatibilitat amb altres descomptes i descomptes sobre fraccions són **pendents**; no deduir un tram oficial de `DESC_IMPORT` que el PHP ha llegit del llegat. |

### Flux objectiu

1. Reunir llista d'inscrits del mateix grup/edició, responsable/pagador, `IDPAG`, preus base i descomptes ja aprovats; eliminar només duplicitats acreditades, no alumnes legítims amb correu compartit.
2. Consultar la **taula de trams històrica** mitjançant el gate/repositori implementats, determinar membres elegibles i fixar import net per participant amb cèntims, causa i traça de la regla. Comprovar que `base - descompte = total` per cada línia i que la suma quadra.
3. Congelar snapshot de grup, tram, membres i preus abans d'intenció Redsys i emissió. Si cambia un participant mentre l'oferta és oberta, crear una nova versió i revalidar l'acceptació; no assignar el mateix `DS_ORDER` a import diferent.
4. El builder existent pot construir línies amb els imports **ja validats externament** i `InvoiceService` emetre una factura del responsable. L'assignació real del pagament i l'estat acadèmic dels participants continuen separats.
5. Una modificació posterior a l'emissió es tramita per UC-74/90 amb import per persona i pagador legítim, sense alterar els descomptes històrics ni crear `REFUND` si no hi ha sortida bancària.

**Proves:** canvi de 3 a 4 participants abans/després d'intenció, `IMPORT_BASE=100, DESC_IMPORT=20, TOTAL=90` (**el builder actual la rebutja**), descompte negatiu, dos trams simultanis, fraccions, baixa postemissió i empresa pagadora.

### Comprovar el tram contra el grup llegat abans del constructor fiscal

**Fonts de preu que no s'han de confondre.** La revisió de «Passar pagaments» identifica `TIPUS_INSC='G'`, `IDPAG`, `respGrups` i `descomptes_grup` com a origen del **preu per participant**. `LegacyGroupSnapshotRepository::findGroupInscriptionsByIdpag()` recupera inscripcions per `IDPAG` amb `DATA_INSC`; després resol `ID_PREU`, `preu` i `descomptes_grup`, exigeix un únic tram històric compatible amb el nombre de membres i enriqueix les línies abans del builder. El recompte d'`items` és dada de la composició, no una validació de la política de tarifes. Quan `A_PAGAR` ha variat després de fraccions o ajustos, no es pot considerar l'import de l'oferta original sense prova separada.

**Invariant aritmètica implementada.** Una fila `IMPORT_BASE=100.00`, `DESC_IMPORT=20.00`, `TOTAL=90.00` es rebutja abans d'emetre. El gate/repositori congela els imports en cèntims i `GroupIntentSnapshotValidator` comprova també suma de línies, `EXPECTED_AMOUNT`, `ID_PREU`, recompte i hash de la regla. Els imports de l'exemple són dades de prova, no una tarifa real.

**Canvi de membres segons fase.** Abans de crear `DS_ORDER`, afegir un membre pot modificar el preu **de tots** els participants del tram; cal confirmar de nou la composició completa i el receptor. Si `DS_ORDER` ja existeix, no substituir `SNAPSHOT_JSON` ni `EXPECTED_AMOUNT`; tractar la nova oferta amb una altra ordre si pertoca (UC-112/118/121). Si ja hi ha factura prèvia d'empresa o cobrament real, conservar `UUID_FACTURA/UUID_PAYMENT` i classificar la variació per línia i participant (UC-16a/16b/74/105), **sense** recalcular automàticament la factura antiga amb el tram actual.

### Proves del càlcul i del canvi de tram (no executades)

| ID | Escenari | Resultat exigible |
| --- | --- | --- |
| TR-91-01 | Base 100, descompte 20 i total 90 en una línia de prova | Detectar desquadrament de 10 abans d'emetre; cobert per invariant del builder/validator. |
| TR-91-02 | Quatre membres, `A_PAGAR` d'un d'ells reduït per fracció | Congelar el preu de prestació segons font comercial, no el deute restant. |
| TR-91-03 | Nou membre modifica el tram amb intenció TPV existent | Nova proposta per a totes les línies afectades; `DS_ORDER` original immutable. |
| TR-91-04 | Grup facturat a empresa i un participant es dona de baixa | Quantificar efecte individual i mantenir factura/pagament originals fins a decisió fiscal/econòmica. |
| TR-91-05 | `descomptes_grup` no coincideix amb els valors aportats al builder | Incidència d'origen de preu, no emissió basada en el saldo actual. |

## UML de casos d'ús

```plantuml
@startuml
left to right direction
actor "Gestió de grups" as G
actor "Responsable pagador" as R
rectangle "SIF · tarifes de grup" {
 usecase "UC-91\nAplicar descompte per trams" as Main
 usecase "Fixar participants elegibles i regla" as Members
 usecase "Quantificar preu/descompte per inscrit" as Quantify
 usecase "Congelar snapshot abans TPV/emissió" as Freeze
 usecase "UC-90\nResoldre canvi postcompra" as Post
}
G --> Main
R --> Freeze
Main ..> Members : <<include>>
Main ..> Quantify : <<include>>
Main ..> Freeze : <<include>>
Post ..> Main : <<extend>> (membres canvien després)
@enduml
```

### Vista de casos d’ús per a GitHub (Mermaid)

```mermaid
flowchart LR
  actor_0["Gestió de grups"]
  actor_1["Responsable pagador"]
  subgraph SIF_BOX["SIF · tarifes de grup"]
    uc_0(["UC-91<br/>Aplicar descompte per trams"])
    uc_1(["Fixar participants elegibles i regla"])
    uc_2(["Quantificar preu/descompte per inscrit"])
    uc_3(["Congelar snapshot abans TPV/emissió"])
    uc_4(["UC-90<br/>Resoldre canvi postcompra"])
  end
  actor_0 --> uc_0
  actor_1 --> uc_3
  uc_0 -.->|include| uc_1
  uc_0 -.->|include| uc_2
  uc_0 -.->|include| uc_3
  uc_4 -.->|extend| uc_0
```

## UML de classes

```mermaid
classDiagram
class GroupTierDiscountPolicy {
 <<DISSENY genèric; resolució efectiva a Gate/LegacyRepository>>
 +resolve(edition,members,ruleVersion) tier
 +priceByEnrollment(tier,members) lines
}
class LegacyGroupInvoicePayloadBuilder {
 <<PHP existent: llegeix imports de cada inscrit>>
 +build(snapshot) array
}
class InvoicePayloadValidator {
 <<PHP existent: invariants de línia i totals>>
 +validate(payload) array
}
class InvoiceRepository {
 <<PHP existent: persisteix descompte per línia>>
 +createInvoiceGraph(db,payload,seq,chainState) array
}
class EnrollmentFundMovementRepository {
 <<PHP existent: valor monetari individual>>
 +append(db,movement) result
}
GroupTierDiscountPolicy ..> LegacyGroupInvoicePayloadBuilder : snapshot aprovat
LegacyGroupInvoicePayloadBuilder --> InvoicePayloadValidator : payload
InvoicePayloadValidator --> InvoiceRepository : emissió
GroupTierDiscountPolicy ..> EnrollmentFundMovementRepository : atribució posterior, no ingrés nou
```

## UML de seqüència — grup passa de tres a quatre abans del TPV

```mermaid
sequenceDiagram
actor G as Gestió
participant P as GroupPaymentGate/LegacyGroupSnapshotRepository [PHP]
participant L as Snapshot grup (responsable + items)
participant B as LegacyGroupInvoicePayloadBuilder [PHP]
participant I as InvoiceService [PHP]
participant T as RedsysPaymentIntentService [PHP]
G->>P: Confirmar quarta inscripció i recomputar tram
P->>L: Llegir quatre ID_INSC i preus inicials
P->>P: Regla versionada, cèntims i invariants
alt DS_ORDER anterior ja existeix amb tres inscrits
 P-->>G: Cal nova versió d'oferta i nova intenció
 G->>T: create(nou DS_ORDER, snapshot quatre)
 T-->>G: UUID_INTENT nou
else Oferta sense intenció encara
 P-->>G: Snapshot de quatre elegibles aprovat
end
G->>B: build(snapshot de quatre amb imports validats)
B-->>G: Quatre línies i factura del responsable
G->>I: issueInvoice(payload) segons esdeveniment d'emissió
I-->>G: UUID_FACTURA, no quatre CHARGE
Note over P,T: El tram inicial i els totals es revaliden; el repricing postcanvi continua sent decisió explícita.
```

## Traçabilitat

[UC-91 original](../06-fitxes-funcionals/uc-091.md) · [UC-90 descompte tardà](uc-090-descompte-validat-despres-compra.md) · [UC-88 multiconcepte](uc-088-decidir-agrupacio-linies-factura-multiconcepte.md) · [UC-105 moviments](uc-105-reassignar-repartir-pagament.md) · [LegacyGroupInvoicePayloadBuilder](../../sif/src/Service/LegacyGroupInvoicePayloadBuilder.php) · [InvoiceRepository](../../sif/src/Repository/InvoiceRepository.php) · [InvoicePayloadValidator](../../sif/src/Service/InvoicePayloadValidator.php) · [RedsysPaymentIntentService](../../sif/src/Service/RedsysPaymentIntentService.php) · [Moviments per inscrit](00-revisio-moviments-inscripcions.md).


## Estat reconciliat PR #210 — 2026-10-08

### Implementat per al grup inicial

- reconstrucció històrica per `DATA_INSC`, no per la tarifa vigent avui;
- mateixa edició i mateix `ID_PREU` per tots els membres;
- una sola fila `preu` i una sola fila `descomptes_grup` aplicables;
- preu unitari del tram exactament igual a `A_PAGAR` de cada participant;
- base/descompte/net congelats per línia;
- snapshot amb recompte, límits de tram, vigències i SHA-256 canònic;
- revalidació del snapshot al crear la intenció Redsys;
- reconstrucció equivalent per transferència/manual;
- N atribucions econòmiques sobre un únic cobrament extern.

### Continua parcial

UC-091 no es considera tancat globalment perquè **afegir o treure participants després d'una intenció o factura** pot canviar el tram. Aquesta decisió continua a UC-016A/B:

- no mutar el `SNAPSHOT_JSON` d'un `DS_ORDER` existent;
- no editar la factura original;
- decidir explícitament si es mantenen preus o es reprecifica;
- crear documents/moviments posteriors quan correspongui.
