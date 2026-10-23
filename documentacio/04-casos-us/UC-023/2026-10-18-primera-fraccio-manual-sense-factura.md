# UC-023 — Primera fracció manual sense factura (18/10/2026)

**Estat:** prevalidació de codi publicada a la PR #929 i barrera de l'AJAX genèric publicada a la PR #903. **Emissor fiscal manual atòmic: encara NO IMPLEMENTAT.** Sense merge, migració, desplegament, FTP o flags. Cap criteri fiscal nou aprovat.

## Fonts i regles

Main revisat inicialment: 3c5a869d487c6e66fc980ccf50a9700239af5a7f. Consultats AGENTS.md, protocol, registre de decisions, DEC-FRAC-2026-10-11-01..06, dossiers, #655, #929, #903 i #702. DEC-INT-FRAC-2026-10-11-01 continua PROPOSADA i PENDENT VALIDACIÓ FISCAL.

El càlcul de cobertura es reutilitza del ConfirmedReceiptInvoiceRoutingPolicy integrat a main (Git blob 71525c2c8c6508de45353a4d9f9cbf7589af0017). L'emissor fiscal atòmic existent per CURS, InvoiceService::issueCourseInstallmentInvoice, i CommercialCourseInvoiceCoverageRepository exigeixen actualment rebut Redsys validat. No es pot fer passar una transferència pel circuit Redsys inventant DS_ORDER.

## #929: nova frontera pura i executable

Fitxer: sif/src/Service/ManualUncoveredInstallmentPreflight.php (Git blob 9f2e2a9d2f83bec2d5c7c13a0aa8523d741cf764).

El mètode inspect requereix, procedents de fonts autoritatives sota locks, matrícula exacta, IDPAG, UUID_OPERATION, NIF fiscal, classificació explícita ADVANCE/POST_SERVICE, contracte comercial, cobrat anterior, rebut real confirmat, data vàlida, referència immutable, mètode MANUAL/TRANSFERENCIA i banc corresponent. Recalcula la cobertura anterior amb la política comuna i comprova que l'esborrany nou no dupliqui cap import: 40/90 implica F1 de 40, i una factura de 30 amb 20 cobrats més rebut de 50 implica 10 a la F1 anterior i F1 nova només per 40.

Comprova que l'esborrany fiscal F1 té un únic origen INSCRIPCIO, receptor correcte, identitat fiscal idempotent, CHARGE de l'import íntegre, tipificació INSTALLMENT_PAYMENT, línia positiva i descomptes negatius exactes sense origen aliè. Mai usa floats ni dedueix diners de l'estat acadèmic.

El resultat és sempre PREPARED_AWAITING_VERIFIED_MANUAL_FISCAL_ISSUER, amb requires_atomic_issuer=true i imports/referències planificats. **No certifica un banc ni autoritza una qualificació d'IVA; no crea F1, pagaments, lots, PDF, correus ni AEAT.** No pot ser utilitzat com un GO d'emissió fiscal. L'emissor MANUAL real ha de verificar la font sota bloqueig i escriure F1 + CHARGE + N assignacions + lots + auditoria en una transacció, preservant tota la cadena fiscal i els replays.

**SUPERADA PARCIALMENT PER aquest lot (només en branca):** l'absència d'una validació tipificada de l'esborrany de primera fracció manual. **No superada:** la falta d'atestador de rebut real i d'emissor manual atòmic.

## #903: el canal genèric no és un fallback

Nou fitxer intranet/Uc023FirstFractionIssueGuard.php (blob 04edc0441d2c51ce551ba3e608cc929bdb41c06d), invocat des de l'AJAX propietari abans de qualsevol issueInvoiceWithPayment. Torna 409 per ISSUE_AND_PAY amb is_installment o amb assignació INSTALLMENT_PAYMENT o marcador de cobrament mixt de CURS. Rebutja també valors de marca no booleans. La via de factura íntegra ordinària es preserva; els 503/410 es mantenen intactes. No implementa un emissor alternatiu ni autoritza saltar-se la validació de fiscalitat.

## Proves realment executades

- Fitxer de prova de la política: sif/tests/Unit/ManualUncoveredInstallmentPreflightTest.php, blob 37fda9bf579e64f314b83814271dbde3270eeff1. PHP CLI 8.4.24, lints PASS, **4 mètodes PASS/0 FAIL**, incloent primer rebut, mixt i 15+ mutacions negatives. Codi de política i prova byte-identical al Github publicat. El ConfirmedReceiptInvoiceRoutingPolicy del runner local és byte-idèntic al blob 71525... de main. Assert i SifException del harness són dobles; no és MySQL.
- Prova independent #903: intranet/tests/uc023-first-fraction-issue-guard-test.php, blob f6678874c3d846cf09d2f6a1cf55b9126f064019. PHP CLI 8.4.24, 2 lints PASS i **8 comprovacions PASS/0 FAIL**, amb els dos blobs exactes.
- NO EXECUTAT: suite PHP completa del repositori, MySQL 8, dues sessions, reconciliació/replay transaccional, banc real, autenticació HTTP/HMAC després de 503, factura fiscal, XML/AEAT/PDF/QR, SMTP, entorns i desplegament.

## Dependències pendents sense duplicar propietaris

La integració del lector d'evidència de transferència real i l'emissor fiscal MANUAL ha de ser una ampliació deliberada del contracte del SIF, preservant el camí Redsys existent i evitant competir amb #852 (InvoiceService) i els fronts de lifecycle #702. La #903 és propietària del consumidor i del 503; la #929 del cobrament de fraccions; #1022 dels diagnòstics. Els canvis d'obligació, descompte, receptor i qualificació fiscal necessiten decisions/evidències pròpies. Un avís o projecció fallit no autoritza tornar a cobrar.
