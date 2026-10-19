# UC-002 — Reauditoria del recorregut i consolidació acotada (19/10/2026)

**Estat global: PARCIAL / NO-GO.** Aquest document és una reauditoria independent del recorregut «Registrar pagament sobre factura existent» i un lot de regressió de les barreres de desactivació, no una declaració de finalització, d'integració dels fronts oberts o de desplegament. **Cap merge, FTP, DDL, dada real, flag, SMTP o emissió fiscal d'aquest lot.**

## Revalidació concurrent — 19/10/2026, després del lot #1180

**Aquesta nota SUPERa únicament els HEAD puntuals dels fronts aquí indicats**, no les decisions o evidències històriques. El `main` continua a `2e896a69ed75921cf65d157b1264f8590341eec5` i cap front següent és fusionat.

- **#929** ha avançat de `8407a81ddfcf5f405db58c2a3fbf447ff6a2a5f6` a **`5909043f451a4b128efad8d09e1994cfe967f5e9`** (7 commits, quatre paths canviats). Ara incorpora `ManualFirstFractionFiscalDraftBuilder.php@fe794bb445425a28f4c1171209199f3c56d68bc6`: candidat de F1 no emissible derivat del contracte congelat i els descomptes. **SUPERADA PARCIALMENT** la manca de constructor de draft; **NO SUPERADA** la manca de font independent de rebut, fiscalitat confirmada i emissor MANUAL atòmic. No confondre el nou builder amb un F1 real, ni donar per executats els 33 casos definits del runner. [Dossier propietari](../../UC-023/2026-10-19-esborrany-primer-rebut-sif-congelat.md), només en branca #929; enllaç directe: https://github.com/orgmeriemprismacat-del/verifactu/blob/5909043f451a4b128efad8d09e1994cfe967f5e9/documentacio/04-casos-us/UC-023/2026-10-19-esborrany-primer-rebut-sif-congelat.md.
- **#946** ha avançat de `5e5602c31aa8d769527f714faf399ff309d95ec9` a **`f5549856724066eb0c1c5b7cdbcf14e9d655ddf5`**, cinc commits sobre journal, contractes offline i workflow. Continua OPEN/DRAFT: cap projecció WEB del seu front no és integrada per aquest fet, ni autoritza DDL/flags.
- **#903**, **#1167**, **#1016**, **#1130**, **#969** i **#911** continuen amb els HEAD observats en aquesta auditoria, OPEN/DRAFT i sense merge. No s'han editat els fitxers propietaris.
- **#1180** publica una gramàtica PHP de barrera, el seu runner separat, dues consultes SQL SELECT-only, el test SQLite in-memory de 10/10 i aquest dossier. Cap dels cinc paths propis coincideix amb els fitxers canviats dels fronts verificats.

## 1. Fonts i SHA fixats

- Repositori: orgmeriemprismacat-del/verifactu; base immutable de la revisió: **main 2e896a69ed75921cf65d157b1264f8590341eec5** (19/10/2026).
- AGENTS.md: blob 8ece6077a291e927a528219a3fc70a4564fadaef. Registre canònic de decisions: fd9149ae82170c54cc174c7e6f7acbd4b96b0712. Decisions de fraccionament: 1138901b8c50c0509c0cb8d7f348af2787dd7a06. Consultats README principal, intranet/README.md, documentacio/README.md i dossier UC-002 de main.
- **#903** (workspace, cerca, cobrament i projecció WEB): 41234523f95b6f5006b3a6f4c5ecde37f45bd493; OPEN/DRAFT, no integrada.
- **#929** (UC-023 ruta dedicada, fraccions, gate primera F1): 8407a81ddfcf5f405db58c2a3fbf447ff6a2a5f6; OPEN/DRAFT, no integrada.
- **#1167** (modal antic, notes i outbox retingut): 704bfbcb956ccf44667ba3f348bfd5550ef62326; OPEN/DRAFT, no integrada.
- **#1016** (prova del workspace canònic): 6cb7e9f65124cdbda8b50a52d4306bc3c5117430; OPEN/DRAFT, no integrada.
- **#1130** (promoció font original de Consulta alumne): ac3a29fb98f00e9e8f40bcce2f8537093068c76d; OPEN/DRAFT, no integrada.
- **#946** (journal i resum WEB), **#969** (notificació de pagament CURS), **#911** (reclamacions): OPEN/DRAFT, no integrades; cap implementació competidora.
- Exemples integrats i contrastats: #277 (tombstones 410), #325 (inspector del modal), #657 (rebuts multireferència/savepoints), #651 (saldo confirmat/import exacte), #644 (actor/auditoria), #642 (col·lisions), #638 (sumes exactes), #626 (identitat del rebut). #215/#543 són candidatures històriques tancades sense merge.

