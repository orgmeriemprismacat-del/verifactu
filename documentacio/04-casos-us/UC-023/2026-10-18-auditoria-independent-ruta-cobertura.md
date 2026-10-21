# UC-023 — Auditoria independent de cobertura i traça (18/10/2026)

**Abast:** cobrament fraccionat sobre factura SIF existent, i frontera de primera fracció manual sense factura. Dependències UC-002/014/020/006 només en la mesura que intervenen en la mateixa traça econòmica. **Desenvolupament global: PARCIAL; activació: NO-GO.** Aquest dossier no substitueix les PR propietàries.

## Tall i decisions consultats

- main: 6d7e5b1195bd6b6c7a79166f973bcdd3b176fec6, revalidat 18/10/2026.
- PR #929 OPEN/DRAFT: aebbbcadbe61c40128ec73c36557c49157db4621 (servei i connector UC-023).
- PR #903 OPEN/DRAFT: 763ea826904b1566cafa87427423fb2cbb310867 al tall de la revalidació (consumidor INTRANET, avís i projecció).
- PR #1022 OPEN/DRAFT: 7bc3972ed3a00a1ed4736c69d2cfd3d90fbef31f (SQL de diagnòstic només lectura).
- AGENTS.md: blob 8ece6077a291e927a528219a3fc70a4564fadaef; protocol: cbaed7b42c4f4134b3d9ecce75b8af2ecc1c63da; registre de decisions: d25d5f23ddf7d0b45e194f7cf3a40db47230ea67; DECISIONS-FRACCIONAMENT: 1138901b8c50c0509c0cb8d7f348af2787dd7a06.
- DEC-FRAC-2026-10-11-01..06: rebut econòmic confirmat, no duplicar cobertura fiscal, conservar descomptes i fons. DEC-INT-FRAC-2026-10-11-01: PROPOSADA / PENDENT VALIDACIÓ FISCAL; no s'aprova en aquest canvi.

## Recorregut executable i límits

1. En main, intranet/ajax/alumnes/efectuarPagament.php (blob d79af654a4caccc6764b646f9cd3649641b5d4b8) retorna **503 incondicional** a l'inici. La lògica situada després de la barrera no és funcionalitat operativa.
2. SifPaymentWorkspace prepara identificador immutable, import i destinació. La font equivalent de codi-drive i el fitxer de main són byte-idèntics (blob 06d007416e9bbb8e924ebd4006e7bc3d97d63867).
3. Només a #903, is_installment=true deriva el mateix payload a SifInternalInstallmentClient; sense el mòdul de #929, 503. Es preserven permisos, CSRF, relectura i reintent de la mateixa comanda. El cobrament ordinari no és un fallback per a fraccions.
4. Només a #929, el client dedicat és l'adaptació del codi-drive, amb pins HTTPS/entorn/path i transport compartit. El receptor SIF existent a main (sif/public/api/payments/installment.php) autentica HMAC i actor i crida InternalInstallmentPaymentGateway. La nova variant de #929 preserva la identitat de payload, valida rol, factura activa, matrícula exacta, import i família fiscal, i reaprofita PaymentService amb InstallmentEnrollmentFundAllocationService durant la mateixa transacció.
5. Cal comprovar conjuntament payment_transaction, payment_allocation, el lot EXTERNAL_ALLOCATION per matrícula, fact_rels, payment_action_event, operational_event i sif_audit_event. Projecció WEB i outbox/notificació depenen del front #903; reversions i altres operacions del lifecycle depenen de #702 i els seus fronts.
6. Errors previstos: 403 d'actor/rol; 422 de forma i identitat; 409 de família fiscal, saldo o lot inconsistent; 503 de mòdul/canal inactiu; 410 en vies retirades. Resposta ambigua obliga a recuperar la mateixa identitat: **no** crear un altre CHARGE. Replays històrics sense lot poden requerir REVIEW_REQUIRED, no backfill automàtic. Un error de correu o projector no autoritza repetir el cobrament.

## Regla fiscal i funcionalitat absent

