# UC-023 — Lector d'atestació independent del primer rebut manual

**Tall:** 20/10/2026. **Propietat del codi:** PR #929, DRAFT. **Main inicial revisat:** `2e896a69ed75921cf65d157b1264f8590341eec5`. **Estat:** implementat i provat localment el contracte de lectura/verificació; **NO HI HA FONTS BANCÀRIES NI EMISSOR MANUAL ATÒMIC OPERATIUS**. No s'ha canviat una regla fiscal aprovada ni s'ha modificat `original/` o `codi-drive/`.

## Regles i governança

DEC-FRAC-2026-10-11-01..06 i AGENTS.md continuen vigents: F1 només per la part realment descoberta quan legalment pertoqui, sense crear diners a partir del temps acadèmic; els descomptes provenen del SIF congelat. L'operació de confirmació del rebut, l'emissor i la regularització de lifecycle són fronteres distintes. DEC-INT-FRAC-2026-10-11-01 continua **PROPOSADA / PENDENT VALIDACIÓ FISCAL**.

**PROPOSTA TÈCNICA PENDENT DE DECISIÓ (no aprovació):** el futur atestador privat independent de reconciliació bancària o comptable podria generar un sobre `UC023-MANUAL-RECEIPT-v1` amb HMAC-SHA256 i clau de verificació separada de l'HMAC HTTP de SIF. La signatura prova integritat i procedència d'aquest atestador, **NO prova per si mateixa que s'hagin rebut fons al banc**. Cal aprovar qui certifica, com contrasta la font, el sistema custodial, el registre immutable, la revocació, els permisos i la rotació de claus. Cap valor `BANK_RECONCILIATION` o `ACCOUNTING_RECEIPT_VERIFIED` procedent d'un navegador és acreditació.

## Codi publicat en la PR propietària #929

- `sif/src/Service/ManualFirstFractionSignedEvidenceSource.php` — blob `693a57ff99f3899b747772dd534d6a3923a9de4d`. Un lector injectat retorna dades d'una font privada; el verificador exigeix transacció activa, key-id exacte, sobre CONFIRMED, MAC constant-time, matrícula/IDPAG exactes, UUID_OPERATION congelat, referència real, mètode/data/import/banc i identificador/hash de l'evidència. No fa cap INSERT/UPDATE/DELETE. Els dos identificadors numèrics de MySQL es normalitzen estrictament d'string a enter **abans** de la comparació MAC. Conserva 409 de registre absent/ambigu, i transforma fallades externes amb detalls privats en 503 sense revelar SQL o banc.
- `sif/src/Service/ManualFirstFractionLockedEvidenceReader.php` — blob `9e3c8fa0dfb312da0894f3ce5cb10dda143bfee3`. CONTRACTE SELECT de la taula externa prevista `manual_first_fraction_attested_receipt` per referència exacta amb `LIMIT 2 FOR UPDATE`. Només una fila identificable a la mateixa matrícula és vàlida; qualsevol absència/duplicat és 409. No fa una consulta bancària, no eleva permisos i **NO crea la taula**.
- `sif/src/Service/ManualFirstFractionTrustedReceiptGate.php` — reforçat en #929: integra la fàbrica privada `withConfiguredIndependentEvidenceSource()` (NO-GO sense flags i taula externa) i compara `evidence.uuid_operation` amb `trustedScope.uuid_operation` i denega un rebut associat a una altra operació, encara que el lector injectat hagués estat incorrecte. Manté els controls anteriors contra Redsys fals, factura prèvia, rebut reclamat, cobertura mixta i manca de prova.

La integració futura només pot injectar aquest lector després d'obtenir **fora del navegador** l'operació congelada, una connexió SIF amb transacció iniciada i una font d'atestació autoritzada. Contracte PHP preparat, però no habilitat:

```php
$gate = ManualFirstFractionTrustedReceiptGate::withConfiguredIndependentEvidenceSource(
    $trustedScope['uuid_operation'] // font SIF congelada, mai del POST
);
// Encara NO hi ha una font externa real ni un emissor MANUAL atòmic.
```

`fromEnvironment` es nega per defecte. Només admet development/test/preproduction, i requereix `SIF_UC023_MANUAL_ATTESTATION_READER_ENABLED=1`, `SIF_UC023_MANUAL_ATTESTATION_KEY_ID` i `SIF_UC023_MANUAL_ATTESTATION_VERIFY_KEY_HEX` de 32 bytes hexadecimals. **No s'ha establert cap variable ni secret ni s'ha connectat cap endpoint.** Producció es rebutja.


**Protecció addicional contra replays entre entorns:** el contracte signat inclou `environment` i el lector llegeix `ENVIRONMENT` de la font. El verificador exigeix coincidència exacta amb `SIF_ENV` admès (development/test/preproduction) i amb l'operació congelada; un sobre test reproduït a PRE falla encara que una clau s'hagués reutilitzat indegudament. La signatura és obligatòria i les variables privades segueixen sense definir.

