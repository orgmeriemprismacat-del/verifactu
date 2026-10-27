# UC-082 — Reconciliar SIF amb el llegat

**Desenvolupament completat localment el 27/10/2026:** comparador, panell autenticat,
previsualització/confirmació, consulta de lots/items, reparació del resum mitjançant
UC-047, verificació de correccions externes, comandaments recuperables i CLI.
Hosting, activació de permisos/writer i desplegament són estats independents pendents.

Encàrrecs de la responsable: «implemena el cas d'us uc-082» i «acaba la implementacio».
S'apliquen les regles existents d'immutabilitat, origen, atribució individual i
traça UC-086. No s'introdueixen productors de factures, càrrecs, devolucions o matrícula.

## Contracte de comparació

`LegacyReconciliationComparisonService::compare(ids, key, context, preview, expectedHash)`
llegeix dues connexions MySQL independents, READ ONLY / REPEATABLE READ. Abast:
llista explícita d'1 a 500 IDs d'inscripció WEB. Identificació per
`SOURCE_TYPE=INSCRIPCIO/SOURCE_ID`, mai per igualtat d'IDPAG o d'agrupador
`FACTURA_RELACIONADA`. Documents A/R i ingressos amb DS_ORDER diferents romanen
separats. No hi ha JOIN entre servidors.

Compara presència d'origen, IDPAG, agrupador, marcador de número/UUID/estat,
pagaments i assignacions reals, sobreassignació del rebut complet i ledger
individual. Reutilitza `DecimalAmount` i
`EnrollmentFundMovementRepository::availableAmountForInscription`, incloses les
reversions i sortides econòmiques ja modelades. Una factura anterior al cobrament
amb resum pagat zero no és per si sola un desacord de cobrament. Un resum llegat
pagat no prova el banc ni autoritza inventar una atribució quantitativa.

| Codi d'item | Diagnòstic |
| --- | --- |
| LEGACY_SOURCE_MISSING | ID absent al llegat |
| SIF_SOURCE_MISSING | Sense factura SIF relacionada per origen |
| SOURCE_CONFLICT | IDPAG o agrupador contradictoris |
| SYNC_PENDING | Falta el marcador exacte del resum; comprovar projecció/worker |
| DUPLICATE_SUMMARY_MARKER | Referència SIF repetida a les notes |
| PAYMENT_UNVERIFIED | Resum pagat sense pagament SIF, o pagament no confirmat |
| INDIVIDUAL_ALLOCATION_UNVERIFIED | Assignació a factura sense atribució individual acreditada |
| INDIVIDUAL_AMOUNT_MISMATCH | Resum pagat diferent del saldo individual canònic |
| ALLOCATION_AMOUNT_MISMATCH | Suma d'assignacions del rebut superior al seu import |
| CURRENCY_UNVERIFIED | Ledger amb divisa que el resum llegat no acredita |

Són diagnòstics en camps VARCHAR existents, no estats fiscals nous. La comparació
no certifica la liquidació bancària ni substitueix els casos correctius específics.
Les dades fiscals sense representació comparable al llegat (p. ex. detall d'una
resposta AEAT o línies modernes) conserven el SIF com a font canònica; no es
fabriquen correspondències a partir de notes o d'un agrupador numèric.

## Previsualització, persistència i concurrència

La previsualització audita la consulta però no crea run ni items. La confirmació
del panell exigeix el SHA-256 retornat i el confronta amb les dades realment
llegides dins del comparador; una previsualització obsoleta retorna 409.

- Run `SIF_LEGACY` / font `WEB`, clau `UC082:` normalitzada a minúscules.
- `SUMMARY_JSON`: regla `UC082-ENROLLMENT-2`, abast ordenat, finestra UTC,
  snapshot mínim de les dues fonts, SHA-256 i nombre de causes.
- Un item per inscripció i causa, inicialment PENDING. Cap nota personal es
  desa: només el recompte dels marcadors, IDs operatius, imports i estats.
- `payment_action_event`: REQUESTED abans de permisos/lectures i terminal
  exactament enllaçat, mitjançant `PaymentActionGateway` d'UC-086.
- Run, items, `sif_audit_event` i terminal comparteixen commit. El resum i el
  recompte real d'items s'han de correspondre abans de retornar èxit.
