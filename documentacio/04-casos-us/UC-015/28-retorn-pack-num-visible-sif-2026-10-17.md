# UC-015 — Contrast immutable del número visible F1 al retorn PACK

**Data:** 17/10/2026. **PR propietària:** [#1006](https://github.com/orgmeriemprismacat-del/verifactu/pull/1006), DRAFT. **Àmbit estricte:** consulta PAY→SIF de només lectura per a un intent PACK. No introdueix una nova política fiscal ni modifica el callback, emissor, pagament, documents o worker.

## Defecte reproduït

El guard `PackReturnFiscalProjectionPolicy` comprovava que `RESULT_JSON.invoice_allocations` i `fiscal_documents` del worker coincidissin amb `payment_allocation`, però acceptava un `num_visible` de factura diferent de l'actual número emès SIF. El `SELECT` de `RedsysPackPaymentStatusService` només recuperava `f.ESTAT_FACTURA`, no `f.NUM_VISIBLE`. Una substitució coherent de l'etiqueta fiscal amb el mateix UUID i import podia permetre un fals `CONFIRMED`.

**Reproducció local:** `repro_invoice_number.php` (fixture de sessió, no versionat) executat amb el helper precedent `@1cd6d1c1c38e56ea9059259f44296d05b8abfeb5` retornava `CONFIRMED` tot i que `fiscal_documents[0].num_visible='F1/UNRELATED'` i el valor immutable de la F1 SIF era `F1/001`. Aquesta regressió és sintètica; no implica falses confirmacions observades en producció.

## Correcció en el front #1006

- `sif/src/Service/RedsysPackPaymentStatusService.php`: ampliació del mateix SELECT, sense un segon accés ni canvis de dades, amb `f.NUM_VISIBLE AS FISCAL_NUM_VISIBLE` per cada `payment_allocation`. Conserva el SELECT únic, el límit, la comprovació d'STATUS i l'autenticació HMAC.
- `sif/src/Service/PackReturnFiscalProjectionPolicy.php`: quan el worker inclou `fiscal_documents`, el número visible ha de ser no buit, coherent entre files d'una mateixa F1 i **exactament igual** al que retorna el ledger SIF per aquell UUID_FACTURA. Si és absent, alterat, de tipus erroni o contradictori: `false` → `REVIEW`; mai un segon cobrament ni una rectificació automàtica.
- **Compatibilitat històrica:** RESULT_JSON sense projecció documental continua accessible mitjançant les altres verificacions estrictes del ledger. No es demana retrospectivament un `num_visible` que el worker històric no havia congelat. El guard fiscal del worker verifica que les F1 són `ISSUED`.
- **Regla d'estats mutable:** `payment` i `aeat` dins dels `fiscal_documents` del worker es comproven com a cadenes, però no es comparen amb la situació actual: un pagament pot avançar de parcial a total i un registre AEAT de pendent a acceptat després del commit. Comparar-los literalment originaria un `REVIEW` fals.

## Proves executades ara i pendents

- **PASS real en PHP 8.4.24:** `php -l` del helper i runner pur; `php sif/tests/run-uc015-pack-fiscal-projection-no-db.php` **49/49 PASS** amb dades sintètiques, versions exactes publicades `PackReturnFiscalProjectionPolicy.php@d4f9b4a8ca47309e53f6483f966252d006610d98` i `run-uc015-pack-fiscal-projection-no-db.php@340e28a80510ff70013fd5c868ee4a23106d956e`. El test de substitució reproduïa `CONFIRMED` amb el blob antic i ara obté `REVIEW`. Casos positius: una i dues F1, assignacions desordenades, partició d'una F1, compatibilitat històrica i canvi legítim d'estats AEAT/cobrament; negatius: canvi de número al worker o BD, falta de número, tipus malformat i duplicats inconsistents.
- **PASS natiu anterior preservat:** `node sif/tests/run-uc015-pack-release-no-db.cjs` **18/18 PASS** amb manifest sintètic, no és una comprovació del paquet real.
- **Afegides, NO EXECUTADES sobre el checkout complet:** regressions del classificador PACK i del servei amb PDO simulat que verifiquen SELECT amb `FISCAL_NUM_VISIBLE`, resposta `CONFIRMED` legítima, fals `CONFIRMED` amb número alterat i canvi lícit d'estats de pagament/AEAT. Els fitxers s'han versionat amb el canvi runtime, però no se'ls atribueix un PASS de suite general.
- **NO EXECUTAT i ajornat al trànsit d'entorns:** MySQL8 amb dues sessions, permisos SELECT, Redsys sandbox, callback/worker real, HTTP/cookies PAY, PDF/QR/AEAT, SMTP/outbox, DEV/PRE/PROD i E2E.

**Evidència durable de les execucions i versions:** [49 comprovacions natives i hash de l'endpoint](../../05-proves-i-evidencies/UC-015/2026-10-17-pack-immutable-visible-f1-no-db.json). La suite PHP completa de la política i el fake PDO s'han ampliat, però no s'han executat sobre un checkout complet en aquesta sessió.

## Dependències i GO/NO-GO

Segueix faltant integrar la PR #1006 amb #976 (manifest SIF: 4 paths PACK), #1051 (pàgina de checkout GRUP/PACK) i #856 (executor fiscal multireceptor, decisions pendents). **SUPERADA PER** les decisions DEC-FRAC-2026-10-11-01..06 i DEC-INT-PACK-GRUP-2026-10-12-01 qualsevol regla antiga de factura única general; aquesta auditoria no n'adopta cap alternativa.

**Estat:** documentat i implementat a #1006, provat en runner pur, encara **NO INTEGRAT A MAIN, NO DESPLEGAT, NO-GO global UC-015**. Sense merge, FTP, DDL, migracions, activació de flags ni dades reals.