La política de main sif/src/Service/ConfirmedReceiptInvoiceRoutingPolicy.php (blob 71525c2c8c6508de45353a4d9f9cbf7589af0017) calcula, sense mutacions, la cobertura d'un rebut confirmat sobre una instantània SIF completa, bloquejada i conciliada.

| Contracte i cobertura | Rebut nou | Resultat calculat |
| --- | --- | --- |
| Total 90, sense F1 ni cobraments | 40 | Nova F1 candidata de 40, no dels 50 pendents |
| F1 existent de 90, 50 cobrats | 40 | Assignar 40 a la F1 existent, sense F1 nova |
| Total 100, F1 de 30 amb 20 cobrats | 50 | Assignar 10 a F1 anterior i 40 a F1 nova |

**El planificador no emet F1 ni certifica cap transferència.** #929 té ManualUncoveredInstallmentPreflight, que retorna PREPARED_AWAITING_VERIFIED_MANUAL_FISCAL_ISSUER; #903 bloqueja la drecera ISSUE_AND_PAY genèrica. Falta encara font verificable del rebut manual i emissor fiscal manual atòmic que revalidi sota locks i conservi F1 + CHARGE + assignacions + lots + auditoria. La comprovació Redsys no es pot falsificar amb DS_ORDER inventat. PENDENT VALIDACIÓ FISCAL per a les excepcions legals i el contracte d'emissió.

## Matriu de consolidació

| Fitxer o àmbit | Estat | Acció |
| --- | --- | --- |
| intranet/SifPaymentWorkspace.php | JA CONSOLIDAT, mateix blob que codi-drive | No copiar |
| intranet/ajax/alumnes/efectuarPagament.php | SUBSTITUÏT/PROTEGIT a main amb 503 | Respectar #903 |
| intranet/SifInternalInstallmentClient.php | ADAPTAT EN BRANCA #929, ABSENT a main | No crear clon |
| sif/src/Service/ManualInstallmentPaymentService.php | BASE a main; correccions EN BRANCA #929 | No sobrescriure |
| sif/src/Service/ManualInstallmentPaymentPayloadBuilder.php i InternalInstallmentPaymentGateway.php | BASE a main; adaptacions EN BRANCA #929 | No sobrescriure |
| sif/src/Service/InstallmentEnrollmentFundAllocationService.php | JA A MAIN; writer compartit | No duplicar |
| sif/src/Service/ConfirmedReceiptInvoiceRoutingPolicy.php | JA A MAIN | Afegir només regressió independent |
| Diagnòstic SQL UC-023 | EN BRANCA #1022 | No duplicar |
| README de UC-023 | EN BRANCA #929, absent a main | No crear índex competidor |
| Fitxa i UML de documentacio-pendent-validacio | HISTÒRIC PENDENT REVALIDACIÓ | No promocionar sense contrast |
| original/ | FONT IMMUTABLE; no s'ha justificat una còpia operativa concreta en aquest lot | PENDENT DETERMINAR selectivament |

## Codi, proves i continuació

Nou runner: sif/tests/run-uc023-confirmed-receipt-routing-audit-pure.php. Inclou 14 grups independents de primera factura, factura prèvia, rebut mixt, ordre de cobertura, replay, PREINVOICE_REQUIRED, duplicats, import amb més de dos decimals, referència i IDPAG. No fa DML, enviaments o HTTP. Executar en un checkout complet amb PHP: php sif/tests/run-uc023-confirmed-receipt-routing-audit-pure.php.

**PASS executat (PHP CLI 8.4.24, aïllat):** 14 grups de regressió, 14 PASS / 0 FAIL, exit 0, i lint del runner PASS. El runner i la política es van executar amb bytes coincidents amb els Git blob `94320576f7ffc1eb98174948c316c408da3d2ce5` i `71525c2c8c6508de45353a4d9f9cbf7589af0017`; es va usar autoloader mínim i un doble local de `SifException`, **no** la infraestructura real del repositori. [Evidència detallada](../../05-proves-i-evidencies/UC-023/2026-10-18-independent-routing-php84.md). **CI GitHub NO ACREDITADA:** workflows del HEAD `dd0b5bc8fed61152c678475ba10f03ef51fda460` marcats `failure`; els jobs `mysql-receipts`, `pure-contracts` i `php-and-sif-tests` han retornat `steps=[]`, per tant no es pot atribuir el fracàs a un cas de prova determinat ni comptar una suite CI com executada. **NO EXECUTAT en aquest lot:** suite amb autoload/excepció reals, MySQL i rollback de dues sessions, HMAC/nonce HTTP, navegador, SMTP, PDF/QR, AEAT i DEV/PRE/PROD. Els PASS de les PR propietàries són evidència separada de branca.

