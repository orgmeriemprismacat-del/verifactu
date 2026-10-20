# UC-002 — Conciliació del codi de #903 amb main per blob, sense merge

**Tall de lectura:** 17/10/2026 (Europe/Madrid) · **main:** `eedccad53b4b5a67bbdd7dc786590c71ec746fcd` · **PR propietària #903:** `7078da3b7662adc12fe28cabc901692d6affb469` (OPEN/DRAFT) · **base de PR:** `d2ce24affc851bea13b449323e6aaa77aab842ba`.

**Resultat del contrast GitHub:** `main..#903` està divergit (98 commits ahead i 830 behind en el tall consultat), però l'inventari de **70 paths de la PR** revela **59 files nous a la branca** i **11 files adaptats**. Els 11 fitxers adaptats tenen **blob de main idèntic al blob de la base original**, de manera que **no s'ha identificat una edició concurrent de main en cap dels 11 paths**. Això és una verificació de fitxer/procedència, no una execució de merge, compilació integral, ni prova de compatibilitat del runtime.

## Onze adaptacions que preserven el blob base de main

| Fitxer | SHA Git blob main i base exactament igual |
| --- | --- |
| `intranet/SifInternalApiClient.php` | `fbca76559595e4649167b1caaa06c81fd45c4cb5` |
| `intranet/SifPaymentWorkspace.php` | `06d007416e9bbb8e924ebd4006e7bc3d97d63867` |
| `intranet/ajax/alumnes/efectuarPagament.php` | `d79af654a4caccc6764b646f9cd3649641b5d4b8` |
| `intranet/alumnes-pagaments.php` | `a8d690f915b39c18cd83def7552cb2197a1d25b3` |
| `intranet/js/alumnes-pagaments.js` | `bb2e2f49dc56b0509e295abbed99abd3ab19f414` |
| `intranet/tests/run-uc002-tombstones.sh` | `db571b9e80161948ca78bc71061fb427633553e1` |
| `sif/public/api/payments/register.php` | `0dad5dad51f4bf23be9e7ff29ace2ed3c48072f4` |
| `sif/src/Repository/EnrollmentFundMovementRepository.php` | `d8a271cca931229f8274e8d251668bd3b5029f27` |
| `sif/src/Service/CourseLegacyPaymentSyncService.php` | `496bb255a99dd1727abbf7968759c792eea455ba` |
| `sif/src/Service/PaymentEnrollmentFundAllocationService.php` | `dc496e7ac26a57580d45d6fc4f391b67086a9873` |
| `sif/tests/Unit/CourseLegacyPaymentSyncServiceTest.php` | `a3e9af29a5cca3f840534473369a21b83a5e093a` |

**59 paths nous per grup:** 13 SIF runtime (vegeu [inventari de manifest PAY](2026-10-17-release-inventory-preflight.md)), 9 INTRANET executables/recursos i 37 documents/runners/proves. Les versions de #903 difereixen deliberadament de la base en els 11 paths adaptats; "diferent" no implica "incorrecte" i no s'han restaurat els snapshots de `original/` ni `codi-drive/`.

## Dependències encara no integrades i criteri de publicació

- #929 (UC-023) aporta el connector de fraccionaments; pot requerir el mòdul de la seva PR durant el recorregut #903, **no integrat per aquesta verificació**.
- #946 (UC-047) porta resum documental WEB/journal; no és equivalent al projector monetari ordinari. #911 UC-024 conserva reclamacions amb protecció 503.
- #969 conserva el propietari de notificacions CURS/REDSYS. #903 porta una notificació manual opt-in separada. El modal antic `save/send` continua pendent de reconciliació a #738/#751.
- #1016 `SifPaymentWorkspaceTest` ja apunta al codi canònic i les seves fixtures s'han reconciliat en branca separada, però el PHP complet de la composició no s'ha executat.
- El manifest PAY de #976 encara manca 13 paths #903; **gate executable a #903**, amb 6/6 PASS natius sobre blob idèntic i dos escenaris sintètics. El manifest compartit no es modifica aquí.
- Les quatre entrades UC-002 a intranet i la nova entrada d'avís continuen amb 503 abans de dependències; els dos mutadors GET antics amb 410.

**Límit:** la classificació de 70 blobs no verifica referències importades entre mòduls, compatibilitat PHP/MySQL, permisos, esquema, HMAC, sessions, documents, correus ni cap codi físicament desplegat. Les proves runtime i d'entorn continuen ajornades. **No s'ha fet merge/rebase, push a main, FTP, migració, canvi de flag o emissió/cobrament.** UC-002 **PARCIAL**, encara que aquesta auditoria de col·lisions per fitxer hagi reduït el risc d'integració.

**SUPERADA PER aquesta revisió:** la suposició no acreditada que "830 behind" equival a un conflicte necessari dels 70 fitxers. Es preserven els dossiers històrics i les conclusions NO-GO de cutover.
