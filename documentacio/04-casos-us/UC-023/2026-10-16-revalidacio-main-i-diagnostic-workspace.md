# UC-023 — Revalidació independent de main i diagnòstic workspace (16/10/2026)

**Estat:** UC GLOBAL PARCIAL / NO-GO operatiu. Aquest tall no integra #929 ni #903, no desbloqueja la intranet i no equival a l'auditoria funcional superada. **No hi ha merge, desplegament, FTP, migració ni canvi de flag.** L'única incorporació d'aquest lot és una diagnosi SQL de només lectura, preparada per a la verificació posterior.

## Font de veritat i SHA fixats

- Repositori: `orgmeriemprismacat-del/verifactu`. `main@d86dbe48e24dc3156296b071f99cc0354ad4f418` (16/10/2026); instruccions `AGENTS.md` i `sif/README.md`.
- Governança contrastada: `00-control/01-governanca/registre-decisions.md`, `PROTOCOL-DECISIONS-2026-10-11.md`, `DECISIONS-FRACCIONAMENT-2026-10-11.md` (DEC-FRAC-2026-10-11-01..06), i `sif/config/ENVIRONMENTS.md`.
- Dossier canònic existent al tall: `documentacio/04-casos-us/UC-023/`; històric `documentacio-pendent-validacio/06-fitxes-funcionals/uc-023.md@f9e29edec7995d69ef458e0b6ee48f50a26386ef`. No es promociona literalment.
- PR #929 **OPEN/DRAFT, no integrada**: `28289e9004adef212c078ba75b03e0a1150735fb`, merge-base amb main `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`. Comparada amb main: 2 commits per davant, 102 per darrere; no interpretar la compilació sobre l'antiga base com una prova del main nou.
- PR #903 **OPEN/DRAFT, no integrada**: `fbb3e7977703031fc719317368dfbe58dc37216d`, merge-base `d2ce24affc851bea13b449323e6aaa77aab842ba`. Comparada amb main: 47 commits per davant, 369 per darrere. És el **consumidor propietari** de la derivació UC-023.

## Regla revalidada

Una fracció de cobrament confirmada s'assigna només a una cobertura fiscal vàlida i amb saldo. Si la factura prèvia és completa, no es crea cap F1 nova per la fracció. Si manca cobertura, l'emissió de la part descoberta —quan legalment correspongui— requereix el seu executor fiscal propi. Ni un inici/final acadèmic ni una anotació manual creen per si sols un cobrament, una F1 o una devolució. Es mantenen la matrícula exacta, referència real, import en cèntims, titularitat acreditada, descomptes i traça de lots. DEC-FRAC-2026-10-11-01..06 segueixen vigents; cap decisió fiscal nova.

**SUPERADA PER DEC-FRAC-2026-10-11-01** l'antiga prohibició universal de fraccions quan ja hi ha qualsevol factura. **SUPERADA PER #929 + #903, només en branca**, la conclusió anterior que no hi havia client específic ni derivació de l'AJAX. Aquestes superacions no són merge ni activació.

## Recorregut llegit, fronteres i recuperació

