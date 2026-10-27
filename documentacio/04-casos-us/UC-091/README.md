# UC-091 — Auditoria del descompte GRUP per trams (24/10/2026)

**Tall auditat:** `main@62755589d449ea8ba2ce49a43f37bf2987e4bd74`. **Àmbit:** selecció de tram de grup, import per inscrit, snapshot comercial, intenció de pagament i facturació afectada; NO és una reauditoria de tot UC-016 ni d'UC-015.

**Estat:** DOCUMENTAT / REVISIÓ ESTÀTICA; **UC-091 NO TANCADA**. L'eina read-only de contracte és una peça nova independent; no modifica cap productor/worker compartit, no activa flags, no fa DDL ni desplegament. La manca de proves d'entorn és diferent dels buits de codi descrits aquí.

## Fonts i regles vigents

- `AGENTS.md@8ece6077a291e927a528219a3fc70a4564fadaef`, protocol de decisions i `registre-decisions.md@b32c36bf4fa5aa77fd99dc1319b7717d26b953a3` consultats. Cap decisió explícita nova sobre trams de grup es presumeix aprovada.
- La fitxa antiga `documentacio-pendent-validacio/06-fitxes-funcionals/uc-091.md@8ad0d008beaa4f8b2d4dd9741538750061d63496` i l'UML `documentacio-pendent-validacio/07-uml-integrat/uc-091-descompte-grup-per-trams.md@5a5634459c8f946a342128aac8a708aa3c648577` són antecedents **no promocionats**: la seva afirmació que manca qualsevol validació de tram queda **SUPERADA PARCIALMENT per #636**, que va integrar una política pura al SIF, però no pas el seu cablejat operatiu.
- `DECISIONS-FRACCIONAMENT-2026-10-11.md`: el preu original, el descompte, l'import net de la inscripció i la fracció cobrada no són intercanviables; no cobrar ni facturar dues vegades.
- `DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01`: un únic receptor fiscal per pagament; receptors fiscals diferents exigeixen `DS_ORDER` i `UUID_PAYMENT` diferents. **SUPERADA PARCIALMENT** l'antiga interpretació d'un CHARGE únic per a diferents receptors.
- La WEB actual presenta preus de `descomptes_grup` per persona i indica que no s'acumulen amb altres promocions. El criteri comercial de vigència històrica, desempat de trams solapats, cancel·lacions postemissió i revisió de tarifes requereix comprovació/decisió específica; **no inventem percentatges ni una taula nova**.

## Recorregut observat i límits

1. **Entrada WEB:** `web/pagina_descompte_grup.php` i `web/DescompteGrup.php` consulten `preu` i `descomptes_grup` (`ID_PREU`, `NUM_ALUMN_MIN/MAX`, `DATAI/F`), presenten la taula i escullen el tram pel recompte de `dadesGrup`. La vista i `enviarDades` calculen preus amb `floatval`; no s'ha certificat conversió decimal exacta a la capa comercial.
2. **Persistència de l'alta:** `DescompteGrup::enviarDades` persisteix `respGrups` i `inscripcions` (`TIPUS_INSC=G`, `IDPAG`, `A_PAGAR`) sota preflight InnoDB, journal `group_enrollment_attempts`, bloqueig d'alta/rollback i retorn de token idempotent. No conserva en aquest camí acreditat el snapshot complet de tarifa `ID_PREU / vigència / tram / preu base / descompte / hash` per `ID_INSC`.
3. **Checkout WEB/PAY:** `web/pagina_efectuar_pagament_grup_automatic.php` fa lectura servidor `GroupBillingScopeReader`, confirmació fiscal i crea intenció SIF via `SifRedsysGroupIntentClient`; el navegador no és autoritat de diners. Els retorns bancaris de navegador són de consulta, no confirmen el cobrament.
4. **Lector SIF:** `LegacyGroupSnapshotRepository::loadByIdpag` llegeix `A_PAGAR`, dades d'inscripció, responsable i curs. A main **no selecciona** `ID_PREU`, `IMPORT_BASE`, `DESC_IMPORT`, `descomptes_grup` ni `pricing` congelat; risc de confondre el deute pendent amb el preu comercial original.
5. **Constructor i intenció:** `LegacyGroupInvoicePayloadBuilder::lineAmounts` usa `TOTAL/A_PAGAR`; amb base i descompte explícits a main **no prova** `base − descompte = total`. `RedsysGroupPaymentIntentService` fa preflight econòmic, comercial, pagador i locks; `RedsysPaymentIntentService` valida snapshots CURS/PACK/REGAL, però **no invoca el validador GRUP** de #636. Per això una classe de validació present no certifica la ruta completa.
6. **Cobrament confirmat i fiscal:** `RedsysGroupInvoiceService` consulta intenció/notificació signada, prepara operació i atribucions/recuperació segons configuració; no s'ha verificat un cobrament real, una factura/rectificativa, PDF/QR ni enviament a AEAT en aquesta auditoria. Qualsevol avís posterior és independent del dret fiscal i del journal bancari.

### Errors i recuperació que no s'han d'eludir

- Tram inexistent, rangs solapats sense resolució, valor monetari amb subcèntims, base/descompte/net contradictoris, membres duplicats o diferents d'una intenció existent: **NO-GO** de nova intenció fins reconstruir preu autoritatiu i exigir nova confirmació. No reparar `SNAPSHOT_JSON` ni reutilitzar `DS_ORDER` quan varia el grup.
- Reintent d'alta WEB: el journal de `group_enrollment_attempts` retorna el token de l'alta ja confirmada quan coincideix hash; les fallades de motor/preflight obliguen a revisar i no enviar correus previs. Fallada SMTP postcommit: `REVIEW_REQUIRED`, no inscriure de nou.
- Fallada de crida SIF o retorn de banc incert: reconcilia intenció, signatura, journal i saldo SIF; cap segon CHARGE automàtic. El callback V1 `web/realitzaPagamentGrupAutomatic.php` és exclusivament custòdia de notificació signada per a revisió; **no** reactivar escriptures fiscals ni acadèmiques.
- Alta/baixa després d'emissió o canvi de tram: preservar snapshots, factures i pagaments originals; derivació a UC-016A/B i UC-074/090/105 sota la seva pròpia decisió fiscal, sense rectificació, retorn o nou cobrament automàtics.

## Procedència i classificació per fitxer

| Fitxer / component | Blob main revisat | Estat a aquest tall | Acció / propietari |
| --- | --- | --- | --- |
| `web/DescompteGrup.php` | `f92159e04b20d891bf1fbb5f8b6c97a2a698304d` | **Adaptat**, no complet UC-091 | WEB calcula trams; cal revisar cents/snapshot, coordinat amb alta UC-107 |
| `codi-drive/web-actual/DescompteGrup.php` | `75967f7ee77ad68654619cc74071dfa7bb2a4d8b` | **Origen comparat**, no candidat a copiar en bloc | 2669 línies; la WEB canònica en té 2923 i conté millores de journal/alta |
| `original/web/DescompteGrup.php` | `dcda092f484ddf962d0ad4869514b32aa093846e` | **Històric immutable** | Comparat, no editar |
| `web/pagina_descompte_grup.php` | `b77674da3b5d2555e6c407411f33f7fcf4bf0e38` | **Adaptat** | Font codi-drive `9312b06c1de0823a34d8713f2d1c18636efb1725`; no copiar-la |
| `sif/src/Service/GroupIntentSnapshotValidator.php` | `af726e2438a2f014b4742560ae659047c65860da` | **Ja consolidat per #636**, només política pura | Preserveu els 8 casos de prova; manca productor i invocació |
| `sif/src/Repository/LegacyGroupSnapshotRepository.php` | `adb053358143e20f9bb91ce5e346dc7cf60c3210` | **Pendent d'adaptació**, no absència del fitxer | Reservat a PR #976/#1099; atenció a imports, dades/versionat i `ID_PREU` |
| `sif/src/Service/RedsysGroupPaymentIntentService.php` | `b763365cd0ca8178dc6988b0a43c029d7bc9c5c7` | **Parcial, sense frozen tier** | Reservat #976/#1099 |
| `sif/src/Service/RedsysPaymentIntentService.php` | `eb87465b0e1dd666bc0e830b1acf7372bbcfc555` | **Parcial, no crida validador GRUP** | Reservat #976; no cablejar-lo sense font autoritativa |
| `sif/src/Service/LegacyGroupInvoicePayloadBuilder.php` | `22727831112120f49338ba61912cb7c153b2a315` | **Adaptat parcial a main** | #976/#1099 tenen invariant de línia en branca; #872 propietari del constructor |
| `web/pagina_efectuar_pagament_grup_automatic.php` | `f0dcc8e961737f518e93c2f0f1aaf54ae7a37aa2` | **Adaptat, checkout parcial** | Propietaris #1051/#1099; no competir |
| `web/realitzaPagamentGrupAutomatic.php` | `240bb671b7dc96ccc24c3a86f27506f48fc31796` | **Substituït com a escriptor** per custòdia/revisió | Conservar sense emisió ni canvis econòmics |

`codi-drive` i `original` no són fonts d'autoritat fiscal, ni còpies per promocionar indiscriminadament. Sense evidència d'entorn no s'identifica `main` amb producció.

## Branques/PR i separació respecte de main

- **#636 fusionada**: validador `GroupIntentSnapshotValidator` i proves pures; **no** cablejat del checkout.
- **#976 oberta, sense merge**: `cc78ab8038091a57aabd55bfd0ee62a2570aa3f6`; toca `LegacyGroupSnapshotRepository`, `RedsysGroupPaymentIntentService`, `RedsysPaymentIntentService`, constructor i staging. El seu repositori de snapshots no incorpora encara `descomptes_grup` ni `pricing` i el seu constructor **sí** comprova imports de línia.
- **#1099 oberta, sense merge**: `8756f166da80957ed2f2c108e8bd719e6bf8463c`; canvia repositori i serveis GRUP, builder i checkout. El constructor també conté la correcció d'invariant de línia; **no** s'ha detectat el snapshot de política de trams al lector.
- **#872 / #1051 obertes**, controls de precisió constructor i checkout WEB; no crear correccions competidores.
- **#210 / #234 tancades sense merge**: antecedents UC-016 i canvis de participants; no presumeixen implementació.
- **Aquesta branca UC-091:** únicament `scripts/uc091-group-tier-contract-gate.cjs` i aquest dossier. **Cap fitxer compartit propietat de PR aliena modificat**.

## Implementació pura publicada en la branca UC-091 (24/10/2026)

**Sense modificar cap font reservada a #1287/#976/#1099:** `web/inc/Uc091GroupTierQuotePolicy.php@9bd270a4a582a4f217b62762ff215a4f00d191fc` implementa exclusivament la resolució exacta de l'oferta a partir de dades **ja llegides per un productor autoritatiu**. Contracte `resolve(ID_PREU, count, basePrice, baseValidFrom, baseValidTo, tierRows, quotedAt)`: exigeix interval únic vigent, revisa dates/rangs, no accepta floats, notació científica ni subcèntims, impedeix descomptes superiors a la base, retorna `pricing` (incloent `rule_hash` SHA-256), `participant.IMPORT_BASE/DESC_IMPORT/TOTAL` i `group_total`.

