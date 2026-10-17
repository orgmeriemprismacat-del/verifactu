# UC-016 · Reauditoria de main i regressió no competitiva · 17/10/2026

**Abast:** cobrament GRUP ordinari (preparació PAY, intenció SIF, Redsys, liquidació, sincronització, outbox i consulta del retorn). UC-016A/B, PACK, escola, multireceptor i devolucions només com a dependències, mai com a funcionalitat presumptament acabada. **Estat: AUDITAT PARCIALMENT; UC-016 NO TANCADA; NO-GO entorns/activació.**

## Tall immutable i autoritats

- Primera lectura: `main@8f3fcab39b89dcd67d9331b82b5fee90eb886b8e`.
- HEAD revisat abans de crear aquesta branca: `main@40a7c5cfae8b277d2aa4dbe923025b81388d72bb`. La comparació mostra 12 commits intermedis UC-106/UC-107: cap canvi a `RedsysGroupInvoiceService` ni `RedsysGroupPaymentIntentService`; el manifest sí s'ha ampliat per UC-106 i s'ha conservat, sense restaurar-ne una versió anterior.
- Autoritats llegides: `AGENTS.md@8ece6077a291e927a528219a3fc70a4564fadaef`; `PROTOCOL-DECISIONS-2026-10-11.md@cbaed7b42c4f4134b3d9ecce75b8af2ecc1c63da`; `DECISIONS-FRACCIONAMENT-2026-10-11.md@1138901b8c50c0509c0cb8d7f348af2787dd7a06`; `DECISIO-PACK-GRUP-COBERTURA-2026-10-12.md@fa144e984a33cd97891aab008c14c14bb55c5bb7`, registre de decisions canònic, dossiers `UC-016/19-...` i `20-...`, i PRs afectades.
- **Regla vigent:** `DEC-INT-PACK-GRUP-2026-10-12-01` i `DEC-FRAC-2026-10-11-01..06`. **SUPERADA PER aquesta decisió** la regla general de `#240` «una factura única per IDPAG». Un CHARGE es distribueix per cobertura legítima existent; només s'emet la fracció descoberta quan es compleixen els requisits. Receptor fiscal o titular de fons inconsistent = REVIEW. **PENDENT VALIDACIÓ FISCAL** de les excepcions i del multireceptor.
- La fitxa `UC-016/01-fitxa-tracabilitat-2026-10-09.md@a6f8259fb1c4bb7d689a67a8027bc5e5bc8fa3dd` encara exposa «un únic UUID_FACTURA per IDPAG» i «primer callback emet tota la factura» als apartats P06, postcondicions i criteris de tancament. **Històric no revalidat / SUPERAT** en aquests punts, no contracte operatiu; fitxer afectat per `#858` i `#976`, no es modifica en aquesta PR per evitar una implementació/documentació competidora.

## Recorregut verificat sobre codi canònic

1. `web/PagamentGrupAutomatic.php` prepara el formulari i el `GroupCheckoutToken` signat per IDPAG; `web/pagina_confirmar_facturacio_grup.php` reconstrueix `GroupBillingScopeReader` des de la BD WEB i congela amb `GroupBillingConfirmation` el grup, destinatari i pagador declarat abans del TPV. El pagador declarat no prova titularitat real de fons.
2. `web/pagina_efectuar_pagament_grup_automatic.php` exigeix canal només G, `SIF_REDSYS_GROUP_CUTOVER_ENABLED` i confirmació; `SifRedsysGroupIntentClient` fa la crida privada signada PAY → `sif/public/api/redsys/group-intent.php`. El SIF torna a obtenir les inscripcions i el preu servidor, valida els diners i l'estat `SOURCE_ID=IDPAG:n|PAID_BEFORE:cents`; només després es construeix `DS_ORDER` i la petició Redsys.
3. El callback SIF entra a la cua `redsys_notifications` / callback queue. `sif/scripts/process-redsys-callback-queue.php` instancia el handler GRUP. El `RedsysGroupInvoiceService` usa ruta atòmica compartida quan correspon, `GroupLegacyFullInvoiceGuard` a la ruta V1 i la cobertura preemesa. Persistència involucrada: `commercial_operation`, participants/línies i vincles `operation_line_invoice_link`, `redsys_payment_intent`, `redsys_notifications`, `payment_transaction`, `payment_allocation`, `factura`, línies, registres, cues i `fact_rels`. No deduir que totes les combinacions mixtes/multireceptor tenen connector executiu provat.
4. Després del commit SIF, la sincronització WEB/legacy conserva relacions per inscripció. Replays/callbacks duplicats no poden convertir-se en un segon CHARGE; error de projecció o dades històriques no conciliades exigeix retry/REVIEW amb DS_ORDER i evidència, mai reconstrucció arbitrària de factura o cobrament.
5. `GroupPaymentNotificationService` deixa `GROUP_RECEIPT_CONFIRMED` a outbox de la mateixa transacció; `PrivatePaymentNotificationWorker` i `NotificationMailComposer` tracten **RECEIPT_ONLY** sense adjuntar factures personals al responsable. La PR `#1017` encara reforça comprovació de ledger abans del correu: **pendent d'integració i revalidació**, SMTP real OFF.
6. Redsys retorna navegació al PAY `respostaOkPagamentAutomatic.php` o KO amb `groupview` aleatori de sessió. `web/ajax/consultar_estat_pagament_grup.php` consulta via `PayGroupStatusClient` HMAC `/api/redsys/group-status.php`. `RedsysGroupPaymentStatusService/Policy` fa SELECT de cua PROCESSADA, un CHARGE confirmat i assignacions; `pay-group-return.js` mostra PENDING/PROCESSING/REVIEW/CONFIRMED **del rebut**, no saldo final del grup ni PDF READY. Sessió caducada, error i reconsulta no generen cap nou càrrec.
7. `web/realitzaPagamentGrupAutomatic.php` és únicament *drenatge històric V1*: verifica l'avís signat i deixa custòdia de revisió; mai restaurar la seva emissió fiscal antiga.

**Errors i recuperació:** sense flag o confirmació → no s'inicia Redsys; preflight discrepant o destinatari/fons no justificat → 409/REVIEW; notificació errònia → rebuig o revisió, no CHARGE; fallada després de commit → reconciliació idempotent del mateix DS_ORDER, sense reenviar una ordre; outbox o SMTP no justificat → WAIT/REVIEW, cap email fals; sessió de retorn perduda → contacte i consulta read-only, no repetir pagament.