- Lock MySQL per clau i UNIQUE del run. Mateix abast/dades/regla: mateix
  UUID_RUN/items, incloses resolucions externes. Dades noves amb clau antiga:
  409 i clau nova. Els timestamps de captura no formen part del hash.

Les taules han de ser InnoDB i PDO ha de llançar excepcions. Una fallada de
font no produeix un run COMPLETED amb zero diferències. El writer confirma el
lot atòmicament; un RUNNING aliè preexistent requereix investigació i no es
barreja amb un lot nou. COMPLETED significa comparació persistida, no causes resoltes.

Els snapshots són consistents dins de cada BD i capturats seqüencialment:
no s'afirma una foto global simultània ni una transacció distribuïda.

## Resolució i recuperació

`LegacyReconciliationWorkflow` aplica els permisos del servidor i ofereix:

1. `preview`, `compare`, `list` (últims 100 lots) i `view`.
2. `resolve / SYNC_SUMMARY`: només per SYNC_PENDING, sense conflicte d'origen,
   amb writer WEB separat. Crida `LegacySummaryRecoveryService::project` d'UC-047
   amb **la inscripció afectada**; no sincronitza altres participants del grup.
3. `resolve / VERIFY`: rellegeix després d'una correcció externa. Només tanca la
   causa que ja no existeix i exigeix les dues fonts presents. La resta de causes
   continuen obertes. No existeix un botó de tancament incondicional.

Cada resolució exigeix UUID_ITEM, motiu, hash de previsualització i COMMAND_KEY.
La migració additiva `2026_10_27_000001_add_legacy_reconciliation_commands.sql`
crea un checkpoint amb identitat immutable, actor, petició, correlació i resultat.
La reserva PENDING es confirma **abans** d'un possible commit independent de WEB.
El lock d'item es manté durant el procés. El tancament torna a bloquejar relacions,
factures, rebuts, assignacions i moviments, compara el snapshot actual i confirma
item, checkpoint, auditoria i terminal de pagament en una única transacció SIF.

Una resposta perduda reutilitza el resultat completat. Una fallada després del
commit WEB conserva el comandament PENDING; el reintent verifica l'estat ja
aplicat i evita repetir-lo. Una clau amb una altra acció/actor/motiu/hash retorna
409. Si canvien les fonts d'una operació pendent i la causa persisteix, cal
revisar una previsualització nova; no s'adopten inputs contradictoris.

Les correccions d'origen, diners, banc, documents, AEAT i accés acadèmic es fan
als seus casos existents (UC-053/047 i casos econòmics/AEAT/Moodle). UC-082 en
verifica el resultat per causa. Una nota fiscal no resol una discrepància d'import.
No s'elimina automàticament text lliure històric sense política de correcció.

## Panell, permisos i CLI

Panell: `/sif/reconciliacio/`, enllaçat des de les incidències. Reutilitza la
sessió establerta amb l'accés signat existent des de la intranet, CSRF, cookie
HttpOnly/SameSite, CSP, no-store i caducitat màxima de 30 minuts. Totes les
accions són POST. L'actor i els rols provenen de la sessió, mai del JSON.

Permisos independents, buits per defecte:

- `SIF_RECONCILIATION_READ_ROLES`: previsualització, llista i detall.
- `SIF_RECONCILIATION_MANAGE_ROLES`: confirmar comparació i resoldre.

Per treballar des del panell, configurar la responsable tècnica als dos àmbits
segons els rols reals ja concedits; no es crea ni s'activa un rol automàticament.
El desplegament haurà d'incloure les dependències declarades al manifest PAY i
aplicar la migració amb la identitat migradora. La comparació només llegeix WEB.
SYNC_SUMMARY conserva tots els gates i credencials separats d'UC-047, inclosa
`SIF_UC047_WEB_WRITE_ENABLED`; aquesta implementació no els activa ni els modifica.
Producció queda bloquejada als adaptadors UC-082.

La interfície invalida previsualitzacions quan s'editen els inputs i conserva a
sessionStorage el comandament d'una resolució incerta, perquè el reintent enviï
exactament la mateixa identitat. El detall del lot també mostra els comandaments
PENDING persistits per recuperar-los amb el mateix actor encara que es perdi
sessionStorage. Els errors HTTP/CLI ometen SQL, hosts i secrets.

CLI inicial de comparació directa per a procés privat autoritzat:

