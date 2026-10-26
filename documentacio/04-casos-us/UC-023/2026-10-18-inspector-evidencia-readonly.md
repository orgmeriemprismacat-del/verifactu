# UC-023 — conciliació read-only de cobrament manual i fons (18/10/2026)

**Estat:** codi de diagnòstic en PR #1145, no integrat a main ni desplegat. No és una ruta de cobrament ni una prova bancària de primera F1. No autoritza emissió fiscal, reassignació ni backfill.

## Abast, fonts i propietat

Main de partida revisat: `de7a8ff15cbea7c6d6f43dcd07510baee3ba7f2b`. Revisats AGENTS.md, registre/protocol de decisions, DEC-FRAC-2026-10-11-01..06, codi de `InstallmentEnrollmentFundAllocationService`, `EnrollmentFundMovementRepository`, `PaymentFundAttributionIntegrityGuard` i les PR #929 (nou CHARGE dedicat), #903 (canal, replay genèric i projecció) i #1022 (SQL de diagnòstic). No es canvia cap fitxer propietari d'aquestes PR.

En `main`, `sif/scripts/verify-manual-installment-evidence.php` (blob base `c67991f18f316647cc1b8e7b01476cb1ac0a3ca0`) ja llegia cobrament, assignacions i tres auditories, però **no llegia ni comprovava** la materialització `enrollment_fund_movement`; a més retornava exit 0 després d'imprimir `ok=false` per comprovacions negatives. Un operador podia interpretar l'execució com a satisfactòria sense tenir conciliats els lots.

## Canvi selectiu

- `sif/src/Service/Uc023InstallmentEvidenceInspector.php` és un inspector **pur de dades llegides**, sense dependències de base de dades o serveis externs. No escriu diners, no acredita el banc ni crea factures. El resultat conté `CONSISTENT` o `REVIEW_REQUIRED`, 12 checks i motius.
- `sif/scripts/verify-manual-installment-evidence.php` conserva els tres selectors `--uuid-payment`, `--reference` i `--ds-order`, el gate de producció i l'històric d'auditoria. Afegeix exclusivament `SELECT` parametritzats per UUID_PAYMENT sobre `enrollment_fund_movement`, `factura_linia` i `fact_rels`, i una subconsulta de `factura_rectificacio`. Sense `FOR UPDATE`, DML, DDL, sessions econòmiques, backfill ni side effects.
- Verifica `CHARGE/CONFIRMED`, euros positius i cèntims exactes, una assignació `INSTALLMENT_PAYMENT`, F1 emesa i no rectificada, import d'assignació igual al cobrament, un únic `EXTERNAL_ALLOCATION` amb UUID_PAYMENT/factura/línia/matrícula revalidats, moneda EUR, quantitat exacta, reversions inexistents i import dins del total de la línia. Si la línia no atribueix directament la matrícula, exigeix un `fact_rels` explícit per línia.
- Els històrics sense lot, duplicats, famílies rectificades i els cobraments amb múltiples factures no passen automàticament. Retornen `REVIEW_REQUIRED` sense reconstrucció ni correcció. `ok=false` ara causa **exit 1**, no exit 0; errors tècnics retornen `status=ERROR`/exit 1.
- El runner `sif/tests/run-uc023-evidence-inspector-pure.php` cobreix 22 casos amb fixtures completament sintètiques. El workflow `.github/workflows/confirmed-receipt-routing.yml` inclou lint de classe, CLI i runner, i execució de les proves.

## Semàntica i ús posterior

`CONSISTENT` vol dir **coherència formal de les files SIF llegides** entre un rebut i una única atribució de matrícula. NO és evidència de recepció real de diners al banc, qualificació fiscal ni prova de l'AEAT. **SUPERADA PER la continuació següent** l'observació que els SELECT poden correspondre a instants diferents: el CLI prepara una transacció MySQL de només lectura amb aïllament REPEATABLE READ per obtenir una instantània coherent; la seva execució MySQL real continua pendent. Un dubte exigeix revisió, no una escriptura automàtica.

Després d'autoritzar un entorn sintètic o la consulta read-only, l'ordre existent és:

```text
php sif/scripts/verify-manual-installment-evidence.php --uuid-payment=UUID
```

**No s'ha executat aquesta ordre contra MySQL real.** Tampoc s'ha fet cap consulta amb credencials de producció. Les famílies compartides/múltiples F1, històrics sense un únic lot, reversions i els fluxos del lifecycle #702 necessiten conciliadors especialitzats: aquest inspector no és el seu substitut.