## Matriu de promoció i procedència

| Fitxer(s) | Font històrica / SHA de main | Classificació i acció |
|---|---|---|
| `web/PagamentGrupAutomatic.php` | codi-drive PAY `56634ee4`; codi-drive WEB `36f0ad92`; original `172d1d17` → main `b872b289` | **Adaptat/consolidat**; preserva token i controls recents, no recuperar còpies antigues. |
| `web/pagina_efectuar_pagament_grup_automatic.php` | codi-drive WEB `dc9f6b99`; codi-drive PAY `4cdc1443` → main `ca980c04` | **Adaptat/consolidat**; no restaurar MerchantURL anterior ni derivar saldo de POST. |
| `web/realitzaPagamentGrupAutomatic.php` | original `4e78c6f7`; codi-drive `1bf57764` → main `240bb671` | **Substituït per custòdia REVIEW-only**; no promocionar escriptures originals. |
| `GroupCheckoutToken`, `GroupBillingScopeReader`, `GroupBillingConfirmation`, `SifRedsysGroupIntentClient`, `RedsysGroupIntentSourceIdGuard` | main revisat, `web/` | **Ja consolidats**, sense còpia històrica equivalent autoritzada a promoure. |
| `RedsysGroupInvoiceService.php` | main i #976 `fd222319` | **Consolidat amb defecte pendent**: `amount()` accepta nombres no canònics i fa `(float)` + `number_format`. Arxiu reservat a **#976**; només regressió nova en aquest lot. |
| `RedsysGroupPaymentIntentService.php` | main `23f019d4`; #976 `6cf9ef90` | **Consolidat amb defecte pendent**: `paidTotalForInvoice()` fa `(float)`/arrodoniment; necessita política de cèntims i prova amb ledger. Reservat a **#976**. |
| `GroupPaymentNotificationService`, CLI worker, `PrivatePaymentNotificationWorker`, `NotificationMailComposer` | main `56b71c99`, `8d05b398`, `a8010159`, `c8ad90a5` | **Ja consolidats**; `GroupReceiptMailPolicy` nou i revalidació prèvia a SMTP només **en #1017**. |
| `PayGroupReturnContext`, `PayGroupStatusClient`, AJAX, SIF `group-status.php`, `RedsysGroupPaymentStatusPolicy/Service`, JS | main i PR #1002 fusionada | **Ja consolidats**; preflight/release #1045 fusionada, sense nova via de cobrament. |
| `sif/config/pay-domain-deployment.json` i builder | main amb #1045 i commits UC-106 recents | **Consolidat compartit; no modificar** fins composició amb #1017, conservar UC-003/106/107 i totes les dependències. |
| `UC-016/01-fitxa-tracabilitat-2026-10-09.md` | main `a6f8259f`; #858 / #976 | **Pendent promoció/revalidació pel front existent**, contradiccions de factura única descrites a dalt. |
| `sif/tests/run-uc016-group-callback-exact-money-no-db.php` | **Nou en aquesta branca** | **Regressió no competitiva** contra classe canònica via Reflection, prova estricta dels imports, sense BD ni efectes. |
| Aquest dossier | **Nou en aquesta branca** | Registra decisions i evidència sense alterar històric ni anunciar tancament. |

Els SHA de codi-drive/original són només *blobs de comparació*, no aprovacions fiscals ni candidats a substituir main. La diferència respecte de l'origen és prevista quan la via original és insegura.

## Proves i evidència

- **Executades contra blobs GitHub a main@8f3fcab:** 14 assercions estructurals a JavaScript: **12 PASS / 2 FAIL** (no són PHP ni CI). Després es comprova que els 12 commits fins `40a7c5c` no canvien els dos serveis afectats; manifest UC-106 preservat. PASS estàtic de signatura, cutover, SOURCE_ID, callback SIF, procés atòmic/guard, outbox, worker, consulta de retorn, HMAC, dependències; FAIL de normalització monetària amb float als dos serveis.
- **Prova PHP CLI aïllada realment executada (8.4.24), NO runner contra checkout complet:** la còpia local del **cos exacte** de `RedsysGroupInvoiceService::amount()` (contrastada literalment contra blob main `fd222319`) carregada amb el nou runner via Reflection dona **PASS 5 / FAIL 7, exit 1 esperat**: accepta indegudament `1e2→100.00`, `1.005→1.01`, `-1.00`, `0.00`, espais, zeros inicials i entrada `float`. `php -l` del runner **PASS**, i el seu Git blob local `2d56ce07f2e4fdade8214145fe33684b881d4a4a` coincideix exactament amb el nou fitxer versionat. **L'assaig del mètode és una reproducció aïllada** i no s'ha executat l'aplicació SIF real. El runner està preparat per provar la classe canònica completa en un checkout; fins que el propietari #976 el faci passar, NO-GO d'aquesta frontera.
- **NO EXECUTAT en aquest tall:** runner PHP nou sobre checkout complet, suite PHPUnit/MySQL8, doble worker, validador de dret/fons reals, intents/venciments, errors postcommit a WEB, navegador/E2E Redsys, certs AEAT, pdf/QR, SMTP, builder `--require-complete`, checks CI amb passos executats i cap prova de Comvive. No atribuir PASS heretats de PRs com si s'haguessin reexecutat aquí.

## Dependències i sortida de la revisió

1. **#976**, únic propietari de `RedsysGroupInvoiceService.php` i `RedsysGroupPaymentIntentService.php`: exigir `SifException::validation` per import no decimal positiu de dos dígits, cents exactes per total prepagat, proves d'entrada i SUM de ledger, després executar el runner nou. No crear patch rival.
2. **#1017**: revalidació del CHARGE i de la suma d'assignacions just abans de l'email; composició amb manifest/worker actual, test fals SMTP i comprovació de canvi de destinatari.
3. **#714**, **#856** i decisions fiscal/multi-receptor: completar tarifes, titularitat i connector atòmic mixt o REVIEW. No interpretar la mera existència de la política com a completitud.
4. **#971**: el retorn GRUP en aquest tall sí és a main gràcies a #1002; la qüestió PACK que comparteix issue no queda tancada amb aquesta auditoria.
5. **Dades/config/proves d'entorn posteriors, sota autorització expressa:** lectura de `sif_dev` i WEB-DEV, cobertura 200=80+120 i 50+40 / 30+20, diverses factures per IDPAG, 0,01 €, preemesa, desc. separats, retries/carreres, cua, ledger i outbox amb bases reals, preflight PAY-DEV i WEB-DEV, certificats/bank sandbox, política RBAC de documents i SMTP desactivat. Cap migració, desplegament, activació de flag ni comunicació real en aquesta revisió.

