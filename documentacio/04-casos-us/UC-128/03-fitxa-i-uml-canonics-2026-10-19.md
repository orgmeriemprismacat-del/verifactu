# UC-128 · Fitxa funcional i UML del recorregut integrat (19/10/2026)

> **ADDENDA DE VIGÈNCIA (20/10/2026):** el defecte de **120 Unicode receptor / 150 en `main`** descrit a l'apartat 2 **JA ESTÀ CORREGIT EN LA BRANCA #945**, no a main: `CourseBillingConfirmation.php@b36e5a8...`, `CourseBillingConfirmationPolicy.php@31f6d2c...`, tres formularis CURS/GRUP/REGAL i test `uc087_checkout_identity_test.php@b3aca31...`; veure [05 — matriu per SHA](05-reconciliacio-owner-945-main-2026-10-20.md). La frase posterior «pendent al front propietari» és **SUPERADA PARCIALMENT** només quant a codi candidat. La #1006 ha estat reconciliada amb main però també roman DRAFT, PACK no està a main; #856/#1099 multireceptor sense executor fiscal autoritzat. **Cap UML, PHP/Node/E2E d'aquest nou HEAD s'ha executat aquí**; la fase postal avançada continua AJORNADA, IDOtro OFF.



> **BASE VERIFICADA:** `main@2e896a69ed75921cf65d157b1264f8590341eec5`. **ESTAT:** captura i confirmació de **CURS / GRUP / REGAL** integrades per #1160 i dependències de release per #1166; **PACK només parcial a main**, candidat #1006; cap E2E/hosting certificat. Aquesta fitxa substitueix **parcialment la fotografia de codi** de `documentacio-pendent-validacio/06-fitxes-funcionals/uc-128.md` i de l'UML `07-uml-integrat/uc-128-normalitzar-adreca-cp-poblacio-abans-factura.md`; **no** els esborra ni promou la normalització geogràfica proposada. **DEC-UC128-MINIM-2026-10-16-01** és l'únic acord postal de la fase actual. **Revisió de codi/documentació; UML no executat ni verificat al navegador.**

## 1. Actors, objecte i autoritat

- **Actor humà:** pagador declarat, receptor fiscal real (que pot ser una entitat diferent) i operador autoritzat quan correspon. El participant d'un curs no esdevé automàticament receptor fiscal.
- **WEB:** origina matrícula/checkout, oferta, import i scope. No signa com a font autoritativa el receptor fiscal pel fet que sigui text del navegador.
- **PAY:** executa les pàgines del directori canònic `web/` incloses selectivament al manifest; comprova token de checkout, scope, host/origen, sessió i CSRF; conserva `confirmed` i `nonce_hash` només en sessió.
- **SIF:** després del transport autenticat, torna a validar el receptor, el pagador i la marca temporal, compara `confirmed_billing` / `declared_payer` de la intenció ja congelada; emissió, registre fiscal i documents són responsabilitat d'UC dependents.
- **Objectiu acotat d'UC128 ara:** capturar/confirmar dades fiscals mínimes **abans** de congelar el snapshot. **No** executar un normalitzador CP–població, no facturar des del formulari ni corregir la factura ja emesa.

## 2. Regla vigent, dades i precondicions

| Àmbit | Dada / invariant comprovada | Límits |
| --- | --- | --- |
| Receptor | `billing.name/nif/address/cp/city/province/country/email`; identificació condicional `id_type/id_country` | País `ES` és inicial editable; província ES ha de tenir text visible; cap format postal internacional universal aprovat |
| Pagador | `payer.name/document/source=PAY_CHECKOUT_DECLARED` | Diferent del receptor; no inferir DNI/empresa del participant |
| Sessió | `billing_csrf` hexadecimal de 64 caràcters, scope i expiració, nonce aleatori de 64 caràcters | Rebuig 409 quan una petició no està autenticada/autoritzada o està obsoleta |
| Consentiment | Correcció autenticada retira `confirmed` abans de validar els nous camps | Error corregible 422 conserva text escapat, **no** el nonce anterior; un CSRF fals no revoca consentiment vàlid |
| SIF signat | `CourseBillingConfirmationPolicy::normalize` i `assertSameFrozen`; GRUP/REGAL comproven el seu scope | `confirmed_at` UTC, no més de 30 minuts; immutable després de la intenció |
| Identificació internacional | `NIF` i `IDOtro` tipats; excepcions de UC087 | IDOtro **OFF**; tipus 07, cens NIF, CP no-ES i elegibilitat estrangera **PENDENT VALIDACIÓ FISCAL** |
| Geografia | La regla actual conserva CP/població declarats i no inventa correspondències | Normalització postal avançada **AJORNADA EXPRESSAMENT**, sense ometre comprovacions obligatòries |

