# UC-096 · Pròrroga de pagament fins a la segona setmana

**Tall revisat:** `main@d2ce24affc851bea13b449323e6aaa77aab842ba`, 15/10/2026. **Estat:** auditoria estàtica documentada; circuit de concessió **NO-GO**, no verificat ni desplegat. Aquest dossier no aprova una política nova ni declara la UC completada.

## Objecte, decisions i límit

L'objectiu és concedir una excepció temporal, registrar motiu, autoritat, venciment exacte i resultat, i impedir que una baixa/reclamació posterior ignori una pròrroga vigent. Consultats `AGENTS.md` (blob `c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3`), `00-control/01-governanca/registre-decisions.md`, protocol `DEC-GOV-2026-10-11-01` i `DEC-FRAC-2026-10-11-01/02/05`: el temps acadèmic no genera cobrament, el deute es manté separat, i la traça de pagadors/fraccions s'ha de preservar.

**PENDENT DE DECISIÓ:** cap política UC-096 aprovada i versionada no determina què inicia «segona setmana», el dia/hora límit, festius, tipus d'edició, permisos i revocació, ni l'impacte sobre venciments de factures de grup/empresa. No convertir el nom de la UC en «dia 14» ni «set dies després de la matrícula». Si cal una excepció fiscal, **PENDENT VALIDACIÓ FISCAL**. Qualsevol aprovació requereix nou ID/versionat i, si escau, `SUPERADA PER` explícit.

Històric **conservat, no promocionat automàticament**:
- `documentacio-pendent-validacio/06-fitxes-funcionals/uc-096.md`, blob `2be86b0356798f3f8be962ef977964c681955c88`, esborrany `STRUCTURED_DRAFT_NEEDS_CASE_REVIEW`.
- `documentacio-pendent-validacio/07-uml-integrat/uc-096-prorroga-pagament-segona-setmana.md`, blob `c350f9be536c2aa366f9ad6432c7d0130aba4b6d`, disseny/UML sense regles de còmput aprovades.

**SUPERADA PER AQUEST TALL únicament la fotografia anterior de cobertura**, no pas les regles funcionals o l'històric que continua essent font a contrastar.

## Comparació de codi i procedència

| Component | SHA Git blob del tall | Classificació i decisió |
| --- | --- | --- |
| `intranet/Intranet.php` | canònic `5fbd833c4e04922101ceb49d6df71c00b67d8d7d`; codi-drive `1c264f683a9030c3e9954e0dd69dd6b42aeeef17`; original `80ad7ade3df319607e3ce2bcf5a12d9326b4db13` | **Adaptat**, no restaurar en bloc. La capa canònica empra `LegacyConnexioWeb` en aquesta ruta, però conserva baixes/SMTP/Moodle sense guard UC-096. Diferència respecte a origen ≠ defecte. |
| `intranet/js/facturacio-baixes-segona-setmana.js` | absent en canònic; idèntic codi-drive/original `c84e7ed407d48ea666b6e02c2fff7e9c3a54373f` | **Pendent de promoció condicionada; font no apta**: URL PROD fixa, AJAX múltiples, fals èxit global possible. |
| `intranet/ajax/facturacio/buscarRegistresBaixesSegonaSetmana.php` | absent en canònic; idèntic codi-drive/original `51af5986e215e290cddb2327d7d85a814b018175` | **Pendent de promoció condicionada; font no apta**: sessió i lectura llegada, sense nou contracte. |
| `intranet/ajax/facturacio/updDadesBaixesSegonaSetmana.php` | absent en canònic; idèntic codi-drive/original `191e08834043d79e296e1c180aa2f84207876715` | **Substitució segura pendent**: mutador directe de baixa/correus sense veto, idempotència ni outbox; **no copiar**. |
| `sif/src/Service/DebtClaimPolicy.php` | `845636590b29500940a0736851d41f9d3e1d1ade` | **Ja consolidat UC-012**: `EXTENSION_ACTIVE` veta avisos; fitxer sota correcció de **PR #865 draft**, no duplicar-la. |
| `sif/src/Service/DebtClaimLifecycleService.php` | `0d7807aa8d8b4fd27be88173a2589645ee41a099` | **Ja consolidat per UC-012, però UC-096 absent**: `extension_active` prové de l'entrada, no de registre autoritatiu. |
| `sif/public/api/debt-claims/manage.php` | `e5dcb133a8fb2637589ca10c7ca137ac1afec6b5` | **Ja consolidat però inert**: 503/`return` abans del bootstrap; guard dormant per defecte `BLOCK`. |
| `sif/src/Repository/OperationalEventRepository.php` | `9e9ff9d94460d7b4d4a14b7711f13301d292d5d0` | **Ja consolidat, genèric**: `append()` no és writer de concessions. |
| `sif/database/migrations/2026_09_16_000005_add_operation_lifecycle_tables.sql` | `4a7c29a2e92c7869835d567dcbd971a07abfca8b` | **Ja consolidat, esquema auxiliar**: `academic_economic_state_event` no és registre de pròrrogues. |
| `sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql` | `7853919c63bbe39d712ffb715c89f1283badbdd9` | **Ja consolidat, esquema auxiliar**: traça/baixes no proven bloqueig amb una concessió. |
| Servei UC-096, política exacta de venciment, registre de grants i worker | cap fitxer autoritatiu acreditat al tall | **Funcionalitat absent / pendent de determinar en altres branques no relacionades**. |

