# UC-016 — Contracte SOURCE_ID entre SIF i WEB (16/10/2026)

> **REVALIDACIÓ POSTERIOR DEL MATEIX DIA · PARTIALMENT SUPERADA PER [dossier 17 — retorn GRUP signat i consulta SIF](17-retorn-grup-consulta-sif-2026-10-16.md).** Aquesta fitxa 16 conserva l'evidència del defecte inicial `SOURCE_ID` i la seva correcció (22 proves), però les afirmacions que el retorn del navegador GRUP encara no té codi executable són fotografies **anteriors**: el retorn de GRUP ja s'ha implementat **a la PR #1002 en branca**, amb 93 proves pures addicionals. **No és `main`, no està desplegat ni provat E2E.** L'issue #971 continua obert pel tram PACK i per l'acceptació d'entorn. Els documents històrics no s'eliminen ni es reinterpreten com a proves de producció.

**Base auditada:** `main@ac7ca979e6e9019bf425f60054038c9f60a8b6d4`, `AGENTS.md`, [registre de decisions](../../../00-control/01-governanca/registre-decisions.md), [DEC-FRAC 01..06](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md) i [DEC-INT-PACK-GRUP-2026-10-12-01](../../../00-control/01-governanca/DECISIO-PACK-GRUP-COBERTURA-2026-10-12.md). La factura única obligatòria de #240 està **SUPERADA PER** la decisió del 12/10: cobertura real, 1 CHARGE per rebut i N factures/assignacions quan correspon. Això no certifica fiscalitat ni E2E.

**Abast:** corregir només la validació de l'identificador d'origen de la intenció de cobrament ordinari GRUP a WEB, abans d'obrir Redsys. Cap canvi d'emissió/ledger/worker, callback V1, compra de PACK, assumpció escolar UC-006, altes/baixes UC-016a/b, flags, BD ni serveis SIF propietat d'altres PR.

## Defecte reproduït al contracte canònic

- **Productor:** `sif/src/Service/RedsysGroupPaymentIntentService.php` (blob `30e1145dc096758e534c42cfd90e0501403f7e94`) genera `source_id = 'IDPAG:' . $idpag . '|PAID_BEFORE:' . $paidBeforeCents` per distingir les fraccions. `RedsysPaymentIntentService::create()` (blob `4c6af7971804e6a61b8742a035d6cc7db5e5b02a`) retorna aquest valor sense substituir-lo. El reús d'intent també el conserva.
- **Consumidor:** `web/pagina_efectuar_pagament_grup_automatic.php` (blob previ `36b1a3de85a2261ed73fae40927c326da1cd447f`) exigia exactament `IDPAG:<id>`, rebutjant **sempre** els valors legals `IDPAG:950|PAID_BEFORE:0` o `IDPAG:950|PAID_BEFORE:8000` amb `GROUP_INTENT_CONTRACT_MISMATCH`. No arribava a preparar Redsys.
- **Correcció:** `RedsysGroupIntentSourceIdGuard::assertMatches()` deriva cèntims enters a partir de `paid_before` **de la resposta SIF**, amb l'helper existent `RedsysExactMoney::cents()`, i exigeix identitat exacta de tot el camp. Rebutja tipus no string, decimals no canònics, imports fora del rang, grup diferent, import anterior diferent i camps concatenats. Cap POST del navegador com a autoritat i cap relaxació a una cerca de prefix.
- **Consum:** la pàgina crida el guard després del client SIF i abans de generar paràmetres TPV. Es mantenen la resta d'invariants de `DS_ORDER`, `UUID_INTENT`, `IDPAG`, `SOURCE_TYPE=GRUP`, import, EUR, terminal, PENDING, HMAC, confirmació fiscal i callback. Qualsevol fallada continua bloquejant el checkout (409), no obre un altre DS_ORDER.

La persistència `redsys_payment_intent.SOURCE_ID`, factura, relacions, pagaments, outbox, notificacions, sincronització WEB i documents **no canvien**. La reparació és a la frontera del consumidor, no al productor estable del SIF.

## Fitxers i contrast amb procedència

