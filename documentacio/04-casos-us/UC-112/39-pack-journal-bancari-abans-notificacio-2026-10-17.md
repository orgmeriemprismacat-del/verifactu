# UC-112/39 · PACK: reús condicionat a la custòdia bancària pre-notificació

**Tall:** 17/10/2026; `main@489c2bcff4a1dae1b95c369c171e817f199a1142`. **Propietari de codi:** [PR #856](https://github.com/orgmeriemprismacat-del/verifactu/pull/856), branca `feat/f01-multirecipient-fiscal-boundary-20261014` (DRAFT). **Decisió aprovada:** DEC-UC112-RENEWAL-2026-10-16-01: només retirar un intent bancàriament comprovat com a tancat definitivament i impagat, mai per absència de callback. No es modifica aquesta decisió ni s'activa cap F-01 multireceptor.

## Bug corregit dins el mateix front propietari

`RedsysPackPaymentIntentService::existingIntentResult()` congelava consentiment fiscal, origen, import, PAY, `DS_ORDER`, TTL UTC i estat PENDING abans d'oferir un intent vell. Però només consultava `redsys_notifications`: l'entrada signada Redsys s'arxiva **en una transacció independent** a `redsys_signed_callback_evidence`, potencialment **abans** de crear `redsys_notifications`. En aquesta finestra un DS_ORDER amb prova bancària podia ser retornat com a reutilitzable.

**Canvi efectiu:** commit [`e10f37628ea05fdf11e630eff484a6dfa6616f35`](https://github.com/orgmeriemprismacat-del/verifactu/commit/e10f37628ea05fdf11e630eff484a6dfa6616f35), font `sif/src/Service/RedsysPackPaymentIntentService.php@8afb27a92eac2c0fd3878515d949d00d91ea7e39`.

- El lector `RedsysNotificationRepository::findByDsOrder` s'executa amb `FOR UPDATE`; qualsevol notificació requereix conciliació.
- Després de confirmar estat PENDING, snapshot i data vàlids, però **abans de retornar `idempotency_reused=true`**, el nou `assertNoBankEvidenceForReuse()` comprova `redsys_signed_callback_evidence`, `payment_transaction`, `payment_external_receipt_claim` i `redsys_callback_queue`.
- Journal i cobrament: `DS_ORDER = ? AND BINARY DS_ORDER = BINARY ?`, amb dos paràmetres literalment iguals; claim: `RECEIPT_KEY='DS_ORDER|...'`; cua: `UUID_INTENT`.
- Totes les consultes fan `SELECT ... LIMIT 1 FOR UPDATE` dins de la transacció comercial que ja ha bloquejat l'operació i el candidat. **Qualsevol prova bancària o error de schema falla tancat**, sense inventar pagaments, fer una rectificativa o renovar automàticament cap ordre.
- Es preserven els guards F-01 i el bloqueig multireceptor: `confirmed_pack_recipients` o receptores fiscals arbitràriament aportats per PAY continuen rebutjats. No s'altera l'ordre de facturació, línies, fraccions, consentiment o càrrecs.

**Condició no acreditada encara:** l'ordre de locks amb callback/worker i els efectes dels gap locks sota REPEATABLE READ/READ COMMITTED requereixen **MySQL 8 de dues sessions**. Cap resultat offline demostra absència de races o deadlocks; no etiquetar E2E o GO.

## Proves desenvolupades i realment executades

- Prova original de reús per Reflection `sif/tests/Unit/Uc112PackIntentReuseExpiryTest.php@30dc7c04f50fb988f285676abb1f1d41bc4129a0`: ara **15 mètodes** (4 nous: journal pre-notificació, payment/claim/queue, schema absent i no transacció). El PDO sintètic admet les quatre fonts noves i exigeix `FOR UPDATE` en la notificació.
- Nou runner `sif/tests/run-uc112-pack-bank-evidence-no-db.php@cff419d386b4c05dacccefd0ce31e27a6a0143a6`: 13 assertions del mètode bancari i un assert del cablejat del servei complet. Mode `--method-only` explicita el cablejat **NO EXECUTAT**, sense presentar-lo com a PASS.
- Workflow `.github/workflows/uc015-pack-multi-recipient-preflight.yml@207ead65679fb5f9d2973c15fefe5292bd2189f8` ampliat: lint i execució dels runners nous i antics quan hi hagi checkout complet.

**EXECUTAT en PHP 8.4.24:** un harness local que reprodueix la lògica del mètode privat amb una classe parcial i PDO sintètic (fitxers de test del harness local, **no** idèntics byte a byte als fitxers GitHub) ha donat **13 PASS / 0 FAIL** i lint PASS. Les comprovacions inclouen fonts bancàries, paràmetres exactes, bloquejos, errors de schema i transacció. **NO s'han executat en aquesta sessió el runner GitHub complet, els 15 mètodes de la unit original ni la classe productiva íntegra**; no convertir 13 proves del harness en 13 proves natives del repositori.

**Inspecció directa dels blobs GitHub publicats:** **10 controls estàtics PASS**: notification locking, quatre fonts, la clau externa, UUID, transacció obligatòria, ordre guard abans de `idempotency_reused`, manteniment del refus multireceptor, fake PDO i workflow. [Evidència JSON](../../05-proves-i-evidencies/UC-112/2026-10-17-pr856-pack-pre-notification-custody.json).

## Dependències i estats

**ESTAT:** codi **IMPLEMENTAT EN BRANCA #856**; test native complet de la branca **NO EXECUTAT**; `main` **NO INCORPORA** aquest delta; MySQL/Redsys/SMTP/PDF/AEAT/hosting **NO EXECUTAT**. UC-112 segueix **PARCIAL**. El motor de retirada compartit a #976 i el reús genèric de #852 continuen com a dependències **no fusionades**; cap afirmació d'executor fiscal N-F1/1 CHARGE multireceptor acabat. Aquesta correcció **SUPERADA PER** la frase antiga que declarava absent el control pre-notificació a #856, però no suprimeix els NO-GO funcionals ni d'entorn.

**Operacions no efectuades:** merge, rebase, DDL, flags, FTP, deploy, ingrés de banc, webhook real, creació de factura, canvi de dades productives o activació F-01.