## 2. Recorregut real comprovat a main

1. **Entrada d'usuari:** intranet/alumnes-pagaments.php (blob a8d690f915b39c18cd83def7552cb2197a1d25b3) respon **503 incondicional** abans d'iniciar sessió. El formulari, token CSRF i JS posteriors no arriben a executar-se des d'aquesta ruta.
2. **Cobrament:** intranet/ajax/alumnes/efectuarPagament.php (blob d79af654a4caccc6764b646f9cd3649641b5d4b8) respon **503 incondicional** abans de carregar dependències. El codi posterior prepara POST, sessió/actor/rol, CSRF, relectura de factura i el client HMAC SIF, però no és un circuit HTTP activat.
3. **Model existent:** intranet/SifPaymentWorkspace.php (blob 06d007416e9bbb8e924ebd4006e7bc3d97d63867) classifica variants i evita cobrar directament en famílies rectificades, reassignacions, Redsys sense conciliació i sobrepagaments. Genera identitat idempotent per comanda i exigeix referència manual. La preparació de compensacions (UC-006) o emissió+pagament no prova que el seu executor estigui habilitat.
4. **Nucli SIF integrat:** sif/public/api/payments/register.php (blob 0dad5dad51f4bf23be9e7ff29ace2ed3c48072f4) valida API interna, actor/rol, identitat del rebut, tipus i origen, filtra TPV, devolucions, compensacions i reclamacions de la ruta genèrica, i deriva al PaymentActionGateway amb PaymentService/PaymentRepository i atribució de fons. PaymentService.php (blob 7688c46987764e4b2bb23aaf5e269755c61aa20e) controla idempotència, col·lisió de referències i savepoints; això és codi integrat, no prova d'E2E de la intranet.
5. **Flux antic:** intranet/ajax/alumnes/guardarDadesPagament_ConsultaInformacio.php i guardarEnviarDadesPagament_ConsultaInformacio.php comparteixen blob 2baa1dd17eef3a195bd03bd4cc4998771526647d i sempre retornen **410** amb mutation_performed=false. El JS del modal de codi-drive encara feia GET save/save-send; main carrega una ruta JS que encara no està materialitzada al canal. #1130 en proposa la promoció i #1167 la captura anterior als handlers. **Cap dels dos canvis no és a main.**
6. **Cerca, detall i avís:** els nous adaptadors buscarInfomacioPagament.php (nom real: buscarInfomacioPagament.php), mostrarModalInfoPag.php, enviarRebutManual.php i pàgina dedicada funcional són només a #903 i conserven 503. No deduir funcionalitat per existència d'una classe.
7. **Després del COMMIT:** #903 prepara projecció WEB monetària per lots confirmats, recuperació privada de la projecció sense repetir CHARGE, i avís de rebut manual amb outbox diferenciat. #929 prepara la ruta signada de fraccions; la recuperació ha de conservar UUID_PAYMENT i clau de comanda. Cap d'aquestes connexions s'ha verificat amb MySQL/HMAC d'entorn ni està fusionada.

### Errors i recuperació

- Sessió, rol, CSRF, factura o signatura absents / dades de cobrament invàlides: denegació, **mai** mutació legacy com a alternativa.
- Abans del COMMIT SIF: error de validació/concurrència/idempotència → rebutjar, conciliar per clau i referència abans de qualsevol reintent.
- Després de COMMIT SIF amb relectura/WEB/notificació fallida: **no repetir el cobrament**; recuperar el UUID_PAYMENT i reconstruir exclusivament la projecció o l'avís idempotent, quan els fronts propietaris estiguin integrats i autoritzats.
- Fracció manual amb primera F1 encara no emesa: #929 disposa de preflight i gate d'evidència injectable, però manca emissor fiscal manual atòmic i font bancària/comptable aprovada; no inventar DS_ORDER ni habilitar ISSUE_AND_PAY genèric.
- El save-send original d'observacions no és un rebut de pagament: #1167 prepara notes WEB transaccionals i outbox **HOLD_POLICY**, sense destinatari/plantilla aprovats ni enviament SMTP. No interpretar SAVE_SEND com a correu enviat.