La regressió complementa però no completa el codi UC-023. Per tancar desenvolupament cal consolidar #929 + #903 i dependències sense solapament, i resoldre emissor manual absent sota un únic propietari. Després: configuració privada, dades, migracions autoritzades i proves d'entorn separades. Cap merge, FTP, DDL, dada real, desplegament o flag en aquest canvi.

## Continuació 18/10/2026 (02:59 Europe/Madrid) — nous HEAD i origen real de rebut

Main revisat: 2d5d100555bb26e1e9e84a96ce5d5136bb31c919 (97 commits posteriors al tall inicial; no són 97 canvis UC-023). PR #929 OPEN/DRAFT @262426e9225fffe5a143dd88b8618bce0ec2efbd; #903 OPEN/DRAFT @145ab9cbb0103b01a3f6d6c8ae11ef928b94131c; #1022 OPEN/DRAFT @7bc3972ed3a00a1ed4736c69d2cfd3d90fbef31f. La política ConfirmedReceiptInvoiceRoutingPolicy de main conserva Git blob 71525c2c8c6508de45353a4d9f9cbf7589af0017.

### Codi recent propietari que no es duplica

- #929 ha afegit ManualFirstFractionTrustedReceiptGate.php (blob 8dcaa1f08f95e6a97f18cb587bbad80109e843a0): exigeix PDO en transacció, un loader injectat de font bloquejada i independent i coherència del rebut, i reutilitza ManualUncoveredInstallmentPreflight. Torna PREPARED_AWAITING_ATOMIC_MANUAL_ISSUER amb has_issued_invoice=false, has_registered_charge=false i has_written_funds=false. El loader productiu acreditat i emissor F1/CHARGE atòmic continuen ABSENTS.
- #929 ha connectat sif/public/api/payments/installment.php (blob d186d1144c80ff3c191be1598443f67919b6b302) al projector opcional de #903 DESPRÉS de gateway->register confirmat, conservant ok, uuid_payment i retry_payment=false en errors de WEB. #903 inclou CourseInstallmentFamilyWebProjection i CourseInstallmentFrozenContractGuard. Tot encara en branca: cap E2E ni merge acreditats.
- Main conté sif/src/Service/BankReceiptPaymentService.php (blob c55758c496ed7df0b1d8165c262beffef4030310) i sif/public/api/payments/bank-receipt.php (blob f4c308f9e72001b0468cdb9d8799a6d034c6445e), però la ruta EXIGEIX assignacions a factures existents i produeix INVOICE_PAYMENT. No és un atestador independent de transferència abans de F1. El claim global payment_external_receipt_claim garanteix identitat d'un cobrament registrat, no verifica un apunt bancari. Cap reutilització com a prova de primera fracció.

### Increment independent de CI

Sense tocar cap servei o connector propietari, .github/workflows/confirmed-receipt-routing.yml s'ha ampliat amb el nou runner (filtres push/PR, php -l i execució). No és un PASS de GitHub Actions: els jobs sense steps útils continuen CI NO ACREDITADA. La comprovació continua disponible com a PHP pur després de la integració.

### Bloqueig de codi vigent

Falta una font econòmica verificable del rebut MANUAL, llegida sota bloqueig amb traça, més l'emissor fiscal MANUAL que faci F1 + CHARGE + N assignacions + lots + auditoria de forma atòmica. DEC-INT-FRAC-2026-10-11-01 resta PROPOSADA/PENDENT VALIDACIÓ FISCAL. Ni formulari INTRANET, ni bank-receipt sobre F1, ni DS_ORDER artificial omplen aquesta dependència. No s'han fet migracions, canvis de dades, flags, FTP, desplegament ni merge.

