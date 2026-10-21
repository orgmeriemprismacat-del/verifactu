# UC-023 — Origen fiscal del lot d’inscripció: només ORIGIN/històric NULL

**Data:** 20/10/2026 · **Lot:** PR #1145, només verificador posterior de lectura.  
**Revisió inicial:** `main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`, #1145 `16957d10d10fc4a25b975fdfd69b7f7c90a0a436`; #929 `54c2ac75a16a158bab1f8b642ad647c79c703ce0`, #903 `107f43f5e63081567070136741b11282d6b0b4e1` i #1022 `7bc3972ed3a00a1ed4736c69d2cfd3d90fbef31f` són fronts DRAFT no integrats en aquesta revisió.

## Defecte real i frontera de responsabilitat

El SQL de `verify-manual-installment-evidence.php` marcava `HAS_LINE_ENROLLMENT_LINK=1` quan existia **qualsevol** fila de `fact_rels` amb mateixa `UUID_FACTURA`, `ID_FACTURA_LINIA`, `SOURCE_TYPE='INSCRIPCIO'` i `SOURCE_ID=ID_INSC_DESTI`, sense restringir `RELATION_TYPE`. Això podia usar una relació de tipus diferent d’ORIGIN com a acreditació de la procedència econòmica d’una línia. És un problema potencial del diagnòstic, **no** prova que les dades reals siguin errònies.

El contracte canònic de `EnrollmentFundMovementRepository::invoiceHasEnrollmentCoverage` a main (blob `d8a271cca931229f8274e8d251668bd3b5029f27`) considera elegible un `fact_rels` d’inscripció només si `RELATION_TYPE IS NULL` o `ORIGIN`. El contracte per primera F1 manual nova de #929 exigeix `ORIGIN` explícit al seu postcondition; aquesta PR no substitueix aquella condició més estricta ni els serveis fiscals propietaris.

## Implementació

S’ha restringit **únicament** el `EXISTS` amb àlies `HAS_LINE_ENROLLMENT_LINK` del diagnòstic:

```sql
AND fr.SOURCE_ID = m.ID_INSC_DESTI
AND (fr.RELATION_TYPE IS NULL OR fr.RELATION_TYPE = 'ORIGIN')
```

No es canvia el codi que escriu `fact_rels`, les assignacions econòmiques, `InvoiceService`, endpoints, banc, AEAT ni les altres PR. Els vincles indirectes antics sense `RELATION_TYPE` continuen sent reconeguts; un vincle d’un altre tipus per si sol ja no pot acreditar aquesta traça. Sense cap relació autoritzada, el guard `fund_owned_by_enrollment_line` existent exigeix `REVIEW_REQUIRED` quan tampoc hi ha origen directe vàlid; mai inventa una inscripció, un lot ni una F1.

## Proves i criteris

El runner nou `sif/tests/run-uc023-origin-lineage-sql-no-db.php` extreu el `EXISTS` concret del CLI, comprova els cinc enllaços de factura/línia/inscripció/origen i fa mutacions sintètiques: eliminar un predicat, canviar ORIGIN per CREDIT_NOTE, afegir una mutació SQL o duplicar la subconsulta. **Execució local PHP CLI 8.4.24: 14 PASS, 0 FAIL, exit 0; php -l PASS.**

- Runner executable Git blob: `158fe6cea79ccd998b1dc2a5a8077cd856e12d51`, exactament els bytes executats.
- Fragment SQL del CLI nou (sense newline final), hash de blob verificat byte a byte en local i GitHub: `e07a04bb3dc17ee5549256b95c500a612322424d`.
- El runner s’ha executat localment sobre **fixture mínima que reprodueix exactament aquest fragment del CLI**, no sobre el fitxer CLI complet del checkout. El workflow invoca el runner contra el CLI complet en GitHub, però no es declararà PASS si Actions no ofereix passos verificables.
- El test estructural existent també exigeix el predicat ORIGIN/NULL.

**NO EXECUTAT:** MySQL 8, dues sessions, transaccions contra dades, SQL real, PHP CLI complet amb config/PDO, E2E #929 + #903, facturació F1 manual, banc/HMAC, AEAT, QR/PDF/SMTP, DEV/PRE/PROD i cap release.

**Decisions aplicables:** DEC-FRAC-2026-10-11-01/05, `00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md`; no se’n proposa cap de nova. `original/` i `codi-drive/` només són fonts de referència, no reescrites. **UC-023 global: PARCIAL / NO-GO**, no hi ha autorització fiscal per activar el primer emissor MANUAL; cap merge, secrets, DDL, migració, flags, FTP ni desplegament.