## Evidència executada i pendent

- **PASS local:** PHP 8.4.24, 22 casos / 0 FAIL amb la classe pura i el runner comparats byte a byte amb els seus Git blob; 2 lints PHP PASS. Inclou confirmació nominal, fons absent, doble lot, import desigual, moneda, línia/factura/matrícula alienes, relació `fact_rels` vàlida, factura rectificada, precisió, UUID buit, lot revertit i capacitat de línia.
- **Revisió estàtica:** el CLI publicat conserva els selectors i els seus accessos són `SELECT`, amb `exit 1` sobre comprovacions negatives. **NO EXECUTAT:** CLI sencer amb autoload/configuració del repositori, MySQL 8, snapshot de lectura real, dues sessions, scripts d'entorn, GitHub CI acreditada, banc, HTTP/HMAC, SMTP, PDF/QR/AEAT i PRE/PROD.
- **Dependència de desenvolupament encara oberta:** a #929, `ManualFirstFractionTrustedReceiptGate` continua requerint loader de rebut bancari independent i emissor manual atòmic F1 + CHARGE + assignacions + lots + auditoria. La nova comprovació del ledger **no resol** aquesta dependència, ni autoritza aixecar els 503 o superar les decisions fiscals pendents.

La regla DEC-FRAC vigent no canvia, així com la prohibició d'inventar un DS_ORDER per MANUAL. No s'ha fet merge, DDL, migració, FTP, flag ni desplegament. Conservar l'històric dels dossiers previs: **SUPERADA PARCIALMENT** només la manca de reconciliació de lots del CLI (en branca, no a main), no la validació real ni el NO-GO de la UC global.

## Continuació — snapshot coherent, origen i auditoria terminal (18/10/2026)

