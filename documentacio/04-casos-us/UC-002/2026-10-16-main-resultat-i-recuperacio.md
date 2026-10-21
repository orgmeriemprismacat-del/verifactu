# UC-002 — Reauditoria main i recuperació de resultat, 16/10/2026

**Estat: PARCIAL / NO-GO.** Aquest lot continua la candidata #903; no crea una implementació competidora ni fusiona canvis. La revisió és nova i no dona per vàlides automàticament les auditories anteriors.

## Baselines i instruccions revisades

- main: `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`, arbre `4acbe126b9719c44bcd8c030f28129cff73d4df5`.
- #903 OPEN/DRAFT: `6110e2808ada517a52d37796dda195e108357cc4`, arbre `5a35d58bce5776519cc1b366ba221a803baa9ac8`, cap abans d'aquest lot.
- Dependències rellegides: #911 `a864ca1881b2f4d49245587249d0ca4ac48f0de7`; #927 `c3c4d4537b82c900c3634eb07ec1a8623f67c7da`; #902 `7bd5c3344b1dd2eb8cb10776cbb77b44ed3b34e1`; #987 `b37654e74e39c82241c2c7223191110744a70ab9`; #969 `bfcd02a8ac7f6899e2cb66c337d5c6361f45c504`. Són branques, no cobertura integrada. #738/#751 continuen OPEN.
- Llegits AGENTS.md, README arrel, documentacio/README.md, intranet/README.md, sif/README.md, plantilla PR, registre-decisions i protocol. Arbres d'intranet/SIF consultats sense altres AGENTS.md.
- Decisions aplicables: DEC-GOV-2026-10-11-01, DEC-IDEMP-2026-10-12-01, DEC-FRAC-2026-10-11-01..06 i procediment de titularitat PACK/GRUP. No s'aprova cap criteri fiscal nou. El lot corregeix la representació d'una resposta d'execució; no altera emissió, repartiment ni titularitat.
- Històrics UC-002 00-auditoria-baseline i consolidació #543/#393 contrastats. #821 ja integrada: les declaracions històriques OPEN/DRAFT no són estat actual del codi a main.

## Recorregut real i límits

1. **Entrada d'operador**: `/alumnes/pagaments/` està representada per `intranet/alumnes-pagaments.php`, però falta acreditar rewrite/configuració efectiva. Retorna **503 incondicional** abans de sessió, HTML, token o dependències. La presència del JS no fa executable la pantalla.
2. **Preparació no accessible**: sessió, token de pagaments, `LegacyInvoiceReadContext`, permís d'edició, origen, actor i client HMAC. `intranet/Intranet.php`, `inc/comprovarSessio.php`, pàgines/recursos i cercador necessiten completar/revalidar el canal; no importar el legacy en bloc.
3. **Cerca**: `intranet/ajax/alumnes/buscarInfomacioPagament.php` és absent. El precedent codi-drive cerca inscripcions/regals a WEB i consulta SIF; no es promociona sense reconciliar permisos, connexions i contracte de cerca complet. La manca de resultat no pot convertir-se en permís per emetre una factura.
4. **Detall**: `mostrarModalInfoPag.php` és absent a main; #903 prepara POST amb controls i 503 incondicional. Quan sigui validat, `viewInvoice` → API signada → `InvoiceQueryService::view` → `InvoiceReadRepository` + política de visibilitat retorna factura/línies/relacions, moviments, documents/jobs i registre fiscal. La projecció de #903 és més estricta que main.
5. **Comanda**: `efectuarPagament.php` també manté **503 incondicional**. El camí preparat rellegeix factura, decideix ruta i deriva PAY ordinari a `registerPayment`, compensació a `applyCredit`, o emissió+cobrament a esborrany de servidor. No s'acredita el productor/validació integral d'esborranys. Rectificades, reclamacions UC-024, Redsys UC-025, excés UC-104 i reassignació UC-105 conserven circuit separat.
6. **Frontera SIF integrada**: `sif/public/api/payments/register.php` autentica HMAC, valida rols, rebut i dades, prohibeix REFUND/REDSYS/CLAIM/compensació genèrica. `PaymentActionGateway` escriu REQUESTED i executa la transacció; `PaymentService` i `PaymentRepository` gestionen idempotència/rebut extern, validació de payload, savepoints, saldo i locks. Persistència: `payment_transaction`, `payment_allocation`, `payment_external_receipt_claim`, estat econòmic de `factura`, atribució per `PaymentEnrollmentFundAllocationService`/ledger d'inscripció, `payment_action_event`. La lectura SQL de saldo compta CONFIRMED. Revisió estàtica i proves amb doubles PDO **no acrediten** concurrència InnoDB.
7. **Documents/comunicacions**: el cobrament sobre factura existent no justifica nova factura, PDF/QR ni nou registre fiscal; emissió inicial correspon a UC-001. Documents/jobs són projecció de lectura. No s'ha identificat enqueue de notificació de cobrament manual al camí genèric inspeccionat; #902 cobreix transport PACK/REGAL concret, no és prova de productor manual universal. Coordinar #902/#969 i writers WEB sense duplicar-los; requereix evidència de rebut/notificació únics.
8. **Legacy**: els dos mutadors `guardarDadesPagament_ConsultaInformacio.php` i `guardarEnviarDadesPagament_ConsultaInformacio.php` són 410 canònics. El JS de codi-drive `alumnes-mostrar-alumne.js@e2c11a4db8b19b3783ac859a46fabe1ea91dec95` encara demana detall GET i invoca save/save-send antics. El consumidor canònic d'aquesta pantalla no és present; no suposar cutover fet ni copiar el consumidor obsolet.

