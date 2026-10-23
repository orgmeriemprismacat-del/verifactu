# UC-023 · verificació de la candidata d'ingesta+emissor (23/10/2026)

**Base:** PR #929 HEAD `0a0751fe1a68fd19e22f0f60b9903735510fc0ed`. `main` verificat `0f26c771c20e01863a66637d59e715ebeece1566`. **Només codi en branca, sense merge ni deploy.**

## Revisió estàtica efectuada (no confondre amb PHP o SQL executat)

- 9 paths nous propis, sense modificar cap arxiu de la PR #929, original/ o codi-drive/. Comparació Git inicial: 14 commits ahead/0 behind sobre la base #929 abans de les darreres notes.
- L'INSERT d'evidència independent conté **22 columnes i 22 placeholders**: cadascuna de les columnes apareix al DDL versionat; `RECEIPT_REFERENCE` i `EVIDENCE_ID` tenen claus úniques, taula InnoDB.
- El compositor invoca la font configurada de #929 i passa una closure de `ManualFirstFractionCanonicalIssuer` al `ManualFirstFractionAtomicHandoff`. El nou emissor no fa `beginTransaction()`, `commit()` ni crea `TransactionRunner`: propietat del COMMIT exclusiva del handoff.
- L'emissor requereix signatura MAC d'una fila persistida `FOR UPDATE` **fins i tot si algú crida directament el callback**; comprova referència, IDPAG, matrícula, import, data, mètode, banc, evidència ID/digest abans de numeració.
- Ordenació de repositoris al codi: `EnrollmentPaymentFlowLockRepository` → operació i absència d'històric → `InvoicePayloadValidator` → `FiscalSequenceRepository` → `InvoiceRepository::createInvoiceGraph` → `CommercialCourseInvoiceCoverageRepository::claim` → `PaymentRepository::createPayment` (claim bancari) → `InstallmentEnrollmentFundAllocationService::allocate` → document_job → auditoria F1 → auditoria de pagament i postcondició de #929.
- La CLI importadora exigeix un envelope signat per clau **privada Ed25519 externa**, compara clau pública i verificador allowlisted, no accepta arguments d'usuari o secrets al command line, rebutja `SIF_ENV=production` i no expose dades personals a stdout.
- Lectura del DDL i de l'INSERT exactament des dels Git blobs; revisió simple de parèntesis/claus de codi **no és `php -l`**. El fet que un servei existeixi **no demostra** que l'emissió sigui funcional end-to-end.

## Blobs exactes auditats

| Fitxer | Git blob |
|---|---|
| `ManualFirstFractionCanonicalIssuer.php` | `2237ba70d14315c0cc5a648fe14e15dfa077f242` |
| `ManualFirstFractionCanonicalInvoiceAudit.php` | `1c9853159b05da0bc55eeee608d1901a6b959611` |
| `ManualFirstFractionIndependentReceiptIntake.php` | `582081cdd30f3a79857152d3af2f64c416f72f5c` |
| `ManualFirstFractionApprovedSettlement.php` | `620371cb59b59fb60ffd59bd403ccdf0d6458dc8` |
| `import-uc023-independent-receipt.php` | `d5011c926e64baf1656cba8fb88791274e771f28` |
| `2026_10_23_000001_uc023_independent_attested_receipt.sql` | `b765bd14fd1e8bc6a02a17878a3a63388903a2db` |
| `run-uc023-independent-signature-no-db.php` | `fbc4c295b7f91afc9d9e7d3a0e6f4dd993c015ab` |
| `run-uc023-first-manual-issuer-preflight-no-db.php` | `2879ed8158343fe63375caa5901f054fd8c9f922` |

## Tests definits però NO EXECUTATS