**Inconsistència funcional a resoldre en els fronts propietaris:** els confirmadors comuns de `main` accepten `billing.name` fins a **150 caràcters Unicode**, mentre que el mapper AEAT de `NombreRazon` imposa **120**. Això permet un consentiment abans del pagament que pot fallar més tard en emissió. La #1179 afegeix el guard central F1/F2; el front #945 és el propietari de WEB/SIF per a CURS/GRUP/REGAL; #1006 ja ha preparat 120 al PACK. **Cap pegat competidor en aquesta PR**. Cas a provar pel propietari: receptor 120 accentuats acceptat i 121 rebutjat **abans** de crear intenció, mantenint límit independent de 150 per al pagador.

## 3. Rutes, entrades i recuperació

| Variant | Pàgina de confirmació PAY | Després de nonce vàlid | Estat |
| --- | --- | --- | --- |
| CURS | `/confirmarFacturacioAuto/` → `web/pagina_confirmar_facturacio_automatic.php` | `/efectPagAuto/` | Main #1160 |
| GRUP | `/confirmarFacturacioGrup/` → `web/pagina_confirmar_facturacio_grup.php` | `/efectPagGrupsAuto/` | Main #1160; GRUP/intent i retorn tenen dependències pròpies |
| REGAL | `/confirmarFacturacioRegal/` → `web/pagina_confirmar_facturacio_regal.php` | `/regal/efectuarPagamentSif/` | Main #1160 |
| PACK | `/confirmarFacturacioPack/` → `web/pagina_confirmar_facturacio_pack.php` | `/efectPagGrupsAuto/` | Main incomplet: #1006/#1099 |

La taula de rutes prové del **router versionat** `sif/config/pay-web-routes.php@4e671f343de20709d342178a87134da6e835fca5`, no de suposar redireccions efectives en un hosting. Les fonts `web/` són runtime selectiu a PAY, no un segon servidor compartint físicament el SIF.

**Errors i recuperació:** 409 per sessió/token/CSRF/scope o POST de tipus incorrecte; 422 només per error fiscal corregible **després de** l'autenticació de context. Confirmació vàlida genera nonce per al pas següent, sense crear ella mateixa CHARGE/F1. Si el pagament/intenció ja s'ha congelat, no substituir el seu receptor: reconciliar el mateix intent o classificar la correcció fiscal corresponent. No fer fallback a escriptures fiscals antigues. Els 7 HTTP 503 UC069 segueixen desactivats.

## 4. UML de casos d'ús i fronteres (codi ACTUAL)

```mermaid
flowchart LR
  A["Pagador declarat / receptor fiscal"]
  subgraph PAY["PAY · confirmació abans de cobrar"]
    C["Revisar dades receptor"]
    S["Validar token, scope i CSRF"]
    V["Validar camps / identificació"]
    N["Desar consentiment i nonce"]
  end
  subgraph SIF["SIF · frontera autoritativa"]
    R["Revalidar PAY signat"]
    F["Congelar/reutilitzar snapshot"]
  end
  A --> C --> S --> V --> N --> R --> F
  S -->|"409"| X["Denegar sense dades fiscals editables"]
  V -->|"422"| Y["Corregir formulari sense nonce"]
  F -->|"scope canviat"| Z["Conflicte: reconciliar"]
```

## 5. UML de classes (ACTUAL, no ampliar-ne la responsabilitat)

