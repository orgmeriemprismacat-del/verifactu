# UC-025a — Identificadors IDPAG sense pèrdua de precisió al navegador

**Data:** 21/10/2026. **Estat:** candidata en la mateixa PR #916 DRAFT; no integrada ni desplegada.

## Revisió de baselines i contractes

- `main` revisat: `63f92dfe6c2729b8c673183febbf61f670a03aad`; #916 pare: `a0c8bfa54c7d89fab2b2613dac3c608826227474`.
- #927 UC-086 segueix DRAFT `1753c435c067dd1785e5679d4e4717f8e1a0bbf1` i és propietària de l'auditoria de transaccions i `reconcile.php`; #976 gestiona el paquet de desplegament. Cap fitxer de cap d'aquests fronts s'ha modificat aquí.
- DEC-IDPAG-RESERVA-PERSISTENT-2026-10-14-01 aprovada a main; la migració de comptador defineix `BIGINT UNSIGNED`. Les comprovacions de la #887 sobre tipus físics, escriptors i entorns continuen pendents.
- Dossier precedent `13-idpag-bigint-cursor-2026-10-20.md` conserva l'històric: **SUPERAT PARCIALMENT** el criteri que `PHP_INT_MAX` era un límit suficient per a la sortida JSON.

## Defecte C-025A-JSON-53BIT

La versió anterior retornava nombres PHP en `idpag`, `candidates[].IDPAG`, `snapshot.enrollments[].IDPAG` i `next_after_idpag` sempre que cabessin a un `int` de PHP. Però `JSON.parse()` i les expressions numèriques JavaScript només representen enters consecutius exactament fins a `Number.MAX_SAFE_INTEGER = 9007199254740991`. Un IDPAG major, encara que sigui vàlid en MySQL i PHP, podia canviar de valor o produir salts incorrectes de cursor en el navegador.

## Implementació

- `IdpagInspectionService::idpagIdentifier()` continua validant decimal canònic positiu fins a `18446744073709551615` (zero només al cursor inicial) i retorna `string` si supera el **menor entre PHP_INT_MAX i 9007199254740991**, `int` només quan ambdós clients el poden transportar exactament.
- Normalització també de totes les `candidates[].IDPAG` i `snapshot.enrollments[].IDPAG`; el cursor `next_after_idpag` es calcula sobre l'últim valor ja normalitzat, sense conversió a `float`. Els paràmetres PDO continuen preparats i el lector WEB és de només lectura.
- La UI usa `textContent` per mostrar els IDPAG i `String(next)` per al següent POST; no introdueix càlculs de preu, doble càrrec ni decisions fiscals.
- El nou contracte no crea IDPAG, pagaments ni factures i no acredita liquidació bancària. Font WEB/SIF separada.

## Regressions i gates

- Runner `sif/tests/run-uc025a-idpag-boundary-no-db.php`: nous límits JS `9007199254740991` vàlid en número, `9007199254740992/3` string, `PHP_INT_MAX` string; conserva les proves negatives existents.
- `Uc025DiagnosticWorkflowTest::testInspectorPreservesBrowserUnsafeIdpagAcrossPagesAndSnapshot`: dades SQLite sintètiques amb 9007199254740993/995, dues pàgines i snapshot, incloent absència de creació de pagaments.
- Revisió estàtica del contracte i proves locals d'aïllament s'han de separar de la suite PHP/SQL, HMAC, host, navegadors reals, #927 i format TPV real. Cap prova de BD empresarial ni migració efectuada.

**NO-GO:** fins a reconciliar #916 amb `main` i #927 i verificar tipus físics, autoritzacions, la release i les proves d'entorn expressament ajornades. No fer merge/FTP/DDL/flags sense autorització.


## Proves locals reproduïdes (21/10/2026)

- **26 PASS/0 FAIL**: `run-uc025a-idpag-boundary-no-db.php` complet i byte-idèntic al runner GitHub, fent Reflection sobre la classe **íntegra** `IdpagInspectionService`.
- **14 PASS/0 FAIL**: nou `run-uc025a-json-safe-no-db.php` amb el servei i repositori **íntegres i idèntics** als blobs publicats, i un PDO sintètic que només proporciona `SELECT`; comprova dues pàgines, `JSON` amb IDPAG entre cometes, snapshot, dues connexions separades i absència d'escriptures. `git hash-object` del runner: `9f71355cd8743c876084150380362758e1213d72`.
- **5 lints PHP PASS**, Node `JSON.parse` de string IDPAG PASS, PHP CLI 8.4.24. Bootstrap local reduït (no és la configuració/servidor SIF productiu).
- Evidència: [JSON del 21/10](../../05-proves-i-evidencies/UC-025/2026-10-21-idpag-js-safe-offline.json). **NO EXECUTAT** PDO SQLite/MySQL, tot el reconciliador TPV ni la composició amb #927, HTTP/HMAC, banc o hosting. El runner nou d'origen del pagament queda versionat, però sense PASS atribuït.
