# UC-074 / UC-076 · Bloqueig de subsanació sense origen autoritatiu

> **SUPERADA PARCIALMENT PER la [implementació UC-076 de 26/10](../UC-076/03-implementacio-reconstruccio-snapshot-2026-10-26.md):**
> la reconstrucció des del snapshot immutable ja té font concreta, ingrés signat,
> aprovació, executor únic, auditoria i recuperació. Es conserva el default 503
> dels callers sense verifier i la prohibició de rebre camps AEAT del navegador.
> Aquest text documenta el bloqueig anterior; no implica desplegament posterior.

**Data:** 25/10/2026. **Base main revisada:** `175bb506144a2b13223f310a83e5a79e8eb4536f`. **PR:** #1316, `feat/uc074-fiscal-record-approval-boundary-20261024` (**draft, no merge**).

## Problema real

L'endpoint signat de #1316 ja bloquejava `SUBSANACIO` HTTP amb 503, perquè una pantalla no pot enviar lliurement `corrected_fields` de l'XML AEAT. Tanmateix, els nous mètodes *interns* `FiscalRecordUc074ApprovalService::approve()` i `FiscalRecordService::createApprovedSubsanationByUuid()` encara permetien rebre l'array de `corrected_fields` sense verificar una font de negoci autoritativa. Això no equivalia a un flux complet UC-074/076.

## Correcció implementada en branca

1. **Contracte nou `FiscalRecordUc074SubsanationSourceVerifier`**: l'adaptador propietari de la dada haurà d'acreditar els camps corregits a partir d'una font interna i versionada, rebent la factura i el registre bloquejats.
2. **Default `FiscalRecordUc074SubsanationSourceUnavailable`**: l'absència d'adaptador es rebutja amb 503. No es genera una aprovació ni un registre fiscal nou.
3. **Guard al productor UC-074:** per `recordType=SUBSANACIO`, es verifica l'origen de `corrected_fields` dins la transacció de l'aprovació abans de registrar `FISCAL_CORRECTION_CLASSIFIED`.
4. **Guard al writer UC-076:** torna a exigir el mateix verificador dins la transacció i amb el registre anterior actual, abans de validar la decisió congelada o escriure una nova cadena.
5. **Tests MySQL aïllats:** la prova positiva d'un registre AEAT rebutjat incorpora un verificador **sintètic exclusiu de test**, que comprova la identitat de factura a `corrected_fields`. Dues proves negatives noves exigeixen 503 tant si falta el verificador quan es proposa la subsanació com si falta quan es confirma. No es promou aquest verificador sintètic a cap configuració d'entorn.

**Sense canvi funcional sobre `ANULACIO`** ni sobre els mètodes originals `createSubsanationByUuid` que encara poden ser utilitzats pels tests/CLI locals amb els gates existents. Aquest canvi endureix només els nous mètodes aprovats UC-074.

## Verificació i estat

- `FiscalRecordUc074SubsanationSourceVerifier.php`: SHA Git `0b3ab4823fa8f7011f6d0145c1e5837cf01b9285` — **php -l PASS** local.
- `FiscalRecordUc074SubsanationSourceUnavailable.php`: SHA Git `a5089caa010adc45a1fe752604434e1df0d74df2` — **php -l PASS** local.
- PHP 8.4.24 amb les dues classes exactes i excepció canònica: instància PDO sense inicialitzar ni connectar; **PASS**: l'adaptador per defecte rebutja amb 503.
- `sif/tests/run-uc074-subsanation-source-no-db.php` versionat. L'execució local ha utilitzat un harness de prova equivalent; **la suite completa amb el bootstrap real no ha estat executada**.
- `FiscalRecordUc074BoundaryTest`: afegides regressions de productor/executor sense verificador i fixture positiu sintètic. **MySQL NO EXECUTAT**.
- També hi ha a la mateixa PR el guard d'identitat `RegistroAlta` contra factura original, [revisió específica](2026-10-25-06-identitat-aeat-original.md): 14/14 verificacions locals sobre classe exacta, cap MySQL.

## Què continua realment pendent?

**El verificador autoritatiu concret no existeix.** Cal determinar el *cas d'ús propietari* de la correcció, l'origen de les dades, el versionat, la verificació dels canvis permesos, els estats AEAT i el lock/revalidació entre serveis. No deduir `corrected_fields` d'un formulari, d'un total monetari o de la mera declaració humana.

Tampoc no s'ha certificat el cutover de tots els callers directes, ni les proves MySQL/HTTP/HMAC/AEAT TEST, ni la reconciliació de #1296/#1313/#1316. Fins a completar aquests punts, **UC-074 = PARCIAL / NO-GO**.

Sense merge, FTP, DDL, migracions, dades reals, activació de flags ni desplegament.