**Conclusió:** els components troncals existeixen a main i les regressions noves preparen la correcció, però **ni la fi de la reauditoria ni aquesta PR equivalen a UC-016 implementada completament, fiscalment validada, provada o desplegada**.


## Continuació implementada — control PAY de membres i recuperació de cursors (17/10/2026)

**Front únic: PR #1051.** A més de la regressió fiscal no competitiva, s'han implementat dues correccions de runtime **fora del perímetre de fitxers propietaris #976/#1017**.

1. `web/inc/GroupBillingScopeReader.php` (blob candidat `bdac3d4b4582dcb31ec81768ee78aeb29421eab5`; base main `7934ebd62eb49e27a4e07b3f2c291462e7cdd63f`): abans de mostrar el cobrament PAY, cada inscripció es valida en cèntims. Si `PAGAMENT > A_PAGAR` en **qualsevol** participant, falla amb `GROUP_PAYMENT_PARTICIPANT_BALANCE_INVALID` encara que la suma del grup tingui saldo positiu. No es crea intenció ni es compensa deute d'un membre amb un cobrament sobrant d'un altre. Les files de preu 0,00/pagat 0,00 segueixen admeses si la resta del grup té deute. Els dos cursors es tanquen amb `finally`, també davant error de `bind_param`, `execute`, `fetch`, duplicats o responsable inconsistent. `respGrups` exigeix una única fila recuperable.
2. `web/pagina_efectuar_pagament_grup_automatic.php` (blob candidat `7c4be5a86ef24c2d4b80c3cefa23d6b9f2ef2eff`; base main `ca980c040e5e756fd8410367c0a7add3a1d08038`): només POST; `idPag` es valida com a enter positiu canònic sense truncaments, exponent, prefixos ni zeros inicials; `mysqli::bind_param` de les dues lectures del mateix IDPAG passa de `d` (double) a `i` (int). La vista bancària rep el valor ja validat, no un POST reinterpretat. Com que aquest handler comparteix infraestructura amb PACK, conservar regressions de PACK en el gate. No s'han tocat paràmetres MerchantURL, HMAC, callbacks, fiscalitat o flags.

**Proves i resultats del nou lot (sense usuària i sense entorn):**

- `php -n` PHP 8.4.24, classe **byte-idèntica a blob GitHub `bdac3d4b...`**: 16 casos purs del validador privat en Reflection, **PASS 16 / FAIL 0**.
- `php -n web/tests/uc016_group_scope_fake_mysqli_no_db.php` (runner blob `04b451f969bd54a6b7c001d8c4385ef311bd75fb`, byte-idèntic a la còpia executada): **PASS 18 / FAIL 0**. Exercita `read()` real amb `mysqli` sintètic i comprova consulta del responsable, 80+50 sobre 200, sobrecobrament individual, participant duplicat, grup barrejat, import superior al pendent, responsable absent/duplicat, fallada d'execució i tancament de cursors, límit 2000. **Baseline amb el try massa tard: 14 PASS / 1 FAIL (cursor obert després d'execute); primera correcció 15/15; SUPERADA PER la darrera versió: 18/18.** És un model fake, no prova MySQL.
- Revisió estàtica contra **els blobs complets publicats de la mateixa branca**: **10/10 PASS** sobre guard de saldo, només POST, IDPAG enter, dues vinculacions `i`, reutilització del contracte de PAY/SIF, callback i absència de `d`. La prova de contracte `web/tests/uc016_group_scope_boundary_no_db.php` (blob `1de983e51137d6947e07cb6c240b02dea4a0f4ae`) incorpora 16 vectors purs i 8 comprovacions de cablejat; **el runner complet sobre checkout real encara NO EXECUTAT localment** (sense checkout privat complet), tot i que els vectors purs i els controls estàtics s'han verificat separadament.
- `php -n -l` de `GroupBillingScopeReader.php` i del runner fake: **PASS**. Els altres fitxers en una release completa i `php -l` del checkout real: **NO EXECUTAT**.
- Workflow nou `.github/workflows/uc016-group-pay-scope-no-db.yml`: lint dels 4 PHP + execució dels 2 runners amb PHP 8.4, sense secrets ni servei. **A GitHub Actions cal passos/logs efectius per atribuir PASS.**

