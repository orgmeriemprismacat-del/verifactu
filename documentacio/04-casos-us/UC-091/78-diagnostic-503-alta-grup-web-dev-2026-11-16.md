# UC-091 / UC-118 — Diagnòstic de l'alta GRUP a WEB-DEV (16/11/2026)

**Estat:** diagnòstic tècnic candidat en branca, sense canvi de política comercial, sense proves de MySQL/HTTP/FTP. No és una autorització de desplegament.

## Evidències de l'incident

- 21:24 hora local: `UC107_EXISTING_ACTIVE_ENROLLMENT` a `Uc107EnrollmentWriteScope.php:50`. És la barrera prevista per a una matrícula activa existent de mateix document, curs, any i edició; `503` genèric no descriu adequadament aquest cas. No s'han exposat identificadors de l'alumnat.
- 21:25 i 21:31 hora local: `UC091_GROUP_STAGE_REVIEW_REQUIRED`, amb causa `DomainException` a `Uc091GroupTierQuoteJournal.php:198`. S'ha arribat a `lockAndCheckMembers()` després de reservar IDPAG i preparar els INSERT de la transacció. L'excepció es captura abans de `COMMIT` i s'intenta `ROLLBACK`, però les reserves durables prèvies s'han de conciliar per separat.
- El codi anterior comprovava nou invariants en un sol `if`: ID vàlid, curs, any, mes, tipus de matrícula, estat acadèmic, import unitari, ID duplicat i límit de membres. La línia de l'error **no identifica quina condició** ha fallat. No deduir un canvi de preu únicament d'aquesta excepció.
- Les dades del navegador (CSRF, HMAC, cookies i tokens) no són material diagnòstic públic ni es copien en aquesta evidència.

## Canvi de diagnòstic proposat

`web/app/inc/Uc091GroupTierQuoteJournal.php` manté les mateixes comprovacions, ordre, bloqueig `FOR UPDATE`, excepció, rollback i absència d'autoreintents. Només afegeix una classificació interna i una línia de log **sense dades personals ni imports**:

```text
UC091_GROUP_MEMBER_CONSISTENCY_REJECTED reason=AMOUNT_MISMATCH
```

Codis possibles: `ID_INVALID`, `COURSE_MISMATCH`, `YEAR_MISMATCH`, `EDITION_MISMATCH`, `TYPE_MISMATCH`, `STATUS_MISMATCH`, `AMOUNT_MISMATCH`, `DUPLICATE_ID` i `MEMBER_LIMIT`.

L'exemple d'AMOUNT és il·lustratiu, **no** la causa acreditada de l'incident. Si `exactMoney()` rebutja el format monetari abans de comparar-lo, conserva la seva excepció i el seu tractament actual.

## Prova local preparada

```bash
php web/tests/uc091_group_member_mismatch_reason_no_db.php
```

10 escenaris sintètics sense BD; la seva execució efectiva s'ha de registrar. També cal `php -l` dels fitxers tocats abans de publicar. Aquest canvi no inclou una prova E2E ni certifica integració o desplegament.

## Conciliació read-only abans de repetir

Cal comprovar que cap alta parcial ni rebut UC107 reservat es converteixi en una segona inscripció. A `web_dev` executar **només lectura** i adaptar el període a l'hora efectiva del servidor SQL:

```sql
SELECT r.STATUS,
       COUNT(*) AS rebuts,
       COUNT(DISTINCT r.IDPAG) AS idpag_diferents,
       MIN(r.UPDATED_AT) AS primer,
       MAX(r.UPDATED_AT) AS ultim
FROM uc107_enrollment_receipt AS r
WHERE r.CHANNEL = 'GRUP'
  AND r.UPDATED_AT >= '2026-11-16 00:00:00'
  AND r.UPDATED_AT <  '2026-11-17 00:00:00'
GROUP BY r.STATUS
ORDER BY r.STATUS;
```

Consultar a més els grups ja confirmats en `group_enrollment_attempts` i `inscripcions` segons els IDPAG autoritzats per l'operació. **No executar DELETE, UPDATE, TRUNCATE o reinicialitzacions** de `idpag_sequence`, rebuts ni matrícula per esborrar l'error.

## Criteri per resoldre

1. Obtenir el codi `reason` del log nou sobre un cas de prova controlat **només després de conciliar intents previs**.
2. Si és `COURSE_MISMATCH` / `EDITION_MISMATCH`, comparar la normalització del codi de curs al writer amb el codi acceptat per UC091; no desactivar la comparació estricta per defecte.
3. Si és `AMOUNT_MISMATCH`, comparar `inscripcions.A_PAGAR` amb `participant.TOTAL` dins de la mateixa transacció, sense reescriure la tarifa ni alterar imports originals.
4. Corregir llavors el productor responsable, provar POST/ROLLBACK/replay/SMTP amb MySQL i decidir l'activació de DEV. La política de duplicats UC107 i les fronteres fiscals SIF/AEAT no es modifiquen.

**No s'han inserit dades, executat HTTP de compra, enviat correus ni creat pagaments amb aquest canvi.**
