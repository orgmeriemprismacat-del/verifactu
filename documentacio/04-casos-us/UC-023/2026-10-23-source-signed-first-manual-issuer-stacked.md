# UC-023 — primera fracció MANUAL: emissor atòmic i font signada (23/10/2026)

**Base del lot:** PR #929, HEAD `0a0751fe1a68fd19e22f0f60b9903735510fc0ed`, sense tocar-ne cap fitxer anterior. `main` inspeccionat: `0f26c771c20e01863a66637d59e715ebeece1566`. **Candidata apilada; NO integrada a main.**

**Estat:** implementats al codi els dos **adaptadors que faltaven** (escriptor F1+CHARGE canònic i ingesta durable de rebut signat externament). **NO VALIDAT E2E ni a banc real, i NO GO**. No s'ha fet merge, migració, DDL aplicat, FTP, desplegament, flags o provisió de claus. No canviar ni donar per integrades #903, #1022, #1145 o #929.

## Regla vigent i limitació fiscal

DEC-FRAC-2026-10-11-01..06 i el registre canònic de decisions: només una F1 per la part del cobrament real no coberta, amb la seva pròpia clau idempotent, CHARGE, assignació exacta i lot per matrícula. Si ja existeix factura/cobrament, revisar/reutilitzar l'original, mai emitir una nova factura a cegues. L'operació pot ser un avançament o posterior al començament, però el tipus fiscal E1 concret continua **PENDENT VALIDACIÓ FISCAL**. Una evidència signada pel nostre sistema no és prova bancària per si sola.

## Recorregut del codi nou

1. **Origen independent (fora de PAY/WEB/INTRANET):** un connector bancari o sistema comptable **aprovat**, amb accés real a extracte confirmat i custòdia immutable, normalitza exclusivament un moviment que ja ha comprovat contra l'operació/matrícula, conserva original i hash SHA-256, i signa amb una clau **privada Ed25519 que no resideix al SIF** els 18 camps canònics de `ManualFirstFractionSignedEvidenceSource::canonicalMessage()`. Un operari ni un formulari poden declarar unilateralment `CONFIRMED`.
2. **Entrada privada:** `sif/scripts/import-uc023-independent-receipt.php`, només CLI, llegeix de STDIN un JSON exacte amb `signed_receipt` i `signature_ed25519_hex`; sense paràmetres de cobrament, cap endpoint públic ni acceptació de DS_ORDER fals. `ManualFirstFractionIndependentReceiptIntake::authenticate()` verifica la signatura Ed25519 contra **clau pública d'un emissor autoritzat** i igualtat d'entorn, identificador de clau, actor/verificador, import, data, referència, matrícula, IDPAG i digest. La verificació criptogràfica és prèvia a obrir PDO.
3. **Persistència:** a MySQL 8 InnoDB en `manual_first_fraction_attested_receipt` (DDL `2026_10_23_000001_uc023_independent_attested_receipt.sql`, només versionat). Importador restringit escriu només INSERT, amb `EVIDENCE_ID` i `RECEIPT_REFERENCE` únics, signatura externa i MAC interna lligada als mateixos 18 camps; importador identificat per `IMPORTED_BY`. Duplicat idèntic és replay de només lectura, contradictori falla tancat; COMMIT ambigu necessita reconciliació. Drets del procés fiscal: **SELECT únicament**; importador independent: SELECT+INSERT, mai UPDATE/DELETE. Les autoritzacions SQL reals són un requisit d'entorn, no un fet provat per aquest codi.
4. **Lectura fiscal:** `ManualFirstFractionTrustedReceiptGate::withConfiguredIndependentEvidenceSource` de #929 carrega amb `SELECT ... FOR UPDATE` la fila, confirma MAC, equivalència exacta amb rebut i font congelada SIF, i inexistència de CHARGE/referència/F1 prèvia; el handoff controla transacció, permisos i errors amb `SAVEPOINT`.
5. **Emissió i cobrament:** `ManualFirstFractionApprovedSettlement` connecta el gate + `ManualFirstFractionAtomicHandoff` + `ManualFirstFractionCanonicalIssuer::asCallback()`. L'emissor revalida **de nou** l'evidència persistent sota lock i usa el **mateix PDO**, sense BEGIN, COMMIT, segon `TransactionRunner`, Redsys fictici ni segon escriptor de factura:
   - bloqueig de matrícula amb `EnrollmentPaymentFlowLockRepository`, operació comercial i història SIF;
   - rebutja qualsevol F1/coverage/CHARGE/referència preexistent;
   - `FiscalSequenceRepository::next` + `InvoiceRepository::lockChainState/createInvoiceGraph`: F1 immutable, línies, `fact_rels`, ALTA, hash/cadena, control i `fiscal_queue`;
   - `CommercialCourseInvoiceCoverageRepository::claim` i `CommercialOperationRepository::linkFirstInvoiceIfAbsent`, sense crear nova regla monetària;
   - `PaymentPayloadValidator` + `PaymentRepository::createPayment`: **un CHARGE**, claim global `BANK_REFERENCE`, una assignació `INSTALLMENT_PAYMENT`;
   - `InstallmentEnrollmentFundAllocationService::allocate`: **un lot `EXTERNAL_ALLOCATION`** per ID_INSC i línia fiscal;
   - `DocumentJobRepository::ensurePending` (PDF sense generar-lo abans de COMMIT), `ManualFirstFractionCanonicalInvoiceAudit` amb els repositoris operatiu i SIF canònics.
