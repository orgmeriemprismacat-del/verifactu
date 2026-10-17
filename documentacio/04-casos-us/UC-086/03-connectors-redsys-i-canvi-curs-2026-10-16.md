> **Vigència posterior 16/10/2026:** [revalidació de main i correcció del límit postcommit](04-revalidacio-main-i-postcommit-2026-10-16.md). **SUPERADA PER aquest increment de #927** la hipòtesi que tota excepció de run o runService significa rollback: un commit confirmat preserva el terminal i no s'afegeix FAILED contradictori. La resta d'històric, decisions, límits i dependències d'aquest dossier es conserva.

# UC-086 · Connectors Redsys i canvi de curs

**Implementat en branca #927; UC completa PARCIAL.** Main revisat `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`; pare d'aquest increment `ec980dd3f5818b4a9ee541d6adad5e7e6f2b25ab`. No s'assumeixen integrades les PR obertes. No hi ha merge, rebase, desplegament, FTP, migració, flags ni dades operatives.

**SUPERADA PER aquest increment** la manca absoluta de connector del servei canònic de callback i del canvi de curs indicada al dossier 02. Se'n conserva l'històric: continuen pendents receptor/quarantena, worker, consumidors externs i cobertura universal. Es mantenen DEC-GOV-2026-10-11-01 i les decisions econòmiques vigents; no es canvia una política fiscal o comercial. AGENTS, registre, protocol, dossiers i propietat dels fitxers de 111 PR obertes revalidats.

## Regla i recorreguts implementats

`payment_action_event` continua essent append-only, separat de `payment_transaction`, `payment_allocation`, `enrollment_fund_movement`, documents i cues. Un èxit de fase no declara acabada tota una operació amb diversos commits. REQUESTED es persisteix abans del negoci; el seu UUID es propaga com a CAUSATION_ID dels terminals. El terminal i els efectes de la fase comparteixen transacció. Si falla un event, es desfà la fase i s'intenta registrar el fracàs independentment; si també falla aquest INSERT, pot quedar un intent orfe. Un COMMIT físicament incert requereix conciliació d'entorn, no reintent cec.

| Entrada / consumidor | Recorregut comprovat | Resultat i límit |
| --- | --- | --- |
| `/api/redsys/callback.php` → `RedsysCallbackService::receiveAuthorizedCallback` | La frontera externa autentica; el servei auditat valida payload, bloqueja intenció/notificació, verifica identitat/import/moneda/terminal, persisteix notificació i encola només el primer callback validat. Intenció expirada/no pending va a REVIEW amb incidència. | REDSYS_CALLBACK: QUEUED, REUSED, REJECTED o PARTIAL. És recepció/encuament, no cobrament. Firma invàlida a `receiveCallback` és refusada abans de confiar en el payload. La quarantena de #968 i el worker #994 no queden coberts per aquest connector. |
| `/api/course-changes/preview.php` i `/api/course-changes/manage.php` → `CourseChangeCommandService` | Autenticador intern → preview/confirm/fiscal_complete/academic_complete/status. Cada crida té REQUESTED i terminal propi; conserva request_id autenticat. Preview i status exigeixen identitat/rol; escriptura conserva la llista de rols existent i registra el rol que l'ha concedida. | SEARCH, CREATE_REQUEST, RECONCILE i VIEW. Confirmació/event, evidència fiscal i fase acadèmica/outbox es tanquen amb auditoria dins la transacció de cada fase. Reús → REUSED; 403 → ACCESS_DENIED/REJECTED. No s'auditen aquí errors HTTP previs a invocar el servei. |
| `economic_complete` → `CourseChangeEconomicExecutionService` | Autorització al command → context → rellegir event amb FOR UPDATE → reconciliar fons → executar moviments planificats → event operatiu → transició → projecció → auditoria → commit. | RECONCILE de fase i un event per moviment: REALLOCATE, RECONCILE de crèdit, LINK_REFUND o LINK_COMPENSATION. Conserva UUID_MOVEMENT individual encara que dos moviments siguin del mateix tipus. Devolució/compensació exigeixen UUID_PAYMENT. El replay de fase no recrea moviments. |

La fase econòmica continua usant `CourseChangeFundReconciliationService`, `CourseChangeTargetInvoiceBindingService`, `ManualRefundService`, `CreditBalanceService`, els repositoris de canvi/fons/event operatiu i les regles econòmiques existents. La reconciliació interna detecta transacció activa i no obre un altre BEGIN. `preview`, planner i repositori de canvi no obren transaccions pròpies. Es conserven les comprovacions de saldo, snapshot, destí immutable, idempotència i evidència fiscal. No es recupera cap writer fiscal antic.

