# UC-058 — Protecció de l'estat postclaim abans d'SMTP (27/10/2026)

**Repositori:** `orgmeriemprismacat-del/verifactu`. **PR candidata:** [#1331](https://github.com/orgmeriemprismacat-del/verifactu/pull/1331), OPEN/DRAFT. **Codi reconciliat amb** `main@1232ce6906fa06949d88aa495093e66599af4a8a`, sense canvis a `main`. La reconciliació selectiva de la branca és `6a9ae9cfacfeb6e23e3a6bf340241f806e33ef7e`. Backup: `archive/uc058-1331-before-main1232-20261027`.

## Defecte concret

El consumidor privat compartit `PrivatePaymentNotificationWorker::processOne()` reclama exclusivament una notificació `PENDING` i la transiciona a `SENDING`. Tot seguit rellegeix la fila, en compara les identitats, el JSON i el renderitzat HTML/text abans de SMTP.

Abans d'aquesta correcció, la relectura **no exigia explícitament** que `STATUS` continués essent `SENDING`. Si la fila es reconciliava o canviava d'estat entre el claim i l'enviament, la resta d'identitats i contingut podia continuar coincidint. Calia evitar que un `SENT`, `FAILED`, `CANCELLED`, `PENDING` o valor inesperat autoritzés el transport.

Un segon punt relacionat: enviar una excepció d'aquest cas al `catch` general de preparació postclaim feia intentar `complete(..., false, PRE_SEND_CONFLICT)` sobre una notificació que podia haver estat reconciliada externament. No s'ha de reescriure l'estat d'un altre actor.

## Implementació

- **Commit `4454a619ce06162a3fa9cecd1f8592020137ed0d`:** `stillClaimedForDispatch(array $row)` valida estrictament `($row['STATUS'] ?? null) === 'SENDING'`, després de carregar la fila i abans de validar JSON/HTML i SMTP.
- **Commit `cb0d05a07f624eb0df06cb8572d2778e418e8c23`:** quan l'estat ha canviat, es retorna `status=REVIEW_REQUIRED`, `reason=POSTCLAIM_STATUS_CHANGED`, `sent=false` **abans** de qualsevol `delivery->complete()` o `transport->send()`. Es conserva el registre de la fila perquè l'inspector i la conciliació humana n'avaluïn l'estat.
- **Commits `81dbea3d03723b4e2538912eddf85d76fecbc984` i `d382e94f1d9f58221074528efe67a8cef59dd874`:** ampliació del runner existent `sif/tests/run-uc058-supplemental-postclaim-json-no-db.php` amb nou casos positius/negatius del predicat, verificació d'ordre abans de re-renderitzar/enviar, i prova estructural que la branca terminal retorna sense completar ni enviar.
- Cap nou productor, consumidor, endpoint, DDL, transportador, política de reintent, clau idempotent o flag. `COURSE_PAYMENT_CONFIRMED` i els rebuts manuals continuen en els consumidors exclusius, separats del worker genèric; es preserven UC-088, PACK, GRUP, compra REGAL i USOC.

## Evidències de codi i limitacions

Blobs GitHub exactes en aquesta revisió: `PrivatePaymentNotificationWorker.php@9ebb835996ba3e67ea7cbd70f1e321c8d1eb2c79` i regressió `run-uc058-supplemental-postclaim-json-no-db.php@64b9068135503ac1f33fd1d87ac9a3124b08fa64`.

Un harness PHP 8.4.24 separat ha executat les **9 variants d'estat** del predicat, comparat literalment amb la font GitHub i verificat amb FNV-1a32 `4624c7ac`: **9/9 PASS**, `php -l` PASS. També s'han contrastat sobre el blob GitHub la posició del guard abans d'HTML/SMTP, el retorn `REVIEW_REQUIRED` i l'absència de `complete()` en aquella branca. [Registre dels controls i SHA](../../05-proves-i-evidencies/UC-058/2026-10-27-postclaim-state-guard.json).

**NO executat al checkout complet:** el gate offline de 13 suites (el recompte històric de 12 és anterior), regressions del PHP complet, MySQL8, concurrència amb dos processos, HTTP, SMTP/QA ni E2E DEV. GitHub Actions amb `steps=[]` no es classifica com PASS. La validació d'entorn ajornada [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239) segueix independent.

**Estat:** DOCUMENTAT i IMPLEMENTAT EN CANDIDATA; prova aïllada del predicat SÍ, validació conjunta NO; MERGE a main NO; flags/SMTP/FTP/DDL/pagaments/AEAT NO ACTIVATS.