**Propietat del resultat:** és un pressupost pur/no executiu. `group_total` és import comercial, no `requested_amount` d'una fracció ni una ordre Redsys; no és autorització de grup, plaça, receptor fiscal o elegibilitat de descomptes acumulats. La WEB ha de verificar el recompte real (min 3 condicionat a #1287), `ID_PREU` de l'edició, base i vigències de `preu`, totes les files de `descomptes_grup`, estat de membres i versió/snapshot sota una lectura coherent. Aquesta utilitat no selecciona versions històriques retroactives ni revifa emissions. Una tarifa solapada/mancant es rebutja; la política comercial de què cal fer davant dades contradictòries continua pendent de validació, no s'improvisa un tram.

**Test natiu real sobre blobs Git exactes:** `web/tests/uc091_group_tier_quote_pure.php@cea112069979577627150dc52ab6cc6034f22bd8`; PHP 8.4.24, `php -l` del servei i del runner PASS, **27/27 casos PASS, 0 FAIL** executats localment, inclosos overflow del nombre de persones, data impossible, vigència, rangs solapats, negatives, preu base i hash. La primera execució va donar **26 PASS / 1 FAIL** per esperar una excepció de domini quan PHP estricte llançava `TypeError` a l'entrada float; corregida la prova per acceptar el rebuig estricte i resolta també una advertència PHP 8.4 de nullable. Les fonts s'han comprovat byte-idèntiques amb `git hash-object` abans d'atribuir el PASS al commit.

**No implementat:** lector de tarifa dins el flux real, escriptura del snapshot acceptat amb cada `ID_INSC`, reconstrucció sota lock, persistència de l'oferta, revalidació postcommit, cablejat del validador `GroupIntentSnapshotValidator` al GRUP actual, proves amb SQL/MySQL i E2E. Fins a això, aquesta PR aporta una política/fixtures, **no una UC completada**. El `source_id` actual de fraccions (`IDPAG|PAID_BEFORE`) no coincideix amb el `source_id` numèric que exigeix el validador històric: cal reconciliar el contracte SIF dins el seu front propietari.

### Continuació real de la PR #1291 — lector WEB, membres i replay (24/10)

**SUPERADA PER aquesta continuació** la fotografia de 27 casos PHP sobre dos fitxers: el codi de la política s'ha corregit perquè `quoted_at` sigui una metadada i **NO formi part de `pricing.rule_hash`**. Sense això, dues consultes a hores diferents rebutjaven fins i tot una mateixa tarifa vigent, una falsa discrepància de replay. La data continua servint per seleccionar el tram efectiu; el hash estable es manté igual mentre no canviïn regla, vigència, preu o nombre de membres.

S'han afegit, **només en la branca #1291**, sense modificar els fitxers que porten altres fronts:

| Fitxer nou | SHA blob provat | Funció i límit |
| --- | --- | --- |
| `web/inc/Uc091GroupTierQuoteReader.php` | `723f2c9fc60a2d4beb352b9a9a2a07754a0b3aeb` | Tres `SELECT` preparats WEB: rellotge BD, edició `curs→preu`, totes les versions `descomptes_grup` per `ID_PREU`; exigeix mínim 3, una única fila d'edició i delega al càlcul pur. **No bloqueja ni persisteix cap oferta** |
| `web/inc/Uc091GroupTierQuoteSeal.php` | `4da09e8ad13cdc98ebfe7ada25269d7bd1b8a98d` | Empremta immutable de la tarifa, edició, imports i `ID_INSC` ordenats; compara oferta acceptada amb lectura fresca i membres actuals. **SHA-256 no és MAC, signatura, consentiment ni autorització** |
| `web/tests/uc091_group_tier_reader_fake_mysqli_no_db.php` | `3e3d2192a680f862c46a7911b53f284a590ba24f` | SQL amb `mysqli` simulat; 29/29 proves PASS, inclòs el canvi de rellotge, tarifa o membres |
| `web/tests/uc091_group_tier_quote_seal_pure.php` | `769f559b3b7766b1c8561bcde9ccd9170d38a71d` | 18/18 PASS: membres duplicats/substituïts, hash alterat, descompte, import, edició i nova tarifa |
| `web/database/diagnostics/UC091_GROUP_TIER_READ_ONLY.sql` | Read-only, no aplicat | Inspecció de motors/columnes/vigències i possibles versions duplicades abans de provar sobre WEB DEV |

**Blobs vigents de les altres dues peces:** `Uc091GroupTierQuotePolicy.php@6a02c98d525941ae97c7f446e9076db95dd925ac` i `uc091_group_tier_quote_pure.php@0f63127ba1b4b56d60316a9e626d623fe2c61773`.

**Evidència local d'aquesta continuació:** PHP 8.4.24, **28 + 29 + 18 = 75 PASS / 0 FAIL**, sis `php -l` PASS, verificació `git hash-object` dels sis blobs exactes. [JSON d'evidència](../../../documentacio/05-proves-i-evidencies/UC-091/2026-10-24-pure-reader-seal-offline.json). El runner `mysqli` s'executa amb `php -n` i substitut de PDO/driver, **NO** una base de dades real. Cap test de `MySQL`, `WEB→PAY`, `DS_ORDER`, worker, SMTP, PDF, AEAT o navegador executat.

#### Integració necessària als fronts propietaris (NO IMPLEMENTADA en aquest lot)

1. **#1287 UC-118 — WEB alta / consumidors.** Usar `Uc091GroupTierQuoteReader::preview($db, $curs, $any, $mes, count($participantsServidor))` abans de la reserva de pagament, sota preflight de motors i consistència de lectura. **No acceptar l'import ni el recompte des del POST**. Revalidar després de registrar els `ID_INSC`; llavors `Uc091GroupTierQuoteSeal::seal($quote, $ids)` pot registrar una oferta autoritativa i un fingerprint durable en una persistència per definir. **No hi ha encara escriptura o taula de snapshot de UC-091**, i aquest SHA sense firma no es pot tractar com a prova de consentiment del client.
2. **#976/#1099 UC-016 — PAY/SIF.** Consumir només un snapshot revalidat del servidor amb edició, membres, base/desc/net i versió; rebutjar `DS_ORDER` si no coincideix. El lector SIF actual no obté `ID_PREU` ni el tram, i el `source_id` actual (`IDPAG:n|PAID_BEFORE:n`) no és el número pur admès pel `GroupIntentSnapshotValidator` històric; la traducció/guard exigeixen la seva pròpia prova amb fraccions. No substituir `A_PAGAR` residual pel preu original.
3. **Dades i entorn.** Validar columnes reals, tipus de dates, motors, concurrència i trams solapats amb el SQL read-only. Si la BD no permet una lectura transaccional coherent, **NO GO** abans de TPV; no simular-ho amb un hash. Definir l'owner/contracte de custòdia durable de l'oferta després de l'alta i abans del primer intent.

**Conclusió:** aquesta PR ja ofereix lectura WEB real codificada (no invocada pels endpoints), resolució en cèntims i comparació de membres/preu reexecutables, però **el recorregut transaccional d'alta a Redsys continua absent/pendent als fronts propietaris**. No atribuir-li implementació completa d'UC-091, cap canvi de tarifa oficial, merge o desplegament.

## Proves i criteri per avançar

`node scripts/uc091-group-tier-contract-gate.cjs --self-test`: prova pura de les regles estàtiques amb dades sintètiques; **no** valida el checkout ni el PHP. `node scripts/uc091-group-tier-contract-gate.cjs`: llegeix fitxers canònics, emet JSON i torna **exit 2** si hi ha bloquejos, **exit 3** fins i tot si passen els marcadors perquè cal verificació humana i funcional. Mai retorna GO operatiu.

**Evidència executada d'aquesta branca (24/10):** Node 22.16.0 `node --check` **PASS** i `--self-test` **10 PASS / 0 FAIL**, sobre el blob Git exacte `5307a0583536f377b3cf7afb40872d2e0b10c1ab` (contrastat amb `git hash-object` de la còpia executada). El primer fixture negatiu del marcador `none` s'ha reparat abans de publicar aquesta evidència. Els **set controls de font sobre els blobs exactes de `main`** han donat **1 STATIC_MATCH / 6 FAIL** (bloquejos de contracte, no errors PHP reproduïts). El CLI complet des d'un checkout amb tots els fitxers no s'ha executat; els mateixos marcadors s'han avaluat sobre contingut consultat a GitHub. No hi ha prova PHP funcional ni MySQL.

Proves següents per als propietaris del codi: rangs consecutius i solapats; 3→4 participants amb i sense `DS_ORDER`; descompte negatiu i `100.00-20.00!=90.00`; id-preu vigent vs caducat; descompte 0, fraccionament i `A_PAGAR` residual; mateix `IDPAG` amb diversos receptors; diferència d'import al POST i al callback; replay idempotent; COMMIT desconegut; doble worker; saldo, PDF i notificacions. Les dades de `descomptes_grup`, `preu`, `curs`, `inscripcions` i `respGrups` s'han de verificar a WEB/SIF per entorn (tipus, vigències, superposicions, motors, índexs), **sense aplicar migracions en aquesta UC**.

**NO EXECUTAT / AJORNAT:** MySQL 8 real, PHP checkout E2E, Redsys, HTTP/navegador, SMTP, emissions/rectificatives, custòdia PDF/QR, AEAT, hosting, FTP, desplegament i flags. La revisió estàtica i les proves pures no són proves d'entorn ni certificació fiscal.

## Pendents i propietat de les correccions

1. **Propietaris #976/#1099:** aportar tram autoritatiu/versionat i imports de cada participant al lector, congelar-lo i revalidar-lo abans d'emetre `DS_ORDER`; preservar preu comercial vs saldo cobrat.
2. **Propietari #976:** invocar el validador GRUP només quan el productor sigui capaç de generar el contracte exigible; tenir en compte que actualment el `source_id` SIF de fraccions inclou `IDPAG|PAID_BEFORE` i no simplement el `IDPAG` del test antic. Cal reconciliar el contracte de la PR #636, no copiar-la literalment.
3. **Propietari #872/#1099:** integrar exact-money i `base − desc = net` del constructor al `main` vigent després de la reconciliació; en aquesta UC només s'ha detectat, no duplicat.
4. **WEB / front d'alta de grup:** verificar centims, vigència i unicitat del tram, política de repricing, no-acumulació i persistència de l'oferta acceptada; no inferir política fiscal de la vista HTML.
5. **Proves/decisió:** concretar casos de solapament, canvi després de factura, regla històrica de tarifes i fiscalitat de receptors diferents. Les decisions no aprovades segueixen **PENDENT DE DECISIÓ / PENDENT VALIDACIÓ FISCAL**, no `ACORDADA`.

**Tancament de dossier ≠ tancament de UC-091.** No s'autoritza merge, FTP, DDL, FLAGS ni deploy.

## Continuació 24/10 (tall main avançat) — custòdia d'oferta inicial UC-091

**Fotografia de main:** baseline d'aquesta PR `62755589d449ea8ba2ce49a43f37bf2987e4bd74`; després s'ha consultat `main@f80d7603abe70355e0e6415693378b40844052a8` (2 commits per davant, cap ruta UC-091 dels deltes inspeccionats). **La PR #1291 continua DRAFT i sense merge.** #1287 conserva la WEB alta, #976 i #1099 els serveis de cobrament i quotes SIF, que no hem modificat aquí.

### Contracte nou, encara no connectat a un endpoint productiu

S'han preparat tres peces **exclusives d'aquesta branca**:

