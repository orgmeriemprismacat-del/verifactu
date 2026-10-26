# UC-047 — Journal durable i recuperació exclusiva del resum

**SUPERADA PER [03-estat-vigent-versionat-2026-10-16.md](03-estat-vigent-versionat-2026-10-16.md) i DEC-UC047-STATE-2026-10-16-01**, pel que fa a proposta d'estat pendent, lock per petició i absència de versionat/lector WEB. Es conserva aquesta fotografia i les proves del lot anterior.

Data: 16/10/2026. Continuació expressament sol·licitada per Meriem: «continuem fins a accabar d'implementar el cas d'ús».

**Main revalidat:** `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`. **Parent candidat:** `6915822d849c20fedc7dbc14f5bea90536f4e4d6`, PR #946 oberta i draft. Aquest lot és implementació candidata, sense merge ni desplegament.

## Vigència i decisions

Llegits de nou AGENTS, registre i DEC-GOV-2026-10-11-01. La regla vigent continua sent resum mínim posterior al commit, SIF autoritatiu i cap emissió/CHARGE per reparar-lo.

**SUPERADA PER aquest lot, només a la candidata #946:** la manca de petició durable, checkpoints per relació i eina de recuperació del resum que descrivia [01-reauditoria-main-cli-2026-10-16.md](01-reauditoria-main-cli-2026-10-16.md). També queda reparat el FAIL lexical del test REGAL. No s'esborren les fotografies anteriors ni s'atribueixen a main aquestes correccions.

El journal conserva una **petició immutable identificada pel hash del payload canònic**, no un número d'ordre econòmic. No és encara una política de versions ordenades del mateix estat. No s'aprova cap canvi fiscal ni una interpretació nova de pagament/accés acadèmic.

## Implementació

| Peça | Responsabilitat |
| --- | --- |
| `LegacySummaryProjectionJournal` | Petició immutable, item per font, checkpoint i historial append-only; transaccions SIF pròpies amb errors de prepare/execute/commit bloquejants |
| `LegacySummaryRecoveryService` | Lock de sessió per petició; comprovació d'identitat/estat i pertinença de fonts al SIF; invocació del mateix verificador WEB, sense serveis fiscals |
| `LegacySyncPostCommitVerifier` | Retorna `UPDATED`/`ALREADY_SYNCED` per relació només després del commit WEB verificat; una assignació nova de grup és UPDATED encara que la nota ja existís |
| `LegacySyncService` | El paràmetre final SIF PDO selecciona el camí durable. Sense aquest PDO queda el verificador de baix nivell per a proves/callers interns, sense promesa de journal |
| `recover-legacy-summary.php` | CLI privada: inspecció de només lectura per defecte; aplicació/reobertura explícites d'una clau existent; mai factura/cobrament |
| Migració `2026_10_16_000047_add_legacy_summary_projection_journal.sql` | Tres taules operatives InnoDB amb FK, índex de font/estat i events; **escrita, no aplicada** |

Els **sis CLI** `process-manual-{course,pack,group}.php` i `process-redsys-{course,pack,group}.php`, més `RedsysLegacySyncingProcessor`, passen SIF PDO i propaguen `legacy_summary_projection` (clau, estat i resultats per font). No s'han activat aquests scripts ni cap flag.

Abans d'editar s'han reconsultat els paths de les 106 PR obertes del tall: només #946 portava els fitxers compartits UC-047; cap altre front portava els CLI que es modifiquen. #994/UC-003 és ara un front separat sobre el worker terminal: no s'ha tocat RedsysCallbackWorker ni el seu reintent/journal d'incidències. #976 GRUP i #969/#902 notificacions també es preserven.

## Recorregut, errors i recuperació

