# UC-020b — Verificació independent del rebut WEB després del CAS

**Data:** 17/10/2026. **Estat:** implementació en branca #973, sense merge, DDL ni desplegament.
**Main inspeccionat inicialment:** `8f3fcab39b89dcd67d9331b82b5fee90eb886b8e`.
**Dependències no integrades:** #958/#972 (evidència), #996 (pagaments), #950 (upload).

## Contracte implementat

Nou `SensitiveDiscountWebReceiptVerifier` (nucli SIF) que pot funcionar com a implementació explícita del callback `verifyDurableWebReceipt` de `SensitiveDiscountProjectionFinalizer`. El callback ja existia però no tenia una implementació específica que rellegís el rebut. El constructor exigeix el `requestId` durable del mateix treball `PRICE_PROJECTION` (no s'ha d'obtenir de dades del navegador sense correlació SIF).

- Només una connexió WEB restringida i autenticada, amb les dues taules `inscripcions` i `uc020b_web_projection_receipt` en InnoDB.
- Transacció WEB pròpia; `SELECT ... FOR UPDATE` sobre la inscripció i **després** sobre el rebut, exactament en l'ordre del writer existent, sense cap UPDATE/INSERT. Retorna després del commit, mai amb la transacció oberta.
- Revalida operació `SOURCE_TYPE=INSCRIPCIO`, identificador i curs/edició, una única fila d'inscripció i rebut, `requestId`, UUID de validació/operació, decisió, hashes de proposta/reconfirmació i el comprovant íntegre mitjançant `SensitiveDiscountWebReceipt::fromPersisted` (hash canònic SHA-256).
- Comprova `OLD_NET` contra el snapshot SIF, `NEW_NET` contra `WEB.inscripcions.A_PAGAR` i `VALID_DESC`/`TIPUS_DESC` coherents amb aprovació o denegació. En replay `DONE`, comprova el hash i l'instant de rebut que ja consten al treball SIF.
- Retorna **exactament els deu camps** exigits pel finalitzador. Cap DNI, nom, motiu personal, justificant, ruta física, URL o bearer al resultat.

### Exemples d'integració **només en un backend autoritzat**

```php
$verifier = new SensitiveDiscountWebReceiptVerifier($requestId);
// Callback de la composició del finalitzador:
$verifyDurableWebReceipt = static fn (PDO $web, array $case, array $op, array $payload): array =>
    $verifier->verify($web, $case, $op, $payload);
```

**Limitació crítica:** el SHA del rebut és integritat, no una signatura/autenticació. El finalitzador segueix obligat a autenticar l'actor i l'expedient, a verificar el treball de revisió/projecció SIF i a demostrar amb un payment fence **global i persistent** que cap canal no pot cobrar durant la finestra entre les dues bases de dades. Aquesta classe no crea el fence, no allibera `VALID_DESC`, no concedeix pagament ni emet factura. No connectar cap endpoint públic mentre aquest contracte no existeixi.

## Proves executades i no executades

Runner nou: `sif/tests/run-uc020b-web-receipt-verifier-fakepdo.php`, **49/49 PASS**, PHP 8.4.24 CLI. `php -l` dels dos fitxers **PASS**. El fitxer de servei i el runner locals coincideixen byte a byte amb els Git blobs publicats: servei `a0e32de251dadc811f06f26e274d3853d478e0bc`, test `2dcaa769e3d3a75ed7a6480cba388cc21fbdc842`.

La prova local final ha tornat a executar **49/49 PASS amb els blobs exactes** de `SensitiveDiscountWebReceipt` (`333f98a8`), `DecimalAmount` (`1cc97a41`) i `SifException` (`666b776e`). Les cinc fonts noves i reutilitzades s'han contrastat amb `git hash-object`. No és un checkout complet del repositori ni substitueix MySQL/HTTP. Els casos cobreixen aprovació, denegació AP/ordinària, camps exactes, ordre de locks, gestió de transacció, manca de DDL, duplicats, hashes/temps/curs/import falsos, precisió i rollback.

**NO EXECUTAT:** MySQL/InnoDB amb dues connexions reals, pagaments/locks, HTTP HMAC/CSRF, SMTP, PDF/AEAT, dades personals, migracions, desplegaments, DEV/PRE i E2E. No es declaren PASS d'entorn.

## Pendents de codi i decisions

Productor WEB/INTRANET autenticat amb operació comercial i permisos vigents; configuració de `paymentFence` universal al front propietari #996; composició real del finalitzador amb aquest verificador i el resolvedor de cotització; notificacions postcommit; decisions sobre regla fiscal/compatibilitat/retenció i verificació dels textos lliures. El P05 de main continua sota el seu contracte separat: no reactivar llegat.

**Enduriment del tall final:** comprovar la resposta estricta d'inici/commit de la transacció WEB, rebutjar `SOURCE_ID` booleà/float (encara que PHP els pugui convertir), i retornar sempre error abans d'inferir una lectura confirmada. Dues regressions noves: **49/49 PASS**.

**Regressions de transacció addicionals (17/10):** dos retorns booleans de BEGIN/COMMIT injectats i comprovació del rollback corresponent; no es presenta cap resposta `committed=true` quan el commit falla. Tall local actual: **49 PASS / 0 FAIL**.