- **Seguretat transaccional:** abans del primer SELECT, el CLI executa `SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY` i `PDO::beginTransaction()`. Totes les consultes de cobrament, factura, lots i auditoria es fan sobre la mateixa connexió i instantània; al final es tanca amb `commit()` de només lectura, i en error amb `rollBack()`. La sintaxi de la transacció següent és compatible amb la [referència oficial MySQL 8.4](https://dev.mysql.com/doc/refman/8.4/en/set-transaction.html). **No s'ha verificat amb una BD MySQL 8 real en aquest lot.** No es configuren variables GLOBAL/SESSION persistents ni s'usa FOR UPDATE.
- **Origen de la dada:** el diagnòstic només considera `METODE` MANUAL/TRANSFERENCIA i `SOURCE_CHANNEL=INTRANET`. La factura ha de ser tipus F1, emesa, no rectificada, amb `TIPUS_SERIE` exactament igual a `config['series']['invoice']` (variable `SIF_SERIES_INVOICE`; no s'endureix la lletra A, que només és el valor per defecte). Factures d'altres sèries o d'un canal REDSYS es deixen en REVIEW_REQUIRED en aquest verificador manual, no es declaren corruptes.
- **Auditoria:** `hasMatchingTerminalEvent` exigeix `RESULT=SUCCEEDED/REUSED`, `IS_TERMINAL=1` i **el mateix UUID_PAYMENT**. Un terminal d'una altra operació que comparteixi correlació no valida el rebut seleccionat. REQUESTED pot ser anterior a l'assignació de UUID i continua cercant-se per correlació.
- **Proves noves natives:** classe `Uc023InstallmentEvidenceInspector.php` Git blob `fdc639fc3304902ac19ddf0ad16eb495d0e4a2be` i runner Git blob `cef6d8e2da10459b5eb55387314765510b9db85d`. Executats localment amb PHP 8.4.24, ambdues fonts byte-idèntiques al repositori, `php -l` dels dos fitxers **PASS** i **35 PASS / 0 FAIL**, exit 0. Inclou intents REDSYS/WEB, rectificativa o sèrie no coincident, terminal d'altre UUID, no terminal, terminal FAILED, replay vàlid, sèrie configurada B i rebut de 40 € quadrat. Aquests **35 substitueixen** els comptatges de 22/33 del mateix runner; no se sumen.
- **Prova de contracte de font:** actualitzat `sif/tests/Integration/ManualInstallmentPaymentEvidenceScriptTest.php` per exigir snapshot, inferència de lot i terminal mateix-UUID i conservar prohibició de DML; CI inclou lint d'aquest fitxer. L'execució de la suite completa, la sintaxi del CLI complet i MySQL continuen NO EXECUTATS.

**NO-GO inalterat:** la captura bancària independent i l'emissor fiscal atòmic de la primera F1 manual continuen al front #929, encara en PR oberta. Aquesta lectura coherent és un diagnòstic posterior del registre, no una prova d'ingrés bancari ni una autorització fiscal.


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

## Continuació 20/10/2026 — tancament de codi del diagnòstic propi (#1145)

**Criteri d'abast:** aquesta PR implementa exclusivament la lectura i verificació posterior a un pagament manual UC-023. No és l'issuer de primera F1 i no competeix amb els propietaris #929/#903/#1022, encara DRAFT. Main rellegit: `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54` al tall d'aquest canvi; reconciliació final de la branca pendent de confirmar al HEAD publicat.

### Correccions reals d'aquest lot

- `Uc023InstallmentEvidenceInspector::hasMatchingPairedAuditTrail` compta **tots** els terminals `payment_action_event` amb `IS_TERMINAL=1` de la mateixa parella `REQUEST_ID/CORRELATION_ID`, també FAILED, REJECTED o desconeguts, i tots els esdeveniments SIF de recurs PAYMENT que no són el REQUESTED esperat. Un terminal inesperat ja no és invisible i impedeix declarar CONSISTENT.
- Els REQUESTED duplicats/aliens sobre el mateix request key també es compten abans de comprovar la identitat: un REQUESTED vàlid i un segon d'un altre UUID no poden passar per un únic origen auditable. Els requests **amb altre REQUEST_ID** queden separats: no es converteix tot l'històric de la correlació en una petició.
- `verify-manual-installment-evidence.php` només necessita dues files per detectar duplicació a `payment_transaction`, `payment_allocation` i `enrollment_fund_movement`: les tres lectures tenen `LIMIT 2`. Les tres consultes d'històric d'accions, operació i SIF audit tenen `LIMIT 501`; més de 500 elements de qualsevol stream produeixen conflicte i **cap certificat positiu**. No hi ha ORDER BY sense límit als lectors de negoci d'aquesta eina.
- El CLI rebutja arguments desconeguts i selectors buits, permet exactament un selector vàlid; i bloqueja per defecte `SIF_ENV=production` **i** `SIF_ENV=prod`, sense modificar el flag d'opt-in existent. No activa lectura de producció, ni privilegis, ni eixampla l'abast cap a altres rutes.
- `ManualInstallmentPaymentEvidenceScriptTest` es reforça amb comprovacions dels tres LIMIT 2, els tres LIMIT 501, entorns, selectors i fail-closed. El workflow existent manté el runner pur i el de parella d'auditoria.

### Validació i límits

**Revisió estàtica feta al codi publicat d'aquest tall: 8/8 controls PASS** — 30 fixtures declarades, terminals reconeguts i no reconeguts comptats, requested aliens comptats, sis límits SQL, snapshot read-only, denegació prod/flags i args, absència de DML, i assercions del test de contracte. Això és revisió estructural de bytes remots, **no execució del PHP**.

**Proves noves preparades però NO EXECUTADES en aquest torn:** cinc regressions del runner `sif/tests/run-uc023-paired-audit-pure.php` per terminal contradictori FAILED a cada ledger, REQUESTED aliè duplicat a cada ledger i dos terminals FAILED parells. El runner ja defineix **30 casos** (25 de base + 5 nous), però cap recompte de 30 PASS es declara sense execució. Les evidències històriques de 25 PASS i 46 PASS són d'altres talls/code SHA i no acrediten automàticament el HEAD actual.

**NO EXECUTAT:** execució PHP dels runners sobre aquest HEAD, sintaxi del CLI complet amb autoload real, MySQL 8/dues sessions, HMAC/hosting, banc, F1 manual/AEAT, PRE/PROD i CI útil si GitHub segueix reportant `steps=[]`. Les proves d'entorn continuen ajornades, no es forcen ni s'activa res.

**Governança:** DEC-FRAC-2026-10-11-01..06 i l'històric SUPERADA PER es mantenen. El lector d'atestació i l'emissor atòmic F1 + CHARGE són tasques de #929/#1083/#1067 i de la decisió/provisió fiscal corresponent, no d'aquest inspector. Cap merge, DDL, FTP, desplegament ni flag.