## 3. Matriu de procedència / destinació

| Fitxer o conjunt | Contrast | Estat a main / acció |
| --- | --- | --- |
| intranet/ajax/alumnes/efectuarPagament.php | original GET ff46d67a; codi-drive POST c8494ae6; main d79af654 | **ADAPTAT**, 503 de tall preservat; runtime propietat de #903 |
| intranet/alumnes-pagaments.php | original eb7aba2c; codi-drive 70582a23; main a8d690f9 | **ADAPTAT**, 503; no substituir pel HTML anterior |
| intranet/js/alumnes-pagaments.js | original c878f6b6; codi-drive ae4c48f8; main bb2e2f49 | **ADAPTAT**, URLs same-origin i CSRF; modificació funcional propietat de #903 |
| intranet/SifPaymentWorkspace.php | codi-drive i main 06d00741 | **JA CONSOLIDAT** en la versió actual; adaptacions posteriors en #903, no encara a main |
| intranet/ajax/alumnes/guardarDadesPagament_ConsultaInformacio.php i guardarEnviarDadesPagament_ConsultaInformacio.php | origen GET; main 2baa1dd1 | **SUBSTITUÏT** per tombstones 410 integrats #277, no restaurar |
| intranet/alumnes-mostrar-alumne.php i js/alumnes-mostrar-alumne.js | pàgina main 7c047b73; JS original 4f1a8d0b, codi-drive e2c11a4d | **PENDENT DE PROMOCIÓ/RECONCILIACIÓ** del JS #1130 i protecció #1167; no fer còpia des de l'origen sense els guards |
| intranet/Intranet.php | main 0d6b91ef, contingut buit | **PENDENT DE DETERMINAR** les dependències de consulta/modificació; cap recuperació massiva del monòlit |
| sif/public/api/payments/register.php i sif/src/Service/PaymentService.php | main 0dad5dad i 7688c469 | **JA CONSOLIDAT** el nucli genèric; canvis de replay i distribució en #903 |
| sif/public/api/payments/installment.php | main a9b3dbe5 | **JA PRESENT**; variacions UC-023 en #929, no atribuir a main |
| sif/tests/Unit/SifPaymentWorkspaceTest.php | main 7c2d1081 encara importa codi-drive | **PENDENT DE RECONCILIACIÓ #1016**; no fer una segona correcció |
| intranet/tests/run-uc002-tombstones.sh | runner de 410/modal i reclamacions; també figura en #903 | **JA CONSOLIDAT / INTACTE**: restaurat exactament al blob main db571b9e; cap canvi competidor | 
| intranet/tests/uc002-workspace-disabled-boundaries.php i run-uc002-main-hard-stops.sh | cap peça equivalent al main; proves de barrera de #903 no integrades | **NOUS EN AQUEST LOT**: inspector 503 i runner independent, sense executar endpoints |
| documentacio/04-casos-us/UC-002/ històric | dossiers fins al 13/10 a main; README/notes nous només #903 | **CONSERVAT**; aquest dossier nou fixa l'estat revalidat, sense promocionar automàticament documents en PR |

Diferent de codi-drive **no** significa incorrecte. S'han preservat totes les millores de main, els fitxers en branques propietàries i la procedència dels orígens. No s'ha modificat original/ ni codi-drive/.

## 4. Canvis efectius propis

- **NOU:** intranet/tests/uc002-workspace-disabled-boundaries.php; inspector PHP CLI de només lectura. Rebutja si la ruta deixa d'imposar un 503 abans de require/include, condicions o codi executable; el test no inclou ni executa l'endpoint i no connecta a BD.
- **NOU:** intranet/tests/run-uc002-main-hard-stops.sh invoca únicament lint, 9 fixtures i inspecció del tall 503 amb el checkout disponible. El runner anterior run-uc002-tombstones.sh es conserva **byte a byte** perquè #903 ja el modifica; les proves 410/modal/reclamació no s'han eliminat.
- **NOU:** aquest dossier amb recorregut, SHA, dependències, errors, classificació i proves.

### Diagnòstic de dades NO destructiu (continuació 19/10)