```mermaid
classDiagram
  class CourseBillingConfirmation {
    +begin(approved, token, payer) csrf
    +confirm(approved, token, csrf, billing) result
    +requireConfirmed(approved, token, nonce) confirmed
    +normalize(input) billing
  }
  class GroupBillingConfirmation {
    +begin(scope, token, payer) csrf
    +confirm(scope, token, csrf, billing, payer) result
    +requireConfirmed(scope, token, nonce) confirmed
  }
  class GiftBillingConfirmation {
    +begin(trusted, token, payer) csrf
    +confirm(trusted, token, csrf, billing) result
    +requireConfirmed(trusted, token, nonce) confirmed
  }
  class FiscalRecipientIdentification {
    +normalize(billing) array
  }
  class CourseBillingConfirmationPolicy {
    +normalize(input) confirmed
    +assertSameFrozen(snapshot, confirmation)
  }
  class GroupBillingConfirmationPolicy {
    +normalize(input, snapshot, idpag, amount) confirmed
    +assertSameFrozen(snapshot, confirmation)
  }
  class GiftBillingConfirmationPolicy {
    +normalize(input, snapshot) confirmed
    +assertSameFrozen(snapshot, confirmation)
  }
  CourseBillingConfirmation --> FiscalRecipientIdentification
  GroupBillingConfirmation --> CourseBillingConfirmation
  GiftBillingConfirmation --> CourseBillingConfirmation
  GroupBillingConfirmationPolicy --> CourseBillingConfirmationPolicy
  GiftBillingConfirmationPolicy --> CourseBillingConfirmationPolicy
```

L'UML omet deliberadament el detall del constructor/worker Redsys i de les classes PACK que són propietat de #1006/#856/#1099; la seva existència no fa de la UC una implementació E2E.

## 6. UML de seqüència · CURS (ACTUAL)

```mermaid
sequenceDiagram
  autonumber
  actor U as Pagador
  participant P as Pàgina PAY CURS
  participant S as CourseBillingConfirmation sessió
  participant I as FiscalRecipientIdentification
  participant T as Client PAY a SIF (HMAC)
  participant F as CourseBillingConfirmationPolicy
  U->>P: POST autoritzat amb checkout_token
  P->>S: begin(approved, token, payer)
  S-->>U: Formulari + billing_csrf
  U->>P: POST corregit amb csrf i receptor
  P->>S: confirm(approved, token, csrf, billing)
  alt CSRF/scope/token invàlid
    S-->>P: STALE (409)
    P-->>U: Denegació sense nonce
  else CSRF legítim, dades incorrectes
    S->>S: Revocar confirmació anterior
    S->>I: normalize(billing)
    I-->>S: Validació corregible
    S-->>U: 422 editable, sense nonce anterior
  else Camps vàlids
    S->>I: normalize(billing)
    I-->>S: billing canònic
    S-->>U: nonce + resum escapat
    U->>P: Confirmar pagament amb nonce
    P->>S: requireConfirmed(...)
    P->>T: Intenció signada amb receptor/pagador
    T->>F: normalize + assertSameFrozen al moment adequat
    F-->>T: Acceptar o conflicte; no mutar intent anterior
  end
```

## 7. UML d'activitats per pantalla PAY

```mermaid
flowchart TD
  E["Entrada POST a la pàgina PAY"]
  G{"Host, flag, token i abast autoritzats?"}
  A{"És una confirmació fiscal?"}
  B["begin: generar CSRF, formulari editable"]
  C{"CSRF vàlid i context fresc?"}
  D["Revocar confirmed anterior (CURS/GRUP)"]
  V{"Identificació, país, província i camps vàlids?"}
  X["409: no avançar a pagament"]
  Y["422: recuperar camps escapats, sense nonce antic"]
  N["Crear nonce i mostrar resum fiscal"]
  O["POST a ruta de pagament, revalidar snapshot a SIF"]
  E --> G
  G -->|No| X
  G -->|Sí| A
  A -->|No| B
  A -->|Sí| C
  C -->|No| X
  C -->|Sí| D --> V
  V -->|No| Y
  V -->|Sí| N --> O
```

Per a **REGAL**, la revocació/reintents són diferents: CSRF d'un sol ús després de l'acceptació; un nou `begin` substitueix el context. Per a **PACK** les activitats anteriors són **objectiu en branca #1006**, no garanties de `main`. La confirmació no desencadena SMTP.

