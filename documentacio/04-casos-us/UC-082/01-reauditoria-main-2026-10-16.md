# UC-082 — reauditoria independent de lots SIF–llegat, 16/10/2026

**Darrera continuació:** [consulta d'operador, revalidació i inventari V2](03-consulta-revalidacio-i-inventari-v2-2026-10-16.md), amb correccions publicades dins #918/#926. El FAIL i les absències següents descriuen la baseline d'aquesta auditoria, no el head posterior de les branques.

**Continuació executable:** [captures i lots persistents recuperables](02-lots-persistents-2026-10-16.md). Les afirmacions d'absència de coordinador en aquesta PR queden SUPERADES PER aquella implementació en branca; la fotografia de main i el FAIL de #926 d'aquest tall es conserven.

**PARCIAL / NO-GO.** Aquesta passada contrasta codi i executa proves noves; no pressuposa completitud de l'auditoria anterior. No hi ha reconciliador UC-082 complet acreditat. L'increment executable d'aquesta PR és una suite de contracte black-box, no un segon motor de reconciliació.

## Fonts fixades i decisions

- `main@ac7ca979e6e9019bf425f60054038c9f60a8b6d4`, arbre `4acbe126b9719c44bcd8c030f28129cff73d4df5`.
- #926 **OPEN/DRAFT**, head `0c33b573b661196fa3bace191b8d53b3e5dbd2fe`: empretes offline i dossier `README.md` d'aquesta UC, encara absents del main revisat. Aquest document NO modifica els seus quatre fitxers.
- Llegits `AGENTS.md` (`c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3`), README arrel, `documentacio/README.md`, `sif/README.md`, `sif/config/ENVIRONMENTS.md` i plantilla PR.
- Registre canònic `00-control/01-governanca/registre-decisions.md`, blob `3a8a07d8228fe3ef8d6bce9ecf1ac179a369a904`; [DEC-GOV-2026-10-11-01](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md). [DEC-FRAC-2026-10-11-01/02/05](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md): preservar cobertura, procedència i atribució individual; un import o IDPAG compartit no prova doble cobrament.
- Fitxa històrica `documentacio-pendent-validacio/06-fitxes-funcionals/uc-082.md`, blob `1e103f7142d8e88eac9642c1ce682ac68de1c4e0`; UML `07-uml-integrat/uc-082-reconciliar-sif-bd-llegada.md`, blob `a071a07de458833fff8cafb03738a4b54d8fc964`. Revalidats com a requisits/disseny, no promocionats literalment com a implementació.
- Cap nova política fiscal, de reparació automàtica o d'activació aprovada aquí. Elecció d'exportadors, consistència temporal, autoritzacions i reparacions continua pendent de concretar. Validació fiscal específica quan la reparació afecti documents/diners.

**SUPERADA PER aquesta reauditoria només la fotografia d'integració anterior:** #838 ja és fusionada i el writer/outbox són a main. Les notes del 11/10 descriuen els dumps d'aquell tall; no s'utilitzen per declarar pendent la migració històrica informada com a poblada el 13/10. Ni els dumps posteriors ni els flags del writer s'han verificat contra el hosting en aquesta passada. Històric, límits i FAIL anteriors es conserven.

## Recorregut real i límits

| Entrada / consumidor | Serveis i persistència contrastats | Què comprova i què queda fora |
| --- | --- | --- |
| Resultat Redsys processat | `RedsysLegacySyncingProcessor` → projecció específica CURS/PACK/GRUP/regal/deute o `LegacySyncService` → `LegacySyncRepository` | Postcommit SIF i projecció operativa WEB; no escaneja les dues BD per trobar totes les divergències. Efecte fiscal ja confirmat no es desfà per caiguda WEB. |
| Factura SIF confirmada → outbox | `WebInvoiceRelationOutbox::enqueue`, `claim`, `finish`; worker `sif/scripts/sync-web-invoice-relations.php` → `WebInvoiceRelationWriter` → `WebSifInvoiceBridgePlanner` | Projecció de `web.fact_rels` per document/grup, no imports per inscrit ni propietat individual d'accés al PDF. Orígens de rectificatives es rellegeixen via `factura_rectificacio`. |
| `POST /api/payments/reconcile.php` | Autenticació HMAC, rols configurats, només `reconcile_tpv_file`; `TpvReconciliationService` / `TpvReconciliationRepository`; `reconciliation_run/item` | Conciliació TPV_FILE/REDSYS. El repositori fixa aquests discriminadors; no és el runner UC-082 SIF–WEB. |
| Exportacions CSV locals de quatre BD | `documentacio/05-bases-de-dades/diagnostics/exports_4bd_2026_10_11/reconcile_4bd.py` | Diagnòstic estructural offline; no acredita imports, cadena fiscal, cobrament real ni sincronització actual. Defecte RECTIFICATION/RECTIFICATIVA cobert per #980, sense duplicar-lo. |
| CLI només en #926 | `sif/tools/uc082/inspect-run.php` → `RunIdentity::inspect` | Llegeix fitxers locals i hash; cap connexió SQL, cap run/item persistent, cap reparació. Exits 3 diagnòstic NO-GO, 1 conflicte, 2 invàlid. |
| Diagnòstic individual només en #918 | `LegacyDivergenceSnapshotInspector` i CLI UC-053 | Front separat encara obert. No es copia ni es dona per integrat. |

En el tall inspeccionat no s'ha trobat adaptador/API/panell específic UC-082 a l'arbre canònic `sif/` o `intranet/`. L'existència de taules de conciliació, noms de classes de disseny o una ruta TPV no n'implementa el recorregut. El disseny de classes/seqüència/activitats UC-082 continua a l'UML històric: capturar dues fonts autoritzades → fixar identitat/abast → obrir o reprendre run → materialitzar items idempotents → derivar UC-053 → revalidar les fonts → resum i incidències. A main no hi ha evidència executable del conjunt.

### Errors i recuperació

- Outbox de projecció: `PENDING/RETRY` o `IN_PROGRESS` amb lease expirada poden ser reclamats; `finish` exigeix token vigent. Error SQL/xarxa → `RETRY`, conflicte de domini → `REVIEW_REQUIRED`, sense origen explícit → `SKIPPED`. WEB es confirma abans del terminal SIF: caiguda en aquest interval exigeix replay idempotent del mateix document, no una factura nova. `DONE` del projector no equival a lot UC-082 sense discrepàncies.
- `LegacySyncRepository` evita repetir la nota d'OBSERVACIONS cercant UUID. `FACTURA_RELACIONADA = COALESCE(...)` conserva un agrupador no nul encara que sigui incorrecte; no és una reparació general. Les omissions silencioses i la verificació postcommit són del front #946, no corregides aquí.
- Identitat offline: font absent, JSON de metadades invàlid, booleà no estricte, fitxer buit, més de 5 MB o symlink → error genèric, sense eco dels registres. Les proves no acrediten protecció contra carreres del sistema de fitxers.
- Un `scope_complete=true` és una declaració no verificada de l'exportador. Temps/cursors diferents, una font caiguda o un run parcial mai permeten concloure zero divergències.
- Encara pendent UC-082 persistent: lock/concurrència de run, clau semàntica única d'item, recuperació de 2/3 items sense duplicació, conservar un RESOLVED de UC-053, run nou quan canvien inputs i relectura de les dues fonts després de reparar. El DDL setembre només aporta UUID únic d'item; no acredita aquella semàntica.
- Documents: no es genera ni altera PDF, factura o registre AEAT en aquesta suite/CLI. Notificacions: no hi ha productor UC-082 acreditat cap a UC-081/outbox/correu; no es notifica èxit perquè un hash coincideixi. Els workers generals existents no acrediten aquest wiring.

## Inventari i procedència revalidada

Els SHA següents són blobs Git, no SHA-256 dels bytes ni hashes de desplegament.

| Fitxer necessari o família | Classificació | Evidència / límit |
| --- | --- | --- |
| `sif/src/Service/LegacySyncService.php` / `Repository/LegacySyncRepository.php` | Ja consolidats parcialment; adaptació pendent en altre front | `3e01a8825cdf8a112e970a2f8e08b65e86dfcd07` / `050ebcdca74bce47325087e8c79c947176bea3ed`; #946 és propietària del servei. |
| `sif/src/Service/RedsysLegacySyncingProcessor.php` | Ja consolidat; correcció en altre front | `9465957d4b90405398ce73223e9e507bd584b639`; #946, sense edició aquí. |
| `WebInvoiceRelationWriter.php` / `WebInvoiceRelationOutbox.php` | Ja consolidats | `a4ab7ac4f00ad2caf1fa4a15f59306298d207fbf` / `bd1889f6c2ac80f22ec59b5099a2f256e1af6f08`. No homòleg de lots a promoure de codi-drive. |
| `WebSifInvoiceBridgePlanner.php` / worker `sync-web-invoice-relations.php` | Ja consolidats | `f2fbf7f8abc49144b42f2d922f33ee16c8b11666` / `0f439056fd5691c8b6dba5119ada4f8af6291a10`. |
| `TpvReconciliationService.php` / `Repository/TpvReconciliationRepository.php` / API TPV | Ja consolidats per UC-025; adaptació service en #916 | `a81b214f7354f2aebbb992c2d3ed66bf65d3a98b` / `db86789cd691af232887f88deb9cc34c048fd570` / `0645a4d8afe1b55a31b9a0a5e87e7f0e0124696f`. |
| `sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql` | Ja consolidat; estat físic no acreditat | `7853919c63bbe39d712ffb715c89f1283badbdd9`; no modificat/aplicat. |
| Diagnòstic `reconcile_4bd.py` | Ja consolidat; correcció pendent de #980 | `b10c307e7e7c1f021633d5d61e77b384fbfcc6cc`. |
| `codi-drive/intranet-actual/facturacio-comprovar-idpags.php`, `js/facturacio-comprovar-idpags.js` i homòlegs `original/intranet/` | Substituïts quant a l'objectiu UC-082; no promocionar | PHP igual `9a0a9f18b64cb6b74755f69ece102f19aa5a06a9`, JS igual `ba39e4dedfed02de02c245ab5e6d0f73b72dead5`. Només carcassa, càrrega mostrarMain/navegació i URLs PROD; no motor UC-082. La diferència del nucli canònic no és regressió per si sola. |
| `sif/tools/uc082/RunIdentity.php`, `inspect-run.php`, test unitari #926 | Pendents de promoció per altre front | Blobs `96080fb71aa3adc258ebcd49da793ff93c54cea6`, `ff37798aea3980abc290cbc06f8381d7e440ed3a`, `3c7e4d0867bfd1542614fa39af2f7537a6012922`. No copiats a runtime d'aquesta PR. |
| Comparador UC-053 #918 | Pendent de promoció per altre front | No implementar-ne un competidor. |
| Runner/API/exportadors/lock d'items UC-082 | Pendent de determinar / absent en l'abast contrastat | No hi ha fitxer font UC-082 legacy segur identificat per promoció literal. Cal contracte propi compatible amb UC-025/053, sense restaurar writers fiscals. |
| `sif/tests/Contract/uc082_cli_contract_test.py` | Nou en aquesta branca | Executa el CLI real indicat explícitament; fixtures efímeres sintètiques, cap BD ni xarxa. No és implementació del reconciliador. |

## Defecte reproduït al front #926

**UC082-PRECISION-01 — pèrdua silenciosa de precisió de captured_at.**

Fitxer: `sif/tools/uc082/RunIdentity.php`, regex de captura amb `(?:\.\d+)?` i conversió `DateTimeImmutable` → `format('Y-m-d\TH:i:s.uP')`. PHP 8.3.6 accepta més de sis decimals però els trunca.

1. Mateixos bytes, clau, abast i cursors; captura SIF `2026-10-15T10:00:00.1234561Z` → fingerprint A.
2. Mateixos elements excepte captura SIF `2026-10-15T10:00:00.1234562Z`, amb A com a previous.
3. Resultat observat: exit 3 i `SAME_INPUT_REPLAY_CANDIDATE`; el metadata diferent acceptat ha perdut identitat.

La regressió `test_submicrosecond_metadata_must_not_alias_a_replay` exigeix conflicte o rebuig explícit de precisió no suportada. **FAIL actual**, no `expectedFailure`, no es relaxa per aconseguir verd. No afecta els hashes dels bytes d'origen i no implica corrupció financera reproduïda: l'abast observat és la identitat temporal del diagnòstic. La correcció correspon a #926; no s'edita el seu runtime ni es crea un segon `RunIdentity`. Cal reexecutar aquesta suite contra el nou head després de la correcció.

## Proves executades i no executades

Entorn local: PHP **8.3.6**, Python **3.12.14**. Còpia dirigida de dependències i proves amb blobs Git exactes verificats, no checkout complet ni entorn de producció.

| Verificació | Resultat |
| --- | --- |
| #926 `php sif/tests/Unit/Uc082RunIdentityTest.php`, head fixat | **PASS 25/25**. Inclou els cinc casos abans documentats com no executats; no reatribueix el PASS a cap altra versió. |
| Nova suite `python sif/tests/Contract/uc082_cli_contract_test.py --target-root /checkout-926` | **11 PASS / 1 FAIL**, 12 mètodes; subcasos de fonts, límit, booleans, temps i previous. FAIL = UC082-PRECISION-01; exit global 1. |
| `WebInvoiceRelationWriterNoDbTest.php` de main: invocació dels quatre mètodes `test*` amb l'autoloader real, writer i planner exactes | **PASS 4/4**, PDO simulat; alta/replay, error WEB/reintent, rectificativa, claus migrades, conflictes i estat de revisió. No MySQL ni commit real. |
| `php -l`: tres PHP #926 + quatre PHP main (autoload, writer, planner, test) | **PASS 7/7**. |
| `python -m py_compile sif/tests/Contract/uc082_cli_contract_test.py` | **PASS**. |
| Arbres main i blobs codi-drive/original; PR afectades | **Revisió estàtica**, no prova funcional. |
| MySQL/DDL, run/items reals, dues connexions, HTTP/HMAC/rols, doble host, captures reals, reparació UC-053, incidències UC-081, AEAT/PDF/Redsys/SMTP, CI, hosting DEV/PRE/PROD | **NO EXECUTAT**. Verificacions d'entorn expressament ajornades conservades, no activades per aquesta passada. |

La suite imprimeix els blobs del target, exigeix `--target-root` i PHP CLI. Si la dependència falta, retorna error de test; mai concedeix PASS per haver-la omès. Els inputs es creen en directori temporal i es comprova que el CLI no els modifica. Exits d'error són part del contracte, no errors ocultats. No es garanteix privacitat dels cursors aportats per l'operador; no introduir-hi dades personals.

Per reproduir el writer sense PHPUnit, sobre checkout del main fixat:

```bash
php -r 'require "sif/tests/Unit/WebInvoiceRelationWriterNoDbTest.php"; $t=new Prisma\Sif\Tests\Unit\WebInvoiceRelationWriterNoDbTest(); foreach(get_class_methods($t) as $m) if(str_starts_with($m,"test")){$t->$m();echo "PASS ",$m,PHP_EOL;}'
```

## Dependències fixades i treball posterior

| PR | Estat consultat | Head revisat | Propietat preservada |
| --- | --- | --- | --- |
| #926 | OPEN/DRAFT | `0c33b573b661196fa3bace191b8d53b3e5dbd2fe` | Empremta offline; corregir UC082-PRECISION-01 aquí. |
| #918 | OPEN | `cc978ddd4b160e174550ae29a6935f50f4d6ab03` | Diagnòstic individual UC-053; reparació i relectura encara pendents. |
| #916 | OPEN | `8470a7c303087fa778470cadc4a56d7abceb9968` | Conciliació TPV, precisió d'imports/replay. |
| #946 | OPEN | `fd058ee01f7279bb1d7ba51ba54f81b7560c2b69` | Projecció postcommit UC-047: servei/processor/verificador i proves; no editats aquí. |
| #980 | OPEN | `3a36a882a924dfd9f4b029fc54b73cb12f0305c0` | Correcció RECTIFICATIVA del diagnòstic 4BD. |
| #883 | OPEN | `6a109a837d86187440950c818f682768c66928a6` | Distingir migració històrica poblada i sync nova. |
| #838 | MERGED | `2294b6a53b8c63a63d15b04d63a4830c9ca9afa6` | Writer/outbox ja presents a main; no implica activació física. |

Pendents de codi: exportadors autoritzats, comparació econòmica per inscrit amb font de fons, coordinador de lot i items, resum/recovery, UC-053/081, auditoria i revalidació posterior. Pendents de decisions: abast/versió/cursors i consistència entre hosts, permisos del procés, política de reparació i escalat; no inventar equivalències ni escriptures financeres a partir del resum WEB.

Configuració posterior: comprovar parell real `sif_dev/web_dev` o `sif_pre/web_pre`, credencials separades i permisos limitats, esquemes/índexs físics i ledger existents. El worker de projecció referencia `web_test` i PROD `web`, mentre ENVIRONMENTS no confirma WEB TEST i conserva `gestio` fins al tall autoritzat: no usar aquests noms codificats com a autorització de crear BD o activar-los. No s'ha canviat cap flag `SIF_WEB_FACT_RELS_*`, DSN o secret.

Proves d'entorn posteriors: falta d'una font, captures parcials/temporals diferents, mateixa clau/input diferent, run interromput, dos workers, item ja resolt, fallada entre commit WEB i terminal SIF, imports compartits/fraccions/rectificatives i incidència/notificació només després de persistència acreditada. Necessiten entorn aïllat i autorització quan impliquin migracions/activacions.

**DOCUMENTAT:** sí en aquesta branca. **IMPLEMENTAT:** suite nova; diagnòstic runtime només a #926, reconciliador complet no. **PROVAT:** locals anteriors amb FAIL explícit. **VERIFICAT:** només bytes i fixtures locals. **DESPLEGAT:** no. Sense merge, FTP, desplegament, migracions de BD ni flags. UC-082 no acabada.