La fase acadèmica conserva la validació del resultat acadèmic aportat i la inserció a `notification_outbox`; cap enviament SMTP o crida Moodle s'executa en aquestes proves. La fase fiscal verifica les evidències existents: aquest increment no emet una rectificativa ni substitueix la seva UC. Un terminal de fase no acredita la disponibilitat del PDF, l'acceptació AEAT o la recepció del correu.

**Metadades:** el callback usa correlació `REDSYS:` + SHA-256 de DS_ORDER i actor PROCESS fixat al servidor. No copia el payload, firma o DS_ORDER cru a payment_action_event. El canvi de curs desa UUID de canvi/moviment/crèdit/pagament, fase, estat i tipus d'execució; no hi copia nom, NIF, motiu lliure ni referència de devolució. La persistència de negoci existent conserva les seves evidències. Entorn segons SIF_ENV, amb el mateix fallback local del config canònic. No s'ha aplicat configuració.

El gateway accepta el context causal com a segon argument opcional de `runService`, sense alterar els callbacks anteriors d'un argument. Les metadades `creates_payments=false` / `creates_invoices=false` queden restringides a `audit_scope=TPV_RECONCILIATION`; aplicar-les a qualsevol RECONCILE era fals en una fase econòmica. L'API TPV explicita ara aquest scope.

## Consolidació i procedència per fitxer

| Fitxer necessari d'aquest increment | Classificació | Procedència / criteri |
| --- | --- | --- |
| `sif/src/Service/RedsysCallbackService.php` | ADAPTAT; pendent d'integració | Main blob `fbbbe4430615c08f9d7e659bae877c82e54a1221`. Negoci preservat, frontera transaccional auditada. |
| `sif/src/Service/CourseChangeCommandService.php` | ADAPTAT; pendent d'integració | Main blob `8242e00d6cd571a65f29f186a047aa13b37e7923`. Auditoria per fase, sense wrapper global de saga. |
| `sif/src/Service/CourseChangeEconomicExecutionService.php` | ADAPTAT; pendent d'integració | Main blob `20c920879653da7abd1eb36ebb72358988fb884e`. Mateixes dependències econòmiques, terminal atòmic i moviments individuals. |
| `sif/src/Service/PaymentActionGateway.php` | ADAPTAT | Nucli de #927; scope TPV explícit, resultat ingress Redsys i projeccions mínimes de fase. |
| `sif/public/api/payments/reconcile.php` | ADAPTAT | API de #927; declara scope TPV, sense modificar el servei de #916. |
| `sif/tests/Unit/PaymentActionServiceAuditTest.php` | ADAPTAT | Regressió: RECONCILE genèric no afirma falsament absència de moviments de diners. |
| `sif/tests/Support/RedsysCallbackAuditFixture.php` | NOU | Dobles CLI de persistència i injecció de fallades; no codi productiu. |
| `sif/tests/Support/CourseChangeAuditFixture.php` | NOU | Dobles CLI de domini/repositoris; no acredita regles financeres reals. |
| `sif/tests/run-uc086-redsys-callback-no-db.php` | NOU | Servei real, gateway/context/runner/repositori d'auditoria reals. |
| `sif/tests/run-uc086-course-change-no-db.php` | NOU | Executor econòmic real, dependències econòmiques/BD dobles. |
| `sif/tests/run-uc086-course-command-no-db.php` | NOU | Command real; preview/planner/repositoris/outbox/BD dobles. |

Comparació revalidada: els arbres recursius no truncats de `codi-drive/pay-prisma-cat-canvis-verifactu` (`870e7309e2881571d1c51458106a05ae15d587bd`) i `codi-drive/intranet-nova-canvis-verifactu` (`b4ea13d11a131291baa59cca9540d266c96d4843`) no contenen aquests noms de serveis SIF. `original/` conserva quatre canals legacy, sense arrel SIF. Per això aquests serveis s'adapten des del canònic i no es promocionen còpies antigues. La comparació funcional legacy i els fitxers substituïts/retirats del dossier 00 continuen vigents; una diferència amb l'origen no és per si mateixa un defecte. No es modifica original ni codi-drive. Repositoris/serveis de negoci i les dues rutes de curs es preserven ja consolidats; la seva prova d'integració real continua pendent.