6. **Abans del COMMIT:** el handoff #929 continua afegint la seva auditoria d'evidència i executant `ManualFirstFractionAtomicPostcondition::assertPersisted`: factura E1/IVA/cobertura, F1+ALTA+cadena/cua, CHARGE/assignació/lot/claim/auditoria/evidència. Error o terminal contradictori: rollback. COMMIT ambigu o SAVEPOINT perdut: 503/RECONCILE, **no nou cobrament automàtic**. Després del COMMIT, projecció i comunicacions corresponen a #903; no es pressuposa SMTP/PDF/QR/AEAT ni un avís enviat.

## Seguretat, configuració i decisions d'operació

**TOTS ELS FLAGS NO ACTIVATS**, cal aprovació expressa abans de canviar-los:
- `SIF_ENV`: `development`, `test`, `preproduction` únicament; la font i emissor rebutgen producció.
- `SIF_UC023_INDEPENDENT_RECEIPT_IMPORT_ENABLED`: ingesta privada; no es defineix ni s'activa aquí.
- `SIF_UC023_MANUAL_ATTESTATION_READER_ENABLED`, `SIF_UC023_FIRST_MANUAL_ATOMIC_ENABLED`: bloquegen el settlement; no activar sense banc i fiscal validats.
- `SIF_UC023_EXTERNAL_SIGNER_PUBLIC_KEY_HEX` i `SIF_UC023_EXTERNAL_KEY_ID`: clau pública+ID de **connector extern aprovat**, mai clau privada o dades bancàries en Git.
- `SIF_UC023_MANUAL_ATTESTATION_KEY_ID` i `SIF_UC023_MANUAL_ATTESTATION_VERIFY_KEY_HEX`: MAC intern de 32 bytes en hex, custodiat fora Git, separat de la clau privada Ed25519.
- `SIF_UC023_APPROVED_EXTERNAL_VERIFIERS`: llista estricta (separada per comes) d'actors externs autoritzats; `SIF_UC023_IMPORT_ACTOR`: usuari de procés CLI auditat, configurat fora de Git.
- En #929, rols `SIF_INVOICE_ISSUE_WRITE_ROLES` + `SIF_INSTALLMENT_PAYMENT_WRITE_ROLES`, identitat HMAC del caller SIF i schema MySQL exactament correcte. El runtime fiscal no ha de tenir permís INSERT/UPDATE/DELETE sobre la taula d'evidències.

**PENDENT DECISIÓ / PROVISIÓ EXTERNA (bloqueig real):** quin banc/API d'open banking, alimentador de conciliació o ERP comptable serà autoritat per `BANK_RECONCILIATION`/`ACCOUNTING_RECEIPT_VERIFIED`; com comprova confirmació, cancel·lació/devolució, referències compartides, titular, permisos, custòdia/retenció i rotació Ed25519. La signatura només prova qui ha emès l'atestació, no que el banc li hagi donat les dades correctes. Sense un productor independent que validi un moviment real, **no hi ha una font bancària desplegada/confirmada**, encara que l'esquema i l'importador siguin executables. No aprovar autoritat a partir del formulari o d'un simple CSV sense origen.