1. Entrada: `intranet/alumnes-pagaments.php`, JS i `intranet/ajax/alumnes/efectuarPagament.php`. A main el formulari i l'AJAX conserven 503 incondicional. La branca #903 manté aquest tall, sessió/ACL/POST/CSRF i la relectura autoritativa SIF; només després decidiria `is_installment`.
2. El `SifPaymentWorkspace` de #903 construeix `CHARGE / INTRANET`, una assignació `INSTALLMENT_PAYMENT`, `inscription_id` exacte, referència bancària i `INTRANET|PAGAMENT|COMMAND:<UUIDv4>`, preservant import, data, actor i el payload a recuperar. No deduir que la pantalla arriba aquí mentre retorni 503.
3. #903 deriva la fracció a `SifInternalInstallmentClient` de #929; el client original de `codi-drive` no es copia en bloc. El connector adaptat reutilitza `SifInternalApiClient` i signa `POST /api/payments/installment.php`, contracte `UC023-WORKSPACE-V1`, sense fallback a la ruta genèrica, sense redireccions ni URL de producció implícita.
4. L'endpoint canònic de main `sif/public/api/payments/installment.php@a9b3dbe551139fe7ca6d7e0d3309c3a4f00e5ef8` autentica HMAC, nonce i actor; `InternalInstallmentPaymentGateway` (#929) valida rol, envelope i identificador únic i imposa el `created_by` autenticat.
5. `ManualInstallmentPaymentPayloadBuilder` i `ManualInstallmentPaymentService` (#929) conserven la clau/hash/atribució originals i rebutgen etiquetes, import, referència i matrícula incompatibles. `PaymentService@7688c46987764e4b2bb23aaf5e269755c61aa20e` i `PaymentRepository` apliquen locks/idempotència/pendent i graven `payment_transaction`, `payment_allocation`, estat de cobrament i relació amb `fact_rels`. La part manual no emet F1.
6. `InstallmentEnrollmentFundAllocationService@5d20a1d5c7eed24b57baa7ea89da85b0a127c940` és el mateix writer de fons del registre genèric: `enrollment_fund_movement` amb `EXTERNAL_ALLOCATION` i clau per UUID de cobrament+matrícula. #929 el crida **abans de l'auditoria positiva, dins la transacció**. Si falla, rollback del cobrament nou; els reusos conserven el mateix UUID i lot.
7. `InstallmentPaymentAuditTrail` descriu REQUESTED, REJECTED/FAILED i SUCCEEDED/REUSED a `payment_action_event`, `operational_event` i `sif_audit_event`, amb límits best-effort quan fins i tot falla la mateixa auditoria.
8. Recuperació: 405 mètode, 401/403 autenticació i rol, 422 format, 409 conflicte d'idempotència/cobertura i 503 canal indisponible. ACK/timeout ambigu no prova rollback, no autoritza un segon POST automàtic; #903 gestiona relectura/resultat i manté UUID confirmat després d'una relectura fallida. Un payload canviat no reutilitza silenciosament el cobrament.
9. Documents/notificacions: PDF/QR/AEAT només pel camí fiscal que emeti realment la factura. Cap correu ni sincronització WEB queda provat per l'existència d'aquest servei; el consumidor #903, els fronts de notificacions/projecció, PACK/GRUP/USOC i lifecycle (#702) mantenen el seu propi GO i responsabilitat.

## Procedència i tractament dels fitxers

| Peça | Classificació al tall | Motiu |
| --- | --- | --- |
| `intranet/SifPaymentWorkspace.php@06d007416e9bbb8e924ebd4006e7bc3d97d63867` | JA CONSOLIDAT a main respecte de `codi-drive` | Blob idèntic; #903 en modifica el consumidor, no tocar aquí. |
| `intranet/SifInternalInstallmentClient.php` | ADAPTAT en #929, PENDENT DE PROMOCIÓ | Origen `codi-drive/intranet-actual/SifInternalInstallmentClient.php@2becdf0c77a95c0cdaba74c6b66d182398de8bdc`; nou blob `fd449ad70ba616c81100fa74bdf7092cf7d3218e`; HMAC compartit i pin d'entorn. |
| `sif/src/Service/InternalInstallmentPaymentGateway.php`, `ManualInstallmentPaymentPayloadBuilder.php`, `ManualInstallmentPaymentService.php`, `InstallmentPaymentAuditTrail.php` | BASE MAIN, ADAPTATS EN #929, PENDENTS DE PROMOCIÓ | No crear writer competidor ni restablir clau de pagament legacy al workspace. |
| `sif/src/Repository/PaymentRepository.php` | BASE MAIN; delta controlat en #929 | Validació d'assignació `INSTALLMENT_PAYMENT` i propietat; conservar saldo/lock/hash. |
| `intranet/ajax/alumnes/efectuarPagament.php`, `intranet/alumnes-pagaments.php`, JS | ADAPTATS, CONSUMIDOR EN #903, PENDENT DE CUTOVER | Barreres 503 intactes. |
| `original/intranet/ajax/alumnes/efectuarPagament.php@ff46d67acc3e3a85ccca76b13b9add6f3d55deb3` | SUBSTITUÏT | GET i mutació fiscal legacy; no restaurar. |
| `documentacio-pendent-validacio/06-fitxes-funcionals/uc-023.md` | HISTÒRIC, PENDENT DE REVALIDACIÓ SI ES PROMOU | Font no executable; dossier actual té prevalença. |
| `sif/database/diagnostics/2026_10_16_uc023_workspace_installment_readonly.sql` | NOVA DIAGNOSI D'AQUEST LOT | No DDL, ni INSERT/UPDATE/DELETE, ni canvi de flags. No cobreix el writer executable. |

## Diagnòstic incorporat i comprovació

Tres consultes SQL de només lectura sobre una **còpia controlada SIF MySQL 8**:

- A. Detecta CHARGE confirmats etiquetats com a fraccions amb canal/mètode/referència/única factura/import o assignació incompatibles.
- B. Detecta import i cardinalitat de lots `EXTERNAL_ALLOCATION` no reconciliats amb la fracció.
- C. Detecta lots sense línia de la factura o sense origen `INSCRIPCIO` a `fact_rels`.

Aquestes consultes **no poden detectar una intenció de navegador falsament reetiquetada com a cobrament ordinari**; aquesta amenaça s'ha de provar al gateway/validador i amb MySQL. Es conserva el diagnòstic general de lifecycle del 11/10 i 12/10: no s'ha duplicat l'executor ni s'ha promès reparació automàtica.

**PASS verificat d'aquest lot:** inspecció estàtica de les tres sentències com a `SELECT` sense verbs DML/DDL de primer nivell; correspondència de columnes contrastada amb migracions versionades. **NO EXECUTAT aquí:** parser MySQL/execució de les consultes, `php -l`, suites PHP del repositori i integració MySQL. La inspecció estàtica no prova l'execució SQL ni el desplegament.

**Evidència declarada en les branques, no repetida en aquesta revalidació:** #929 documenta 24 unitàries SIF, 52 comprovacions de payload, 18 connector, 10 captura signatura i 12 lints. En combinació, #903 documenta 15 proves de derivació i 21 proves de resultat/ACK. No sumar aquests PASS com E2E ni com proves executades pel nou tall; els estats CI de HEAD consultats no aporten verificació concloent.

**Estat CI observat en aquesta revalidació (no és una prova funcional reproduïda):** GitHub Actions mostra `conclusion=failure` per `Reviewed course installment integration` i `SIF checks` al HEAD de #929, #903 i al commit `3f1e47f5b204b410623348262d61a273756ccc37` d'aquest lot. A la inspecció de jobs les etapes són `steps=null`, i la consulta individual retorna `steps=[]`; no es pot identificar cap prova PHP/MySQL executada ni atribuir la fallada al codi de la UC. **CI: FAIL administratiu/runner observat. Proves del job: NO EXECUTAT o no evidenciat, no FAIL de test.** Cal resoldre la disponibilitat de runners/logs abans d'acceptar els gates.

## Pendents que no s'han de resoldre en competència

- **Codi d'UC-023 ja cobert per #929:** validar la rebase sobre main i les proves de l'envelope, builder, auditoria, guard, saldo, duplicats, error després del COMMIT, rollback de lots, HMAC/nonce i concurrència. Punts de prova: `sif/tests/Integration/InternalInstallmentPaymentGatewayTest.php`, `ManualInstallmentPaymentServiceTest.php`.
- **Consumidor i notificacions en #903 i fronts relacionats:** `intranet/ajax/alumnes/efectuarPagament.php`, `SifPaymentWorkspace.php`, `intranet/tests/uc023-command-routing-test.php`; validar ACL/CSRF, persistència de `command_id`, doble submit, recuperació d'ACK i visibilitat de l'error. El 503 no es retira aquí.
- **No resolt globalment:** primera factura d'avançament quan manca cobertura, fracció després de rectificació/canvi/baixa/compensació, PACK/GRUP compartits i repartiment USOC, evidències de notificació i projecció WEB; respectar gates i l'issue transversal #702.
- **Entorns:** fixar `SIF_ENV`, `SIF_INTERNAL_INSTALLMENT_URL`, `SIF_INTERNAL_INSTALLMENT_SIGNED_PATH=/api/payments/installment.php` i credencials HMAC privades per entorn (DEV `pay-dev.prisma.cat`, TEST `pay-test.prisma.cat`, PRE `pay-pre.prisma.cat`, PROD `pay.prisma.cat`). No configurar cap secret aquí ni inferir que hi ha BD o canal operatius.
- **Proves posteriors:** MySQL 8 aïllat amb dos processos, 0,01/0,02 i saldo concurrent, replay genèric→dedicat, factura única, rebut únic, lot únic, auditoria terminal, fallada postcommit, HTTP/TLS, navegador, permisos, documents/outbox si hi ha emissió i PRE abans de GO. No fer migracions ni activar flags sense autorització.

**Resultat:** codi funcional acotat en #929/#903, no integrat; comprovació estàtica i diagnòstic incorporat en una PR documental/tècnica independent. UC-023 continua PARCIAL/NO-GO.

## Actualització 17/10: diagnòstic per a la ruta manual directa #929

El receptor #929 ara proposa el mateix writer de lots per **altes directes noves** i per a les del workspace. Per no confondre aquesta implementació en branca amb `main`, s'amplia la diagnosi de 3 a **5 sentències SELECT**, sense DML/DDL ni execució a cap BD:

- D. Per `MANUAL|FRACCIO|EVENT:%`, quadratura independent dels totals de `payment_transaction`, `payment_allocation` i `enrollment_fund_movement`, amb cardinalitat d'una assignació i un lot i la mateixa factura. Les sumes es calculen en subconsultes agregades per separat per evitar duplicació quan es fan JOIN.
- E. Validació de línia fiscal i `fact_rels` de la matrícula associada als lots de la mateixa ruta.
- `MANUAL|FRACCIO|ID_INSC:%` **no** es tracta com una alta nova: és històric amb idempotència ambigua, només replay. La seva atribució pot requerir `REVIEW_REQUIRED` i conciliació, mai backfill automàtic.
- El diagnòstic **no** converteix `#929` o `#903` en integrades ni resol el lifecycle #702.

**PASS estàtic:** 5/5 sentències detectades com `SELECT` i cap ordre DML/DDL al nivell de sentència. **NO EXECUTAT:** MySQL 8, validació de la sintaxi al motor, resultats en còpia controlada, proves de dos processos. L'índex SQL de `factura_rectificacio.UUID_FACTURA_RECTIFICADA` i l'ordre de locks dels writers de rectificació han de contrastar-se abans de l'activació del nou guard de #929, sense migració executada aquí.

---

## Revalidació selectiva 21/10/2026 — SUPERADA PER AQUEST TALL la baseline de Git del 16/10

**Tipus de canvi:** reconciliació de la **mateixa PR #1022** sobre un tall nou de `main`, no una fusió ni una habilitació funcional. La descripció anterior (SHAs del 16/10, 3 SELECT inicials i els seus PASS) es conserva com a **històric**. La versió ampliada de **cinc** SELECT ja estava publicada a la branca i es manté sense canvis de bytes.

- **Main fixat:** `38b9f05253c668960c848f3a91224ff63683ff0a` (arbre `bf1306bb44d9e334411622f359332e6d76c557d8`).
- **PR #1022 anterior:** `7bc3972ed3a00a1ed4736c69d2cfd3d90fbef31f` (dos camins propis, tots dos absents a `main`). Històric immutable conservat a `archive/uc023-1022-before-main-reconciliation-20261021`. L'estat de codi d'aquest dossier és **en branca**, no integrat.
- **Altres propietaris reconsultats** (21/10): #929 `0a0751fe1a68fd19e22f0f60b9903735510fc0ed` (receptor, identitat, primer rebut i handoff), #903 `c88afcfd20e218b9250c0d88f2f4c614721a8ae0` (consumidor, ACK, notificacions i projecció WEB), #1145 `c96fb425c4b2dc3a24ef9ef6879acea703c740b0` (inspector d'evidència read-only i regressions): tots **OPEN/DRAFT, sense merge** al tall. #1083/#1067 conserven la dependència de l'emissor fiscal MANUAL; #702 conserva les proves de lifecycle. Cap d'aquests fitxers no es modifica.
- **Regla aplicable:** DEC-FRAC-2026-10-11-01..06 i DEC-GOV-2026-10-11-01. Un cobrament confirmat assigna només la cobertura fiscal vigent; una F1 nova per la part descoberta requereix emissió legal i atòmica pròpia, no el diagnòstic d'aquesta PR. **PENDENT VALIDACIÓ FISCAL** per les excepcions aplicables i la proposta DEC-INT-FRAC.

### Recorregut i procedència revalidats

`intranet/alumnes-pagaments.php` i `intranet/ajax/alumnes/efectuarPagament.php` continuen amb 503 incondicional a `main` **abans del dispatch**. L'AJAX de `original` (`ff46d67acc3e3a85ccca76b13b9add6f3d55deb3`) usava GET i mutació legacy: **SUBSTITUÏT**, no restaurar. `codi-drive/intranet-actual/SifInternalInstallmentClient.php` (`2becdf0c77a95c0cdaba74c6b66d182398de8bdc`) és referència; la versió adaptada és **pendent de promoció en #929**. `intranet/SifPaymentWorkspace.php` (`06d007416e9bbb8e924ebd4006e7bc3d97d63867`) existeix a `main`, però el consumidor actual continua bloquejat i #903 en prepara la derivació dedicada. `sif/public/api/payments/installment.php` (`a9b3dbe551139fe7ca6d7e0d3309c3a4f00e5ef8`) i els serveis HMAC/pagament existeixen a `main`, amb delta de #929 no integrat. `ConfirmedReceiptInvoiceRoutingPolicy.php` (`71525c2c8c6508de45353a4d9f9cbf7589af0017`) és planificador pur, no emet ni cobra.

**Errors i recuperació:** 503 de tall al canal; 405/401/403/422/409 al límit del SIF segons mètode, autenticació, entrada, rol i conflictes. Un ACK ambigu després de COMMIT exigeix consultar la identitat immutable i recuperar/projecció, **no repetir CHARGE/F1**. Cobraments manualment anotats sense atestació bancària independent no autoritzen emetre una F1. Els registres en `payment_transaction`, `payment_allocation`, `enrollment_fund_movement`, `factura`, `fact_rels`, `payment_action_event`, `operational_event` i `sif_audit_event` requereixen concordança; PDF/QR/AEAT, avisos i WEB són fluxos posteriors de propietaris separats, no resultat garantit d'un SELECT.

### Canvi material i proves d'aquest tall

| Camí | Classificació | Evidència |
| --- | --- | --- |
| `sif/database/diagnostics/2026_10_16_uc023_workspace_installment_readonly.sql` | **Pendent de promoció, preservat byte-idèntic** | Git blob `8a60422244c87d592a6722d4ae5dcc1c8daf1904`; SELECT A-E |
| Aquest dossier | **Adaptat** | Apèndix de vigència i traçabilitat; antecedents conservats |
| `sif/src/Service/InstallmentEnrollmentFundAllocationService.php` | **Ja consolidat a main** com a servei base | `5d20a1d5c7eed24b57baa7ea89da85b0a127c940`; no prova E2E |
| Endpoint/serveis de #929, consumidor de #903 i inspector de #1145 | **Pendent de promoció del delta a les PR propietàries** | No es copien ni es dupliquen aquí |

**PASS — revisió estàtica:** 5/5 sentències SQL del blob de #1022 comencen amb SELECT i no contenen ordres DML/DDL en el cos net de comentaris; els cinc SELECT referencien `payment_transaction`. Això **no és** parseig pel motor ni prova sobre dades. **NO EXECUTAT en aquest tall:** PHP/unit, proves MySQL 8 (incloses dues sessions i snapshot), HMAC/HTTP, navegador, correu/SMTP, PDF/QR/AEAT, CI acreditada i DEV/TEST/PRE/PROD. No traslladar com a PASS d'aquest SHA els resultats històrics d'altres branques. **UC global: PARCIAL / NO-GO** per font verificable de rebut MANUAL, emissor fiscal MANUAL atòmic, consumidor, migració/credencials aïllades i verificació conjunta. Sense merge a main, BD, flags, FTP o desplegament.


### Correcció additiva del 21/10/2026 — vincle de la mateixa línia, no només factura

**SUPERADA PER AQUEST INCREMENT** la frase anterior que el SQL de la PR es conservava byte-idèntic: la primera reconciliació preservava el blob original `8a60422244c87d592a6722d4ae5dcc1c8daf1904`, però la inspecció de C i E ha identificat un **fals negatiu reproduïble** que exigeix aquest canvi selectiu en el mateix fitxer i la mateixa PR #1022.

**Defecte precís:** C i E comprovaven que existeix un `fact_rels` amb la mateixa factura i matrícula, però no que `fact_rels.ID_FACTURA_LINIA = enrollment_fund_movement.ID_FACTURA_LINIA`. Si la inscripció tenia un ORIGIN vàlid en una altra línia **de la mateixa factura**, o una relació d'origen sense ID de línia, un lot sobre una línia no acreditada no sortia com a anomalia. El DDL de `sif/database/migrations/2026_06_02_000001_create_sif_core.sql` declara la columna i la FK de `fact_rels.ID_FACTURA_LINIA`; `EnrollmentFundMovementRepository` canònic ja verifica aquesta coincidència. No confondre «existència d'una relació a nivell de factura» amb titularitat del lot a nivell de línia.

**Canvi:** només s'afegeix `AND r.ID_FACTURA_LINIA = m.ID_FACTURA_LINIA` en C i `AND rel.ID_FACTURA_LINIA = m.ID_FACTURA_LINIA` en E. A, B i D romanen literalment iguals. Cap mutació econòmica o backfill, cap writer nou ni relaxació de la propietat; els ORIGIN històrics sense línia queden **REVIEW_REQUIRED per diagnòstic**, no es reparen automàticament.

**Prova executada, independent de MySQL:** microregressió sintètica SQLite amb les condicions de C i E, mateixa factura i matrícula i tres variants d'ORIGIN cadascuna: línia d'altra inscripció, línia correcta i `ID_FACTURA_LINIA=NULL`. **6/6 resultats previstos PASS:** en C i E, la consulta antiga oculta els dos primers errors de propietat (línia aliena i NULL), la nova retorna les anomalies; amb línia correcta, ambdues no retornen anomalia. **Revisió estàtica de la font completa del nou SQL:** 5/5 sentències SELECT sense DML/DDL i els dos predicats de línia presents. **NO EXECUTAT:** les cinc consultes completes contra MySQL 8, PDO real, concurrència, BD d'entorn o E2E. SQLite és només una reproducció parcial del predicat, no certificació MySQL ni aprovació de dades.

L'històric del blob anterior queda a `archive/uc023-1022-before-main-reconciliation-20261021`; el tall intermedi sense correcció també és consultable pel seu commit. Aquest fix no canvia DEC-FRAC, #929/#903/#1145 ni els 503. **PR #1022 encara en branca DRAFT, UC-023 PARCIAL/NO-GO**; no merge, DDL, flags, dades reals, FTP ni desplegament.

---

## SUPERADA PER — tancament de lot read-only de #1022 (21/10/2026)

La fotografia anterior de l'SQL sense comprovació d'import positiu i de referència directa queda **SUPERADA PER [el dossier de tancament del lot](2026-10-21-tancament-diagnostic-readonly.md)**. Aquesta indicació només actualitza l'estat de **#1022**, no DEC-FRAC ni la situació del consumidor i l'emissor fiscal. La correcció es publica en la mateixa branca amb proves sintètiques i workflow propi; **no** està integrada a `main`, ni s'han executat les cinc consultes completes a MySQL8. Es mantenen tots els SHA i els PASS històrics de més amunt com a evidència datada, no com a certificació del nou lot. **UC global PARCIAL / NO-GO**; cap merge, deploy, migració, flag, FTP ni dades reals.