**Nou fitxer:** `sif/database/diagnostics/2026_10_19_uc002_installment_receipt_ownership_readonly.sql`, únicament **dos SELECT** per a MySQL 8. No és migració, backfill, neteja, activació ni operació sobre una BD real. Requereix un compte de lectura de la **BD SIF de l'entorn escollit**, després de revisar esquemes, permisos i dades; **NO EXECUTAT EN MYSQL**.

- Consulta Q1: llista rebuts `INSTALLMENT_PAYMENT` que el validador detectaria amb `UPPER(TRIM())` però que el comparador anterior del repositori ignoraria per majúscules o espais. `HEX()` fa contrast de bytes independent de la collation.
- Consulta Q2: llista cobraments confirmats de fraccions sense **exactament una assignació** i **exactament un lot EXTERNAL_ALLOCATION**, amb tipus de moviment diferent de CHARGE, import desajustat o sense relació directa `fact_rels/INSCRIPCIO/ORIGIN` amb l'ID de matrícula del lot. Aquests casos indiquen `REVIEW`; no són prova per crear o moure diners.
- El diagnòstic complementa, no substitueix, `2026_10_11_installment_lifecycle_readonly.sql` i `2026_10_12_shared_payments_and_lots_readonly.sql` (anàlisi d'altres relacions, línies, famílies i moviments).
- **Nova prova:** `sif/tests/uc002-installment-readonly-sqlite-fixture.py`, sense servidor ni credencials. Compila les dues consultes SELECT i les executa **contra SQLite :memory: sintètic**, amb 9 mostres d'estat més dues files intencionadament duplicades; 10 verificacions reals de resultats esperats. La portabilitat de les expressions a SQLite no substitueix provar-les contra MySQL 8 amb l'esquema real, els plans i els privilegis del hosting.

```bash
php -l intranet/tests/uc002-workspace-disabled-boundaries.php
bash intranet/tests/run-uc002-main-hard-stops.sh
python3 -m py_compile sif/tests/uc002-installment-readonly-sqlite-fixture.py
python3 sif/tests/uc002-installment-readonly-sqlite-fixture.py
```

**Propietat:** la normalització executiva de `PaymentRepository` continua exclusivament a #929; aquesta PR **no edita** cap servei fiscal, endpoint, projector, gestor de pagaments ni migració de cap front aliè. Les consultes són inspecció i no correcció de dades.

### Proves i límits

- **PASS executat en PHP 8.4.24 (continuació):** lint de l'inspector amb gramàtica de tokens i **22/22 fixtures PHP** (4 patrons vàlids i 18 variants hostils o amb contracte incorrecte). Detecta els falsos positius del detector anterior per expressió regular: `http_response_code(503)` dins d'una cadena, sobrescriptura posterior a `200`, `print`/efectes previs, `Location`/`Set-Cookie`, JSON `ok=true`, clau repetida i manca de `return`. **SUPERADA PER aquest increment** la validació textual inicial de 9/9 fixtures; no era suficient per certificar una barrera incondicional. El fitxer executat localment és byte-idèntic al Git blob publicat **387d9ae7ea8bb075b81732d1241d3bed3a2e5876** (`git hash-object` local comprovat). **PASS** `bash -n` i runner nou sobre un arbre **sintètic** amb prefixos 503 derivats de main/#903. Control negatiu: 503 substituït per 200 en un dels dos endpoints sintètics → `FAIL_HARD_STOP`, **exit 1 esperat**. Cap endpoint de hosting/BD s'ha executat. **PASS 4/4** execucions PHP CLI GET/POST dels dos tombstones 410 amb bytes exactes del blob main 2baa1dd17eef3a195bd03bd4cc4998771526647d, en fixture local aïllada.
- **Revisió estàtica de main:** els dos 503 inicials i dos 410 es troben als fitxers i SHA indicats; no interpretar-ho com a test HTTP complet.
- **PASS executat Python 3 / SQLite :memory::** 10/10 comprovacions explícites de dos SELECT (també amb `python3 -O`), cobrament canònic, tipus minúscules/espais, matrícula aliena, lot absent o duplicat, diverses assignacions i REFUND inesperat. **SENSE** cap connexió SIF ni modificació a dades externes; `python3 -m py_compile` PASS. SQL/runner idèntics als blobs Git `6662e9965849d59521b02e0d944557223f527a06` / `a157fa6d7f59af813b3a080fd6a533344a399c64` comprovats amb `git hash-object` local.
- **NO EXECUTAT en aquesta auditoria:** runner complet de 410/modal/claim contra el checkout privat, inspecció 503 contra els dos **fitxers complets** del repositori en runtime natiu, E2E HTTP sessió/ACL/CSRF/HMAC, MySQL8 i concurrència/replay, outbox amb dades reals, navegador modal i ordre de handlers, SMTP, PDF/QR/AEAT, PRO/PRE/DEV, verificació d'estat desplegat. La prova actual de 503 **no** és un test de pagament funcional.
- **CI — FALLADA / NO ACREDITADA (fotografia commit 96e58f8f84864a2ec963fe07327c1493188b9e3c):** quatre checks de GitHub Actions informen conclusion=failure (isolated-php-checks, channel-scope, offline-contract, uc111-tests). El job isolated-php-checks consultat exposa **steps=[]**, i la lectura del log acaba en 404 BlobNotFound; no es pot atribuir la fallada a cap asserció PHP ni declarar proves executades pel runner CI. Recalcular contra el HEAD corresponent abans d'integrar.
- Proves d'entorn ajornades explícitament per altres fronts: es mantenen ajornades. Les xifres de PASS declarades a #903/#929/#1167 no són PASS atribuïts a aquest lot.

## 5. Dependències, regles i punts oberts

- **Regles vigents:** registre canònic, protocol de decisions, DEC-FRAC-2026-10-11-01..06: rebut confirmat i assignació sense doble cobertura, descomptes explícits, USOC amb dues fonts diferenciades, identitat i fons preservats, exempció segons qualificació fiscal. No s'aprova cap regla fiscal nova.
- **#903:** no és un canal disponible fins a integració i verificació. Necessita confluència #929, #946, #969, #911 i els fronts de línies/ledger de grup/pack/USOC. Projecció WEB del pagament confirmat separada de la transacció SIF, amb recuperació, no doble CHARGE.
- **#1167 + #1130:** bloqueig del consumidor GET i notes/observacions de save/send; cal decisió de destinatari/plantilla i proves reals. No aprovar SMTP a partir d'un outbox HOLD_POLICY.
- **#929:** font independent de cobrament bancari/comptable i emissor fiscal de F1 manual, idempotència i atomicitat; no reobrir DS_ORDER ni el genèric com a escriptor alternatiu.
- **#1016:** corregir dependència de test al codi canònic i revalidar amb #903 quan sigui integrable.
- **Contracte de majúscules (dependència de #929, NO duplicar):** `sif/src/Service/PaymentPayloadValidator.php` a main blob `b27292b18847b1bcac4a00513e8c445e14a5a573` reconeix `INSTALLMENT_PAYMENT` amb `strtoupper(trim(...))` (línies 130 i següents), mentre `sif/src/Repository/PaymentRepository.php` a main blob `4071b452edd61bfe9c9f59756daf01061ef8c104` exigeix comparació exacta (línies 479/496), de manera que el control de pertinença pot no aplicar-se per variants de cas. **La correcció del repositori ja figura NOMÉS en #929**, blob `7a8b75116df29c76967e74d6f632f25f130b673e`, línies 509/529 amb normalització; #903 incorpora a més una guarda fiscal i replay dedicada. Regressió combinada pendent: entrada minúscula, matrícula aliena i falta d'`EXTERNAL_ALLOCATION` han de fallar sense CHARGE ni canvi d'hash. Aquesta lectura estàtica NO acredita un bypass explotat en HTTP.
- **Operació/entorns:** configurar rols, actors, credencials WEB/SIF independents, pins HTTPS, grants SELECT de lectors i writer WEB autoritzat, esquemes i dades conciliades. DDL/flags/desplegament requereixen autorització expressa separada; cal evidencia d'entorn abans de qualsevol GO.

### Vigència històrica

Aquesta auditoria **SUPERa PARCIALMENT les fotografies d'estat** dels dossiers del 09/10–13/10 quan presenten una antiga branca o la còpia codi-drive com a l'estat present de main; **no** invalida els seus contrastos de codi, evidència i decisions. El dèficit del test que importa la classe de codi-drive queda **PENDENT EN #1016** i no es declara resolt aquí. Cap document pendent-validació es promociona sense revalidació.

**Conclusió:** canvi de regressió i documentació publicable en PR, sense mutacions econòmiques i sense solapament de fitxers amb els fronts oberts; UC-002 global **PARCIAL / NO-GO**.