1. El productor confirma el SIF segons el seu circuit existent. La projecció mínima continua després del commit; no s'incorpora al commit fiscal.
2. El servei durable normalitza/deduplica INSCRIPCIO/REGAL amb el mateix normalitzador del verificador. Conserva també el UUID_PAYMENT desencadenant quan hi ha cobrament. Calcula SHA-256 sobre JSON canònic recursiu (independent de l'ordre de claus JSON de MySQL).
3. Pren `GET_LOCK` per petició. Les sessions SIF i WEB han de ser diferents i sense transacció oberta. Un lock ocupat falla com a error transitori.
4. Confirma al SIF petició immutable, items i event ATTEMPT **abans de qualsevol escriptura del resum WEB**. Si el journal no està disponible o no confirma commit, no executa el resum.
5. Rellegim factura SIF (número, estat documental ISSUED/RECTIFIED i cobrament), fonts reals de fact_rels i, quan existeix UUID_PAYMENT, cobrament confirmat assignat a aquella factura; payload obsolet o relació aliena falla en revisió.
6. El verificador existent projecta el lot WEB amb locks, InnoDB i relectura de postcondicions. Els seus canvis són només resum, no factura ni ledger.
7. Després del commit WEB, confirma checkpoint de totes les relacions i event VERIFIED. Aquest **VERIFIED és una postcondició operativa local**, no acreditació d'entorn ni estat global del projecte.
8. Error tècnic: RETRY per al lot i els items; conflicte 409/422: REVIEW_REQUIRED durable. Si el lot WEB fa rollback, no es deixa cap item falsament completat.
9. Si WEB confirma però falla l'ack al SIF, la petició segueix PENDING; recover comprova de nou fonts/WEB i registra ALREADY_SYNCED sense segona nota.
10. REVIEW_REQUIRED no es reobre automàticament. L'operador privat ha d'indicar actor/motiu; l'event REOPEN preserva els items i la història anteriors. Reobrir no autoritza sobreescriure un grup ni ignorar un estat canviat.
11. Un checkpoint VERIFIED tampoc evita una nova lectura del WEB en recuperació: si la fila ha desaparegut o divergeix, torna a revisió.

Les dades de conflicte són consultables per font a `sif_legacy_summary_projection_item`; el journal guarda codis segurs, sense missatges PDO crus ni secrets. En el recorregut de cua, el worker continua convertint el conflicte propagat en la seva incidència general existent. El nou journal **no crea per si mateix registres al panell errors_verifactu** ni correus, i no reobre el job Redsys després de reparar el resum.

## Límits que continuen oberts

- La fase monetària PACK/GRUP és anterior i separada: aquest journal no la fa atòmica amb el resum ni ofereix transacció distribuïda.
- Hi pot haver una caiguda entre el commit fiscal i l'entrada al journal. El worker ha de reprendre l'operació idempotent existent; aquest lot no afegeix una outbox dins InvoiceRepository ni acredita tots els productors.
- La comprovació de l'estat SIF és prèvia al resum, sense lock fiscal llarg entre servidors: no garanteix ordenació de dos fets econòmics concurrents. L'ordre/versionat queda al punt pendent següent.
- Mateix UUID amb estat nou continua en conflicte. Cada payload té història immutable pròpia, però no es canvia silenciosament el marcador vell.
- Les proves del regex REGAL pertanyen a la candidata de codi-drive; no acrediten el constructor real, desplegament WEB ni ús d'aquell marcador a main. No s'ha promogut ni editat codi-drive/original.
- Aquesta candidata encara està 257 commits darrere del main contrastat abans del lot. No s'ha fet merge ni rebase; cal reconciliar sota revisió abans d'integrar.

## Ús preparat, sense execució d'entorn

Prerequisits posteriors: autoritzar i aplicar la migració additiva a SIF; verificar els tres motors InnoDB i les taules inscripcions/regal; compte SIF amb SELECT de factura/fact_rels i SELECT/INSERT/UPDATE dels checkpoints, SELECT/INSERT d'events (sense UPDATE/DELETE d'events); permisos WEB mínims per als dos resums.