## Dependències bloquejades per altres fronts

| PR / HEAD revisat | Fitxer i defecte UC-086 pendent | Prova exigida al connector |
| --- | --- | --- |
| #968 `71025aacda14bacfa356e7d035ce8f19e5bb5d24` | `sif/public/api/redsys/callback.php`: quarantena signada i refusos externs no invoquen PaymentActionGateway/Writer. El servei adaptat només cobreix l'entrada autoritzada que hi arriba. | Quarantena, clau antiga i reintent: event tipificat, sense confiar en actor/UUID del payload; no registrar cobrament. |
| #994 `8a490c8e3e452db1742441c437ba773bae659e06` | `sif/src/Service/RedsysCallbackWorker.php`: resultat final del processor, locks, efectes postcommit i recuperació de cua no tenen connector payment_action_event. | Cobrament ja compromès + error postcommit → PARTIAL, mai afirmar rollback de diners; replay sense duplicar; terminal en ACK/error/review amb causalitat. |
| #929 `28289e9004adef212c078ba75b03e0a1150735fb` | `sif/src/Service/InstallmentPaymentAuditTrail.php`: requested() continua void i terminals sense CAUSATION_ID de REQUESTED. C-023-01 persisteix. | Dos intents amb IDs iguals i un terminal: només l'altre orfe. Preservar àlies/import/matrícula i proves del front. |
| #908 `8372ecb0cb490743ac89d3965de600f250e8a756` | `sif/public/api/enrollment-cancellations/manage.php`: rutes sense connector PaymentAction; hi ha transaccions de servei i fases pròpies. | Cada devolució/compensació i refús amb intent/terminal; fallada parcial recuperable sense falsejar fases ja compromeses. |
| #1004 `8bf15928394acfdef8e2aa20526dcec0435b40a8` | `sif/public/api/usoc/manage.php`: SifAuditEvent no substitueix la cronologia de cada pagament; no hi ha PaymentAction connector. SUPERADA PER #1004 la referència de propietat a #987. | Per pagador/subresultat: UUID pagament, reús, fracàs i recuperació parcial; sense inventar un únic pagament per tot USOC. |

No s'edita cap d'aquests fitxers ni es publica una alternativa competidora. Els blobs revisats figuren al manifest. El handler CURS, els handlers GRUP/PACK/USOC i els consumidors postcommit han d'encaixar amb el contracte final de #994; no es pot embolcallar tot el worker amb una sola transacció fictícia. La cobertura d'aquests productors, portals/CLI/sync/migració i VIEW_ALLOCATIONS requereix inventari final i connectors explícits; no es dedueix de l'existència del catàleg. L'absència a payment_action_event no implica absència de journals de negoci en aquests fronts.

## Verificació executada i límits

PHP 8.3.6 amb mbstring real, sense config ni connexió operativa. **115 PASS / 0 FAIL PHP**: 40 unitàries del nucli, 24 casos dels cinc endpoints anteriors, 14 callback, 17 executor econòmic i 20 command. **19 PASS SQL sintètics**, **11 lints PHP PASS** d'aquest increment. Inclouen fallada d'auditoria inicial/terminal/submoviment, doble fallada, rollback simulat, COMMIT false, reús, moviment repetit, refusos, saldo canviat i fallada d'outbox. Sortides i SHA-256 al [manifest](../../05-proves-i-evidencies/UC-086/2026-10-16-connectors.json).

**Revisió estàtica:** rutes/constructors, dependències i límits de transacció; tipus de resultat, metadades mínimes, propietat de fitxers i procedència. **Proves executades:** les anteriors, amb dobles declarats. **NO EXECUTAT:** suite global, esquema/MySQL/FK/permisos, concurrència/locks/crash/COMMIT incert, HTTP/HMAC/sessió/CSRF reals, Redsys bancari, fase fiscal nominal contra evidències SQL reals, Moodle/SMTP/PDF/AEAT i hosting/E2E. Es preserven els ajornaments expressos. Cap PASS local certifica CI o entorn.

Abans de GO: integrar/reconciliar les branques amb main; tancar els connectors bloquejats; verificar esquema i permisos d'auditoria, rols de consulta explícits, SIF_ENV i rellotge/timezone, paquets/rutes del hosting, dades històriques i prova de recuperació amb conciliació bancària. Res d'això s'ha activat o migrat. **DOCUMENTAT i IMPLEMENTAT en branca, PROVAT localment segons límits; no integrat, no desplegat i UC-086 encara no acabada.**
