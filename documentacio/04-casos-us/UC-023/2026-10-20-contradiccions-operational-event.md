# UC-023 — Atribució operativa del cobrament: evitar un fals CONSISTENT

**Data:** 20/10/2026 · **Repositori:** orgmeriemprismacat-del/verifactu · **PR propietària:** #1145.  
**SHA llegit abans de l'increment:** `fc9055dcf569b60d7fc347b0124a8e056acb46c3`. **Main prèviament conciliat a la PR:** `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`.  
**Estat de desenvolupament de UC-023:** PARCIAL / NO-GO operatiu i fiscal. No es modifica cap decisió aprovada.

## Defecte reproduït en la revisió estàtica

El mètode `Uc023InstallmentEvidenceInspector::hasMatchingOperationalEvent` retornava `true` tan aviat com trobava una fila `REGISTER_INSTALLMENT_PAYMENT` coherent amb l'UUID, la factura i la matrícula. Això permetia que una segona fila del **mateix UUID_PAYMENT** i la mateixa correlació amb una altra factura, matrícula o estat econòmic quedés ignorada. No es dedueix corrupció de dades reals; és un defecte de diagnòstic read-only.

## Canvi executable i frontera

Ara el mètode recorre **totes** les files `REGISTER_INSTALLMENT_PAYMENT` de l'UUID seleccionat i exigeix `SOURCE_TYPE=INSCRIPCIO`, la mateixa `SOURCE_ID`, `UUID_FACTURA` i estat `RECORDED|REUSED` en cadascuna. Cal que hi hagi almenys una fila. Es poden donar múltiples registres de replay coherents sense crear un segon CHARGE. Les files d'altres UUID o tipus d'operació no acrediten ni invaliden per si soles aquest rebut.

Si hi ha contradicció, el CLI existent `sif/scripts/verify-manual-installment-evidence.php` ja projecta el check `has_operational_event=false` a `REVIEW_REQUIRED` i exit 1. **No** es fa INSERT/UPDATE/DELETE, rectificativa, nova F1 ni backfill.

**Fitxers canviats en aquest increment:** `sif/src/Service/Uc023InstallmentEvidenceInspector.php`, `sif/tests/run-uc023-evidence-inspector-pure.php`, aquest dossier i la nota de proves corresponent. El runner continua sota el workflow existent; no es canvia el workflow, l'endpoint, PaymentService ni un altre escriptor.

## Proves i límits

- PASS local PHP CLI 8.4.24: **8 casos purs / 0 FAIL**, executats sobre el mateix contingut del mètode proposat i verificats mitjançant hash de fragment. Casos: fila vàlida, dos replays coherents, factura aliena, matrícula aliena, estat inconsistent, pagament diferent, sense evidència o operació diferent.
- El runner versionat de l'inspector passa de **46 a 51 casos definits** amb cinc regressions específiques. L'execució íntegra d'aquest runner amb l'autoload del repositori **NO EXECUTADA** en aquest tall; no declarar 51 PASS.
- NO EXECUTAT: MySQL 8 i transaccions reals, HTTP/HMAC, bank attestation, F1+CHARGE atòmic, AEAT, PRE/PROD, browser, SMTP/outbox, flags o desplegament.

## Dependències no superades

#929 manté el lector preliminar d'atestacions però **font/signatura durable i aprovació fiscal PENDENT DE DECISIÓ** i emissor MANUAL atòmic absent; #903 és propietària del consumidor INTRANET/projecció/notificacions; #1022 del SQL de diagnòstic. L'històric d'aquest dossier no supera DEC-FRAC-2026-10-11-01..06, els guards 503/410 ni la restricció de cap merge/desplegament sense autorització. `codi-drive/` i `original/` són referència i no s'han modificat.