## Contracte de dades proposat, NO MIGRAT

El lector pressuposa una font privada **encara inexistent / sense implantació acreditada** amb columnes `EVIDENCE_ID, VERSION, KEY_ID, ENVIRONMENT, STATUS, PROVENANCE, UUID_OPERATION, ID_INSC, IDPAG, RECEIPT_REFERENCE, METHOD, SOURCE_CHANNEL, AMOUNT, MOVEMENT_DATE, BANK_NAME, EVIDENCE_SHA256, VERIFIED_BY, VERIFIED_AT, ATTESTATION_MAC`. Necessita unicitat global i comparació byte-exacta de referències, índex segur per lookup, font signadora independent, custòdia privada immutable i revocació auditada.

**No s'ha creat cap taula, DDL, migració, importador, API o comandament per signar.** La manca de la font provoca indisponibilitat, no un fallback a `reconciliation_item`, `manual_shared_receipt_payer_source`, `payment_external_receipt_claim` o una simple observació de secretaria. La primera F1 no és executable fins a l'autorització i la implementació posterior d'aquesta font i de l'emissor fiscal compartit.

## Proves executades (PHP CLI 8.4.24)

Tots quatre fitxers següents tenen `php -l` PASS i **blobs Git idèntics als arxius executats**:

| Fitxer | Blob | Resultat |
| --- | --- | --- |
| `sif/src/Service/ManualFirstFractionSignedEvidenceSource.php` | `693a57ff99f3899b747772dd534d6a3923a9de4d` | 34 comprovacions de l'adaptador |
| `sif/tests/run-uc023-signed-manual-evidence-offline.php` | `e9c9672596e4b6fa8c6a566ccb7e3d61ee4b7cff` | **34 PASS / 0 FAIL** |
| `sif/src/Service/ManualFirstFractionLockedEvidenceReader.php` | `9e3c8fa0dfb312da0894f3ce5cb10dda143bfee3` | Consultes SQL emulades |
| `sif/tests/run-uc023-locked-source-pdo-offline.php` | `9db7501129e7bd73ba4300c89aca9186444f729f` | **12 PASS / 0 FAIL** |

```bash
php sif/tests/run-uc023-signed-manual-evidence-offline.php
php sif/tests/run-uc023-locked-source-pdo-offline.php
```

La primera execució del lector combinat va detectar un defecte real de serialització MAC per l'hidratació d'enters com a strings i una classificació inadequada d'errors d'absència com 503. S'ha corregit el verificador, s'ha ajustat el PDO fake per reproduir el filtre per referència, i **tots 46 casos han passat a la reexecució final**. No se sumen proves antigues d'altres SHA. Els 39 casos del runner de `ManualFirstFractionTrustedReceiptGate` han estat actualitzats amb `uuid_operation` i dues negacions noves, però **NO EXECUTATS en aquest tall**.

**NO EXECUTAT:** lector SQL contra taula física, concurrència InnoDB, garantia d'immutabilitat/grants, productor bancari extern, secrets/rotació real, signer, aprovació fiscal, emissió F1, CHARGE, assignacions, lot, AEAT, PDF/QR, HMAC HTTP, navegador, PRE/PROD i CI integrada. No s'ha desactivat el 503 de la intranet ni fet merge/deploy/FTP.

L'evidència d'execució reproduïble amb els quatre blobs exactes queda també fixada a [2026-10-20-signed-attestation-php84.log](../../05-proves-i-evidencies/UC-023/2026-10-20-signed-attestation-php84.log). No aporta proves de MySQL/connexió bancària.

## Dependències i límits

La PR #929 segueix propietària del primer rebut manual i de la prevalidació F1; la PR #903 del consumidor i de la projecció/notificació; la #1145 de l'inspector read-only, que revisa pagaments **ja existents** i **no és l'atestador del primer pagament**; #1083/#1067 són fronts propietaris del nucli fiscal compartit, que no s'ha modificat aquí; #702 continua amb lifecycle.

**Precisió de la nova fàbrica:** s'ha publicat també a `ManualFirstFractionTrustedReceiptGate` el punt de composició de les dues classes. És un mètode PHP d'un servei intern, NO una nova ruta HTTP ni un activador. La implementació en el gate s'ha inspeccionat estàticament però **el runner complet del gate i la fàbrica no s'han executat** en aquest tall: els 46 PASS corresponen exclusivament al verificador i al lector amb les dependències simulades.

**SUPERADA PARCIALMENT PER aquest increment EN BRANCA:** la manca d'un format de sobre signat i de lectura transaccional verificable. **NO SUPERADA:** manca de font bancària/comptable autoritzada, dades reals provisionades, fiscalitat aprovada i emissor MANUAL atòmic. UC-023 global encara PARCIAL / NO-GO.
