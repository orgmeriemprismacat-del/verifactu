# Reconciliació selectiva PR antigues — UC-014 / UC-001 / UC-002

Data: 2026-10-11. Estat: **DRAFT — NO MERGE / NO PROD**. Font de veritat: `main` + decisions aprovades versionades, no les descripcions històriques de PR.

## Regla transversal

No fusionar en bloc les branques antigues: poden restaurar criteris obsolets de fraccionament, operació/factura, inscripció i fiscalitat. No modificar ni substituir la PR #655, encara en DRAFT. Les decisions pendents no queden aprovades amb aquest document.

## Destí del codi antic

| PR | Contrast amb main | Tractament | Pendent |
| --- | --- | --- | --- |
| UC-014 #227 | Branca històrica divergida, amb serveis de checkout, worker i fitxers `codi-drive`. #655 modifica routing i cobertura del curs. | No importar el checkout en bloc ni les còpies `codi-drive`. | Reconciliar tokens AES-GCM/HMAC, intenció repetida, Redsys tardà REVIEW, cutover i proves WEB/PAY canònics. |
| UC-001 #229 | Integra F-112 mapper, F-107 any fiscal, F-114 coverage i F-115 tall legacy. `main` ja té `FiscalYearResolver` i `InvoiceService`; #655 altera cobertura. | No sobreescriure `InvoiceService` ni builders amb versió antiga. | Contrastar deltes F-112/F-114/F-115 després de #655, proves de numeració, fiscalitat i PRE. |
| UC-002 #215 | Main té validació de saldo, rectificades i `INSTALLMENT_PAYMENT`, amb cèntims exactes via `StrictMoneyCents`. | Preservar aquests guards; no importar #215 sencer. | E2E de factura existent, endpoints, sessió/rol intranet i MySQL. |
| UC-002 #386 (sobre #215) i #543 (candidata) | A `main`, la cerca per rebut prioritzava un sol identificador i podia escriure un claim abans de validar l'economia. #543 contrasta tots els identificadors, fa consulta read-only i reclama els àlies verificats. | Recuperació SELECTIVA aplicada en aquesta branca a `PaymentRepository.php`, `PaymentService.php` i proves dirigides. | MySQL 8, concurrència/replay, regressions, rollback, compatibilitat amb #655. |

## Contracte UC-002 de la candidata

1. `DS_ORDER`, `PROVIDER_REF` i `BANK_REFERENCE` són identitats diferents; `BANK_REF` és un àlies històric. Si apunten a transaccions distintes, retornar 409.
2. `findByExternalReceipt` només llegeix; cap claim abans de verificar moviment, import en cèntims, factura i tipus/quantia d'assignació.
3. `claimVerifiedExternalReceipts` requereix transacció activa i usa `SAVEPOINT` per preservar atomicitat. El reús dins una transacció també protegeix l'`afterPersist`.
4. La creació de pagament reclama totes les referències aportades sota un únic `UUID_PAYMENT` sense crear un segon moviment real en un replay.
5. Es conserven de `main` `assertAllocationsWithinOutstanding`, `assertInstallmentAllocationsAllowed`, `StrictMoneyCents` i la classificació fiscal existent. Una factura prèvia no es reemet pel cobrament; una fracció sense cobertura necessita la seva factura segons la decisió vigent.
6. No equiparar devolució de diners amb rectificació fiscal i no modificar factures emeses com a efecte d'un reintent.

## Proves a executar (encara no acreditades)

- Pures: `php sif/tests/run-uc002-receipt-unit.php` (identitat, read-only, claims atòmics amb PDO simulat, duplicats).
- MySQL 8 aïllat: `php sif/tests/run-tests.php` (suite per descoberta; inclou `Uc002NestedPaymentSavepointTest`, `Uc002VerifiedReceiptAliasAtomicityTest`, `Uc002ConcurrentPaymentIdentityTest`, `Uc002LedgerAtomicityTest` i regressions preexistents).
- Executar també PHP lint, preflight, proves de saldo, AP, rebuts parcials, pagament multifactura i replay en entorn controlat. Mai contra producció.
- **No hi ha evidència de PHP lint, MySQL, Actions vàlides ni E2E del HEAD d'aquesta candidata.** Els tests copiats no equivalen a tests passats.

## Governança, traçabilitat i tancaments

Cap PR antiga es tanca en aquest tall. #215/#386/#543 mantenen altres deltes funcionals/documentals sense conciliació. #227 i #229 han de verificar-se fitxer per fitxer contra el `main` vigent i #655. Només tancar amb registre per PR: `ORIGEN -> DESTÍ/SHA -> PROVES -> DECISIÓ -> TANCAMENT`.

**No autoritza merge, deploy, migracions, activació checkout ni AEAT PROD.**

## Addenda 2026-10-12 — reconciliació amb main després de #655

L'estat inicial d'aquest document és històric. #655 ja està fusionada a main;
la candidata #657 s'ha reconciliat amb main 61168923 i la bateria dirigida
conjunta passa 129 proves, 0 fallades. No és una certificació dels altres
canals ni de la suite completa. Els dos tests que requerien un servei de
fons absent s'han reconciliat/retirat segons l'evidència nova.
Vegeu [contracte, proves i pendents vigents](2026-10-12-reconciliacio-rebuts-savepoints-pr657.md)
i DEC-IDEMP-2026-10-12-01 al registre canònic de la candidata.
Cap PR antiga es tanca automàticament; aquesta revisió no desplega ni fusiona.
