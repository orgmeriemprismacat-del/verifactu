# UC-002 — Integritat de files PENDING/estat desconegut (20/10/2026)

**IMPLEMENTAT NOMÉS A BRANCA #903 / NO-GO:** canvi additiu de validació del snapshot SIF, sense activar endpoints. Main canònic `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54` revisat; candidat anterior `11912d302c77d24386ffc7e65ecb3194476d59e5`. Regles i dependències d'AGENTS/DEC-FRAC preservades.

## Defecte i tractament

En `SifPaymentWorkspace::projectInvoiceView()`, qualsevol `payment.ESTAT` textual diferent de `CONFIRMED` s'ignorava com si fos un PENDING vàlid, sense comprovar ni `TIPUS_MOVIMENT` ni `IMPORT_ASSIGNAT`. El DDL `sif/database/migrations/2026_06_02_000001_create_sif_core.sql` defineix `payment_transaction.ESTAT VARCHAR(30)`, **no una ENUM**, de manera que un estat desconegut (o un PENDING sense dades econòmiques mínimes) no es pot presumir inofensiu en la vista del cobrament.

La nova guarda reconeix expressament `CONFIRMED` i `PENDING` (majúscules/espais normalitzats). Qualsevol altre estat passa a `read_integrity=false` i força `REVIEW_SIF_SNAPSHOT`, sense construir el payload d'un nou `REGISTER_PAYMENT`. També una fila PENDING ha de tenir un moviment reconegut `CHARGE/COMPENSATION/REFUND` i import vàlid positiu en cèntims. Una fila PENDING ben formada continua visible però **no resta saldo** i no es compta com a pagada. Valors absents/malformats no disparen cap cobrament, avís, canvi fiscal o backfill.

Aquesta llista de dos estats és una **política conservadora del lector UC-002**, no una migració ni una nova restricció SQL. Qualsevol estat legítim nou requereix reconciliació explícita amb el contracte SIF abans de permetre cobrar; no se n'infereix cap equivalència. Es conserva l'històric; **SUPERADA PARCIALMENT** la lectura permissiva d'estats desconeguts, no els bloquejos del canal ni les decisions fiscals pendents.

## Procedència, codi i regressions

- Adaptat el fitxer de branca `intranet/SifPaymentWorkspace.php`, preservant el guard de llistes publicat anteriorment, la tipificació d'entrada, les rutes especials i els imports confirmats.
- Ampliat `intranet/tests/uc002-sif-read-integrity-test.php` amb **6 fixtures negatives**: estat `UNKNOWN`, estat `CONFIRMEDX`, PENDING sense tipus, sense import, import malformat i tipus desconegut. Totes han d'obtenir `read_integrity=false`, `mutation_allowed=false`, `REVIEW_SIF_SNAPSHOT` i el builder ha de rebutjar el payload.
- Indexat a `documentacio/04-casos-us/UC-002/README.md`.
- La prova existent de PENDING vàlid que no redueix el pendent es manté com a control positiu.

Verificació acotada local: PHP 8.4.24 admet els valors coneguts `CONFIRMED/PENDING` i marca els desconeguts per revisió; comprovació estàtica del bloc modificat i de les sis fixtures. **NO EXECUTAT:** runner real del checkout complet, `php -l` del fitxer canònic publicat, MySQL8/dues sessions, HMAC/HTTP, navegador, SMTP, AEAT, CI acreditada, PRE/PROD. No atribuir PASS funcional a cap prova no executada.

```bash
php -l intranet/SifPaymentWorkspace.php
php -l intranet/tests/uc002-sif-read-integrity-test.php
php intranet/tests/uc002-sif-read-integrity-test.php
bash intranet/tests/run-uc002-tombstones.sh
```

**Rutes i dependències:** pantalla/POST/lectures UC-002 HTTP 503 abans de qualsevol dispatch; mutadors legacy HTTP 410. #929 conserva UC-023 i el pendent de font bancària/emissor F1; #1167 notes/modal, #1130 JS, #969 notificacions i #946 journal WEB. Sense merge, FTP, DDL, dades reals, flags, factures, CHARGE ni desplegament.
