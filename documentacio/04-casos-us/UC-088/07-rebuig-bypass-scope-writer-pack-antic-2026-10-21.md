# UC-088/07 — No ignorar consentiment de receptor per fracció al writer PACK antic (21/10/2026)

**Revisió:** `main@a86f243558f586bfae411899a00cade77d7a977a`. **Front propietari:** [#1006](https://github.com/orgmeriemprismacat-del/verifactu/pull/1006). **Decisió vigent:** DEC-UC088, 1 receptor fiscal per CHARGE/UUID_PAYMENT i pagaments separats per a receptors diferents.

## Defecte real
El codi central té `PackRecipientScopedPaymentConsentPolicy` (integrat per #1207), però el writer històric `RedsysPackPaymentIntentService::create` continua preparant **una única** intenció per al PACK i el `PackBillingConfirmationPolicy::normalize` només retorna la confirmació global de `pack_scope`. Una nova pantalla o client podria enviar `recipient_payment_scope` i el camí antic l'ignoraria, arribant a intentar un cobrament global no equivalent a la fracció escollida.

## Implementació defensiva acotada
- `PackBillingConfirmationPolicy::normalize` ara rebutja (409) els camps `recipient_payment_scope`, `confirmed_recipient_payment_scope`, `selected_inscription_ids`, `recipient_key` presents **abans** de normalitzar el fiscal/pagador. La confirmació antiga vàlida del mateix receptor continua amb les mateixes regles.
- `RedsysPackPaymentIntentService::create` rebutja aquests camps en `input` al principi, abans de staging, i el guard `assertNoUntrustedFiscalRecipients` (que ja era a main) els rebutja al `snapshot`, incloent mapes per ítem/inscripció. Un camp amb valor `null` també es considera una petició de partició no suportada.
- **Només dues classes existents modificades**, sense tocar la lògica de pagaments compartits, reserves, AEAT o factures; no es reintrodueix el guard antic de la branca propietària que era anterior a main. Es manté el validador fiscal central de 120 Unicode, XML-safe i la distinció entre pagador i receptor.
- El futur servei per receptor haurà de consumir exclusivament `PackRecipientScopedPaymentConsentPolicy::bind` amb dades i locks del SIF, generar un `DS_ORDER` independent i registrar un `UUID_PAYMENT` diferent amb idempotència. Aquest canvi no el crea ni l'activa.

## Proves i evidència
Nou runner PHP `sif/tests/run-uc088-pack-old-intent-scoped-consent-rejection-no-db.php`: 4 camps en la confirmació, 4 a l'arrel d'intent, 4 al snapshot i un al membre, més PDO fake sense queries: **14 assercions previstes**. `sif/tests/run-uc088-legacy-pack-scoped-bypass-static.cjs`: **21/21 comprovacions de font PASS**, JS exacte de GitHub sobre 5 blobs vigents de la integradora en V8 amb dobles de lectura. Les proves PHP natives amb checkout complet, MySQL8 i Redsys **NO EXECUTADES/ajornades**. Sense DDL, flags, pagaments reals ni desplegament.

**Estado:** correcció d'un bypass fail-closed, no finalització global del fraccionament. Pendent: alimentació de `BILLING_RECIPIENT` per inscripció, UX específica de cada pagament, ledger de segones fraccions i intents bancaris separats.