## Consolidació i procedència

| Fitxer/grup necessari | Classificació al tall | Acció/pendent |
| --- | --- | --- |
| SifPaymentWorkspace.php | Main idèntic a codi-drive: blob 06d007416e9bbb8e924ebd4006e7bc3d97d63867. Adaptat a #903: d0c3bba438d30ba74ce44fd7eb41210688fd3692 | Conservar CONFIRMED, cèntims exactes, atribució i read_integrity de #903; pendent integració |
| alumnes-pagaments.php / efectuarPagament.php | Ja consolidats a main, amb barrera 503; preparació diferent de font | Conservar barrera; adaptar resultat del POST en aquesta mateixa PR |
| js/alumnes-pagaments.js | Ja consolidat a main; millores adaptades a #903 | Canvi mínim per distingir reutilització confirmada de derivació sense cobrament |
| mostrarModalInfoPag.php | Pendent promoció: només #903, amb 503 | Font codi-drive 61a94d9c282d4b74fa2105770b3165e4028f70a9 revisada; original 0813e9e535ebafcb5b7b915fed73bb0cd10f3331 és GET i queda substituït |
| buscarInfomacioPagament.php | Absent canònic; pendent determinar/promoció | Font codi-drive 45761c1d984aa55f0036b48cdbe95b42cd302026; original c5672dfc7b8665ad7459ce32f51a355bc3d7d537; cap còpia nova en aquest lot |
| efectuació GET original | Substituïda | Original ff46d67acc3e3a85ccca76b13b9add6f3d55deb3 versus POST codi-drive c8494ae641e924352e5cb92b81bfd1278761c659; no restaurar escriptura GET |
| Dos mutadors de consulta | Ja consolidats com 410 | No promocionar versions fiscals antigues ni consumidor save/send |
| SifInternalApiClient / context lector / actor / autorització | Ja consolidats com peces compartides | Preservats; disponibilitat de classes no prova sessió/ACL/HMAC funcionals |
| PaymentService / PaymentRepository | Ja consolidats i preservats | Blobs main 7688c46987764e4b2bb23aaf5e269755c61aa20e / 4071b452edd61bfe9c9f59756daf01061ef8c104; no restaurar fonts antigues |
| SifPaymentCommandResult.php + prova | Adaptació nova a #903 | Orquestració d'acusament i relectura, sense escriptura pròpia ni reintent automàtic |
| Dossiers UC i fonts retirades | Històric conservat | Addenda revalidada; no promoció massiva de documents |

`original/` i `codi-drive/` no es modifiquen. Diferent de l'origen no significa incorrecte: CSRF, API SIF i retirada GET són adaptacions necessàries.

## Defecte corregit i recuperació

El POST main acceptava qualsevol resposta amb HTTP no-error encara que faltés `ok=true`; afegia després `mutation_performed=true`. Si la relectura llançava després d'un COMMIT, el catch deia `mutation_performed=false`. Ambdues respostes eren enganyoses.

**SUPERADA PER aquesta correcció, només a #903**, la semàntica del POST que assimilava HTTP no-error a cobrament confirmat o error de relectura a absència de cobrament.

- Helper executa la comanda una sola vegada. Confirmació exigeix HTTP enter 2xx, `ok === true`, UUID_PAYMENT vàlid i booleà `idempotency_reused`, contracte contrastat amb PaymentService, CreditBalanceService i InvoiceService. No promet prova bancària pel simple estat CONFIRMED.
- Resposta ambigua/timeout/error: `ok=false`, `command_confirmed=false`, `mutation_performed=null`, `recovery_required=true`. No es dedueix rollback ni es repeteix el writer. Conservar comanda/referència, consultar el rebut SIF i resoldre conflictes abans de qualsevol reintent.
- Resposta reconeguda: UUID preservat, `command_confirmed=true`; `mutation_performed=false` en reutilització idempotent. El JS la presenta com a reutilització correcta i no com a derivació.
- Relectura absent/corrupta/fallida: el resultat confirmat roman vàlid, `workspace=null`, `workspace_refresh_required=true`. No es repeteix el cobrament. Un resultat parcial de lectura mai habilita mutació.
- La prelectura del POST exigeix també `ok=true`, HTTP explícit i identitat exacta de factura. No s'ha executat el camí HTTP protegit després del 503; l'orquestració sí amb callbacks sintètics.