Els fitxers llegats comparats són de `codi-drive/intranet-actual/` i `original/intranet/`; **cap fitxer d'aquestes carpetes ha estat editat**. La carpeta `intranet/` és una migració parcial, no prova del que hi ha efectivament instal·lat al hosting.

## Recorregut real i errors

1. `/facturacio/baixes/` fa servir `Intranet.php` i la consulta `cnsRegBaixesSegonaSetnaba`, línies **954–963** de la versió canònica: WEB `inscripcions` + `curs`, `PAGAMENT=0`, `INSC CURS='1'`, `A_PAGAR>0`, `DATEDIFF(CURRENT_DATE,data_reclamacio)>=5` i `ANY>2024`. Aquest és un criteri de **baixa llegada**, **no** la regla aprovada de pròrroga; no prova el cobrament real SIF ni descarta excepcions.
2. La pantalla històrica carrega taula, marca inscripcions, envia `idInsc/motiu` a `updDadesBaixesSegonaSetmana.php`. L'endpoint no es troba a `intranet/` canònic; no es pot afirmar que s'executa avui al hosting. El JavaScript tracta `done()` de peticions paral·leles com si fos confirmació global, sense una conciliació durable per ID.
3. `Intranet::updateSendMsg_Facturacio_Baixes_Segona_Setmana` (línies **34081–34334**) llegeix dades de WEB, revoca accés Moodle, consulta SMTP, avisa el tutor, dona de baixa la inscripció i envia comunicacions a gestió/alumne. L'ordre travessa diversos sistemes sense transacció global ni garantia UC-096: fallada després de Moodle o de correu pot deixar una **baixa parcial**. No convertir l'HTML/`OK` en prova de persistència i enviament complet.
4. `DebtClaimPolicy::evaluate(..., $extensionActive, ...)` veta UC-012 amb `EXTENSION_ACTIVE`, però `DebtClaimLifecycleService::prepareNotice` llegeix `$input['extension_active'] ?? false`. Falta connexió a un registre UC-096 SIF que pugui vetar l'avís de manera **autoritativa en el moment de preparar/entregar**. La ruta HTTP `debt-claims/manage.php` del tall està **incondicionalment tancada amb 503**. No activar `LEGACY_NONE` si poden existir concessions reals.
5. **No localitzat en les fonts canòniques examinades:** entrada de concessió autenticada i protegida contra CSRF, política de data versionada, concessió durable amb idempotència/versió, interbloqueig transaccional amb baixa, worker de venciment, outbox UC-096 i reconciliació postcommit a WEB/Moodle. La presència de taules genèriques o de `PaymentService` no acredita cap d'aquestes postcondicions.