- `web/inc/Uc091GroupTierQuoteJournal.php`: `stageInitial(mysqli $db, IDPAG, REQUEST_KEY, sealedQuote)` obliga a transacció ja oberta, bloqueja i valida `group_enrollment_attempts.REQUEST_KEY/IDPAG`, compara `ID_INSC` real i curs/edició de la mateixa alta sota `FOR UPDATE`, i introdueix només un registre immutable de revisió 1. Retorna `STAGED_UNCOMMITTED` o `REUSED_UNCOMMITTED`, **mai COMMITTED**. Repetició contradictòria, falta de taula, SQL ambigu, membre/edició discrepant o canvi de `REQUEST_KEY`: **error sense fallback**, caller decideix `ROLLBACK` i conciliació.
- `web/database/migrations/2026_10_24_uc091_group_quote_snapshot.sql`: **DDL només preparat, NO APLICAT**, taula WEB InnoDB `uc091_group_quote_snapshot`, PK `(IDPAG,REVISION)`, unicitat de `REQUEST_KEY`, JSON vàlid i `CHECK(REVISION=1)`. Revisar privilegis `INSERT/SELECT` sense `UPDATE/DELETE`, motors i suport del `CHECK` real; cap activació ni permís nou aquí. No és prova que ni tan sols existeixi físicament la taula.
- `web/inc/Uc091GroupTierEnrollmentBridge.php`: crida d'integració futura que exigeix `originalServerQuote` **d'origen exclusivament servidor, mai imports POST**, refà la tarifa sota `REPEATABLE READ` + `FOR SHARE`, compara els membres i el preu acceptats i delega al journal **abans del COMMIT de la transacció de l'alta**. SHA de contingut no és autorització de l'actor ni consentiment HTTP. No obre, confirma o desfà cap transacció per compte propi.

El reader `Uc091GroupTierQuoteReader::preview` ara accepta `lockTariffs=true` i exigeix `@@session.in_transaction=1`, `@@session.transaction_isolation=REPEATABLE-READ`; consulta l'edició i els trams amb `FOR SHARE`. Això **requereix contrast de motors, índexs i phantom/next-key locking MySQL real**: no equival a prova que la composició comercial i totes les franges es congelin sense carreres. El SQL de diagnòstic de només lectura s'ha ampliat per identificar taula, columnes i índexs sense invocar-la si encara no existeix.

**Traça de `quoted_at`:** es conserva l'hora original de la BD dins del `snapshot_sha256` de l'oferta per a evidència; en canvi `pricing.rule_hash` exclou el rellotge canviant i la revalidació compara únicament edició/membres/preu sense rebutjar automàticament per una hora posterior. Una alteració de l'hora original segellada invalida el hash. **SUPERADA PER aquesta separació** qualsevol interpretació anterior que eliminava `quoted_at` completament de la custòdia.

### Punt d'integració exacte sense duplicar el front #1287

A `web/DescompteGrup.php`, propietat de #1287, s'ha verificat la seqüència existent:

