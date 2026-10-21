# UC-088/06 — Consentiment fiscal d'un receptor per cobrament PACK (21/10/2026)

**Font propietària:** [PR #856](https://github.com/orgmeriemprismacat-del/verifactu/pull/856) — `PackRecipientScopedPaymentConsentPolicy`, runner PHP i static JS. **Base reconciliada:** `main@e97d239b3d015990aad70b7411b7ee55629d55ae`. **Norma aprovada:** DEC-UC088 un únic receptor fiscal per `CHARGE/UUID_PAYMENT`, encara que el mateix `IDPAG` inclogui compres per receptors diferents.

## Necessitat i contracte

La confirmació fiscal PACK històrica permet un únic `billing` per `IDPAG`; això **no** és autorització per imputar a un mateix cobrament inscripcions de receptors fiscals diferents. La nova classe **pura i no connectada a API/Redsys** `sif/src/Service/PackRecipientScopedPaymentConsentPolicy.php` exigeix una confirmació PAY→SIF amb:

- `billing` complet del receptor fiscal, `payer` declarat **diferenciat** i `confirmed_at` recent; es revalida amb `PackBillingConfirmationPolicy::normalize` i `CourseBillingConfirmationPolicy` de **main**, amb `FiscalRecipientIdentificationBoundary` i límit Unicode AEAT **120**. Tipus `IDOtro` segueix **OFF**.
- `pack_scope` complet amb `idpag`, `pack_id`, `amount`, `inscription_ids` i empremta `snapshot_sha256` del checkout PAY reconstruït. Cap canvit de membre o import pot fer-se sense revalidació.
- **Nou `recipient_payment_scope` explícit:** `idpag`, `pack_id`, `recipient_key` (un sol NIF canònic), `receipt_amount`, `inscription_ids` seleccionats i el mateix `snapshot_sha256` del PACK complet. La confirmació global antiga **sense aquest camp** falla tancada.
- Una fracció real calculada per `PackRecipientPaymentSlicePlanner` de #1203 a partir de dades declarades com a bloquejades/conciliades al SIF. El policy fa `selectPayment`, comprova `idpag`, NIF del `billing` contra `recipient_key`, import i inscripcions **exactes** —i que els membres seleccionats formen part del PACK signat—, no una relació més àmplia ni una operació d'un altre receptor.

El resultat és un candidat immutable amb dades fiscals, pagador, membres, assignacions en cèntims i una empremta SHA-256 canònica. **Aquesta empremta no és una signatura ni atorga drets legals de facturació.** El servei futur haurà de verificar l'autorització i la titularitat fiscal efectiva, tornar a llegir sota locks el saldo SIF i persistir l'intent bancari per receptor amb `DS_ORDER` propi. Aquest policy **no** guarda consentiment a BD, no emet factures, no reserva pagaments ni envia a AEAT.

## Per què la promoció és selectiva

La PR #856 conserva una versió històrica de `CourseBillingConfirmationPolicy` amb un límit de nom de **150 bytes/caràcters** i sense totes les validacions XML actuals. Això és **SUPERAT PARCIALMENT** per `main@e97d239b3d015990aad70b7411b7ee55629d55ae`, on la política canònica fa 120 Unicode i text XML-safe. El test estàtic falla correctament si es considera tota la branca #856 com a runtime. A la PR d'integració, només es promocionen els **tres fitxers nous**, i es reutilitzen totes les dependències fiscals actuals de `main`, preservant la decisió i #1179/#1197.

## Proves i estat

- `sif/tests/run-uc088-pack-recipient-scoped-consent-no-db.php`: suite PHP preparada que construeix dos receptors i dos cobraments per un mateix IDPAG, pagador separat, import exacte i SHA estable. Rebutja absència del nou scope, canvi de NIF/receptor, barreja d'inscripcions, membres aliens al PACK signat, quantitat/hashes alterats, nom de 121 caràcters, controls Unicode, pagador fals, confirmació caducada i sobrepagament entre receptors.
- `sif/tests/run-uc088-recipient-payment-consent-static.cjs`: **23/23 PASS**, JS exacte de GitHub executat amb V8 aïllat sobre el codi propietari nou i les dependències **actuals de main**, no els validadors antics de #856.
- **NO EXECUTAT / AJORNAT:** runner PHP natiu amb checkout complet, HTTP/HMAC de PAY a SIF, MySQL8/locks, consentiment legal/eligibilitat, Redsys, PDF/QR, AEAT, SMTP, DEV/PRE i release. No s'afirma que la suite PHP passi sense executar-la.
- **No s'ha habilitat ni afegit cap endpoint, escriptor, flag, DDL, migració, càrrec ni desplegament.**

**Pendent global abans d'UC-087/088 GO:** productor autoritzat de receptors `BILLING_RECIPIENT` a cada inscripció amb prova de dret fiscal, lector ledger-aware de segones fraccions, escriptor de `DS_ORDER` i `UUID_PAYMENT` independents amb idempotència/callback, i proves funcionals/AEAT. La política nova només fa explícita i verificable la selecció abans d'aquests efectes.