La configuració existent `SIF_DB_*` i `SIF_LEGACY_DB_*` continua sent privada. La CLI comprova la BD física: DEV sif_dev/web_dev, PRE sif_pre/web_pre, TEST sif_test/sif_legacy_test com a **fixture aïllada**, no com a WEB TEST oficial. PROD i entorns desconeguts estan bloquejats.

Inspecció sense escriure:

```sh
php sif/scripts/recover-legacy-summary.php --projection=HASH_SHA256
```

Recuperació de PENDING/RETRY (només després d'autoritzar l'execució d'entorn):

```sh
php sif/scripts/recover-legacy-summary.php --projection=HASH_SHA256 --apply
```

Reobertura d'un conflicte revisat i recuperació, sense reemissió:

```sh
php sif/scripts/recover-legacy-summary.php --projection=HASH_SHA256 --apply --reopen --actor=OPERADOR --reason=FONT_REVISADA
```

La inspecció mostra items i els **100 events més recents**, limitació declarada; la història completa segueix al SIF. Si encara no es coneix la clau, l'operador pot consultar les peticions per UUID_FACTURA, sense reconstruir-ne una a partir d'una nota llegada. La CLI no accepta un payload extern per crear una petició arbitrària.

## Proves executades, PHP 8.3.6

| Ordre | Resultat |
| --- | --- |
| `php sif/tests/Contract/uc047-cli-projection-contract.php` | **23 PASS**, inclou els set consumidors durables i propagació del resultat; contracte estàtic, no CLI amb BD |
| `php sif/tests/run-uc047-focused-no-db.php` | **6 PASS / 0 FAIL**, inclou test lexical reparat i execució del literal PHP real del regex amb casos PAID/PENDING/PARTIALLY_PAID |
| `php sif/tests/run-uc047-recovery-no-db.php` | **51 etiquetes PASS**, incloses les 24 prèvies del verificador i recuperació/journal; PDO simulats |
| `php -l` | **25 PHP focalitzats PASS** |
| CLI recovery sense arguments | **PASS**, exit 2 esperat abans de config i connexions |

Casos nous: petició/item/event confirmats, replay, ordre JSON de MySQL, rollback del lot complet, revisió terminal, actor/motiu obligatori, reobertura traçada, outage WEB, outage/commit del journal, caiguda després de commit WEB, item checkpoint fallit, font SIF aliena/obsoleta, pagament confirmat/aliè i identitat immutable de pagament, petició corrupta, lock ocupat, transacció SIF oberta, mateixa sessió per als dos sistemes, revalidació d'un VERIFIED i estat nou sense fals èxit.

**NO EXECUTAT:** DDL/migració, MySQL real, dos processos, aïllament/deadlock, suite oficial, cues/CLI fiscals complets, SMTP, AEAT/PDF/Redsys, DEV/PRE/PROD o hosting. PDO no té driver MySQL en aquest executor. Les limitacions dels doubles són explícites; no certifiquen persistència física ni locks reals.

## Decisió concreta pendent per al lot següent

**Proposta UC047-STATE-01, PENDENT DE DECISIÓ (no implementada):** quan el mateix UUID evoluciona de pendent/parcial a pagat, o canvia posteriorment per una devolució, el WEB ha de representar **l'últim estat confirmat del SIF**, amb una versió ordenada i història conservada; un reintent antic no pot fer retrocedir la projecció. La font és el ledger/SIF actual, mai el text OBSERVACIONS. No es crea una segona factura ni un nou moviment per projectar-lo.

Cal acordar aquest criteri i revisar els consumidors abans de dissenyar el cursor monotònic i la representació estructurada WEB. En particular, un lector que cerca qualsevol nota PAID antiga no pot resoldre per si sol un canvi posterior legítim.

**Estat del lot:** codi/journal/recuperació mínima implementats i provats localment en candidata; transicions versionades i validació d'entorn pendents. **UC-047 global continua parcial.** Cap merge, FTP, deploy, migració aplicada, flag ni correu enviat.