1. Preflight min 3 i cotització servidor abans de qualsevol SMTP/IDPAG; el resum HTML legacy és informatiu, no autoritat fiscal.
2. Reserva `IDPAG` persistent i antics efectes pre-INSERT — **qualsevol fallada posterior pot requerir conciliació del correu previ**, no reenviament automàtic.
3. `beginTransaction()` (prop de línia 2024 del tall #1287) i INSERT de `group_enrollment_attempts` (prop de 2028), `respGrups` i N `inscripcions`.
4. El propietari ha de recollir **tots** els IDs persistits durant el bucle d'altes — no només `$uc107LastGroupId` — i cridar `Uc091GroupTierEnrollmentBridge::stageAccepted($connexio->connexio, $idPag, $groupRequestKey, $quotedServerPrice, $createdIds)` **després de l'últim INSERT i abans de `commitTransaction()`** (prop de línia 2173 del tall). Si falla, rollback complet i recuperació segons el journal UC-107; no convertir-lo en retry automàtic.
5. El propietari #976/#1099 ha de llegir només la revisió aprovada del journal, vincular `IDPAG` i cada `ID_INSC` a import comercial congelat i cobertura SIF, adaptar el contracte `source_id` de fraccions i fer el guard abans de `DS_ORDER`; no reinterpretar `A_PAGAR` residual com el preu de prestació.

Aquest és el **punt d'encaix proposat amb traça real**, no un callsite publicat en aquesta PR; no es toquen `web/DescompteGrup.php` ni `sif/src/Repository/LegacyGroupSnapshotRepository.php` ja reservats.

### Proves i estats, sense falsejar PASS

- **Prèvies ja registrades abans d'aquest lot**: 75/75 PHP pur/fake mysqli sobre els blobs i contractes de la fase anterior. No extrapolar-les automàticament als blobs modificats de `QuoteSeal` i `QuoteReader`.
- **Noves proves escrites i publicades, NO EXECUTADES en aquesta continuació**: `web/tests/uc091_group_quote_journal_fake_mysqli_no_db.php` (request-key i IDPAG, members, replay, missing transaction, insert uncertain, bridge amb tariff drift/isolation); revisions als runners `uc091_group_tier_quote_seal_pure.php` i `uc091_group_tier_reader_fake_mysqli_no_db.php` (hora original, locking, read-committed). Cap afirmació de 75+ casos reexecutats.
- **Comprovació estàtica feta sobre GitHub**: nous fitxers, SHA, absència de canvis en fitxers d'altres propietaris i correcció de backticks de la consulta SQL de membres. Sintaxi PHP nativa completa del lot nou **NO EXECUTADA**.
- **NO EXECUTAT**: MySQL 8 contra esquema real, transaccions de dues sessions, phantom/next-key, alteració de tarifa concurrent, desconnexió i COMMIT ambigu, HTTP/CSRF, Redsys real, CHARGE/F1, PDF/QR, AEAT, SMTP i ús real del panell d'intranet.
- **PENDENT DE DECISIÓ/FRONT**: revisió de grup abans/després d'intent, persistència d'acceptació explícita i receptor fiscal per pagament; revisió 2 prohibida fins nova aprovació i flux de modificació UC-118/016A/B. La mateixa matrícula pot tenir N pagaments però la quota comercial original no es duplica per fracció.

**ESTAT:** política, reader, seal, bridge, custòdia i DDL **EN PR DRAFT**; cap writer/consumidor productiu integrat ni migració aplicada. UC-091 encara **NO IMPLEMENTADA END-TO-END / NO GO**. No merge, FTP, dades, flags o desplegament.


## Continuació 24/10 — prova real del contracte WEB→SIF sense efectes

**Complement del dossier i de la PR #1291 (sense merge, DDL ni desplegament).**

1. **Correcció de preflight de transacció MySQL 8 (en branca):** a `Uc091GroupTierQuoteReader` i `Uc091GroupTierQuoteJournal`, la suposició `@@session.in_transaction` queda **SUPERADA PER** consulta d'una transacció realment `ACTIVE` a `performance_schema.events_transactions_current` per `PS_CURRENT_THREAD_ID()`; s'exigeix `ISOLATION_LEVEL=REPEATABLE READ`. Els nous fixtures simulen `ACTIVE`, `COMMITTED`, `READ COMMITTED` i instrumentation absent, rebutjant aquesta última. **No s'ha provat contra MySQL real**: confirmar disponibilitat de Performance Schema, instruments/consumidors, permisos i semàntica en l'entorn autoritzat. No afegir bypass a `@@autocommit`.
2. **Nou contracte SIF pur implementat en aquest lot:** `sif/src/Service/Uc091FrozenGroupQuoteContract.php@23d6fd32de749091a0dc4f1d115aceec2ed76c99`. Només rep una oferta WEB **ja obtinguda amb autentificació i procedència verificable**, i els `items` d'inscripció ja reconstruïts sota cobertura SIF. Recalcula `snapshot_sha256` i `pricing.rule_hash`, compara exactament `ID_INSC/IDPAG/CURS/ANY/MES/ID_PREU`, base/descompte/net per línia i suma del grup. Amb `paidBefore` i `requestedAmount` **proveïts per SIF sota locks**, valida import de la fracció i el `source_id=IDPAG:n|PAID_BEFORE:centims`; **no** fa DB, SMTP, document, factura, REGISTRE AEAT ni CHARGE. No equival a consentiment fiscal ni autentica per si mateix WEB.
3. **Evidència PHP nativa executable real, SHA fixats:** `sif/tests/run-uc091-frozen-group-quote-pure.php@d672b752b14049c56599a0ad0ffaef4a8e1f528d`: **28/28 PASS**. `sif/tests/run-uc091-web-sif-quote-interoperability-pure.php@6beebeeeddd949bd65e89bea9631c99923f664ab`: **8/8 PASS**, utilitzant les classes WEB `Policy@6a02c98d` i `Seal@8dacef15` i el SIF nou amb hashes exactament coincidents amb GitHub. Lint de les cinc fonts involucrades PASS amb PHP 8.4.24. Fitxer estructurat: `documentacio/05-proves-i-evidencies/UC-091/2026-10-24-web-sif-quote-interoperability-php84.json`.
4. **Solapaments evitats:** no s'ha escrit a `web/DescompteGrup.php` reservat per UC-118/#1287, ni a `LegacyGroupSnapshotRepository`, `RedsysGroupPaymentIntentService`, `RedsysPaymentIntentService` o manifests de #976/#1099. No s'ha afegit un segon productor Redsys, un executor fiscal ni cap pagament o notificació.
5. **Contracte que encara falta connectar al front propietari:** #1287 ha de conservar el preu acceptat per servidor i tots els IDs reals després d'INSERT, i registrar la quota dins la seva transacció abans del COMMIT. #976/#1099 han de llegir-la per via WEB→SIF **autenticada** i validar elegibilitat/abast fiscal, destinatari i pagador del pagament, contracte comercial i saldo sota locks abans del primer `DS_ORDER`. El validador històric `GroupIntentSnapshotValidator` de #636 continua esperant un `source_id` numèric i un import complet, i no és apropiat connectar-lo directament a les fraccions: reconciliar a la mateixa PR integradora. El nou contracte pur és una prova additiva, **no activa una ruta de checkout**.
6. **UC-118 i canvi de tram:** la regla funcional ratificada d'oferir un recàlcul automàtic però **aplicar-lo només després de confirmació** roman vigent. El journal només admet revisió 1; no simular recàlcul d'un grup ja acceptat amb `UPDATE` o canvi de `DS_ORDER` existent.

**Estat després d'aquesta represa:** nou contracte SIF i 36 proves pures verificades, preflight transaccional corregit **amb proves noves de fake mysqli escrites però encara no reexecutades nativament**, dades i entorn **NO EXECUTATS**, productors/consumidors WEB/SIF del checkout **NO CONNECTATS**. UC-091 **PENDENT D'INTEGRACIÓ / NO-GO**.


## Represa d'implementació — 24/10/2026, lector de custòdia SIF i acceptació HMAC

**Publicat en PR #1291 DRAFT, sense merge ni desplegament.** La referència `main` consultada en aquesta represa és `175bb506144a2b13223f310a83e5a79e8eb4536f`. #1287 (WEB alta) i #1099/#976 (SIF/payments) segueixen DRAFT; no es modifiquen fitxers de la seva propietat.

### Lector SIF de l'oferta WEB custodiada

`sif/src/Repository/Uc091FrozenGroupQuoteReader.php@81e992801da1a9a91dc8fe30b2d754886b031f09` és un lector **nou, read-only, no connectat al pagament**. Requereix un `PDO` del WEB autenticat i amb transacció ja oberta; consulta la revisió 1 de `uc091_group_quote_snapshot` enllaçada a `group_enrollment_attempts`, comprova `hash('sha256',IDPAG|REQUEST_KEY|SNAPSHOT_JSON)`, rellegeix membres + `curs.ID_PREU` amb `FOR SHARE` i invoca `Uc091FrozenGroupQuoteContract`. Construeix `IMPORT_BASE`, `DESC_IMPORT` i `TOTAL` comercials **des del snapshot acceptat**, no des de `inscripcions.A_PAGAR` (que pot ser deute residual). Cap escriptura fiscal/WEB, no crea `CHARGE`, `DS_ORDER`, F1, SMTP, PDF o registre AEAT.

`sif/tests/run-uc091-frozen-group-quote-reader-pdo-pure.php@81156510b0de2606e880c4dd9e345a15e3b02167`: **17/17 PASS PHP 8.4.24** amb PDO/Statement sintètics, incloent custòdia absent/manipulada, membre afegit/tret, curs/tarifa/IDPAG diferents, import sobrepassat i fracció obsoleta. Es reexecuten també els dos runners anteriors **28/28 + 8/8 PASS** (53 PASS SIF en conjunt). `php -l` dels dos PHP nous PASS, SHA `git hash-object` idèntics als blobs GitHub.

### Evidència HMAC per confirmar el preu comercial (no consentiment fiscal)

`web/inc/Uc091GroupQuoteAcceptance.php@fcd77b49c0771181bfab1ffd7aaee2a4000b61bf` prepara el token HMAC-SHA256, sense efectes, que vincula `REQUEST_KEY`, sessió autenticada, import/edició/tram/temps de la quota servidor i caducitat (màxim 3600 s). Exigeix secret privat de WEB de 32+ bytes configurat externament i compara signatura/quote en temps constant. El secret **no** es versiona, no es posa a PAY, ni al JavaScript, ni en cookies públiques. `web/tests/uc091_group_quote_acceptance_pure.php@b3249923cf15ca8bb72a4e7cc78feea1cea7f2f8`: **21/21 PASS** amb PHP 8.4.24, intents manipulats/caducats, sessió/REQUEST_KEY diferents i tarifa/participants/imports canviats. Lint dels dos PHP PASS i SHA verificats.

**Contracte de caller encara per connectar a #1287:** només la pantalla de confirmació comercial autoritzada, amb preu i número de participants mostrats explícitament, pot emetre aquest token després de POST amb sessió/CSRF vàlids; el backend ha de verificar-lo contra l'oferta original de servidor abans de reservar/emetre la quota. L'emissió criptogràfica d'un token **no certifica per si sola que el client ha vist, confirmat o rebut un document**, ni substitueix el consentiment/receptor fiscal del checkout UC-112. Un `stageAccepted` invocat sense prova de confirmació no es considera un circuit complet.

### Punt precís del front #1099/#976 (no efectuat aquí)

A `RedsysGroupPaymentIntentService::create` del head #1099, `legacySnapshots->loadByIdpag` s'invoca abans de `legacyPayloads->build` i del primer staging (aprox. línies 48 i 63 del blob `63c4040462d974f31ec5a538e4873c71319c8d15`). L'owner ha de:

1. Obrir una lectura WEB autenticada i consistent dels snapshots i participants; no confiar en POST/PAY. `Uc091FrozenGroupQuoteReader` recupera la quota original i la verifica amb `requestedAmount`, `paidBefore` SIF i `eventSourceId`. Si encara no es disposa de `paidBefore` SIF sota lock, reorganitzar el pas per obtenir-lo abans de concloure el guard; **no** usar un saldo WEB sense reconciliació com a prova final.
2. Fer que el builder fiscal usi imports comercials originals del snapshot per cada `ID_INSC` i distingir-los de les quantitats atribuïdes a la fracció.
3. Bloquejar primer `DS_ORDER` si no hi ha oferta aceptada, membres/curs/receptor fiscal coherents, saldo SIF validat i preflight necessari. La recuperació de WEB/locks no és transaccional amb SIF per art de màgia: demostrar els límits de cursa, crash/replay i connexions WEB/SIF amb MySQL real.
4. Preservar DEC-UC088 (un receptor fiscal per cada pagament), la distinció entre `IDPAG` compartit i `UUID_PAYMENT` separat, el contracte de fraccions `IDPAG:n|PAID_BEFORE:centims`, les rectificatives i les notificacions existents. No substituir el runtime de la PR integradora ni restaurar el callback legacy.

**Evidència completa d'aquesta represa** a `documentacio/05-proves-i-evidencies/UC-091/2026-10-24-sif-reader-and-quote-acceptance-native.json`: **74/74 comprovacions PHP PASS**, en què 53 són SIF i 21 HMAC. Això **no reexecuta** els nous tests del journal WEB/bridge/Performance Schema de la represa anterior i **no és E2E**.

**Encara bloquejat:** fitxers propietaris #1287/#1099/#976, DDL WEB pendent d'autorització i aplicació, secret HMAC real, prova de conformitat de formulari, transport WEB→PAY autenticat, read consistency MySQL amb dues connexions, Redsys TEST, factura/PDF/AEAT i desplegament. **UC-091 NO COMPLETA.** No merge/FTP/DDL/flags.

### Actualització de l'adaptador de custòdia: acceptació obligatòria (24/10/2026)

Per evitar que la classe de stage comercial es pugui cridar només perquè un servidor ha calculat un preu, `web/inc/Uc091GroupTierEnrollmentBridge::stageAccepted` **requereix ara explícitament** `acceptanceToken`, `authenticatedSessionId`, `hmacSecret` privat WEB i `now`. Invoca `Uc091GroupQuoteAcceptance::verify` **abans de cap SELECT/INSERT de la seva crida**. Si falta token, és d'una sessió o `REQUEST_KEY` diferent, està caducat o no correspon a l'oferta original, falla tancat. Continua requerint una oferta autèntica generada per servidor, bloquejos i transacció WEB activa; el token no substitueix el consentiment fiscal UC-112.

Els cinc usos sintètics de Bridge a `web/tests/uc091_group_quote_journal_fake_mysqli_no_db.php` s'han adaptat a la signatura obligatòria i s'ha afegit una prova de token invàlid abans d'INSERT. **Aquesta nova revisió del runner PHP no s'ha reexecutat nativament**; els 21/21 PASS de l'eina HMAC pura sí que han estat executats i publicats amb blob Git verificat. #1287 continua sent propietària del POST/UI que mostra el preu i només hauria d'emetre el token en una acció de confirmació explícita, amb CSRF, sessió i verificació d'identitat.

La custòdia actual desa la quota congelada i el seu hash, però **no desa per separat el hash del token d'acceptació ni una evidència d'interacció UI identificable**. Aquest punt requereix completar el contracte d'auditoria de la pantalla UC-118; no declarar provada una acceptació només per l'existència del hash comercial o d'un token verificat temporalment.

### Revisió del lector SIF · Performance Schema i 76 tests PHP (24/10)

**SUPERADA PER aquesta correcció** la fotografia anterior de 17 casos del lector PDO (ara **19/19 PASS**) i el total de 74 proves pures (ara **76/76 PASS**, 0 fallades) sobre blobs Git exactes.

`Uc091FrozenGroupQuoteReader.php@7551c16213c8d2fdfcbed526c77f13741fe635de` no es conforma amb `PDO::inTransaction()`: exigeix una fila real `STATE=ACTIVE`/`ISOLATION_LEVEL=REPEATABLE READ` a `performance_schema.events_transactions_current` sota `PS_CURRENT_THREAD_ID()` **abans** de consultar la custòdia WEB. Sense instrumentació, amb isolation `READ COMMITTED` o sense transacció, rebutja sense alterar les dades. El runner `run-uc091-frozen-group-quote-reader-pdo-pure.php@fb010a5ee7cab7aeeeeb0ab89d68e30109bf39ad` incorpora els dos casos nous, **19/19 PASS** al PHP CLI 8.4.24.

També reexecutades les 28 proves SIF de quota congelada, les 8 WEB–SIF i les 21 HMAC de confirmació: **76/76 PASS**. El bridge WEB amb HMAC obligatori `@2538e4c7a2993265b94caef2a9375d3ce517d9a3` supera addicionalment 5 proves locals de frontera amb reader/journal substituïts per stubs; **no** són E2E ni una prova de persistència MySQL. Evidència del lot actual: `documentacio/05-proves-i-evidencies/UC-091/2026-10-24-sif-web-reader-active-rr-php84.json`.

**Encara NO EXECUTAT:** Performance Schema en el MySQL físic, proves de sessions concurrents/reintents, schema WEB `uc091_group_quote_snapshot`, formulari POST+CSRF real, PAY/SIF consumer, Redsys, AEAT/PDF, SMTP i deploy. Falta l'event d'acceptació UI persistit de forma independent i l'enllaç dels passos exactes als fronts propietaris. Les classes SIF i WEB de la PR són compatibles en proves offline, però no fan cap cobrament real ni certifiquen tancament de la UC.

## Conciliació UC-091/UC-118 — imports reals i trams oberts (24/10/2026)

Nova comprovació de codi i proves de contracte, **en PR #1291, no a main**:

- **Tram històric obert:** el front UC-118 #1287 interpreta `NUM_ALUMN_MAX=0` i `NULL` com a màxim obert. UC-091 ho rebutjava per error. **SUPERADA PER** `Uc091GroupTierQuotePolicy@817738ac5fb1d2339c91cbf1d6b9ab7c08519534`: `0`, `'0'`, `NULL` i cadena buida passen a màxim `null`. Manté `count(effective tiers)=1` i denega solapaments `0/NULL`. `web/tests/uc091_legacy_open_tier_pure.php@7c1597c4c6f4e9af4e51447dc1d3473bcbf9c15d`, **13/13 PASS** PHP 8.4.24, amb blob contrastat.
- **Edició publicada:** `Uc091GroupTierQuoteReader@24b23dd0d29efa426978e74d97a84d6f5653d37d` afegeix `c.PUBLIC=1` a la cerca única de curs/edició, igual que `Uc118GroupCurrentPriceGuard@903a6f24322f86d4cbd3d622a788689a67c9cf93`. No validar quotes de cursos no publicats.
- **Manca econòmica detectada i corregida en el writer:** `Uc091GroupTierQuoteJournal@63f14caaf32dd5265e992a84204671dc4c2bb9c2` ara llegeix sota `FOR UPDATE` **totes** les files `inscripcions` amb aquell `IDPAG`, no només les `G` visibles. Exigeix `TIPUS_INSC='G'`, estat admès, edició, identificadors exactes i que l'`A_PAGAR` **real** de cada inscripció coincideixi, cèntim a cèntim, amb el `participant.TOTAL` de l'oferta acceptada, o falla abans de registrar el snapshot. No inferir que una comparació d'IDs garanteix la facturació correcta.
- **Manca econòmica corregida en el lector SIF:** `Uc091FrozenGroupQuoteReader@506d1934bb375d97b3505b56b1f98ee6a7e990a8` deixa de comparar imports copiats de la mateixa quote (autovalidació circular). Fa `LEFT JOIN` curs per no ocultar edicions absents, llegeix **totes** les files del mateix `IDPAG`, exigeix tipus `G` i estats admesos, compara l'`A_PAGAR` **real** amb la quote i injecta aquest import llegit al validador pur SIF. Denega una fila sobrant o no-G, tipus desconegut, cèntims alterats i curs sense `ID_PREU`.
- **Evidència nativa del nou lot:** `sif/tests/run-uc091-frozen-group-quote-reader-pdo-pure.php@281876c5ee7c3909415394d7316946ee00c90190` **26/26 PASS**, amb set casos negatius nous del preu/estat/membre. Reexecutats també 28/28 SIF domini, 8/8 interoperabilitat, 21/21 HMAC i 13/13 màxim obert = **96/96 PHP PASS**, 0 fallades. Versions exactes locals comprovades amb `git hash-object`, sense MySQL real. Fitxer d'evidència `documentacio/05-proves-i-evidencies/UC-091/2026-10-24-commercial-enrollment-amount-guard-php84.json`.
- **NO ACREDITAT com a executat:** el journal WEB d'aquest canvi complet contra mysqlnd real, transaccions de múltiples connexions, Performance Schema real, versions de tarifa, `A_PAGAR` segons tipus físic de columna, acceptació UI, front UC-118 #1287 connectat, SIF intent #1099/#976 connectat, TPV/Redsys, factura/PDF/AEAT o DDL desplegada. **UC-091 segueix NO-GO end-to-end.**

**Canvis no duplicats:** `web/DescompteGrup.php` i `web/inc/Uc118GroupCurrentPriceGuard.php` segueixen propietat de #1287; les classes de Redsys/LegacySnapshot i manifests segueixen #1099/#976. Els fitxers nous d'aquesta PR queden independents i no s'han fusionat.

## Segell de composició de GRUP i concordança amb REQUEST_KEY (24/10/2026)

**Nou defecte de seguretat funcional corregit a PR #1291 (no main):** el token comercial HMAC anterior vinculava `REQUEST_KEY`, sessió i tarifa/recompte, però permetia canviar **qui** formava el GRUP sense alterar aquests valors. `DescompteGrup::enviarDades` ja calcula `$groupPayloadHash` amb les dades del contacte, els alumnes, el curs/edició, el preu i la petició; el journal `group_enrollment_attempts.PAYLOAD_SHA256` el custodia dins la transacció.

**Contracte de seguretat ara obligatori en el camí real de stage:**

1. El front UC-118 emet el token HMAC quan s'ha confirmat expressament el grup **incloent `group_payload_sha256`** en l'oferta de servidor i el `REQUEST_KEY` d'alta; el token no transporta dades personals en clar. Quan canvien alumnes/dades d'alta, cal **nova confirmació**. No es pot reutilitzar una oferta de 3 persones per 3 identitats diferents.
2. `Uc091GroupQuoteAcceptance@bc56d8d89790ded31248f299a6d7468effbc789c` inclou l'empremta de composició en la signatura de l'oferta quan hi és; `Uc091GroupTierEnrollmentBridge@7b6ff06ae62028b6f58995daf6380f84443be3dc` **rebutja** qualsevol alta sense aquest camp, l'HMAC vàlid, la sessió i el `REQUEST_KEY`. `Uc091GroupTierQuoteSeal@537809702d1881ae692c112f253ec2ec086774c7` inclou el hash del grup a `snapshot_sha256`, però el desacobla del rellotge i del recàlcul de tarifes quan revalida.
3. `Uc091GroupTierQuoteJournal@c53f90ecdd3457cdfb576505cd835b3131bd9ac6` llegeix sota bloqueig el **`PAYLOAD_SHA256` real** de `group_enrollment_attempts` juntament amb `IDPAG`. Només custodia la quota si coincideix amb el hash signat, amb els `ID_INSC` inserits i amb els imports `A_PAGAR` reals. No habilitar cap bypass sense aquesta prova.
4. `Uc091FrozenGroupQuoteReader@64688dfd90854c7072bd250f86708481d9bd952c` verifica de nou `q.group_payload_sha256=a.PAYLOAD_SHA256` sobre el JSON custodiat, el registre d'alta i les files reals WEB. `Uc091FrozenGroupQuoteContract@83aa9b005e7b47d638a4cd88f86620d10d3d8c42` rebutja per defecte quotes sense aquest camp, sense interpretar-lo com a signatura fiscal o acreditació del pagador.
5. La política comercial vigent de UC-118 proposa recàlcul quan canvia el grup però **l'aplica només després de confirmació**. Ni el hash ni aquest nou contracte implementen revisió 2, rectificatives, canvi de receptor fiscal o reemissió bancària; aquests efectes romanen a les UC propietàries.

**Proves natives PHP 8.4.24 reexecutades sobre blobs SHA exactes:** 24/24 HMAC, 28/28 lector SIF amb PDO simulat, 28/28 contracte comercial SIF, 8/8 interoperabilitat WEB–SIF i 13/13 trams oberts = **101 PASS, 0 FAIL**. Evidència `documentacio/05-proves-i-evidencies/UC-091/2026-10-24-enrollment-payload-bound-php84.json`. El runner WEB `uc091_group_quote_journal_fake_mysqli_no_db.php@2f864abd7864b76e074942adec30b5d6ea85a2e6` s'ha actualitzat a aquest contracte, però **NO s'ha executat encara en conjunt** contra la classe completa del journal; MySQL real tampoc. No confondre proves pures amb execució real d'una alta/checkout.

**No implementat en el codi propietari:** emissió HTML/HTTP real del token amb la informació mostrada i confirmada (UC-118/#1287); crida transaccional amb `groupPayloadHash` real i captura d'acceptació auditada; consum de snapshot WEB per part del servei Redsys (UC-016/#1099/#976), saldo sota locks i gestió de cobertura. La PR #1291 continua **DRAFT / NO-GO** i no s'han fet merge, DDL, FTP, flag, Redsys ni desplegament.

## Verificació nativa del journal i del bridge complets — 24/10/2026

**Nova evidència publicable en #1291 (sense fusionar):** `web/tests/uc091_group_quote_journal_native_no_db.php@aa5ba3c977a16eb5a81cbf96c00acd619d9cabf7` executat en PHP 8.4.24 amb `php -n`, **41/41 PASS / 0 FAIL**, sobre **les classes WEB reals i SHA exactes**:

- `Uc091GroupTierQuoteReader@24b23dd0d29efa426978e74d97a84d6f5653d37d` (SQL sintètic amb `c.PUBLIC=1`, un `ID_PREU`, trams únics/vigents, `FOR SHARE` i transacció `ACTIVE/REPEATABLE READ`).
- `Uc091GroupTierQuotePolicy@817738ac5fb1d2339c91cbf1d6b9ab7c08519534` i `Uc091GroupTierQuoteSeal@537809702d1881ae692c112f253ec2ec086774c7`.
- `Uc091GroupQuoteAcceptance@ca6dd7c400c783432027dc5d7980284a22857feb`: signar comercialment sense `group_payload_sha256` és **impossible fins i tot durant l'emissió**, no només durant el registre.
- `Uc091GroupTierEnrollmentBridge@48ad92dd747624fe1fe23bdbbc6799bb97d2342e` i `Uc091GroupTierQuoteJournal@847f7782af66ae0dd1180eeb05078560e3652fcf`: **HMAC comercial obligatori dues vegades**, al bridge **i al propi writer** abans de fer cap SQL, amb sessió/`REQUEST_KEY`/preu/identitat de membres.
- El writer fa comprovació de `PAYLOAD_SHA256` de l'alta i de tots els imports `A_PAGAR` reals per `ID_INSC`, impedeix doble INSERT en replay idèntic i denega operacions/evidències contradictòries. Els tests negatius cobreixen direct-call sense token, sessió canviada, tarifa no publicada, tram duplicat, participants afegits/substituïts, import alterat, `READ COMMITTED`/P_S absent, falta de taula i error d'INSERT. Només retorna `STAGED_UNCOMMITTED`, no proclama que s'hagi fet un COMMIT bancari o fiscal.

**Execució total de 6 runners actuals:** 26 HMAC + 41 journal/bridge/lector WEB + 28 contracte SIF + 28 lector SIF PDO sintètic + 8 interoperabilitat WEB–SIF + 13 trams oberts = **144/144 PASS, 0 FAIL**, PHP 8.4.24. **14 fitxers PHP** verificats amb `php -l` (14 PASS) i `git hash-object` byte-idèntic als blobs publicats. Evidència JSON `documentacio/05-proves-i-evidencies/UC-091/2026-10-24-native-144-case-journal-web-sif.json`. El runner històric `uc091_group_quote_journal_fake_mysqli_no_db.php` també s'ha adaptat a HMAC obligatori, però no se li atribueixen PASS sense reexecutar-lo.

**IMPORTANT — encara NO és una implementació end-to-end:** `mysqli`/PDO són dobles de prova; no hi ha MySQL8 real, permisos/Performance Schema ni locking phantom provats. #1287 ha identificat una possible manca d'índex `descomptes_grup(ID_PREU,...)` que condiciona els locks `FOR UPDATE/FOR SHARE`: confirmar el pla real i el protocol d'escriptors administratius abans d'habilitar el checkout, no deduir seguretat de `FOR SHARE` aïllat. El DDL `uc091_group_quote_snapshot` no s'ha aplicat. Falten la pantalla POST explícita que produeix l'oferta/consentiment i recull **tots** els `ID_INSC` dins del COMMIT WEB (#1287), així com el consumer SIF d'oferta autenticada i saldo fiscal bloquejat **abans de `DS_ORDER`** (#1099/#976). No s'ha fet merge, FTP, flags ni deploy.

**Estat:** consolidació UC-091 en codi i proves natives sense DB: **PREPARAT EN BRANCA**. La funcionalitat real de compra GRUP amb tractament de trams i pagament: **PENDENT INTEGRACIÓ / NO-GO**.

## Continuació 24/10 · evidència durable de la primera acceptació comercial

**Canvi de contracte preparat en branca #1291, DDL NO APLICADA / NO-GO E2E.**

- Migració ja preparada `web/database/migrations/2026_10_24_uc091_group_quote_snapshot.sql@58bdda577adcd15eb0e14dda42580e772a510743`: afegeix `ACCEPTANCE_TOKEN_SHA256 CHAR(64) NOT NULL` i `ACCEPTANCE_VERIFIED_AT DATETIME(6)`. Només és el **hash del primer token HMAC verificat** per l'escriptor WEB i el temps de verificació de registre; **NO** es guarda el token, la sessió en clar, la clau HMAC ni la PII. **No constitueix una prova autònoma de consentiment real**: l'esdeveniment explícit d'interacció UI/actor/CSRF continua pendent al front UC-118/#1287.
- `Uc091GroupTierQuoteJournal.php@7624e94c0fe8944ed9b0a3587036696c920b7900` només escriu aquest SHA a la **primera** inserció de rev1; un replay idempotent amb un token HMAC nou vàlid conserva l'evidència anterior, mai actualitza la fila. Repeticions contradictòries bloquejades. Resultat sempre `STAGED_UNCOMMITTED`/`REUSED_UNCOMMITTED`, no prova que s'hagi fet COMMIT.
- `Uc091FrozenGroupQuoteReader.php@5dd3235ef46d16a478ddef177f50c54c2855117e` recupera `q.ACCEPTANCE_TOKEN_SHA256`, en valida el format i exposa **només** la referència de hash, com a metadada d'auditoria `acceptance_token_sha256` al resultat. No necessita ni importa la clau secreta WEB; la font de confiança és la connexió WEB autoritzada i la custòdia de la BD. No infereix consentiment fiscal a partir del digest.
- Nova proposta d'índex `web/database/migrations/2026_10_24_uc091_group_tier_lookup_index.sql@5c374f17ae68dc37f850e5ac72ede901d8cada77`, **NO APLICADA**, per `descomptes_grup(ID_PREU,NUM_ALUMN_MIN,NUM_ALUMN_MAX,DATAI,DATAF)`. S'ha d'inspeccionar amb `information_schema.STATISTICS`, evitar índex duplicat i provar `EXPLAIN` de les consultes exactes, més dues sessions concurrentes i escriptors de tarifes reals; un índex o `FOR SHARE` aïllats no garanteixen absència de phantom o deadlock.
- Diagnòstic de només lectura `UC091_GROUP_TIER_READ_ONLY.sql@43bb91b0f3e468cb795427b7e34f9a5934a3daa8` ara mostra les dues columnes d'acceptació i els índexs amb `ID_PREU` al davant, sense aplicar DDL ni tocar preus.

**Proves natives executades en fitxers idèntics al SHA GitHub (PHP 8.4.24):** 26 HMAC + 42 journal/bridge/lector WEB real (mysqli sintètic) + 13 trams + 28 contracte SIF + 31 lector SIF PDO sintètic + 8 interop WEB–SIF = **148/148 PASS, 0 FAIL**; comprovació `php -l` de les fonts/runners actuals PASS. Prova nova específica: primer token verificat queda referenciat de manera immutable, i un segon token vàlid de la mateixa oferta **no el sobreescriu**. Proves SIF noves: sense referència d'acceptació o amb valor malformat la lectura falla tancat. Evidència `documentacio/05-proves-i-evidencies/UC-091/2026-10-24-native-148-and-acceptance-digest.json`.

**Bloqueig real per donar per implementada UC-091:** encara falta integrar la confirmació UI a #1287 (amb `groupPayloadHash` real, actor i CSRF, primer POST explícit, `group_enrollment_attempts` i l'únic COMMIT WEB), aplicar DDL en entorn autoritzat, passar el consumidor de quote a #1099/#976 amb saldo/factura coberta bloquejada al SIF abans `DS_ORDER`, i provar-ho en MySQL/Redsys/AEAT real. El contracte continua `DRAFT/NO-GO`; no s'ha fet merge, FTP, DDL, flags ni deploy.

## Represa 24/10 vespre — pont concret cap al constructor fiscal UC-016

**Continuació executable només EN BRANCA PR #1291 / sense tocar el servei compartit #1099/#976.** A `main@175bb506144a2b13223f310a83e5a79e8eb4536f` aquestes classes encara no són codi productiu. La propietat del recorregut Redsys, factura/cobertura i DS_ORDER es manté a #1099/#976.

### Implementat i provat

- **`sif/src/Service/Uc091FrozenGroupSnapshotEnricher.php@5a29662f4796f0c1ce4ebeb585c7cea0bbb076ca`**: `enrich(legacySnapshot, trustedWebQuoteRead, IDPAG, requestedAmount, sifLockedPaidBefore, eventSourceId)`. A partir de la quota obtinguda **exclusivament del lector WEB autoritzat**, compara el `IDPAG` i TOTS els `ID_INSC`, `A_PAGAR`, curs/edició/estat/tipus reals del snapshot legacy; no permet `TOTAL`/base/descompte o alias preexistents contradictoris. Incorpora `IMPORT_BASE`, `DESC_IMPORT`, `TOTAL`, `course.ID_PREU` **congelats** per línia i `pricing` al snapshot resultant, preservant `payment.amount` (el cobrament de la fracció) i el responsable. Verifica de nou tota la composició contra el **`Uc091FrozenGroupQuoteContract` real** i exigeix que coincidi amb les proves del reader `scope`. No fa SQL, crea DS_ORDER, factura ni efectes secundaris.
- **`sif/src/Service/Uc091GroupCommercialPreflight.php@ac76ea57f68e1ec55278d1b4722a78bf7091b0eb`**: interfície única del front integrador: `prepare(PDO $authorizedWebDb, array $authoritativeLegacySnapshot, int $idpag, string $requestedAmount, string $sifLockedPaidBefore): array`. Calcula `sourceId = IDPAG:n|PAID_BEFORE:centims` a partir del saldo fiscal ja determinat pel caller, requereix transacció WEB, consulta internament amb `Uc091FrozenGroupQuoteReader` i enriqueix el snapshot amb la classe anterior. **No rep cap JSON de quotes del POST**. És responsabilitat ineludible de #1099/#976 aportar el saldo bloquejat del SIF, la connexió WEB autenticada, el receptor fiscal confirmat i mantenir totes les proteccions del flux bancari.
- **Prova nativa real PHP 8.4.24:** `sif/tests/run-uc091-snapshot-enricher-pure.php@295b3e745634fb0057ba1b15550bf7b8e7d1405e`, **37/37 PASS**, sobre l'adaptador publicat **i el `Uc091FrozenGroupQuoteContract@83aa9b005e7b47d638a4cd88f86620d10d3d8c42` REAL** (no doble). Inclou imports contradictoris, alias, IDs, identitats/edició, impost explícit i conservació de fraccions.
- **Prova nativa del preflight complet amb DB sintètica:** `sif/tests/run-uc091-commercial-preflight-fake-pdo.php@b912d74c2b209372e79a282cfac37833f18c1f57`, **19/19 PASS** fent servir les classes reals `Uc091FrozenGroupQuoteReader@5dd3235ef46d16a478ddef177f50c54c2855117e` + contracte + enricher + preflight. Comprova quote absent/manipulada, conflictes de membres/precisió, `READ COMMITTED`, instrumentació P_S absent, saldo SIF verificat rebut del caller i rebuig de fracció superior al pendent.
- **Nova prova de constructor fiscal PREPARADA però NO EXECUTADA:** `sif/tests/run-uc091-enricher-to-payload-pure.php@bee0fc90c02818f223f74cbe2bc4b19ce6aa91c1`, que usa l'autèntic `LegacyGroupInvoicePayloadBuilder` de #1099 i comprova exemple **brut 360 €, descompte 60 €, net 300 €, petició bancària 75 €**, tres línies d'inscripció i relacions. Feta revisió de sintaxi amb `php -l`, però **no es declara PASS** sense executar totes les dependències autèntiques del builder.
- **Evidència:** `documentacio/05-proves-i-evidencies/UC-091/2026-10-24-authoritative-legacy-fiscal-handoff-php84.json`. **56/56 PASS reals en els dos runners executats**, 4 lints PASS i SHA dels fitxers iguals als blobs de GitHub. No sumar-los com E2E ni reutilitzar PASS històrics com si fossin la nova release.

### Punt d'integració que ha d'executar el propietari del GRUP

Al `RedsysGroupPaymentIntentService::create` del tall #1099, el codi actual executa `LegacyGroupSnapshotRepository::loadByIdpag` i després `LegacyGroupInvoicePayloadBuilder::build` sense incloure `pricing/IMPORT_BASE/DESC_IMPORT` de l'oferta UC-091. L'integrador ha de **situar el nou preflight abans del constructor fiscal i de qualsevol staging/intent**. Això requereix reorganitzar la lectura de `paidBefore` per partir de cobertura fiscal **ja bloquejada** pel SIF, no del JSON WEB o d'un `PAGAMENT` legacy no reconciliat; llavors:

```php
// Esquema conceptual; NO és un callsite actiu ni prova de cobertura fiscal.
$verifiedLegacySnapshot = Uc091GroupCommercialPreflight::prepare(
    $authenticatedWebPdoWithReadTransaction, $legacySnapshot,
    $idpag, $requestedAmount, $sifLockedPaidBefore
);
$invoicePayload = $legacyPayloads->build($verifiedLegacySnapshot);
```

S'ha de preservar la validació fiscal del pagador/receptor **per pagament** de DEC-UC088, el `DS_ORDER` únic, els guards de notificació bancària, l'operació i factura ja coberta, les fraccions i el rollback/recuperació dels dos dominis WEB i SIF. **No és acceptable desactivar aquests guards per aconseguir que passi el nou runner.**

**Estat:** pont pre-escenificació comercial codificat i provat amb fixtures, però **encara no està cridat per l'API real** i la migració WEB tampoc no està aplicada. No MySQL8 real, no bloqueig/transacció de dues BD real, no Redsys/AEAT, FTP, flags, merge ni deploy. **UC-091 no és una implementació end-to-end ni està certificada per a producció.**

## Represa 24/10 — control final de factura i compatibilitat amb UC-118

**TALL DE FONT REAL:** el guard UC-118 del head `#1287@af7bb320d1bb12b7b8141548d959ca03405573b5`, `web/inc/Uc118GroupCurrentPriceGuard.php@a4b04bd509b21babce9b27dbd5b748ac2b472c16`, exigeix `c.PUBLIC=1 AND ESTAT NOT IN ('0','T')`. El lector UC-091 abans només comprovava PUBLIC i podia validar la tarifa d'un curs cancel·lat/tancat. `web/inc/Uc091GroupTierQuoteReader.php` ja està corregit **EN BRANCA**, afegint el mateix filtre; el runner `uc091_group_quote_journal_native_no_db.php` exigeix que l'SQL preparat inclogui les dues condicions. No equival a prova HTTP/SQL de les dades reals.

**Nova barrera fiscal després del constructor (no connectada al runtime UC-016):**
- `sif/src/Service/Uc091GroupInvoicePayloadVerifier.php@aef62a02ca01a5274624077101c750d6f13c3200` rep el snapshot ja enriquit i el **payload que hagi generat** `LegacyGroupInvoicePayloadBuilder::build`. Compara cada `INSCRIPCIO`, identificador, `IDPAG`, `TIPUS_INSC`, `INSC CURS`, `A_PAGAR` físic, import base, descompte, net, preu unitari i base imposable; calcula la suma del grup i refusa totals fiscals divergents.
- També comprova `snapshot.payment.idpag`, import del pagament actual i `IDPAG:n|PAID_BEFORE:cèntims`, i denega fraccions que excedeixin el descobert. **No** pren el `paidBefore` de la WEB o de l'usuari, no genera cap CHARGE, ordre bancària, emissió, ni canvia una factura.
- Integració prevista a **#1099/#976**, després d'obtenir `sifLockedPaidBefore` fiscalment acreditat i després del constructor, però **ABANS** de `GroupInvoiceCommercialStager::stageAndEnrich` i `DS_ORDER`: `Uc091GroupInvoicePayloadVerifier::assertMatches($verifiedSnapshot, $invoicePayload)`. Només l'owner fiscal decideix ordre/locks/gestió 409 i assegura que no es duplica una factura ni un pagament.
- Proves **REALS** del guard nou, executades en PHP 8.4.24 amb fitxer idèntic al blob GitHub: `sif/tests/run-uc091-built-payload-guard-pure.php@df662b9e7075fd051689de56804fe61e154001c6`, **41/41 PASS, 0 FAIL**, `php -l` PASS. Els casos inclouen obligació 300 € (brut 360, descompte 60) i un cobrament de 75 €, fracció final, identitats/estats/preus contradictoris i imports amb subcèntims. Evidència `documentacio/05-proves-i-evidencies/UC-091/2026-10-24-post-builder-41-native-cases.json`.
- Aquest runner construeix un **payload fiscal sintètic**. **NO S'HA EXECUTAT** el runner independent `sif/tests/run-uc091-enricher-to-payload-pure.php` contra l'autèntic `LegacyGroupInvoicePayloadBuilder` de #1099, perquè aquest entorn local no conté les dependències de producció completes. No marcar F1 real, MySQL, Redsys, AEAT, consentiment HTTP ni cobertura fiscal com a provats.

**Estat:** codi independent UC-091 i proves pures actualitzats en PR DRAFT; els callsites UC-118 i UC-016 i les proves amb bases/entorn segueixen pendents. No merge, DDL aplicada, FTP, flags ni desplegament.

## Continuació 24/10 · API única de preflight i comprovació final SIF

La classe `Uc091GroupCommercialPreflight.php@e872bfdca4c9d3ddc7c7ae6f0816939990b9f589` conté ara **`prepareAndBuild`**, un únic punt de crida futur per al propietari UC-016. Pren `PDO` autoritzat WEB amb transacció, snapshot legacy autoritatiu, `IDPAG`, import sol·licitat, `sifLockedPaidBefore` (cobertura SIF llegida sota lock pel caller) i un *callback del builder fiscal existent*, que ha de ser sense efectes. Fa, per ordre:

1. `prepare(...)`: consultar quota WEB rev1, `group_enrollment_attempts`, `PAYLOAD_SHA256`, audit de primer HMAC, membres/edició/tarifa i `A_PAGAR` amb l'aïllament exigit; enriquir snapshot amb `IMPORT_BASE`, `DESC_IMPORT`, `TOTAL`, `ID_PREU` acceptats.
2. `$buildInvoicePayload($verifiedSnapshot)`: delegar al **constructor fiscal UC-016 existent**; no reimplementar ni alliberar saldo, ni escriure documents fiscals.
3. `Uc091GroupInvoicePayloadVerifier::assertMatches`: revalidar **DESPRÉS** del builder tots els IDs, tipus/estat GRUP, imports/unitats/descomptes, línies `INSCRIPCIO`, totals i import fraccionat `IDPAG:n|PAID_BEFORE:cents`. Si qualsevol dada es contradiu, **no retorna el payload**.

### Contracte exacte perquè #1099/#976 faci la crida

```php
// Esquema d'integració UC-016; aquest callsite NO existeix encara.
$verified = Uc091GroupCommercialPreflight::prepareAndBuild(
    $authenticatedWebPdoAlreadyInReadTransaction,
    $legacySnapshot,
    $idpag,
    $requestedAmount,
    $sifPaidBeforeFromLockedCoverage,
    fn (array $snapshot): array => $this->legacyPayloads->build($snapshot)
);
$snapshot = $verified['snapshot'];
$invoicePayload = $verified['invoice_payload'];
// Només ara, amb validacions fiscals/receptor/cobertura propietàries satisfetes,
// escenificar el comercial i crear l'intent sota els locks SIF.
```

No és segur cridar aquesta API si el builder té efectes, si la connexió WEB no és de confiança, si el pagament ja ha estat comunicat al banc, o si `paidBefore` prové només del POST o d'un estat legacy sense reconciliació. L'orquestració de transaccions WEB/SIF i els reintents **no són atòmics entre dues bases**, i continuen sent propietat de #1099/#976.

**Proves executades:** `sif/tests/run-uc091-commercial-preflight-fake-pdo.php@44d265b9af7f68ad0208831894f09c8a8ae5bfae` amb classes reals UC-091, PDO sintètic i callable builder sintètic: **24/24 PASS**. `sif/tests/run-uc091-built-payload-guard-pure.php@df662b9e7075fd051689de56804fe61e154001c6`: **41/41 PASS**, incloses matrícules no-G, `A_PAGAR` divergents, import de fracció excessiu i línies/trams inconsistents. Ambdós PHP 8.4.24, `php -l` PASS i quatre blobs Git byte-idèntics. [Evidència](../../05-proves-i-evidencies/UC-091/2026-10-24-final-builder-seam-65-native.json).

**No executat:** runner existent contra `LegacyGroupInvoicePayloadBuilder` real per dependències incompletes al checkout local; dues BD MySQL reals, fiscal staging, Redsys, cobrament, PDF/QR i AEAT. Això és un artefacte en PR DRAFT, no un circuit de pagament real; sense merge, DDL aplicada, FTP ni flags.

## 24/10 · Verificació d'oferta realment presentada en una petició anterior

**Defecte funcional identificat en l'encaix UC-091 ↔ UC-118:** a `#1287@bcaf20ceb287fbf81f3faae7a4ee8119aed73849`, `DescompteGrup::enviarDades` calcula `groupPayloadHash` al POST final amb `dadesContacte, dadesGrup, CURS, ANY, MES, datesRealitzacio, unitPrice, tipusInsc, comentaris, mailing, uc118_quoted_price_id`. El resum que mostra la tarifa arriba abans. No es pot afirmar que l'HMAC lliurat i comprovat dins **el mateix POST** provi que s'hagi mostrat/acceptat una oferta invariable. Tampoc es pot inventar el `groupPayloadHash` final al GET si els últims camps encara no són coneguts.

**Nou component pur publicat:** `web/inc/Uc091GroupQuotePresentationGate.php@d49cc36406349eba3a7c43aa464029afed587210`. `present($_SESSION, serverQuote, REQUEST_KEY, sessionId, privateHmacSecret, now)` només admet el **GET del resum**, emet HMAC server-side i desa únicament els hash de token, sessió i `group_payload_sha256` amb hora de presentació. `verifySubmitted($_SESSION, clientToken, currentServerQuote, REQUEST_KEY, sessionId, privateSecret, now)` només admet un POST posterior i exigeix el mateix token, sessió, REQUEST_KEY, identitat exacta de grup/edició/preu, temps de presentació anterior i TTL 900 s. `invalidate($_SESSION)` elimina la prova quan canvia el grup. No guarda bearer, clau ni sessió en clar. El contracte base d'HMAC s'ha aclarit perquè un token aïllat **no és consentiment acreditat**.

**Execució nativa local sobre blobs idèntics a GitHub:** `web/tests/uc091_group_quote_presentation_gate_pure.php@43de3620300d4f7ec7b7032faf8d8ac5ef0d7414` → **21/21 PASS PHP 8.4.24**, incloent GET→POST, caducitat, nou token no presentat, canvi de composició amb mateix tram, preu modificat, sessió diferent, mètode HTTP incorrecte i invalidació. Les dependències reals `Uc091GroupQuoteAcceptance.php@0861d06cd3c6b2bc2ed286b4a61c5cddc3551d06` i el gate s'han comprovat amb `git hash-object`. **No s'ha executat HTTP de navegador ni un POST de producció**.

**Frontera d'integració pendent per #1287:** el GET ha de preparar l'oferta i una empremta de composició *estable* dels camps ja coneguts, **sense mentir** que és el `PAYLOAD_SHA256` final si `comentaris/mailing` encara no estan congelats. S'ha de decidir el moment de fixar-los o introduir una empremta comercial separada calculada amb les mateixes dades en el GET i en el POST; el journal de l'alta continuarà verificant el `PAYLOAD_SHA256` definitiu. Una acció POST autenticada amb CSRF ha de ser l'acceptació real de l'oferta mostrada. No generar un nou HMAC sobre la marxa al POST i considerar-lo la prova d'aquella presentació. No activar l'ús del component sense aquest encaix. `Uc091GroupTierEnrollmentBridge` i `Uc091GroupTierQuoteJournal` encara validen HMAC però **no invoquen automàticament aquest nou gate**: per tant, el checkout segueix **NO-GO** fins que el front propietari connecti i validi ambdós passos.

**No hi ha merge, DDL aplicada, flags, FTP, Redsys, AEAT ni desplegament.** La UC-091 continua amb contractes pures verificats, però sense un recorregut real d'acceptació i emissió.

### Correcció de la revalidació posterior: rellotge GET vs POST (24/10)

`Uc091GroupQuotePresentationGate.php@309314b1678b0af4fd636185a1c278d94d31697e` ara reté també **l'hora original `quoted_at` presentada** dins la sessió del servidor. El POST pot llegir preus novament amb l'hora actual, però el verificador reconstrueix exclusivament la **marca horària presentada** abans de validar l'HMAC. Tots els imports, curs, edició, `REQUEST_KEY` i `group_payload_sha256` continuen venint del snapshot comercial actual del servidor; si el preu o alumnes han canviat, el hash no coincidirà. Això elimina un fals conflicte perquè s'hagi mogut el rellotge entre GET i POST **sense permetre modificar la data d'acceptació**.

`web/tests/uc091_group_quote_presentation_gate_pure.php@5ee17ec1b791e8c05fdec8d5c6f84f5951ce4563`: **23/23 PHP natius PASS** amb la classe HMAC de producció `@0861d06cd3c6b2bc2ed286b4a61c5cddc3551d06`, sintaxi PASS i els SHA Git idèntics als locals. Dos casos nous: petició POST 5 minuts més tard amb tarifa idèntica s'accepta, i una manipulació de la data original de sessió es rebutja. Actualitzada l'evidència JSON del lot. No hi ha HTTP/MySQL real, ni callsites #1287/#1099.

El **bloqueig de camps POST-only `comentaris/mailing`** continua vigent: una oferta no es pot considerar prèviament presentada si la seva composició estable no era calculable al GET. Cal que el front UC-118 ho resolgui abans de connectar el nou component i el bridge/journal del mateix POST.

## 25/10 — Resolució contractual del bloqueig GET→POST: dues empremtes independents

**SUPERADA PER la nova traça real de #1287** la hipòtesi anterior que era imprescindible disposar del `groupPayloadHash` definitiu al GET. A `web/DescompteGrup.php@916dbd26b691c0ba9656e739c8c208db4d0f8943` de #1287, `groupQuoteFingerprint()` ja calcula a l'etapa de resum `groupQuotedSnapshotHash`, l'invalida després de modificar el contacte o membres i exigeix el mateix valor al POST abans d'IDPAG/SMTP. El `groupPayloadHash` definitiu, diferent, només es forma a `enviarDades` amb els camps complementaris inclosos `comentaris` i `mailing`.

**Decisió tècnica per al contracte UC-091 implementada en la seva PR, no integrada a main:**

- **Empremta A, comercial i coneguda al resum:** `group_quoted_snapshot_sha256 = groupQuotedSnapshotHash`. S'ha d'obtenir de **l'objecte de sessió WEB del servidor**, mai de GET/POST enviat pel client. Identifica contacte/composició, curs/edició, `ID_PREU`, preus i la proposta efectivament revisada. `Uc091GroupQuotePresentationGate::present` exigeix aquest valor i conserva en la sessió `uc091_presented_group_quote_v2` la seva referència, el token HMAC signat de la proposta, la sessió i el `quoted_at` original. El token va amb la resposta que mostra el preu, no es crea en el POST final.
- **Empremta B, idempotència i alta després del POST:** `group_payload_sha256 = groupPayloadHash` calculat pel codi WEB d'alta real. Al POST, el controlador **ja** comprova que el `groupQuotedSnapshotHash` comercial segueix intacte abans d'efectes; llavors l'oferta de servidor pot tenir **ambdues** empremtes. La B es compara sota `FOR UPDATE` amb `group_enrollment_attempts.PAYLOAD_SHA256`, així com `IDPAG`, membres `ID_INSC` i `A_PAGAR` reals.
- **HMAC sobre A, integritat immutable sobre A i B:** `Uc091GroupQuoteAcceptance::quoteHash` signa **A i els imports de l'oferta** quan existeix A, sense fer servir B (encara desconeguda al GET); conserva el mode anterior només per a les proves unitàries legacy sense pantalla i **no** per a `PresentationGate`. `Uc091GroupTierQuoteSeal` inclou **A+B** al `snapshot_sha256`. `Uc091GroupTierQuoteJournal` i `Uc091GroupTierEnrollmentBridge` exigeixen B i A abans de custodiar; la classe SIF `Uc091FrozenGroupQuoteContract` exigeix ambdues. Una signatura vàlida de l'oferta no autoritza substituir B arbitràriament: el writer contrasta B amb la fila transaccional d'alta.
- **Entrada de staging vinculada a una pantalla prèvia:** `Uc091GroupTierEnrollmentBridge::stageFromConfirmedSummary(mysqli, presentedServerSession, IDPAG, REQUEST_KEY, freshServerQuoteWithAandB, actualPersistedIds, priorToken, authenticatedSession, secret, now)` exigeix primer `PresentationGate::verifySubmitted` sobre el **POST diferent del GET**, restaura la data de l'oferta vista, revalida preus amb locks i delega al writer transaccional. Aquesta entrada ha de ser l'escollida per UC-118. El mètode de nivell inferior `stageAccepted` no prova per si sol el GET anterior: **NO utilitzar-lo directament des d'un endpoint**. Tota la validació d'actor/CSRF i el punt exacte abans del COMMIT continuen sent responsabilitat del controlador #1287.
- **Cap nou executor bancari o fiscal:** l'HMAC de la composició A no és una firma del comprador ni substitueix la confirmació fiscal de UC-112. La quota A+B haurà d'estar custodiada, llegida a PAY/SIF per canal autoritzat i validada sota saldo/receptor de pagament abans del `DS_ORDER`. PR #1099/#976 no han estat modificades.

### Prova de contracte publicat — ESTAT REAL

S'han actualitzat els PHP i fixtures `web/inc/Uc091GroupQuoteAcceptance.php`, `web/inc/Uc091GroupQuotePresentationGate.php`, `web/inc/Uc091GroupTierQuoteSeal.php`, `web/inc/Uc091GroupTierEnrollmentBridge.php`, `web/inc/Uc091GroupTierQuoteJournal.php`, `sif/src/Service/Uc091FrozenGroupQuoteContract.php` i els runners WEB/SIF. Nous casos inclouen: GET amb només A, POST amb A+B diferents, A modificada i B intacta (rebuig de confirmació), B alterada i A idèntica (rebuig del journal), POST sense presentació (rebuig abans SQL), i canvi d'hora sense canvi de tarifa.

**Verificat aquest torn:** **28/28 comprovacions estàtiques** sobre els blobs GitHub exactes, inclosa l'existència del hash UC-118 al resum i la comprovació al POST, i fonts PHP noves amb delimitadors estructurals equilibrats. Evidència `documentacio/05-proves-i-evidencies/UC-091/2026-10-25-commercial-vs-enrollment-two-digests-static.json`. **No s'ha executat encara** el paquet PHP natiu d'aquesta revisió A+B, ni `php -l` de tots els PHP modificats, ni MySQL8/browser/SMTP/Redsys; no traslladar els antics 148 PASS de SHA anteriors a aquest HEAD. Manté **NO-GO** funcional fins que #1287 connecti el gate real de pantalla i el bridge al COMMIT, #1099/#976 connectin el preflight SIF amb cobertura bloquejada, i es comprovin permisos/DDL/índexs/concurrència.

**Cap merge, migració aplicada, FTP, flags ni desplegament.**

## 26/10 — contracte d'edició UC-118: `MES` no és necessàriament un mes del calendari

**Defecte de codi corregit i publicat a PR #1291 (encara DRAFT):** `Uc091GroupTierQuoteReader::preview` rebutjava qualsevol `MES` fora de 01–12, mentre el guard executable de la UC-118 `assertSelectedEdition` accepta **codis d'edició alfanumèrics ASCII d'1–2 caràcters**. Això podia bloquejar una matrícula GRUP amb una edició que el WEB considerava vàlida, abans de disposar de cap prova bancària o fiscal.

- `web/inc/Uc091GroupTierQuoteReader.php`: admet `MES` `^[A-Za-z0-9]{1,2}$`, el conserva **com a string sense conversió**, fixa any 2000–2199 i continua exigint curs `PUBLIC=1`, `ESTAT` no `0/T`, tarifa única i trams amb imports decimals exactes i locks.
- `web/inc/Uc091GroupTierQuoteSeal.php` i `sif/src/Service/Uc091FrozenGroupQuoteContract.php`: afegeixen defensa de l'identificador d'edició i de l'any per impedir que un altre consumidor segelli o tramiti un codi inconsistent.
- `web/tests/uc091_group_tier_reader_fake_mysqli_no_db.php`: nous casos de `MES='A'/'B2'/'00'` vàlids i `MES='AAA'/'é'/'A;'` invàlids, i anys 1999/2200 rebutjats abans d'SQL; comprova `PUBLIC=1` i curs no tancat.
- `web/tests/uc091_group_tier_quote_seal_pure.php` i `sif/tests/run-uc091-frozen-group-quote-pure.php`: regressions del segell WEB i SIF amb edicions alfanumèriques i rebuig d'anys/edicions fora de contracte.
- `web/database/diagnostics/UC091_GROUP_TIER_READ_ONLY.sql`: consultes de només lectura per veure els valors `MES` reals i els que no respecten el contracte; **no executades** a la base WEB.

**Evidència correcta:** [registre JSON](../../05-proves-i-evidencies/UC-091/2026-10-26-uc118-alphanumeric-edition-alignment.json), SHAs de GitHub de cada font i de UC-118, 13/13 controls estàtics i 6/6 inspeccions de delimitadors PASS. També 11/11 casos PHP del **patró PCRE aïllat**, no de les classes PHP reals. **NO executats sobre aquests nous blobs** el runner PHP complet del reader, segell o SIF, MySQL8 real ni preflight concurrency. No atribuir els 148 PASS dels blobs antics a la revisió del 26/10.

**Sense canviar les decisions funcionals**: grup WEB continua una única edició/curs; UC-130 multi-curs queda separat, IDPAG compartit per inscripcions continua vàlid, receptor fiscal per pagament i fracció/cobertura original/recobrament segueixen exigibles. #1287 i #1099 encara han de connectar els punts de control reals. **NO-GO** fins a proves PHP, WEB-DEV, PAY-DEV/SIF, MySQL i Redsys TEST; no merge, FTP, DDL aplicada, flags ni desplegament.

## Continuació 27/10/2026 — lector SIF amb EOF PDO estricte (implementat a #1291, NO-GO)

S'ha corregit el lector **SIF** `sif/src/Repository/Uc091FrozenGroupQuoteReader.php` sense modificar els productors bancaris/UC-016 compartits. La lectura de quota acceptada de WEB ja exigia una transacció `ACTIVE / REPEATABLE READ`, el journal d'alta amb `PAYLOAD_SHA256` coincident i la comparació dels `ID_INSC` físics. Ara, a més:

- `performance_schema.events_transactions_current`: cal una única fila, amb `fetch() === false` **i** `errorCode() === '00000'` en acabar; resultats addicionals o error parcial denegats.
- Consulta del registre acceptat `uc091_group_quote_snapshot` / `group_enrollment_attempts`: `LIMIT 2 FOR SHARE` i comprovació explícita de fila única / EOF net. No es confia únicament en la PK d'una migració encara no aplicada.
- Lector `inscripcions`: manté verificació de tots els membres, imports i curs; després de consumir el cursor comprova SQLSTATE `00000`, evitant interpretar un `fetch(false)` amb error de driver com a final vàlid.

El runner `sif/tests/run-uc091-frozen-group-quote-reader-pdo-pure.php` incorpora regressions sintètiques de duplicat de quota, error del cursor d'instrumentació, error de quota després d'una fila vàlida, pèrdua parcial de membres (2/3) i error de lectura **després** dels tres membres esperats. S'ha actualitzat també el fake-PDO de `run-uc091-commercial-preflight-fake-pdo.php` perquè implementi `errorCode()` coherent amb EOF net.

**Evidència exacta:** `documentacio/05-proves-i-evidencies/UC-091/2026-10-27-strict-pdo-sif-reader-static.json`: 18/18 comprovacions **estructurals V8** sobre els blobs GitHub publicats. **NO** s'han executat encara els dos runners PHP complets ni MySQL8 amb aquest HEAD; no extrapolar els PASS històrics. Lector blob `9d7efe8c0b0bc73921eb5683eba6ec9629950a34`, runner blob `eaba052bca90776831f9ccc69c9be67f7df94dd0`, fake preflight blob `ad1c8a4153a30f7ebd6163cbdd87ebd33c4a0f63`.

**Dependència real encara oberta:** el servei propietari `RedsysGroupPaymentIntentService` (#1099/#976) continua construint el payload abans d'invocar `Uc091GroupCommercialPreflight::prepareAndBuild`, i no acredita en aquest recorregut una lectura WEB autoritzada RR i saldo SIF bloquejat abans de qualsevol staging/`DS_ORDER`. Cal integrar-ho sense duplicar el writer, amb proves del constructor real i de concurrència. Paral·lelament, #1328 és el consumidor WEB de l'alta i depèn de la base #1291; reconciliar aquest delta en el seu checkout. Continua pendent la política de precedència `descomptes_grup.CURS/MES` i el preflight de dades, la migració, el secret per entorn i l'E2E WEB-DEV→PAY-DEV→SIF. **Sense merge, DDL, flags, FTP ni desplegament.**

## Continuació 27/10/2026 — vincles fiscals exactes GRUP↔matrícules (DRAFT / NO-GO)

**Codi publicat només a #1291:** `sif/src/Service/Uc091GroupInvoicePayloadVerifier.php` ara valida també `invoice_payload.relations` a la mateixa barrera pura posterior al constructor fiscal i anterior a l'staging/DS_ORDER. Una factura que quadrés en línies i imports però atribuís una relació a un altre `IDPAG` o `ID_INSC` és rebutjada. El payload ha de tenir exactament una relació `GRUP` amb `source_id=IDPAG` i una `INSCRIPCIO` per cada matrícula congelada, amb `idpag` uniforme, IDs canònics i cap duplicat, origen desconegut o membre de més/menys. L'ordre de les relacions no és significatiu.

**Sense segon constructor ni canvis UC-016:** el guard aprofita les relacions que ja construeix `LegacyGroupInvoicePayloadBuilder`; no toca `RedsysGroupPaymentIntentService`, `DS_ORDER`, `issueInvoice()`, SIF ledger, cobrament ni política de receptors. Les línies, el preu brut/descompte/net congelat i el límit de fraccionament preexistent segueixen validats. Això no acredita per si sol titularitat del pagador, elegibilitat de factura ni saldos SIF bloquejats.

**Regressions preparades:** `sif/tests/run-uc091-built-payload-guard-pure.php` cobreix relacions perdudes/duplicades/d'un altre grup/membre desconegut, identificadors no canònics, desordre legítim. `sif/tests/run-uc091-commercial-preflight-fake-pdo.php` incorpora relacions al constructor sintètic i rebutjos d'atribucions desviades. `sif/tests/run-uc091-enricher-to-payload-pure.php` ja invoca el verificador sobre el payload del **constructor fiscal real** i conté dos casos negatius de vincles falsejats. **Aquestes proves estan versionades, NO executades amb PHP en aquest tall**.

**Evidència exacta:** `documentacio/05-proves-i-evidencies/UC-091/2026-10-27-fiscal-relation-binding-static.json`; **31/31 assercions estructurals V8** sobre els blobs GitHub, no PHP/MySQL. Guard blob `78b61587ed9c8f73dc86e4c3f1c09be28895af73`; contracte pur blob `424950eafed13f7b7beb55423a6d212b559ef088`; preflight fake blob `58b9640c219569bda904ab34fbe5874c1703ed89`; prova constructor real blob `25608acf2fd81273ef6972d302f93e63a6174117`.

**Continua pendent:** integrar la lectura WEB quota acceptada dins el flux real PAY/SIF propietat UC-016 (#1099/#976) amb saldos bloquejats abans d'staging i banc; recuperar aquest delta a #1328; validació PHP CLI, MySQL8 concurrent, migració UC091, clau HMAC d'entorn, política de trams `descomptes_grup.CURS/MES`, verificació del receptor fiscal i WEB-DEV→PAY-DEV→SIF. **NO-GO per merge, migracions i desplegament.**
