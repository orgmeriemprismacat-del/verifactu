# UC-012 — Auditoria i consolidació

**Revalidació del 14/10/2026:** [10 — Recorregut, consolidació de la política, procedència i pendents](10-auditoria-consolidacio-2026-10-14.md), sobre `main@78e6878c15b86092f80fc294c69df74a97a77d6c`.

La #821 està fusionada: lifecycle, repositori i consum del replay ja són a `main`. Les API de reclamació i cobrament continuen retornant **503 incondicional**. Els sis writers UC-012 no són a `intranet/ajax/facturacio/`. **UC no acabada; cap cutover ni desplegament autoritzat.**

Aquest lot adapta `DebtClaimPolicy` perquè un saldo desconegut no autoritzi reclamar, reutilitza el parser monetari estricte i afegeix regressions. **Implementació en aquesta branca**, no a la baseline indicada. Proves locals: **7 existents + 97 noves PASS**, 8 lint PHP i sintaxi del runner shell PASS; no MySQL/HTTP/SMTP/E2E. [Evidència i hashes](../../05-proves-i-evidencies/2026-10-14-uc012-policy-context.log).

## Antecedent conservat

**SUPERADA PER la revalidació 10, quant a estat d'integració i baseline.** Les proves antigues no es converteixen en execucions noves; els requisits i deltes pendents no es descarten. El text següent es conserva íntegre.

<details>
<summary>Fotografia documental del 09–10/10/2026, no estat actual</summary>

# UC-012 — Gestionar el cicle de morositat i reclamació

**Reconciliació inicial:** 09/10/2026. **Base immutable d'aquesta branca:** `main@f237ad44d5728f9ee6a0f530fe60087fd363307b`. Primera inspecció: `main@eda2f15fb6dc3bef8a3d78313e5f86b4d905e660`.

**Estat:** auditoria de divergències i dependències **documentada parcialment**; implementació del cicle complet **existent en branques candidates, no fusionada**; execució de proves, MySQL 8, E2E i producció **NO VERIFICADA**. **NO-GO per a cutover i desplegament.**