**Completitud de SELECT i recuperació:** el lector limita `inscripcions` a 2001 registres i rebutja 2001 o més abans del TPV (màxim operatiu 2000). `store_result()` treballa amb aquesta taula ja limitada (4 camps escalars), fixa `num_rows` i comprova exactament les files llegides: `fetch()===false` és error SQL i `fetch()===null` pot ser final o truncament; si finalitza abans del recompte esperat, es rebutja el grup. També es comproven retorns falsos de `bind_param`, `execute` i `store_result`. Referència de contracte de retorn: [manual oficial mysqli_stmt::fetch](https://www.php.net/manual/en/mysqli-stmt.fetch.php). El runner sintètic inclou interrupció `false`, finalització prematura `null` i grup vàlid de 2000 membres; tots els cursors tanquen també en aquests casos. **No és un substitut de la validació MySQL de l'entorn.**

**Release:** el manifest compartit de PAY sobre la branca de comparació `sif/config/pay-domain-deployment.json@ed6511e40884ec3a30455ffbce048158e8d9900f` ja declara `pagina_efectuar_pagament_grup_automatic.php` a `webFiles` i `inc/GroupBillingScopeReader.php` a `webRuntimeFiles`. `pay-web-dependencies.json` també declara el lector. **Cap canvi competidor de manifests.** Verificació d'existència declarada no és build `--require-complete` ni desplegament.

**Límits:** aquesta millora fail-closed protegeix la pantalla abans de Redsys, però **no reconcilia** sobraments històrics, no atribueix fons a alumnes, no emet ni valida factures, no activa fraccions mixtes ni substitueix les proves MySQL/SIF. Les correccions de l'import `float` del settlement segueixen reservades a #976; guarda de ledger abans d'SMTP a #1017. Documentat / implementat en aquesta PR / parcialment provat offline / NO verificat a Comvive / NO desplegat.


## Continuació 2 — tall fail-closed sense fallback i proves executables (17/10/2026)

Aquesta secció **SUPERADA PARCIALMENT** les xifres de les continuacions anteriors del present dossier només quant a l'evidència de PAY. La prova del lector ja no queda limitada als **18 PASS** originals ni als **46 PASS** intermedis; el resultat més recent verificat és **53 PASS / 0 FAIL**. No s'alteren decisions fiscals aprovades ni s'elimina l'històric.

### Defecte crític de recuperació abans del TPV, corregit en branca

A la ruta compartida `web/pagina_efectuar_pagament_grup_automatic.php`, el `catch(Throwable)` antic només finalitzava amb `exit` si `$preflightTypes` ja havia identificat `P` o `G`. Quan `prepare/execute/fetch` fallaven **abans de determinar el tipus**, l'array romania buit i el codi podia continuar fins a una segona lectura legacy i una via de construcció de l'ordre no necessàriament autoritzada pel SIF. No s'ha acreditat cap càrrec bancari real incorrecte; el defecte és un **camí de fallback accessible en font** que no ha d'existir.

**Solució:** `catch` únic amb **sortida incondicional**, codi HTTP 409 si el tipus conegut havia fallat o 503 si la classificació no s'havia pogut determinar, tancament prudent de la connexió i error públic constant sense dades personals, secrets ni SQL. Cap error de preflight pot construir un nou formulari Redsys, i cap via V1 fiscal ha estat reactivada.

### Preflight refactoritzat i provat sense afegir dependències

- `web/inc/GroupBillingScopeReader.php` **blob Git `a17a34d9e0d837987f2e4078ace5548612f7adb3`**: `canonicalIdpag(mixed)` només accepta POST `string` decimal positiu, enter canònic (sense zeros inicials, exponent, espais, tipus alternatius ni overflow). `activePaymentType(mysqli,int)` consulta inscripcions actives amb `GROUP BY TIPUS_INSC LIMIT 2`; exigeix exactament una fila `G` o `P`, `store_result` vàlid, `fetch()===true`, paràmetre `i`, i `finally` que tanca el cursor fins i tot amb excepcions. `read()` conserva els guards de sobrecobrament per participant i el màxim 2000 membres verificats.
- `web/pagina_efectuar_pagament_grup_automatic.php` **blob Git `123f3f444feaae8a292a5f3af30cd3451f518a3a`**: invoca ambdós mètodes abans d'obrir una intenció SIF o construir el banc; errors de bootstrap DB queden sanejats; el `catch` sempre retorna i surt. S'han preservat intenció SIF HMAC, `DS_ORDER` original i retorn navegador read-only, així com els controls PACK compartits.
- **Sense editar el manifest PAY**: `GroupBillingScopeReader.php` ja és `webRuntimeFiles` i `pay-web-dependencies.json` inclou aquesta font. Sense classes duplicades, cap còpia de `original` o `codi-drive`, cap nova migració ni canvi de flag.

### Proves exactes i límits

- **PASS executat localment:** PHP CLI **8.4.24**, `php -n` i classe/runner amb `git hash-object` coincident **exactament** amb els blobs publicats; `web/tests/uc016_group_scope_fake_mysqli_no_db.php` blob **`b39277995e5c5d33e933d6d3fcb0c7bacad6fa9a`** → **53 PASS / 0 FAIL / exit 0**. Inclou 2000 membres, interrupcions de SELECT, responsabilitat, saldo individual, classificació única G/P, mixed/0/3 tipus, `prepare` fals, `bind` fals, `execute` fals/excepció, `store_result` fals, `fetch` fals o null i IDPAG malformat. `php -n -l` del lector i runner: **PASS**. És fake mysqli: ni xarxa ni transacció real.
- **PASS estàtic (no PHP):** 20/20 controls sobre blobs del lector, pàgina i runner de contracte (POST exclusiu, identitat pre-DB, una classificació acotada, sense fallback després d'error, HMAC SIF, Redsys callback signat, diners exactes i no escriptura a BD en el lector).
- **Preparat però NO EXECUTAT en aquest tall:** `web/tests/uc016_group_checkout_rejected_requests_no_db.php` (17 casos de GET/HEAD, POST invàlid/arrays/overflow i falta de configuració), que invoca **la pàgina real** en subprocessos `php -n` sense extensió mysqli ni accés al banc. Afegit al workflow de PAY per detectar directament qualsevol retorn del formulari Redsys quan s'hauria d'haver denegat. Cal executar-lo sobre el checkout sencer; cap PASS imputat a aquest runner.
- **NO EXECUTAT:** `php -l` de la pàgina real completa, suite conjunta de checkout, GitHub Actions amb passos, MySQL 8, Redsys TEST, SIF/AEAT, concurrència, recuperació postcommit, SMTP, PDF/QR, build complet, PAY-DEV/WEB-DEV i PRE/PROD. GitHub Actions anterior run **38981740688**, job **117243942855**, `steps=[]`, marcada `failure`: **cap pas PHP executat**, no prova de fallada del codi.

### Estat davant fronts concurrents

- `main` evoluciona en paral·lel. Base d'aquesta PR: `40a7c5cfae8b277d2aa4dbe923025b81388d72bb`. Reconsultar HEAD abans de qualsevol integració, sense fer merge en aquesta tasca.
- #976 continua propietària de `RedsysGroupInvoiceService`, `RedsysGroupPaymentIntentService`, els floats de cobrament/saldo, l'orquestració SIF i altres deltes: **no modificats** aquí.
- #1017 continua propietària del guard sobre les assignacions confirmades abans d'enviar el correu: **cap composer competidor**.
- #856 i #714 mantenen pendents de receptor fiscal mixt, tarifa/descompte, titularitat i revalidació fiscal segons les decisions vigents. Cap generació automàtica multireceptor nova en aquest lot.

**Resultat:** millora executiva WEB/PAY implementada en la PR #1051, proves offline del lector superades, regressions restants preparades. La UC-016 completa continua **NO TANCADA / NO-GO PRE/PROD** sense proves E2E, decisió fiscal de variants pendents i integració coordinada dels fronts propietaris. Cap merge, DDL, desplegament, FTP, emissió fiscal ni cobrament real autoritzat o executat aquí.


## Continuació 3 — retirada de l'ordre legacy i invariant SIF (17/10/2026)

Aquesta secció **SUPERADA PER** les xifres de proves anteriors del mateix dossier en el **perímetre exclusiu del PAY grup/pack**: darrer resultat verificat de la classe PAY i el seu runner fake **67 PASS / 0 FAIL**. No constitueix E2E, validació fiscal ni prova bancària.

### Tancament del fallback residual

La ruta `web/pagina_efectuar_pagament_grup_automatic.php` encara conservava, tot i el preflight, tres fragments de risc històric que ja no tenen cap variant d'execució autoritzada: identificador `$id=time()`, MerchantURL `/realitzaPagamentGrupAutomatic.php?idPag=...` amb DNI i import en query i codi de comerç fix `11250743`. També hi havia un `else` que reconstruïa el producte des de dades de navegador. **S'han retirat aquests fragments del codi canònic**, no només protegit amb un guard; s'han preservat els callbacks històrics REVIEW-only en la ruta pròpia i no s'han tornat a connectar a una emissió fiscal V1.

La pàgina exigeix exactament una intenció PACK o GRUP ja validada pel client HMAC del SIF, que coincideixi amb el tipus G/P de la preconsulta server-side. `GroupBillingScopeReader::assertPreparedIntent()` és una política pura de presència/variant (no substitueix la validació completa del payload signat SIF). `DS_ORDER` s'obté **només** de `$packOrder` o `$groupOrder` i es torna a comprovar abans de signar el formulari; el camp ocult `rebut` reutilitza el mateix `DS_ORDER`. `DS_MERCHANT_MERCHANTURL` només pot ser l'endpoint configurat i validat PACK o GRUP; cap URL legacy amb dades de contacte. S'han suprimit dues variables locals innecessàries, una de les quals llegia `$nomAlumnePag` no inicialitzada.

**Codi candidat de tall:** `web/inc/GroupBillingScopeReader.php@e718de90021f45081b0b64de76440f7b2faad545`; `web/pagina_efectuar_pagament_grup_automatic.php@f964f5a91531e12121b50de187d56252ea2718a9`. Lector i checkout ja consten als manifests compartits PAY/WEB existents: no s'ha creat cap manifest competidor.

### Regressions i límits exactes

- `web/tests/uc016_group_scope_fake_mysqli_no_db.php@bbcab4ae1c9f589bc41901ed2d21597bb7cf6d48`: **67 PASS / 0 FAIL, exit 0** amb PHP 8.4.24 `php -n` en còpies de codi **byte-idèntiques als blobs GitHub**. Inclou les 14 variants noves de coherència de presència/variant de la intenció SIF, a més d'IDPAG, classificació, saldo per participant, error SQL, tancament de cursors i límit 2000. `php -n -l` del lector i runner: **PASS**.
- **Revisió estàtica directa de GitHub:** **27/27 PASS** sobre els blobs del lector, pàgina i contracte: ordre exclusivament SIF, MerchantURL PACK/GRUP, no `time()`, no callback GET legacy, no codi comerç fix, import exactament canònic, retorn `groupview` read-only i no escriptures SQL dins del lector. **No són proves PHP ni bancàries.**
- `web/tests/uc016_group_checkout_rejected_requests_no_db.php@691a4c960b09a99112727b671d3e1fc2ee407d52`: `php -n -l` **PASS** sobre el blob exacte. El mecanisme de subprocessos/estat HTTP s'ha autocontrolat amb una **pàgina sintètica d'aturada primerenca**, **17/17 PASS**; **NO és una execució de la pàgina real**. La prova real dels 17 POST/GET negatius està versionada i connectada al workflow, però **NO EXECUTADA** sobre el checkout complet, que no és disponible com a checkout local en aquesta sessió.
- `web/tests/uc016_group_scope_boundary_no_db.php` ha estat ampliat amb guards del callback, ordres, imports, identificador i exclusivitat. Suite PHP completa, `php -l` del checkout real i passos GitHub Actions: **NO EXECUTAT**, no atribuir-ne èxit.
- Proves d'entorn expressament ajornades: MySQL 8 amb dues connexions, intents/worker, Redsys TEST i callback signat, fons, fiscalitat multireceptor, PDF/QR, SMTP, AEAT, navegador, build de release, PAY-DEV/WEB-DEV i PRE/PROD.

### Dependències de codi i decisió que no es poden tancar amb aquest lot

- **#976**, ara HEAD `0d110c6a8d43f8ee9b23903b69364db861404588` en el contrast, continua DRAFT amb deltes SIF monetaris i de worker. El `paidTotalForInvoice()` revisat encara utilitza `float`: conservar la regressió `sif/tests/run-uc016-group-callback-exact-money-no-db.php` i integrar la correcció només al front propietari, no en aquesta branca WEB.
- **#1017**, DRAFT, propietari de la relectura d'assignacions confirmades abans d'SMTP. No duplicar el composer ni l'outbox, ni enviar correus reals.
- **#856/issue #714**, decisions vigents `DEC-FRAC-2026-10-11-01..06` i `DEC-INT-PACK-GRUP-2026-10-12-01`: cobertura mixta/multireceptor, procedència dels fons, preu/descomptes històrics i criteris fiscals especials mantenen **PENDENT VALIDACIÓ FISCAL / NO-GO**, no es poden donar per acabats perquè el front PAY ara sigui més segur.

**Main reconsultat al final del contrast:** `e3d5c96187f775ad2e154fab5a8975ff9ccbfcda`, sense modificacions dels fitxers WEB de la PR #1051 des de la seva base `40a7c5cfae8b277d2aa4dbe923025b81388d72bb`. Abans d'integrar, tornar a fixar main/PR i revalidar manifests i CI. Sense merge, desplegament, flags, dades o enviaments executats.


## Continuació 4 — sincronització del test canònic (17/10/2026)

Revalidació final dels tests que referencien el checkout després de retirar l'ordre temporal i el callback legacy:

- `sif/tests/Integration/RedsysGroupCheckoutBoundaryTest.php`, blob candidat `f23be65454c8e01473292bc5b268eec2f0cb55ed`, **adaptat** per esperar `$order = $hasPackIntent ? (string) $packOrder : (string) $groupOrder` en lloc de l'assignació anterior només GRUP. Afegeix comprovacions negatives de `time()`, MerchantURL V1 amb `idPag` i el codi de comerç antic, així com el camp `rebut` lligat a `DS_ORDER`. No modifica el test de la custòdia REVIEW-only de l'antic callback; aquest conserva la seva funció separada.
- Lint d'aquest test afegit a `.github/workflows/uc016-group-pay-scope-no-db.yml`, blob `9d6ac87cdef9d61264095cb2eda2c8c11c4ae8b5`. El workflow també llança el lector fake i els 17 casos negatius de la pàgina real quan disposi de runner.
- **PASS només estructural:** 17/17 comprovacions independents del contingut de la pàgina contra els invariants ara esperats pel test canònic. **NO EXECUTAT:** PHP natiu d'aquest test d'integració i el workflow amb passos. Les 67 proves `php -n` del lector fake continuen sent l'únic PASS funcional d'aquesta ampliació.
- El contrast final de fitxers de les PR #976/#1017 contra aquesta PR no mostra coincidències de paths. La base continua sent `main@40a7c5c...`, sense avançar o fusionar la branca durant l'auditoria.

**Lliurament:** PR #1051 DRAFT amb correccions de preflight WEB/PAY, test canònic reconciliat, dades d'evidència i documentació. **No és una certificació de la UC-016 global.** La cobertura fiscal mixta, el ledger del settlement i la notificació SMTP continuen amb els seus fronts i gates independents.


## Continuació 5 — sense segona lectura WEB i validació de POST (17/10/2026)

**Abast modificat:** només `web/inc/GroupBillingScopeReader.php`, `web/pagina_efectuar_pagament_grup_automatic.php`, regressions PAY i un nou diagnòstic WEB read-only. Respectat l'acord de no fusionar, activar, migrar ni desplegar. No es modifica cap servei fiscal, worker Redsys ni consumer SMTP.

### Canvi de runtime comprovable

- `web/pagina_efectuar_pagament_grup_automatic.php@ddd04ab1ef8b04625bfe0d3732dde03ee5a86e9b`: **eliminada la segona consulta** `SELECT c.NOM_CURS,c.CURS,i.TIPUS_INSC` posterior a la creació de la intenció SIF. No aportava cap camp necessari per al formulari PACK/GRUP, podia fallar després de reservar una intenció i no era font d'autoritat per canviar el tipus G/P ja classificat. Ara `IDPAG`, titular, correu, import, pagat i fracció provenen de l'estat validat, sense cast de `$_POST['dni']`, `nom-titular`, `import`, `importPagat` o `email` al renderer. S'han retirat includes legacy innecessaris d'aquesta fase, preservant `inc/apiRedsys.php`, signatura Redsys, `DS_ORDER`, `groupview` i tots els guards anteriors.
- `web/inc/GroupBillingScopeReader.php@1619dddfe8d1f7e747f08434d139c876822566a4`: mètode nou `groupFormFields`, que exigeix *string* HTTP sense conversions d'array, booleà o número. Límit de transport: import ≤32 bytes, token ≤256, nonce ≤128; es preserva el text original, que continua sotmès als validadors existents `RedsysExactMoney`, `GroupCheckoutToken` i `GroupBillingConfirmation`. **No és** una nova política de pagament ni un substitut de la confirmació fiscal.
- `web/tests/uc016_group_scope_fake_mysqli_no_db.php@90bf909c34ed39d6401c9e1df2f8e8ff3780722c`: 16 regressions específiques de tipus i longitud d'import/token/nonce, afegides al runner original de 67. `web/tests/uc016_group_scope_boundary_no_db.php@1ac21a46fd89d0a83940a78a4e2f7aace868c1ad` i `sif/tests/Integration/RedsysGroupCheckoutBoundaryTest.php@85c5c6204fa3d8cbac54fcd8335b5bfb0a7d706e` comproven que el renderer no recupera dades de POST ni requereix una segona consulta.
- [Diagnòstic SQL només de lectura](../../../web/database/diagnostics/UC016_GROUP_CHECKOUT_PREFLIGHT_READ_ONLY.sql), blob `4c78b7d66e08a6ae51d5099cd3e1401404fa0f70`: tres consultes `SELECT` per participant sobrecobrat, IDPAG mixt/superior a 2000 membres i responsables absents/duplicats. No mostra nom ni DNI i **NO S'HA EXECUTAT**. No acredita cobertura SIF; només prepara un preflight de dades quan s'autoritzi consultar WEB-DEV o WEB-PRE.

### Evidència actual i restriccions

- **PASS real:** `php -n -l` de reader i runner; `php -n web/tests/uc016_group_scope_fake_mysqli_no_db.php` amb PHP **8.4.24** i còpies locals byte-idèntiques als dos blobs anteriors: **83 PASS / 0 FAIL, exit 0**. No hi ha MySQL, navegador, Redsys ni escriptura.
- **PASS estàtic contra fitxers GitHub publicats:** **38/38** controls de checkout, manifests, contractes, retirada de la segona consulta i només-lectura de les tres instruccions SQL. No equival a test natiu PHP ni a validació de dades.
- **Prova parcial addicional:** 17/17 subprocessos PHP sobre el **prefix d'entrada copiat del checkout canònic**, amb dependències locals reduïdes; comproven rebutjos GET/HEAD, IDPAG invàlid i clau absent. **No equival a executar el fitxer HTML complet**. El runner versionat `web/tests/uc016_group_checkout_rejected_requests_no_db.php` encara s'ha d'executar contra el checkout complet.
- **NO EXECUTAT:** lint natiu de la pàgina completa en aquest tall, runner de cablejat complet, tests del checkout d'integració SIF, MySQL 8 i concurrència, Redsys sandbox/callback, SMTP, PDF/QR, AEAT, builder complet, configuració efectiva i PRE/PROD. GitHub Actions continua sense passos executats en els runs comprovats: estat `failure` amb `steps=[]` no prova regressió PHP.

**SUPERADA PER aquesta continuació** la xifra de 67 PASS d'aquest dossier per al mateix runner local, no els antecedents i proves de fragments d'altres fronts. La UC-016 continua **IMPLEMENTADA PARCIALMENT**, amb liquidació/ledger SIF, fraccions mixtes, receptor múltiple i notificacions sota PRs propietàries. Cap GO fiscal ni operatiu implícit.


## Continuació 6 — resposta SIF estricta i preflight d'orígens (17/10/2026)

### Implementació afegida al codi executable

**Nou contracte d'eco signat:** `web/inc/GroupBillingScopeReader.php@e6d2b64587bf9433787bedf2b88166b7c12dfc17` inclou `groupIntentEchoMatches()`, executat des de `web/pagina_efectuar_pagament_grup_automatic.php` després de la resposta signada PAY→SIF i la verificació del `SOURCE_ID`, **abans de construir Redsys**. El mètode compara el `IDPAG` retornat com enter JSON o cadena canònica exacta, mai amb `(int)` d'un float, bool, array, exponent o valor amb zeros inicials. Exigeix `ds_order` literal, `uuid_intent` textual no buit i `source_type`, imports, moneda, terminal i estat `PENDING` textualment iguals als esperats. La validació original d'import/balanç i el HMAC del client no se substitueixen. La denegació conserva `GROUP_INTENT_CONTRACT_MISMATCH`, sense valor fiscal escrit o ordre creada.

**Preflight d'entorn:** `web/pagina_efectuar_pagament_grup_automatic.php@92a6ec2f88f6faa21777e81d24e43719a71cbe41` comprova el **callback PAY no buit**, el seu host HTTPS de l'entorn, l'origen WEB dels recursos i el gateway Redsys **dins del mateix `try/catch`**, tots abans del primer intent SIF. Errors de configuració retornen HTTP 503 sense mostrar excepcions, secrets ni DSN. L'origen WEB es calcula una vegada i es reutilitza a l'HTML, en lloc de descobrir una excepció quan la intenció ja està pendent. La ruta PAY-TEST no té origen WEB TEST aprovat (segons `PrismaPayUrls`), per tant queda explícitament **503 abans d'intent**, no es fabrica un host ni una URL de producció. S'ha corregit, durant la revisió, un primer hunk en què el gateway havia quedat fora del `catch`; el blob de referència anterior ja incorpora la correcció.

**No duplicació:** #976 conserva l'orquestració del ledger i els floats SIF pendents; #1017 conserva la política de relectura abans d'SMTP; #856 la variant fiscal multireceptor. El retorn read-only PACK té un delta a #1006 que **solapa en path** amb el nostre checkout: queda avisat el front PACK perquè es portin els dos hunks selectivament sobre el checkout SIF-only, sense substituir la pàgina actual ni obrir V1. No hem importat classes del PACK encara no integrades a main.

### Proves reproduïdes sense intervenció a entorns

- **PASS PHP natiu 8.4.24** `php -n web/tests/uc016_group_scope_fake_mysqli_no_db.php`: **124 PASS / 0 FAIL**, sense BD; reader `e6d2b645...` + runner `8447ba9b955b54c2bb4b5b2e7c64bc938bda4e83`, `git hash-object` exacte. S'hi afegeixen **41 casos de contracte de resposta SIF** (3 vàlids i 38 negatius), tots sense float/cast; els 83 casos anteriors es conserven.
- **PASS PHP natiu 8.4.24** `php -n web/tests/uc016_group_origin_preflight_no_db.php`: **18 PASS / 0 FAIL**. Test `001ab9704125c9f1ce279d96d246566b7465f33d` executat sobre les classes canòniques `PrismaPayUrls@f430a9e5b4630ab2e2c471cad641d47792e8945e` i `CourseRedsysGatewayGuard@12565bec2cecaf9a24dc4341ff8e6c9d9cbc1908`. Comprova DEV/PRE/PROD, indisponibilitat WEB-TEST, origen HTTPS, gateway creuat, host/port/callback invàlid o absent. No accedeix a Redsys real.
- **PASS parcial de subprocessos PHP**: 21/21 peticions negatives amb el **prefix de checkout muntat localment** i helpers exactes: GET/HEAD, IDPAG invalid, key absent, callback absent/host erroni, WEB-TEST absent i gateway de producció configurat a DEV. Runner versionat `web/tests/uc016_group_checkout_rejected_requests_no_db.php@eee0dbfcb84f1c54f90e4f332f71bd0665d4c473`. **No equival a executar tot el PHP/HTML de la pàgina**. Les proves que necessiten fitxer complet, MySQL, Redsys real o navegador no s'han fet.
- **Revisió estàtica sobre el checkout GitHub complet:** 16/16 invariants de configuració, callback obligatori, pas per `try/catch`, origen WEB en memòria, ordre i intenció signats. `web/tests/uc016_group_origin_wiring_no_db.cjs` s'ha incorporat al workflow, però **no se li atribueix execució Node local ni CI**; la comprovació feta fou independent sobre la font remota. Sintaxi dels quatre fitxers PHP locals amb blob exacte: PASS.
- **NO EXECUTAT**: lint del PHP complet de checkout, suite d'integració SIF, GitHub Actions PHP amb steps, MySQL8/concurrència, Redsys TEST HTTP, AEAT, PDF/QR, SMTP, desplegament, flags, migracions i tres SELECT diagnòstics read-only. El JSON `documentacio/05-proves-i-evidencies/uc016-pay-scope-2026-10-17/resultats.json` fixa el perímetre precís.

### Estat

Codi WEB/PAY d'aquest lot **IMPLEMENTAT EN BRANCA**, proves no-DB descrites **PASS**, no integrat a main. `UC-016` global **NO TANCADA**, per les decisions fiscals i deltes de settlement, mail, integració amb PACK i proves E2E pendents. **NO-GO PRE/PROD**. Cap merge, FTP, DDL, canvi de flags, correu ni transacció real.


## Continuació 7 — origen GRUP abans de reservar la intenció (17/10/2026)

**Defecte corregit en runtime** (sense canviar la política d'origen): `web/inc/PayGroupReturnContext.php@951e2b61a4097db9677fd8ffa6149c3f3e5458aa` només validava `Host` i `Origin` a `remember()`, que el checkout invocava **després** de `SifRedsysGroupIntentClient::create()`. Una petició forana amb credencials i payload vàlids podia, per tant, reservar una intenció SIF i fallar immediatament quan intentava desar el selector de retorn. No s'ha acreditat cap càrrec bancari real incorrecte. Ara `assertSameOriginPost()` comparteix exactament l'antiga regla (Host PAY configurat, POST, Origin PAY o `null` amb Fetch-Site `same-origin`, mai `same-site` o `cross-site`). La pàgina l'executa abans de la crida al SIF i `remember()` la torna a executar en escriure la sessió. L'error públic continua sent genèric; els `403` d'origen prohibit es preserven a la resposta, altres conflictes coneguts són `409` i fallada de classificació incerta `503`.

**Cobertura i empaquetament:** `PayGroupReturnContext.php` no és dins de `webRuntimeFiles` de forma deliberada; el builder canònic `sif/scripts/build-pay-dev-overlay.cjs@9bc90248eafdaf322ee1266475c02448dead046c` l'inclou explícitament com a `groupReturnFiles` i el copia **només** al checkout privat PAY. `pay-web-dependencies.json@7ef852d19c981e2e16c3818de5559513c7fc1fb7` ja el declara. No s'edita cap manifest de release ni es distribueix una classe interna com a fitxer públic WEB. El workflow UC-016 ara en cobreix el lint, el test PHP i el contracte de packaging; **no s'ha executat el builder `--require-complete`**.

**Proves natives exactes (PHP 8.4.24 sense xarxa ni BD):** `web/tests/uc016_group_same_origin_preflight_no_db.php@ef1aefec28b94d10e5e723a33982d988855444dd` sobre la classe canònica byte-idèntica → **14 PASS / 0 FAIL** (3 orígens vàlids i 11 casos negatius, que han de donar excepció codi `403`). Es mantenen **124/124** del lector GRUP, **18/18** dels orígens i gateway i **21/21** de rebutjos del prefix d'entrada. La revisió estructural independent sobre els fitxers GitHub reals ha confirmat **18/18** invariants del nou cablejat i entrega privada. L'execució nativa completa de checkout HTML, MySQL, SIF/Redsys, navegador, SMTP, AEAT, build, entorns i flags segueix **NO EXECUTADA**.

**Compatibilitat concurrent:** PR #1006 modifica la mateixa pàgina de pagament WEB per a retorn PACK opac; s'ha notificat la integració selectiva al front propietari, sense copiar-ne els dos hunks abans del merge coordinat. La PR #976 és propietària del settlement/money/release, #1017 del ledger abans d'SMTP i #856 del control fiscal multireceptor; **cap canvi duplicat**. El tractament dels HTTP 403 no activa cap pagament ni relaxa el tall SIF.

**Estat d'aquest lot:** IMPLEMENTAT EN BRANCA / PROVAT SENSE BD EN L'ABAST CITAT / NO INTEGRAT A MAIN / **UC-016 GLOBAL NO TANCADA — NO-GO PRE/PROD**.


## Continuació 8 — callback SIF exacte i dades de facturació tipades (17/10/2026)

### Codi publicat a la PR #1051

**Endpoint signat exclusiu.** `web/inc/PrismaPayUrls.php@97aa6fe16ad60fd489527b3ad6ff934d479b18da` incorpora `assertSignedRedsysCallbackUrl()` amb comprovació del host PAY actual i equivalència literal (`hash_equals`) amb `https://<host-PAY-de-l'entorn>/api/redsys/callback.php`. No n'hi ha prou que l'URL sigui del mateix host: una ruta V1 `realitzaPagamentGrupAutomatic.php`, una ruta genèrica, un sufix `/?`, un paràmetre query o una variant amb port, credencials o fragment **no** poden rebre notificacions SIF. La pàgina `web/pagina_efectuar_pagament_grup_automatic.php@82904a0c1a5805b81e4048b3c9d12a7e2609a6c7` invoca aquest control abans d'iniciar tant PACK com GRUP, amb resposta pública 503 genèrica si la configuració és incompatible. L'arxiu WEB existent `PrismaPayUrls.php` ja figura al manifest de release PAY; cap manifest fiscal compartit modificat.

**Resposta SIF render-safe.** `web/inc/GroupBillingScopeReader.php@0abbe8f4dc2b0bdfbbc87969b992d70f9c6f9fab` exigeix que `billing` sigui array, `name` i `nif` siguin strings no buits, i `email` sigui string si es declara. L'email absent o buit continua sent opcional, preservant el contracte vigent. Evita que una resposta amb email array, valor numèric o NIF coercible arribi al renderer, després d'haver reservat una intenció SIF. No substitueix la signatura HMAC ni els guards de cobrament i destinatari fiscal de #976.

**Traçabilitat:** `documentacio/04-casos-us/UC-016/README.md` indexa fitxa, decisions i PRs propietàries; la regla general de factura única per IDPAG continua **SUPERADA PER** `DEC-INT-PACK-GRUP-2026-10-12-01`.

### Resultat dels controls realment executats

- **PHP CLI 8.4.24, blobs Git exactes:** `web/tests/uc016_group_scope_fake_mysqli_no_db.php@55a7904e75213edd8b3101674657a97d4def0021` amb lector canònic → **135 PASS / 0 FAIL**, dels quals 11 són nous casos de `billing` tipat.
- **PHP CLI 8.4.24, helper PAY canònic:** `web/tests/uc016_group_origin_preflight_no_db.php@b8502bca093e1bba987e0c797e68990ebcd25dbd` → **24 PASS / 0 FAIL**, dels quals 6 són nous callbacks del mateix host, però incorrectes.
- **PHP CLI 8.4.24, origen GRUP:** **14 PASS / 0 FAIL** (`PayGroupReturnContext` + runner canònics), sense xarxa ni sessió real.
- **PHP CLI 8.4.24, només prefix real de la pàgina:** `web/tests/uc016_group_checkout_rejected_requests_no_db.php@ab28787d294015d9553a97f8e1be62f7bacb3eae` → **24 PASS / 0 FAIL** contra el fragment inicial local sincronitzat, **NO** contra la pàgina PHP/HTML completa.
- **Comprovació estructural de GitHub, no execució PHP:** **23/23** invariants de host/callback, ordre de startup, resposta SIF tipada, retorn read-only, absència V1 i absència de segon SELECT WEB.
- `php -n -l` de set fitxers locals byte-idèntics: **PASS**. El workflow actual s'ha ampliat perquè inclogui aquest helper i regressions; en els runs GitHub observats anteriorment `steps=[]`, cap PASS remot acreditat.

### NO EXECUTAT / NO-GO

No s'ha executat el checkout PHP/HTML complet, el builder `--require-complete`, els diagnòstics SQL sobre dades reals, MySQL8/dues connexions, l'atomicitat fiscal, callbacks Redsys TEST, sessions en host real, browser, SMTP, PDF/QR, AEAT, FTP, DDL ni flags. El mateix fitxer WEB de la PR #1051 **també és modificat per #1006 (UC-015 PACK)** i requereix una combinació selectiva dels hunks de retorn PACK, sense copiar-los ni donar-los per integrats en aquesta PR.

**Estat:** codi WEB/PAY del lot publicat en branca, tests offline especificats superats; **UC-016 global incompleta / NO-GO PRE/PROD** mentre hi hagi deltes #976, #1017, #856, #1006 i gates reals pendents.