| Fitxer | Estat |
| --- | --- |
| `web/pagina_efectuar_pagament_grup_automatic.php` | **Adaptat en aquest lot** respecte de main; no el modifica #976. |
| `web/inc/RedsysGroupIntentSourceIdGuard.php` | **Nou**, guard executable a WEB. |
| `web/tests/uc016_group_source_id_no_db.php` | **Nou**, runner pur de 22 escenaris sense BD. |
| `web/inc/RedsysExactMoney.php` | **Ja consolidat**, blob `122141cb55d700f955ba3be31872642487671165`, no modificat. |
| `sif/src/Service/RedsysGroupPaymentIntentService.php` | **Ja consolidat a main** el guard UTC #981; #976 incorpora preflight pendent i té un conflicte documentat de preservació UTC. No es toca aquí. |
| `web/inc/SifRedsysGroupIntentClient.php`, `LegacyGroupInvoicePayloadBuilder.php`, `GroupPaymentNotificationService.php` | **Pendents de promoció #976**; sense implementacions competidores. |
| `web/realitzaPagamentGrupAutomatic.php` | **Substituït** per custòdia V1 signada. No restaurar mutadors fiscals i SMTP antics. |
| Preu brut/descompte immutable, navegador gp2, retornar l'estat, consumer SMTP GRUP | **Pendents de promoció / determinar**, fora del canvi. |

**Origen contrastat:** `codi-drive/web-actual/pagina_efectuar_pagament_grup_automatic.php` (blob `dc9f6b9976409fbc38d501fe1b4141f811b9eb31`) és una fotografia anterior amb altres proteccions i rutes. Les diferències amb main no són errors per si soles. No s'ha copiat cap fitxer complet de `codi-drive/` o `original/` ni s'han modificat.

## Proves i estats verificables

- **PASS EXECUTAT LOCAL:** [evidència JSON, versions i SHA-256](../../05-proves-i-evidencies/uc016-source-id-2026-10-16/resultats.json). PHP 8.4.24; `php web/tests/uc016_group_source_id_no_db.php`: **22 PASS / 0 FAIL** (6 casos vàlids, 16 negatius). `php -l` dels dos PHP nous: **2 PASS**. Reproducció amb còpia exacta del helper monetari main verificat per SHA de blob; els dos nous fitxers locals coincideixen amb els blobs Git publicats.
- **REVISIÓ ESTÀTICA PASS:** el productor retorna el SOURCE_ID amb l'estat `PAID_BEFORE` i la validació anterior del consumidor només reconeixia IDPAG. La correcció rebutja inconsistències sense fabricar ordres.
- **CI BLOQUEJADA (no prova de FAIL de PHP):** el workflow nou `.github/workflows/uc016-group-source-id-no-db.yml` prepara sintaxi de la pàgina, cablejat i 22 vectors, però el [run #38895926677](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/38895926677) consta `completed/failure` amb job `116956251892` i **`steps=[]`**. Altres workflows del mateix HEAD també tenen `steps=[]`. No hi ha evidència que el runner PHP s'hagi arribat a executar: classificar `CI_BLOCKED`, no `FAIL` de codi. L'evidència JSON distingeix aquesta incidència dels PASS locals.
- **NO EXECUTAT:** render HTTP i PHP lint de tota la pàgina principal, suite SIF/MySQL 8 completa, concurrència, navegador, Redsys sandbox, callbacks reals, SMTP, AEAT, PDF/QR, PRE/PROD i E2E. La CI i les proves d'entorn ajornades es mantenen separades d'aquest PASS pur.
- **Recuperació:** una resposta SIF inconsistent es bloqueja sense banc; una transacció bancària real pendent o postcommit s'ha de conciliar/reintentar via SIF, no tornar a cobrar des de WEB.

## Dependències i NO-GO

- [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976): sis branques GRUP unificades però DRAFT/sense merge. Abans d'integrar, reconciliar `RedsysGroupPaymentIntentService.php` amb la semàntica UTC de #981; el defecte, fitxer i tests estan documentats a la pròpia PR. No integrar sense execució de proves reals.
- [#971](https://github.com/orgmeriemprismacat-del/verifactu/issues/971): falta consulta segura d'estat terminal en retorn browser PACK/GRUP. Ni URLOK ni aquesta PR acrediten CHARGE.
- [#902](https://github.com/orgmeriemprismacat-del/verifactu/pull/902): consumer SMTP PACK/REGAL en branca; `GROUP_RECEIPT_CONFIRMED` encara no acreditat.
- [#856](https://github.com/orgmeriemprismacat-del/verifactu/pull/856): multi-receptor sense executor complet, mantenir REVIEW.
- Resta de UC-016: evidència immutable d'import brut/descomptes, titulació dels fons, dades reals, fraccions noves i mixtes, idempotència multiworker, projecció WEB, documents i notificacions.

**Estat:** implementació i documentació en **branca**, no a main. Proves pures PASS, E2E NO EXECUTAT, UC-016 **NO TANCADA** i PRE/PROD **NO-GO**. Cap merge, desplegament, flags, DDL, migració, FTP o secret.