## Documents d'aquest paquet
- [00 — Inventari verificat, quatre estats, conflictes i decisió d'integració](00-inventari-estats-i-bloquejos.md)
- [01 — UML i traçabilitat per pàgina i operació](01-uml-i-tracabilitat.md)
- [02 — Proves, evidències, pla de reconciliació de PR i gates de merge](02-proves-evidencies-i-merge-gates.md)
- [03 — Guard UC-012 inert a intranet, 40 proves locals i contracte CSRF](03-lot-guard-seguretat-2026-10-09.md)
- [04 — Bloquejos de replay de cobrament i deute de factures compartides](04-replay-cobrament-i-factures-compartides.md)
- [05 — Reintent de rebut històric verificat, model temporal, codi i evidències](05-reintent-rebut-historic-verificat-2026-10-09.md)
- [06 — Gate APPLIED, confiança de rebut al servidor, 34 proves locals i 19 pendents](06-replay-applied-i-context-confiable-2026-10-10.md)
- [07 — Lots AJAX, carreres de callbacks i regressions per pantalla](07-auditoria-batch-ajax-i-guard-2026-10-10.md)
- [08 — Agregador JS pur: 24 proves PASS, seqüència, classes i gates de cutover](08-tracker-resultats-ajax-2026-10-10.md)
- [09 — Classificador HTTP JSON pur: 43 proves PASS, seqüència i gates backend](09-contracte-http-json-i-classificador-2026-10-10.md)

**Avanç de codi 09/10:** `intranet/ClaimLegacyMutationGuard.php` (guard de fase, permís i CSRF compartit) preparat com a helper **inert**, amb 40/40 proves CLI; no s'han connectat els sis writers. La UC-012 continua NO-GO.

**Reparació candidata 09/10 (actualitzada):** [PR #337](https://github.com/orgmeriemprismacat-del/verifactu/pull/337), dirigida exclusivament a la branca de #224, proposa tancar el replay contradictori de `UUID_PAYMENT` amb comprovació d'inscripció i hash. Tests d'integració i nou contracte sense MySQL (**10 escenaris escrits, no executats ni verificats**), amb validació addicional d'identitat del `UUID_CASE` al repositori; workflows fallits sense passos/logs. Es manté **NO-GO** fins a proves reals, semàntica de saldo temporal i model de factures compartides. [Detall](04-replay-cobrament-i-factures-compartides.md#evolució-0910--pr-337-reparació-proposada-i-límits-de-prova).

**Nou lot integrat 09/10 — [PR #372](https://github.com/orgmeriemprismacat-del/verifactu/pull/372):** `sif/src/Domain/DebtClaimPaymentReplayInvariant.php` i dos fitxers de prova/runner són a `main`, commit `18b089b6984f4f8e2b12b0d0568117aab716613d`. Component **pur i inert**, sense consumidors de producció. Test executable amb `bash sif/tests/run-uc012-replay-invariant-no-db.sh`: **15/15 superats a PHP CLI 8.4.24**, 2 lint sense errors i 3 blobs idèntics als locals provats. Aquest PASS es limita a identitat d'inscripció/case/event/hash; **no** certifica les proves de servei/repositori/MySQL/SMTP de la [PR #337](https://github.com/orgmeriemprismacat-del/verifactu/pull/337), encara draft contra #224.

**Progrés posterior 09/10:** [PR #395](https://github.com/orgmeriemprismacat-del/verifactu/pull/395), merge `a0d3d7c4179652095d74bee7b07b6070256d7a54`: el helper pur també valida el PAYLOAD_JSON històric i resultat APPLIED, **31/31 proves locals PHP superades**, SHA exactes. [PR #393](https://github.com/orgmeriemprismacat-del/verifactu/pull/393) continua draft i proposa consumidors a repositori/servei/API per evitar falsos 409 en reintents antics després de nous cobraments. **Només el helper i el test pur estan integrats a main; MySQL i E2E de la UC-012 encara NO-GO.** [Detall](05-reintent-rebut-historic-verificat-2026-10-09.md).

**Enduriment 10/10:** [PR #403](https://github.com/orgmeriemprismacat-del/verifactu/pull/403) fusionada: només reutilitzar un `PAYMENT_LINK` amb `RESULT=APPLIED`, **34/34 proves pures executades** sobre els fitxers exactes de GitHub. A la candidata [PR #393](https://github.com/orgmeriemprismacat-del/verifactu/pull/393), la marca de rebut verificat es trasllada del payload a un tercer argument de servei que l'API calcula després de confirmar el rebut; **19 contractes fake PDO escrits però no executats**, i MySQL/HTTP continuen NO-GO. [Detall](06-replay-applied-i-context-confiable-2026-10-10.md).

## Recuperació de feina feta (sense copiar-la)
- [PR #140](https://github.com/orgmeriemprismacat-del/verifactu/pull/140), `audit/uc-012-2026-10-03@76a57daf46800e2dc50f34fe91ebe51ea58fcf4e`: `DebtClaimCoordinator`, `DebtSnapshotRepository`, primera migració de claim, documentació i CLI de preview/process.
- [PR #224](https://github.com/orgmeriemprismacat-del/verifactu/pull/224), `fix/uc-012-entrega-2026-10-08@1de72fc81b3ecca094cf9d43c182307cb9e6a180`: `DebtClaimLifecycleService`, política de fases, writers protegits, outbox i reconciliació després de cobrament, fitxa/UML i proves escrites.
- Fitxa històrica: `documentacio-pendent-validacio/06-fitxes-funcionals/uc-012.md`; UML històric: `documentacio-pendent-validacio/07-uml-integrat/uc-012-morositat-reclamacio.md`. Aquest contingut es conserva, **no és automàticament vigent**.
- Cobrament real ja desenvolupat a `main`: `sif/src/Service/ClaimPaymentService.php`, `ClaimPaymentPayloadBuilder.php`, `ClaimPaymentBalanceGuard.php` i API `sif/public/api/claim-payments/register.php`. **UC-024 no equival a tenir l'orquestració UC-012 integrada.**

## Convencions d'estat
`ORIGINAL` = fitxer de `original/`; `ACTUAL PRODUCCIÓ` = desplegament amb evidència (actualment NO VERIFICAT); `DESENVOLUPAT` = codi de `main` o branca/PR indicada (no implica desplegament); `FINAL` = contracte objectiu pendent d'acceptació.

`DOCUMENTAT` no implica `IMPLEMENTAT`; un test **escrit** no és un test **executat**; `main` no és sinònim de producció.

## Límits i protecció de treball paral·lel
No modificar `original/`, ni duplicar/traslladar `sif/`, ni promoure còpies de `codi-drive/` automàticament. No reescriure les PR #140/#224. Els components compartits d'autorització i cobrament també pertanyen a UC-001/002/024 i s'han de reconciliar amb el `main` actual abans de cap canvi de codi. No s'ha fet cap desplegament.

</details>