- `php -l` dels 7 nous fitxers PHP: **NO EXECUTAT** en checkout de repo; no s'atribueixen resultats sintàctics automàtics.
- `php sif/tests/run-uc023-independent-signature-no-db.php`: **NO EXECUTAT**. Fixtures públiques sintètiques generades a temps de prova, signatura Ed25519 vàlida i negatives (signatura falsificada, import alterat, clau incorrecta, producció, procedència no autoritzada, extras, mancança banc, etc.).
- `php sif/tests/run-uc023-first-manual-issuer-preflight-no-db.php`: **NO EXECUTAT**. FakePDO només valida denegacions abans de tocar SQL; no seria una prova d'emissió.
- `bash sif/tests/run-uc023-first-manual-atomic-offline.sh` (#929) i `php sif/tests/run-uc023-...` (#929): **NO REEXECUTATS** per aquesta candidata, no heretar PASS històrics.
- **MySQL8 i dues sessions NO EXECUTATS:** DDL a sif_test sintètic, grants separats, prova de SELECT/FOR UPDATE, firma amb clau independent, custòdia original, col·lisió de referència, rollback després de F1, concurrència RedSys/manual, fallada després de CHARGE, AEAT outbox, PDF job, replay/commit ambigu, bloqueig quan la matrícula té F1 prèvia.
- **HTTP/HMAC, UI, banc/ERP, SMTP, PDF/QR, AEAT, DEV/PRE/PROD:** NO EXECUTAT / no provisionat.

## Bloquejos de GO

- No hi ha cap connector **real autoritzat** (banc/ERP) que hagi validat moviment i signat l'envelope en nom del col·lector. La clau externa no està provisionada, ni els secrets, permisos, migració o flags; per tant el resultat no acredita cap transferència real.
- Fiscalitat E1 i classificació d'anticipament/postprestació sotmeses a assessorament. El signat de l'origen no substitueix el dictamen fiscal.
- L'assemblatge actual de #929 rep snapshots comercials/fiscals marcats com a SIF congelats; la seva **procedència efectiva** s'ha d'acreditar a la integració d'entrada abans d'habilitar el settlement.
- #929 està molt darrere del main revisat; reconciliar el validador fiscal actual i compatibilitat amb #903 (consumidor/postcommit), #1022/#1145 (diagnòstic) i #702 (lifecycle).
- **Sense merge, DDL aplicat, flags, secrets, dades reals, FTP o deploy.**

**Conclusió precisa:** adaptador fiscal i ingesta signada = **IMPLEMENTATS EN BRANCA**; validació conjunta, font bancària real i GO = **PENDENTS / NO EXECUTATS**. UC-023 global = PARCIAL/NO-GO.

## Revalidació additiva (23/10/2026) — controls estàtics sobre blobs remots

- Emissor `ManualFirstFractionCanonicalIssuer.php` blob `c03d9fdae25e648f614ba919deea7aa639f71b41`: emissió F1 canònica, CHARGE, claim, cobertura i lot sobre **el mateix PDO**; cap `beginTransaction()`/`commit()` propi. Relectura bloquejant HMAC externa i guard comercial `ManualFirstFractionCommercialAmountGuard` **abans** de `FiscalSequenceRepository::next`.
- Guard comercial blob `23f1b6f13f71aeeb33cc930b0cac629221862836`: comprova quantia neta, import base, descompte i origen de matrícula contra el contracte comercial sota lock. El runner `run-uc023-commercial-amount-guard-pure.php` blob `2781b41029767b24edffb3f7e9c76cc9508e3b69` aporta casos positius i negatius, **NO EXECUTAT**.
- Importador `ManualFirstFractionIndependentReceiptIntake.php` blob `5e98eac7c4212f4e896b587dfd9c0d16340ba68e`: signatura externa Ed25519, clau pública autoritzada, importador segregat, sense secrets, COMMIT ambigu (inclòs replay) → `503/RECONCILE` i verificació de resultat INSERT.
- **24 comprovacions estructurals inspeccionades, 24 PASS de lectura estàtica**: cap connexió externa o mutació sobre dades reals; no equivalen a `php -l` ni a suite funcional. L'afirmació de 24 PASS es refereix a inspecció de fragments/ordre i fitxers GitHub i **no** a casos PHP executats.

**Límits respectats:** les proves d'entorn estan AJORNADES per instrucció expressa. No s'ha executat el SQL, MySQL8, dues sessions, HMAC real, bank provider, emissió contra BD, AEAT/PDF/QR, FTP ni desplegament. Els runners purs es deixen versionats per execució posterior; **sense PASS funcional atribuït**. La signatura d'un col·lector no acredita per si sola que existeixi un moviment real fins que l'operador bancari/comptable estigui autoritzat i provisionat.
