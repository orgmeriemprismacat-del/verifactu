# UC-029 — Compleció del circuit d’alta

Encàrrec exprés: «acaba la implementacio». Continuació del lot inicial sobre
HEAD `159745089`; tots els canvis són locals. No s’ha fusionat, desplegat ni
activat saldo real. Les observacions de la primera auditoria es conserven al
dossier 01, sense seguir-les presentant com a mancances del codi nou.

## Regla funcional i entrada autoritzada

Un operador amb permís comptable configurat pot aprovar un saldo monetari
sobre diners reals alliberats. El sistema exigeix una liquidació fiscal existent,
atribució de fons, import positiu exacte, titular justificat, representació quan
correspongui, prova privada referenciada, motiu i decisió del client de conservar
saldo. No hi ha titular per defecte, import calculat pel navegador ni opció de
consentiment marcada anticipadament.

L’entrada independent resol rectificatives emeses per diferències d’una factura
atribuïda a una única inscripció. Avalua la família fiscal, el registre ALTA
vigent i l’estat AEAT amb el guard canònic. No genera noves factures. Bloqueja
registres anul·lats/rebutjats, famílies amb substitucions, re-rectificacions,
rectificatives de múltiples originals i atribucions compartides: aquests casos
requereixen la seva liquidació canònica, no un càlcul genèric de saldo.

Baixa i canvi de curs conserven `EnrollmentCancellationExecutionService` i
`CourseChangeEconomicExecutionService`. El seu contracte autoritatiu pot
representar casos que l’entrada independent no pot demostrar; no es redirigeixen
a un segon executor ni es debiliten els seus prerequisites fiscals.

## Titularitat i consentiment

`ACCOUNTING_APPROVED` és una aprovació explícita de l’operador habilitat, no
una certificació de titularitat bancària inventada pel programari. El servidor
vincula la identitat aprovada i la base DIRECT/THIRD_PARTY/ASSIGNMENT a:

- actor i rol real del canal, renovats abans de cada comanda;
- UUIDs de cobrament resolts del ledger, factura i rectificativa;
- referència privada de l’evidència comptable/representació;
- referència de l’elecció del client i confirmació explícita d’aquesta elecció;
- import, motiu i hash immutable de la proposta acceptada.

Nom, document i titular s’introdueixen després de comprovar l’evidència; mai
s’assignen automàticament al destinatari fiscal o a l’alumne. No s’adjunten còpies
de documents, PAN/CVV, URLs públiques ni continguts bancaris al registre.

## Disponibilitat i protecció contra duplicacions

`CreditCreationSourceResolver` rellegeix amb locks la factura, rectificatives,
registres fiscals, rebuts confirmats, assignacions i procedència. Els imports són
cèntims exactes. El màxim és la intersecció de diners externs encara disponibles
preservant l’obligació vigent, disponibilitat de la inscripció, superàvit net
respecte del deute i import de la reducció seleccionada. Descompta refunds,
sortides i crèdits ja registrats; rebutja atribució global superior al cobrament
i saldos antics sense suport demostrat al ledger.

Exemples provats:

| Origen | Decisió | Resultat |
| --- | --- | --- |
| Factura 120, cobrat 120, reducció 80 | Saldo 80 | Alta de 80, sense segon CHARGE. |
| Factura 120, cobrat 50, reducció 80 | Saldo 80 | Rebutjat; només 10 de diners alliberats. |
| Mateix cas anterior | Saldo 10 | Alta de 10. |
| Cobrat 120, reducció 80, refund registrat 20 | Saldo 80 | Rebutjat; saldo màxim 60. |
| Dos pagadors a la mateixa inscripció | Sortida d’una factura | No consumeix els fons de l’altra factura. |

La identitat del dret es deriva al servidor d’entorn canònic, rectificativa i
inscripció. La K `UC029|RIGHT|<case_id>` no és lliure ni depèn de doble clic,
actor de navegador o nonce HTTP. Un lock nominal protegeix el journal i el
lock de factura serialitza drets diferents sobre els mateixos diners.

