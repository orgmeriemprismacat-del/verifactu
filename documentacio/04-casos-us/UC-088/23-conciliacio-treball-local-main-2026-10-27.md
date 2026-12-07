# UC-088 — Conciliació del treball local amb main actual

**Data:** 27/10/2026. **Base:** `a1479e8ff1f309ab423f37f13edd19d4c4a82b05`. **Autorització:** [DEC-UC088-CONCILIACIO-GUARDS-2026-10-27-03](../../../00-control/01-governanca/DEC-UC088-CONCILIACIO-GUARDS-2026-10-27-03.md).

## Estat comprovat i decisió d'integració

En actualitzar origin/main, la PR [#1349](https://github.com/orgmeriemprismacat-del/verifactu/pull/1349) consta MERGED, amb commit `0250a89b0a23af2a9180bfdfd51030052afe4d4a`, ancestre de la base. El circuit complet de receptors ja és a main, amb el protocol `UC088_V1`, els endpoints signats, el checkout dedicat i les proves d'integració. La [conciliació de #1346](22-conciliacio-pr1346-main-2026-10-27.md) conserva aquest mateix circuit i descarta duplicar-lo.

El treball alternatiu d'aquest fil va partir de `159745089` i queda preservat al commit local `c621645bd` / `backup/uc088-local-20261027`. **SUPERADA PER aquesta conciliació** qualsevol afirmació d'aquest fil que aquella variant s'hagués d'importar sencera o que UC-088 encara no fos a main. Es conserva el codi canònic i només s'hi afegeixen correccions de la frontera antiga que encara hi faltaven. Les 48 suites/25 comprovacions de la variant anterior no es presenten com a evidència del codi diferent integrat per #1349.

## Canvis selectius

| Punt | Resultat |
| --- | --- |
| `SharedSingleRecipientWorkerBoundary` | Mateix rebuig de selectors d'item/inscripció en PACK i GRUP; també es comproven els mapes d'arrel/scope. El worker antic no interpreta marques de protocol separat |
| `GroupBillingConfirmationPolicy` | Rebutja seleccions incompatibles abans que normalize les descarti i les converteixi en consentiment de grup complet; comprova també el snapshot autoritatiu |
| `RedsysGroupPaymentIntentService::createInternal` | Comprova selectors abans de carregar i preparar l'intent ordinari, i al snapshot rebut del repositori |
| `RedsysPackPaymentIntentService::createInternal` | Comprova el snapshot amb el guard del worker abans de la preparació comercial |
| Proves | Runner nou de consentiment GRUP i ampliació del guard PACK/GRUP, incloent selectors NULL i marques de protocol |

No es modifiquen `createRecipientScoped`, `SharedRecipientPaymentIntentService`, l'executor fiscal canònic, el model de binding, els endpoints dedicats, PAY ni els flags. No s'importa cap migració alternativa. La reproducció contra les quatre classes originals d'origin/main falla amb «Unsupported GRUP confirmation recipient_payment_scope was discarded»; les mateixes entrades retornen 409 amb la correcció.

## Verificació de la candidata

- **24 runners PHP correctes:** 23 UC-088 sense BD i el checkout WEB/PAY canònic.
- **16 runners JavaScript correctes:** contractes UC-088 i retorn amb DOM/transport sintètics.
- **7 runners MySQL correctes**, incloent receptor únic per pagament, scope, intenció, liquidació, outbox, concurrència, API HTTP signada i recorregut HTTP PAY local.
- Sintaxi dels quatre serveis i dos tests modificats/nous, i `git diff --check`.

[Evidència amb sortides i hashes dels fitxers](../../05-proves-i-evidencies/UC-088/2026-10-27-local-main-reconciliation.json). MySQL descartable 8.4 i PHP 8.4; dades sintètiques, sense banc real, AEAT o SMTP. Els runners d'integració s'han reexecutat sobre la candidata; no s'han reutilitzat les proves de la variant descartada. La bateria global no s'ha repetit.

**IMPLEMENTAT:** correccions sobre la base actual de main. **PROVAT/VERIFICAT:** comprovacions locals indicades. **FUSIÓ:** consultar PR/SHA de la candidata; no confondre la preparació amb una fusió ja executada. **DESPLEGAT:** no. S'aplica l'autorització expressa d'integració; no activa hosting, flags o criteris fiscals pendents.

## Publicació i observació de CI remota

La candidata s'ha publicat a [PR #1359](https://github.com/orgmeriemprismacat-del/verifactu/pull/1359), head de codi `f79d6f25739c653c0b513a3331c96c41188e1d2c`. GitHub retorna 27 check-runs amb conclusió failure. Els jobs `uc088-contracts` i `uc088-mysql` consten completats amb failure, però sense passos observables ni URL de logs; la lectura dels logs retorna 404 BlobNotFound. El connector no permet consultar les anotacions d'aquests check-runs. **No s'acredita una execució de proves remota ni se n'inventa la causa.**

[Evidència de CI remota](../../05-proves-i-evidencies/UC-088/2026-10-27-local-main-remote-ci.json). Es manté separada de les 24/16/7 suites locals correctes. L'encàrrec exprés de fusió continua vigent; s'utilitza la fusió ordinària amb comprovació del SHA del head, sense desactivar checks, modificar proteccions ni activar cap runtime. L'estat final s'ha de comprovar a la PR i al remot.