## Revalidació final de fronts concurrents del 18/10/2026

En el darrer tall de lectura main continua `2d5d100555bb26e1e9e84a96ce5d5136bb31c919`. Les branques han avançat novament: #929 `d423613c2138a5933b6fa7f7d499eb9456af612a` i #903 `d3b64b7929af8c12ea0d310c1680bcec22240ef2` (totes dues OPEN/DRAFT, no integrades). #1022 resta al HEAD `7bc3972ed3a00a1ed4736c69d2cfd3d90fbef31f`.

La comparació incremental de #929 des del tall `262426e...` mostra modificacions als seus serveis ManualFirstFractionTrustedReceiptGate, ManualUncoveredInstallmentPreflight, ManualInstallmentPaymentService i identitat de rebut i a les proves corresponents. La nova gate (blob `50c711fe730199c6f517103adc88d4ab418d5ebd`) també prohibeix DS_ORDER fals en l'evidència bancària. La prevalidació i el servei continuen sense emetre una primera F1 MANUAL: el retorn declara `has_issued_invoice=false`, `has_registered_charge=false`. El loader real aprovat i emissor atòmic segueixen pendents. Les proves noves d'aquesta branca NO S'HAN REEXECUTAT en aquest lot.

La comparació incremental de #903 des de `145ab9c...` mostra només `intranet/js/uc002-legacy-modal-consumer.js`. No representa integració a main ni altera el propietari fiscal. El nostre lot continua acotat a un runner pur, cablejat CI i documentació; s'han preservat íntegrament els fitxers d'aquests fronts.

## Continuació de codi — diagnòstic de lots UC-023, 18/10/2026

Nou main revalidat: `ad46034fa540eb50013149d2db46b833623e7eac`. Es manté l'abast i la propietat dels fronts #929 i #903, encara oberts i sense merge al tall. Cap emissor F1 manual o lector bancari acreditat s'ha donat per present a main.

**Defecte de codi independent de les PR propietàries:** el script canònic `sif/scripts/verify-manual-installment-evidence.php` (main blob `c67991f18f316647cc1b8e7b01476cb1ac0a3ca0`) podia retornar `ok=false` amb **exit 0**, i no inspeccionava els lots d'atribució de matrícula. Aquesta manca podia amagar una conciliació incompleta en una execució CLI; no és una afirmació de dades productives corruptes.

**Implementat selectivament a #1145:** `Uc023InstallmentEvidenceInspector` (inspector pur, no escriptor), consulta read-only de `enrollment_fund_movement` + `factura_linia` + `fact_rels` + `factura_rectificacio` des del script existent, resultat `CONSISTENT`/`REVIEW_REQUIRED`, exit 1 quan una comprovació no quadra i retorn de lots observats. No s'usa `FOR UPDATE`, ni es produeix un nou CHARGE, F1, event, backfill o activació.

**Exactitud i regressions:** import de CHARGE i assignació en cèntims, una única assignació INSTALLMENT_PAYMENT i lot EXTERNAL_ALLOCATION sobre el mateix UUID_PAYMENT/factura, matrícula i línia acreditats per origen directe o relació explícita, EUR, factura activa sense rectificativa, cap reversió del lot, límit positiu de la línia. La classe i runner publicats tenen blobs `ac1116a70ed2204876f9b09a23e333c0aad34fb4` i `dd63bf3574a4f627ac5647542641430c12d3ab65`; **22 PASS / 0 FAIL PHP 8.4.24** i lints dels dos fitxers PASS. La prova és pura amb fixtures sintètics, no MySQL.

**Ús i limitació:** veure [dossier específic de verificació read-only](2026-10-18-inspector-evidencia-readonly.md). `CONSISTENT` constata files SIF observades, no prova bancària, transacció snapshot coherent ni obligació fiscal aprovada. Històrics sense lot/rectificats o casos multi-F1 retornen REVIEW_REQUIRED; la seva recuperació requereix front específic i evidència, mai mutació automàtica. El nou gate de #903 sobre register genèric i el nucli de #929 continuen els seus propietaris.