Abans de confirmar es pot corregir un esborrany, amb nova previsualització i
hash. El hash anterior deixa de ser confirmable. Després de COMMIT no s’admet
canviar titular/import/origen sota aquell dret. Un reintent equivalent retorna
el mateix UUID i l’import disponible **actual**, també si el saldo s’ha consumit.
El hash és canònic i independent de l’ordre de claus JSON de MySQL.

## Components, persistència i errors

- `CreditCreationRequest`: contractes diferents per preview/confirm/status/review;
  confirmation no admet actor, rols, titular, import, URL ni K.
- `CreditCreationWorkflow`: gates/rol, journal durable, hashes, transacció,
  autoria de la confirmació i recuperació.
- `CreditCreationSourceResolver`: dret monetari/fiscal i fons reals.
- `CreditBalanceService`: alta i CREDIT_CREATE en la transacció del caller.
- `PaymentActionGateway`: REQUESTED abans del lock; terminal REJECTED/FAILED,
  SUCCEEDED o REUSED; errors de rollback incert conserven REQUESTED recuperable.
- `sif_audit_event`: esborrany i decisió immutable `CREDIT_CREATION_CASE`, amb
  prova comptable, consentiment, hashes i resultat.
- `operational_event`: creació de saldo obligatòria dins el mateix COMMIT.

No hi ha taula o migració nova. Un error de traça obligatòria desfà saldo,
CREDIT_CREATE i terminal d’èxit. La prova amb trigger MySQL ho comprova.

```mermaid
classDiagram
  CreditCreationWorkflow --> CreditCreationRequest
  CreditCreationWorkflow --> CreditCreationSourceResolver
  CreditCreationWorkflow --> PaymentActionGateway
  CreditCreationWorkflow --> CreditBalanceService
  CreditCreationWorkflow --> SifAuditEventRepository
  CreditCreationWorkflow --> OperationalEventRepository
  CreditBalanceService --> CreditBalanceRepository
  CreditBalanceService --> EnrollmentFundMovementRepository
```

```mermaid
sequenceDiagram
  actor G as Gestió autoritzada
  participant I as Intranet
  participant A as API SIF HMAC
  participant W as CreditCreationWorkflow
  participant DB as MySQL SIF
  G->>I: Origen, titular acreditat, proves i consentiment
  I->>A: Preview amb identitat de sessió i rols renovats
  A->>W: Identitat autenticada
  W->>DB: REQUESTED, lock i comprovació del dret real
  W->>DB: Proposta i hash durables; COMMIT
  W-->>G: Titular, import i origen per revisar
  G->>I: Confirmar proposta
  I->>A: case_id i preview_hash
  A->>W: Identitat i rol servidor
  W->>DB: REQUESTED; lock; rellegir proposta i fonts
  alt Fonts i proposta vigents
    W->>DB: credit_balance, CREDIT_CREATE, auditoria i operational_event
    W->>DB: Terminal SUCCEEDED; COMMIT
    W-->>G: UUID i disponible
  else Proposta aliena, obsoleta o dret insuficient
    W->>DB: ROLLBACK i terminal correlacionat
    W-->>G: Rebuig; cap valor nou
  end
  opt Resposta perduda
    G->>I: Consultar la referència del cas
    I->>W: Estat amb autoria i rol revalidats
    W-->>G: Mateix UUID i saldo actual
  end
```

## Pantalla, activitats i recuperació

`saldos-crear.php` es descobreix des de `factura-tractament.php` quan el canal
està habilitat. Valida sessió, rols renovats, permís ROLS_EDITAR de
`/alumnes/factura/`, gates de lectura aprovats i configuració del transport.
L’adaptador `ajax/alumnes/sifCrearSaldo.php` rep només POST JSON amb CSRF de
sessió i mateix origen; no accepta identitat o destinació del navegador.
`CreditCreationClient` firma servidor a servidor el path fix
`/api/credits/create.php`, valida l’entorn, manté TLS i rebutja redirects.