## Proves i dependències

- Runner pur nou `sif/tests/run-uc023-independent-signature-no-db.php`: fixture Ed25519 sintètic, atestació comptable i bancària vàlida, negatius de falsificació, modificació d'import, entorn, identificador de clau, dades buides i signatura absent.
- Runner nou `sif/tests/run-uc023-first-manual-issuer-preflight-no-db.php`: comprovacions negatives abans de fer SQL, utilitzant PDO sintètic que no disposa de connexió.
- **Revisió estàtica feta**: nou fitxers additius sobre #929, comprovació SQL vs INSERT (**22 columnes, 22 placeholders, totes presents al DDL**), mateixa transacció sense COMMIT/BEGIN a l'emissor, dependències canòniques invocades. **No són tests PHP executats.**
- **NO EXECUTAT:** lints PHP dels nous fitxers en checkout real; runners PHP, MySQL 8, dos processos, índexs/permisos reals, prova amb firma d'un banc real, integració signada HTTP, callbacks, fixtures bancàries reals, emissió F1 efectiva, AEAT/QR/PDF/SMTP, DEV/PRE/PROD.
- `main` i #929 estan divergits; la PR apilada no incorpora canvis de #903, #1022, #1145 ni desplegaments. Cal provar/conciliar les modificacions d'InvoicePayloadValidator de main abans de qualsevol GO.

**Estat distingit:** CONTRACTE I CODI D'ADAPTACIÓ IMPLEMENTATS EN BRANCA; PROVAT EN ENTORN = NO; FONT BANCÀRIA REAL AUTORITZADA = NO; VALIDACIÓ FISCAL = PENDENT; INTEGRAT/DEPLOY = NO; UC-023 GLOBAL = PARCIAL / NO-GO.

## Revalidació de desenvolupament del 23/10 — consistència de dades i reintents

**Nou guard de contracte comercial:** `ManualFirstFractionCommercialAmountGuard.php`, amb runner pur `run-uc023-commercial-amount-guard-pure.php`. Recalcula, abans de la seqüència fiscal, el repartiment exactament en cèntims de l'import base, descompte i net des dels imports comercials bloquejats per `CURS`. Per a `CURS_PAYMENT`, exigeix `PRICE_SNAPSHOT_JSON` amb `source=legacy_pending_balance`, `contract_total`, `contract_gross` i `contract_discount`; una instantània llegada sense els dos últims camps és **REVIEW_REQUIRED/409**, no un preu inventat. Comprova una sola línia producte d'INSCRIPCIO, destinatari de matrícula, net i cèntims exactes.

**Importació durable:** `ManualFirstFractionIndependentReceiptIntake::persist` no interpreta un `commit() === false` o una excepció durant COMMIT (inclòs replay) com un reintent segur. Resposta `503/RECONCILE` amb verificació de referència; l'INSERT comprova el resultat i la lectura anterior comprova la forma de files. Aquesta defensa no substitueix índexs únics ni privilegis SQL.

**Ordre verificat estàticament en el HEAD:** revalidació externa bloquejada → lock d'INSCRIPCIO i contracte comercial → paritat gross/discount/net → consulta d'històric / idempotència → validador fiscal → numeració/graph ALTA+cua → claim de cobertura → CHARGE+claim bancari → assignació → lot EXTERNAL_ALLOCATION → outbox PDF → auditoria F1 → auditoria PAYMENT/postcondició #929 → únic COMMIT del handoff. Cap nova ruta HTTP, cap segon COMMIT de l'emissor.

**Estat diferenciat de tancament:** implementat en branca el servei F1+CHARGE/assignacions i el **contracte d'ingesta d'evidència signada**; no hi ha defectes addicionals detectats per la revisió estàtica actual. No és una font bancària *operativa i autoritzada* sense un emissor extern independent amb identitat/grants/custòdia validats. La integració de UI/consumidor de #903 i snapshots CURS_PAYMENT històrics continua fora d'aquest lot. **Les proves d'entorn continuen expressament AJORNADES**, sense convertir-les en PASS. La PR és DRAFT i no s'ha fet merge ni activació.
