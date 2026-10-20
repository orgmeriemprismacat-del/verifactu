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