## 8. UML d'estats de consentiment abans d'intenció (ACTUAL)

```mermaid
stateDiagram-v2
  [*] --> SenseConfirmacio
  SenseConfirmacio --> Editor: begin / session + csrf
  Editor --> Editor: 422 després de CSRF vàlid / nonce anterior revocat
  Editor --> Confirmat: validació completa / nonce
  Confirmat --> Editor: correcció autenticada / revocar nonce anterior
  Confirmat --> RevalidacioSIF: POST de pagament amb nonce vigent
  RevalidacioSIF --> Congelat: intenció signada coherent
  RevalidacioSIF --> Revisio: divergència/replay fiscal
  Editor --> Denegat: CSRF/scope/caducitat
  Confirmat --> Denegat: CSRF/scope/caducitat
  Congelat --> Revisio: petició de canvi posterior
  Revisio --> [*]
  Denegat --> [*]
```

## 9. UML de la fase POSTAL AVANÇADA (FINAL PROPOSAT, NO IMPLEMENTAT)

```mermaid
flowchart LR
  O["Dada postal original"]
  R["Font/regla geogràfica versionada · PENDENT"]
  Q{"Discrepància coneguda?"}
  H["Expedient de revisió · PENDENT DECISIÓ"]
  C["Confirmació expressa de receptor"]
  F["Només futur snapshot no congelat"]
  O --> R --> Q
  Q -->|Sí| H --> C
  Q -->|No| C
  C --> F
  F -.->|"Mai UPDATE"| I["Factura emesa immutable"]
```

Aquest diagrama és **disseny a revisar**, no descriu cap servei desplegat ni transforma `poblacions_validar` en font postal acreditada. Una discrepància real coneguda no pot donar-se per validada perquè no hi hagi normalitzador.

## 10. Matriu de proves i dependències

| Ref | Comprovació i prova propietària | Estat |
| --- | --- | --- |
| T128-01 | CURS `web/tests/uc128_pay_session_smoke_no_db.php`: CSRF fals, nonce substituït, UC019 | Runner a main; **NO EXECUTAT en aquest lot** |
| T128-02 | GRUP `web/tests/uc014_group_billing_confirmation_test.php`: scope complet i 422 | Runner a main; **NO EXECUTAT en aquest lot** |
| T128-03 | REGAL `web/tests/uc017_gift_billing_confirmation_test.php`: CSRF d'un sol ús | Runner a main; **NO EXECUTAT en aquest lot** |
| T128-04 | `sif/tests/run-uc128-fiscal-address-pure.php` + delegated | Runners a main; **NO EXECUTATS en aquest lot** |
| T128-05 | `web/tests/uc087_uc128_three_checkout_static.cjs`: 3 formularis, 30 controls estàtics | Codi de test a main; **NO EXECUTAT aquí** |
| T128-06 | PACK: POST tipat, 422, nonce/sessió per IDPAG, reconsulta | Candidat #1006, **NO MAIN** |
| T128-07 | Nom fiscal: 120 Unicode passa / 121 rebutjat abans d'intenció; pagador 150 independent | Dependència #945/#1179 i #1006, **NO EXECUTAT** |
| T128-08 | MySQL8, HTTP/TLS/CSP, signatura, Redsys, registre/PDF/QR/AEAT, notificacions | **AJORNAT expressament** fins a comprovació postpujada autoritzada |

**Persistència i notificacions:** UC-128 captura `confirmed` a sessió PAY i només permet el pas a la intenció; la persistència fiscal, `factura`, `factura_registres`, `fiscal_queue`, registres d'assignació i `notification_outbox` corresponen a productors/consumidors d'altres UC. No afirmar efectes d'aquestes taules sense E2E. La rectificació original i custòdia documental tenen codi a main per #1172/#1170/#1177, però entorn pendent.

**Límits:** cap prova d'entorn executada; cap autorització de merge, FTP, DDL, flags o desplegament. **UC-128 global PARCIAL / NO-GO**; la fitxa no és un certificat d'aprovació fiscal.