**Dependències acotades:** UC-012 reclamacions, UC-043 recordatoris, UC-095/124 estat amb deute i baixa, UC-082/129 reconciliació i accés al campus. Concessió individual no altera una factura multiinscripció d'empresa, un `DS_ORDER` caducat ni el receptor fiscal.

### Recuperació que s'ha d'acreditar

- Sense rol/consentiment/identificació, data base o regla aprovada: **no concedir** i registrar revisió/denegació correlacionada, sense escriptura fiscal o acadèmica.
- Reintent amb mateixa clau i mateix contingut: reutilitzar el resultat; clau amb contingut diferent o dues aprovacions simultànies: **conflicte**, no segona concessió.
- Baixa concurrent a concessió, venciment o ingrés: rellegir permís, pròrroga, saldo, pagaments incerts i estat acadèmic sota protecció de concurrència; **mai executar amb snapshot antic**.
- Transferència acreditada al SIF però `PAGAMENT` de WEB antic: no tractar-la com a impagament ni generar segon `CHARGE`; reparar només la destinació acadèmica/llegada pendent. Pagament parcial de grup no es pot deduir de l'estat d'una sola matrícula.
- Fallada Moodle/SMTP/outbox: registre de decisió immutable, incidència, resultat parcial i reintent idempotent de l'efecte pendent; no enviar dos correus ni fingir baixa completada.

## Consolidació sense competència amb altres fronts

**PR #821 ja fusionada** (merge `6a68f4aff499b8352dae782f6a2df4bc95f72369`): lifecycle/replay UC-012 existeix a `main`. **PR #865** oberta/draft, head `a97bac263af3d61a9fda8a578622e0b9d46fbdf9`, canvia `DebtClaimPolicy.php` i proves/dossier UC-012: **no s'ha editat ni duplicat**. La correcció de la font no autoritativa afecta `DebtClaimLifecycleService.php`; es deixa com a dependència identificada, no es desenvolupa un altre writer/endpoint competidor.

**Nou lot limitat a codi de proves i documentació:** `sif/tests/Contract/uc096-boundary-no-db.php` i `sif/tests/run-uc096-boundary-no-db.sh`. El contracte read-only inspecciona 503 abans del bootstrap, guard `BLOCK`, veto `EXTENSION_ACTIVE` i absència de tres mutadors legats no segurs. Imprimeix `GAP` si troba flag UC-012 procedent del payload i sempre informa **NO-GO**. **Sis assertions PASS no signifiquen pròrroga funcional**.

## Evidència i proves

- **Revisió estàtica:** contrast de blobs, SQL, UI, endpoint i mètodes del `main` fixat; no prova el hosting.
- **Executat localment** sobre el mateix fitxer nou: PHP **8.4.24**, `php -l` PASS i `bash -n` PASS. Amb **fixture sintètic** (fragments mínims de les tres fonts SIF), contracte **6 PASS / 0 FAIL, exit 0**; en fixture negativa amb promoció artificial de l'endpoint antic, **5 PASS / 1 FAIL, exit 1 esperat**. **Les fixtures no són els fitxers complets de `main`**.
- **NO EXECUTAT:** runner nou sobre checkout real complet, suite PHP/MySQL/HTTP, concurrència, SMTP, Moodle, Redsys, control de permisos, CI d'aquest head, PRE/PROD i proves d'entorn. No es reetiqueten tests anteriors d'altres UC com a execucions UC-096.

En un clon complet de la branca es pot repetir `bash sif/tests/run-uc096-boundary-no-db.sh`. L'objectiu és conservar el límit de seguretat, no habilitar la funcionalitat.

**GO funcional condicionat a:** política aprovada i registrada; servei SIF amb concessió/revocació/venciment autoritatius, versió, idempotència i locks; consulta vinculant a reclamació, baixa i scheduler; notificacions i recuperació fiables; proves MySQL/HTTP/Moodle/SMTP i evidències PRE; configuració, dades, permisos i autorització explícita de desplegament. **Sense merge, FTP, migració ni canvi de flags** en aquest lot.