```sh
php sif/scripts/reconcile-sif-legacy.php --enrollments=101,102 --key=diagnostic-001 \
  --actor=technical-worker --request=request-001 --correlation=operation-001 \
  --reason=LEGACY_RECONCILIATION
```

CLI del circuit complet, amb petició JSON per stdin i actor explícit:

```sh
php sif/scripts/review-sif-legacy.php --actor=technical-worker < request.json
```

Exemple `request.json` de previsualització:

```json
{"action":"preview","enrollment_ids":[101],"key":"preview-001","reason":"LEGACY_RECONCILIATION"}
```

Per confirmar: `action=compare`, una clau estable i `expected_hash` retornat.
Per resoldre: `action=resolve`, `uuid_item`, `resolution=VERIFY|SYNC_SUMMARY`,
`command_key`, `expected_hash` de previsualització **d'aquesta inscripció** i `reason`.
Reutilitzar tot el JSON del comandament en cas de resposta incerta.
L'accés al procés CLI privat és la frontera d'autorització de l'operador.

## Classes i seqüència actuals

```mermaid
classDiagram
  LegacyReconciliationWorkflow --> LegacyReconciliationComparisonService
  LegacyReconciliationWorkflow --> LegacySummaryRecoveryService : resum UC047
  LegacyReconciliationWorkflow --> PaymentActionGateway
  LegacyReconciliationComparisonService --> TpvReconciliationRepository : run/items compartits
  LegacyReconciliationComparisonService --> EnrollmentFundMovementRepository : saldo individual
  LegacyReconciliationComparisonService --> DecimalAmount
  PaymentActionGateway --> TransactionRunner
```

```mermaid
sequenceDiagram
  actor T as Responsable tècnica
  participant P as Panell / CLI
  participant W as LegacyReconciliationWorkflow
  participant S as SIF
  participant L as WEB
  T->>P: Previsualitzar inscripcions
  P->>W: Identitat autenticada i abast
  W->>S: REQUESTED, lectures i terminal
  W->>L: Lectura READ ONLY
  W-->>P: Causes i hash actual
  T->>P: Confirmar comparació
  P->>W: Abast, clau i expected_hash
  W->>S: Commit run/items + auditories
  T->>P: Reparar resum o verificar correcció
  P->>W: UUID_ITEM, command_key i expected_hash
  W->>S: Lock item i reserva PENDING
  opt Resum pendent i writer UC047 autoritzat
    W->>L: Projectar només inscripció afectada + COMMIT WEB
  end
  W->>S: Revalidar amb locks les fonts de l'item
  W->>L: Rellegir estat després de la correcció
  W->>S: COMMIT RESOLVED + checkpoint + auditoria/terminal
  W-->>P: Resultat recuperable per command_key
```

## Verificació i lliurament

- `php sif/tests/run-uc082-mysql.php`: **69 PASS / 0 FAIL** amb MySQL 8.4 i PHP 8.4.
  Crea/elimina dues BD de fixture amb sufix aleatori; no buida `sif_test`.
  Inclou UC047 real, recuperació després del commit WEB, grup, permisos, diners,
  fingerprint obsolet, fallades, concurrència amb dues sessions, HTTP natiu i CLI.
- `node sif/tests/uc082-panel.test.cjs`: **13 PASS**, DOM/fetch simulats, incloses
  confirmació, invalidació de preview, CSRF, permisos visuals i reintent exacte.
- Contracte existent del manifest UC047 correcte; sintaxi PHP/JS i diff comprovats.
- Workflow `.github/workflows/uc082-legacy-reconciliation.yml` preparat per CI;
  no s'afirma que s'hagi executat remotament.

[Evidència local i hashes](../../05-proves-i-evidencies/UC-082/2026-10-27-local.md).
DOCUMENTAT, IMPLEMENTAT i PROVAT localment. [Integració a main autoritzada i
reconciliada](2026-10-27-integracio-main.md); estat remot a la PR corresponent.
No verificat al hosting, activat ni desplegat. Les fixtures no acrediten permisos/grants reals, navegació
en un navegador real ni durabilitat davant caiguda física de MySQL.

Fonts: [fitxa històrica](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-082.md),
[UML històric](../../../documentacio-pendent-validacio/07-uml-integrat/uc-082-reconciliar-sif-bd-llegada.md),
[registre de decisions](../../../00-control/01-governanca/registre-decisions.md).