## Proves executades i límits

Entorn: PHP CLI 8.3.6, Node local. Materialització selectiva dels fitxers del cap #903 i dependències main fixades; **no és checkout integral ni CI**.

| Ordre/prova | Resultat |
| --- | --- |
| bash intranet/tests/run-uc002-tombstones.sh | PASS: 237 comprovacions (4 tombstones, 11 modal fixtures, 11 handoff fixtures, 60 projecció, 56 atribució, 42 multiinscripció, 28 integritat, 4 detall, 21 resultat nou) |
| node intranet/tests/uc002-read-integrity-ui.test.cjs | PASS: 7; inclou reutilització sense nova mutació, resultat ambigu conservant comanda i derivació UC-104 |
| php -l del POST/helper/prova; bash -n del runner | PASS; JS parsejat pel test CJS |
| GET/POST/PUT CLI contra pàgina i POST | PASS: 6 respostes 503 abans de dependències; no és HTTP real |
| sif/tests/run-uc002-confirmed-balance-offline.php sobre main | PASS: 9; SQL amb PDO doble i parser real |
| sif/tests/run-uc002-payment-status-strict-cents.php sobre main | PASS: 11 |
| sif/tests/run-uc002-receipt-guard-offline.php sobre main | PASS: 3 (també formen part del runner de rebuts) |
| sif/tests/run-uc002-receipt-unit.php sobre main | FAIL d'execució: 20 PASS / 9 FAIL per mb_strlen absent |
| sif/tests/run-uc002-audit-context-offline.php sobre main | FAIL d'execució: 0 PASS / 9 FAIL, els mateixos nou casos sense mbstring; no sumar-los com errors nous |

No s'ha substituït mb_strlen per un polyfill ni s'ha relaxat el validador per obtenir PASS. Cal PHP amb **mbstring** per repetir les proves d'auditoria. Sense **pdo_mysql**/MySQL disponible: transaccions reals, dos operadors, idempotència concurrent i rollback són **NO EXECUTAT**. Browser/DOM real, HTTP signat, sessió/CSRF/ACL, SMTP, PDF/QR, AEAT i hosting/PRE/PROD **NO EXECUTAT**; es mantenen les verificacions d'entorn ajornades. No s'ha acreditat CI del nou cap.

Defecte de cobertura addicional, sense confondre'l amb funcionalitat absent: `sif/tests/Unit/SifPaymentWorkspaceTest.php@7c2d108121ab26ea32a9e82f26a20143c839256f` encara referencia `dirname(__DIR__, 3)/codi-drive/...`, que resol sota sif/. No és prova del helper canònic actual. Les suites intranet sí executen el helper real de #903. Reconciliar aquest test històric amb #738/#751 sense restaurar-ne expectatives antigues.

## Què falta per completar UC-002

- Integrar/revalidar #903 i els deltes explícits #738/#751; aquesta PR continua DRAFT. No aplicar fonts antigues al nucli preservat.
- Cercador SIF/WEB, canal complet amb menú/sessió/recursos/permís, modal legacy i tall coordinat dels GET.
- Repartiments parcials, descomptes separats i variants de pagadors: no ampliar el helper per suposicions. PACK/GRUP i les seves PR d'integració continuen fronts separats.
- UC-024/#911, UC-086/#927, writers WEB i notificacions #902/#969/#987: verificar contractes/productors sense duplicar-los.
- Proves MySQL: un sol UUID/rebut sota concurrència, reús exactament amb les mateixes assignacions, conflicte de rebut, rollback complet i recuperació després de COMMIT/HTTP ambigu.
- Configuració posterior: rutes i DocumentRoot, origins WEB/INTRA/PAY del mateix entorn, rols i sessió, secrets HMAC externs, esquema existent, custòdia i outbox. No s'afirma estat de les BD reals ni migració històrica pendent a partir de notes antigues.
- Qualificació fiscal de casos excepcionals i atribució especial: **PENDENT VALIDACIÓ FISCAL** quan pertoqui; cap regla nova aprovada en aquest lot.

**DOCUMENTAT:** sí. **IMPLEMENTAT:** només branca #903. **PROVAT:** local acotat amb FAIL d'entorn explicitats. **VERIFICAT/DESPLEGAT:** no. No merge, desplegament, FTP, DDL, migració, secrets ni flags. UC-002 no es declara acabada.