**NO EXECUTAT:** PHP lint del CLI complet, MySQL 8 real, HTTP/HMAC, concurrència, AEAT, SMTP, preproducció, deploy i CI acreditada. No hi ha merge, DDL, FTP ni flags.

## Continuació 18/10/2026 — control de lectura coherent i procedència fiscal

El verificador read-only del lot #1145 s'ha endurit sense modificar cap writer: `SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY` sobre la **transacció següent**, `PDO::beginTransaction()` abans de consultar, `commit()` sense escriptures o `rollBack()` en error. La gramàtica i l'abast de la transacció estan contrastats amb [MySQL 8.4](https://dev.mysql.com/doc/refman/8.4/en/set-transaction.html); **execució MySQL NO EXECUTADA**. S'ha superat la limitació documental anterior de SELECT de moments diferents (únicament pel disseny de codi en branca, encara no verificat a hosting).

El `Uc023InstallmentEvidenceInspector` exigeix `METODE` MANUAL/TRANSFERENCIA i `SOURCE_CHANNEL=INTRANET`; factura ordinària F1 ISSUED sense rectificació, sèrie obtinguda de `config['series']['invoice']` (`SIF_SERIES_INVOICE`, no lletra A fixa); lot, línia, matrícula, import EUR, no-reversió i terminal d'auditoria SUCCEEDED/REUSED estrictament del mateix UUID_PAYMENT. Qualsevol altra família deixa `REVIEW_REQUIRED`, no es modifica cap historial ni s'atribueix falsament a una altra matrícula.

**Proves executades de la continuació:** PHP 8.4.24, classe purament funcional blob `fdc639fc3304902ac19ddf0ad16eb495d0e4a2be` i runner blob `cef6d8e2da10459b5eb55387314765510b9db85d`; bytes comprovats amb `git hash-object`, dos PHP lints PASS i runner **35 PASS / 0 FAIL**. Els 22/33 PASS documentats abans són versions anteriors del mateix runner, no s'han de sumar. Inspecció estàtica del CLI i test d'integració: **10 controls de font PASS**, sense DML. El CLI sencer sobre PHP/autoload/config real i el MySQL real **NO EXECUTATS**.

**Dependències no superades:** #929 emissor F1 manual atòmic i loader bancari verificat; #903 consumidor/replay/projecció; #1022 SQL diagnòstic; lifecycle #702. Aquest commit no fa merge, deploy, FTP, DDL ni canvia flags. Documents i UML històrics es mantenen com a fonts pendents de revalidació després de la integració, sense promoció automàtica.


## Continuació 20/10/2026 — identitat completa d'auditoria per pagament (NO-GO)