```mermaid
flowchart TD
  A[Obrir gestió de saldo] --> B{Sessió, apartat i canal autoritzats?}
  B -->|No| X[Denegar sense accés econòmic]
  B -->|Sí| C[Introduir origen, titular, proves i consentiment]
  C --> D[Previsualització servidor]
  D --> E{Dret i diners acreditats?}
  E -->|No| R[Revisar liquidació canònica]
  E -->|Sí| F[Mostrar proposta i referència recuperable]
  F --> G{Confirmació explícita?}
  G -->|Dades editades| D
  G -->|Sí| H[Rellegir fonts i executar atòmicament]
  H --> I{Resposta completa?}
  I -->|Sí| J[Mostrar saldo nou o reutilitzat]
  I -->|No| K[Conservar referència; consultar estat]
  K --> J
  B -->|Revisió de saldos antics| L[Llista de saldos pendents]
  L --> M[Comprovar manualment i registrar prova i pròxima revisió]
  M --> N[Conservar import i estat; registrar traça]
```

La pantalla bloqueja doble clic i peticions simultànies, invalida la proposta
si s’edita el formulari i no mostra una resposta incompleta com a èxit. Un error
de confirmació exigeix consultar l’estat abans de repetir. `sessionStorage`
conserva només la referència de recuperació, sense PII, import ni autorització.
Els valors es mostren amb `textContent`, sense HTML injectat.

La llista de revisió mostra com a màxim 100 saldos amb data de revisió vençuda,
o de més de cinc anys si no en tenen. El llindar selecciona casos per a revisió;
mai aplica EXPIRED ni redueix diners. Registrar revisió conserva import/estat,
exigeix referència i futura data explícita, i deixa abans/després auditats.

## CLI i dependències de lliurament

`process-credit-balance.php` utilitza el mateix workflow, amb actor/rol de
configuració de consola. Ja no és una via d’alta genèrica sense origen/proves.
Exigeix `--action=preview_credit`, dades de proposta i confirmacions explícites;
la confirmació posterior només rep `--action=confirm_credit`, `--case-id` i
`--preview-hash`. També ofereix estat i revisió. L’entrada continua bloquejada
en producció. `preview-credit-balance.php` continua essent una eina sintàctica
sense escriptures ni acreditació de dret, no una alternativa de confirmació.

PAY: afegits endpoint i tres serveis al manifest canònic
`sif/config/pay-domain-deployment.json`. INTRANET: pàgina, adaptador, client,
control d’accés, JS/CSS i exemple de configuració al manifest UC-029.
L’arquitectura reutilitza les dependències existents de consulta, sessió i
permisos; no copia `original/` ni `codi-drive/`.

Gates preparats però **OFF**: `SIF_CREDIT_CREATION_ENABLED`,
`SIF_CREDIT_CREATION_UI_ENABLED`; rols `SIF_CREDIT_CREATION_WRITE_ROLES` buits.
CLI requereix identitat/rols addicionals `SIF_CREDIT_CREATION_CLI_ACTOR_ID` i
`SIF_CREDIT_CREATION_CLI_ROLES`. HMAC i configuració viuen fora del webroot.

## Estat i límits

DOCUMENTAT i IMPLEMENTAT localment; proves natives, MySQL amb connexions
simultànies, HTTP signat, CLI i navegador segons l’evidència. La prova de
navegador usa transport simulat; la prova HTTP real cobreix client Intranet,
API i MySQL, no la sessió corporativa real del hosting.

La verificació d’evidències privades i l’autoritat de qui aprova corresponen
al procediment comptable existent. El codi no autentica documents bancaris ni
consulta un banc. **PENDENT VALIDACIÓ FISCAL** dels expedients reals quan pertoqui,
qualificació conjunta de DEV/PRE i gates de sessió/rols efectius, CI i desplegament.
Les fallades globals/upstream preexistents s’identifiquen a l’evidència i no
es declara la suite global verda. UC-090 i altres processos consumidors no es
consideren completats pel simple desenvolupament d’UC-029.