- **Revalidació de base:** main@2e896a69ed75921cf65d157b1264f8590341eec5; #929 OPEN/DRAFT bfc5bf6ab98034e59586f0512864ee4590bc477e; #903 OPEN/DRAFT 41234523f95b6f5006b3a6f4c5ecde37f45bd493; #1022 OPEN/DRAFT 7bc3972ed3a00a1ed4736c69d2cfd3d90fbef31f. Aquesta #1145 és l'únic propietari de l'increment read-only; cap fitxer dels altres fronts s'ha modificat. La base 18/10 és HISTÒRICA, **SUPERADA PER aquesta revalidació** quant als SHA.
- **Defecte estàtic concret:** el CLI read-only anterior considerava com a evidència operativa/SIF qualsevol fila amb CORRELATION_ID coincident. Un esdeveniment d'un altre cobrament, factura o inscripció podia satisfer has_operational_event o has_sif_audit_event. Correlació sola no acredita la identitat material. No implica que hi hagi dades reals incorrectes.
- **Fix additiu propi:** Uc023InstallmentEvidenceInspector::hasMatchingOperationalEvent() valida REGISTER_INSTALLMENT_PAYMENT, INSCRIPCIO, SOURCE_ID real, UUID_PAYMENT, UUID_FACTURA i RECORDED/REUSED; hasMatchingSifAuditEvent() valida recurs PAYMENT, UUID original i parelles CREATE/SUCCEEDED o IDEMPOTENCY_REUSE/REUSED. El CLI substitueix count()>0 per aquests checks i conserva l'snapshot únic REPEATABLE READ READ ONLY, la sortida REVIEW_REQUIRED i exit 1 quan no quadra. Sense nou writer, alteració del ledger, DDL o retroemplenament.
- **Prova executada PHP 8.4.24 en muntatge local selectiu:** 35 escenaris previs i 11 regressions noves = **46 PASS / 0 FAIL**, exit 0; dos lints PASS de classe i runner. Es va corregir abans del PASS un error inicial de sintaxi en l'harness de les noves proves (arguments després d'un unpack). No computar cap comprovació anterior com un altre lot. Els SHA Git blob finals de classe b1615fa2aa6521fdd4c3bef38407c504780fa298 i runner 859359da5e24141c081648886e7a06d3c14c90c0 coincideixen byte a byte amb el codi executat localment.
- **Revisió de fonts:** InstallmentPaymentAuditTrail del SIF emet les parelles d'acció/resultat i els enllaços exigits; operational_event i sif_audit_event són consultes només SELECT per la mateixa correlació i després discriminades per UUID/lligam. **NO EXECUTAT:** CLI complet amb PDO/config/autoload real, test d'integració complet, MySQL 8, concurrència, TLS/HMAC/nonce, banc verificat, primera F1 manual, SMTP/outbox, PDF/QR/AEAT, DEV/PRE/PROD i CI acreditada.
- **Pendents de desenvolupament NO resolts:** #929 manté com a dependència l'emissor atòmic MANUAL de primera F1 i la font bancària independent; #903 conserva consumidor/projecció/avisos i #1022 el SQL read-only. Les entrades 503/410 es mantenen a main. NO-GO d'activació; **PENDENT VALIDACIÓ FISCAL** quan escau; sense merge, flags, FTP ni desplegament.

### Classificació actualitzada de fitxers (20/10)

| Font o destinació | Estat al tall | Decisió |
| --- | --- | --- |
| codi-drive/intranet-actual/SifPaymentWorkspace.php → intranet/SifPaymentWorkspace.php | JA CONSOLIDAT, Git blob 06d007416e9bbb8e924ebd4006e7bc3d97d63867 en ambdós | No copiar |
| codi-drive/intranet-actual/SifInternalInstallmentClient.php → intranet/SifInternalInstallmentClient.php | ADAPTAT EN BRANCA #929, no present a main | No duplicar; les diferències de transport/entorn són intencionades |
| intranet/ajax/alumnes/efectuarPagament.php i consumidor | SUBSTITUÏT/PROTEGIT a main amb 503, desenvolupament EN BRANCA #903 | Respectar tall i propietat |
| sif/public/api/payments/installment.php; ManualInstallmentPaymentService; InternalInstallmentPaymentGateway | BASE integrada a main; reforços EN BRANCA #929 | No sobreescriure |
| sif/src/Service/InstallmentEnrollmentFundAllocationService.php i ConfirmedReceiptInvoiceRoutingPolicy.php | JA CONSOLIDAT a main; política pura, no emissor | Mantenir |
| sif/scripts/verify-manual-installment-evidence.php; Uc023InstallmentEvidenceInspector.php; runners i documentació auditora | ADAPTAT EN BRANCA #1145; no main | Aplicar només la reconciliació read-only d'aquest lot |
| sif/database/diagnostics/2026_10_16_uc023_workspace_installment_readonly.sql | PENDENT PROMOCIÓ, PR #1022 | No crear SQL competidor |
| UC-023/README.md | PENDENT PROMOCIÓ, PR #929 | No crear índex competidor |
| original/intranet/SifPaymentWorkspace.php; original/intranet/SifInternalInstallmentClient.php | No localitzats als camins equivalents | No reconstruir de l'origen; PENDENT DETERMINAR per a altres dependències |
| documentacio-pendent-validacio (fitxes/UML) | HISTÒRIC PENDENT REVALIDACIÓ | No promocionar globalment |

**Separació de proves:** PASS = runner pur 46 i lints de classe/runner; revisió estàtica = inspecció de contractes i consulta read-only; FAIL reproduït i corregit = sintaxi inicial del test nou; NO EXECUTAT = CLI integrat, CI útil, MySQL i la resta d'entorns. Les evidències històriques d'altres PR no s'han reexecutat aquí.


## Continuació UC-023 · 20/10/2026 — traça REQUESTED/terminal vinculada, sense escriptures

**SHA verificats en aquest tall:** main 2e896a69ed75921cf65d157b1264f8590341eec5; PR #929 OPEN/DRAFT 1998017ffaff32f6cc0b2a4af74ed2fac29bb945 (serveis fiscals de fracció); PR #903 OPEN/DRAFT f4e1a52e9330534ea97904c230990cb02d48288f (consumidor, projecció WEB i avisos); PR #1022 OPEN/DRAFT 7bc3972ed3a00a1ed4736c69d2cfd3d90fbef31f (SQL diagnòstic). **SUPERADA PER aquesta lectura** la taula de SHA anterior de #929/#903 únicament quant als commits, no les decisions funcionals.

**Defecte del diagnòstic propi #1145:** has_requested_payment_event podia retornar true per qualsevol REQUESTED amb una correlació comuna, encara que el terminal del pagament i l'auditoria SIF corresponguessin a peticions REQUEST_ID diferents. hasMatchingSifAuditEvent i hasMatchingTerminalEvent ja comprovaven UUID de pagament per separat, però no la continuïtat de la mateixa petició entre les dues taules. No és evidència de corrupció real, sinó una manca de comprovació reproduïble amb dades sintètiques.

**Fix additiu dins #1145:** Uc023InstallmentEvidenceInspector::hasMatchingPairedAuditTrail comprova la mateixa parella (REQUEST_ID, CORRELATION_ID) per als quatre fets exigits: payment_action_event REQUESTED, terminal CREATE/SUCCEEDED o IDEMPOTENCY_REUSE/REUSED, sif_audit_event REQUESTED i terminal SIF PAYMENT amb mateix UUID_PAYMENT i tipus d'operació. Rebutja absències, tuples discordants, imports de peticions d'altres pagaments i terminals duplicats/ambigus; un REQUESTED pot no tenir UUID perquè el CHARGE encara no existeix. El CLI conserva les comprovacions anteriors i afegeix paired_payment_action_sif_audit, de manera que l'evidència incompleta produeix REVIEW_REQUIRED i codi de sortida 1. Només lectura sobre la mateixa instantània MySQL REPEATABLE READ READ ONLY; cap autofix, UPDATE, INSERT, DDL ni reintent de CHARGE.

**Proves locals sense entorn:** php -l de la implementació aïllada i harness pur PHP 8.4.24: **25 PASS / 0 FAIL** de correlació/replay/uuid/factura/petició/recurs/duplicats/terminals. El nou sif/tests/run-uc023-paired-audit-pure.php reprodueix els casos amb la classe real del repositori i s'afegeix al workflow. Les 46 proves del runner existent pertanyen al tall anterior i no es compten com a reexecutades aquí. Els PASS aïllats no acrediten un runner GitHub ni un SIF complet; l'execució del runner versionat sobre un checkout complet queda separada si no hi ha accés a tots els fitxers.

**Dependències i NO-GO:** la PR #929 manté pendent una font bancària/comptable independent acreditada i l'emissor fiscal atòmic MANUAL (F1 + CHARGE + N assignacions + lots + auditoria); #903 conserva la ruta de la INTRANET/projecció/outbox; #1022 el SQL de només lectura; lifecycle compartit #702 i qualificació fiscal especial segueixen pendents. El main té el 503 dels canals no activats. No s'han fet merges, migracions, FTP, flags, secrets, escriptures fiscals ni desplegaments. **PENDENT VALIDACIÓ FISCAL** on correspongui.
