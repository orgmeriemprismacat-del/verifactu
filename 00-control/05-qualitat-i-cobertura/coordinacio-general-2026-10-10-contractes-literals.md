# QA GENERAL · patrons literals PHP · 10-10-2026

> **Arxiu d'evidència històrica (11/10/2026):** dossier original de la PR #458. El port selectiu executable ha estat fusionat amb `main` mitjançant la PR #562; els resultats, SHAs i bloquejos següents corresponen al tall històric descrit, **no** certifiquen un PASS del `main` actual ni autoritzen desplegament.


**Propietari:** Codex GENERAL. **Branca:** `codex/qa-literal-patterns-2026-10-10`. **Base provada:** `9b5e49016c6a71f97242e5cd71aae1b59c3e0c4d`.

La suite de [#399](https://github.com/orgmeriemprismacat-del/verifactu/pull/399) va revelar patrons de test amb variables interpolades accidentalment. Alguns fallaven; altres retornaven PASS amb warnings i comparaven fragments incomplets. Aquest lot repara quatre tests existents, sense canviar endpoints, serveis, SQL, snapshots ni `original/`.

## Canvis delimitats

| Fitxer | Correcció | Casos de lectura executats |
|---|---|---:|
| [AeatIntranetUiContractTest.php](../../sif/tests/Integration/AeatIntranetUiContractTest.php) | Conservar `$canReconcile` literal en el contracte de capacitat de conciliació | 3 |
| [InvoiceIssuePreproductionVerificationTest.php](../../sif/tests/Integration/InvoiceIssuePreproductionVerificationTest.php) | Conservar `$normalized` als set patrons de filtratge d'evidència | 2 |
| [RedsysGiftPreproductionVerificationTest.php](../../sif/tests/Integration/RedsysGiftPreproductionVerificationTest.php) | Conservar `$normalized` als cinc patrons del verificador de regal | 3 |
| [LegacyPrismaStudentCourseChangeBoundaryTest.php](../../sif/tests/Integration/LegacyPrismaStudentCourseChangeBoundaryTest.php) | Conservar `$status`; expressar el fragment d'arguments com a regex nowdoc sense interpolació ni dependència del sagnat | 4 |

El fragment del canvi de curs exigeix encara `'true', $tipusDesc, $validDesc, true` en aquest ordre i el tancament de la crida. La comparació anterior contenia 12 espais, però l'endpoint en tenia 16; corregir només la interpolació deixava un fals negatiu. La nova comparació accepta espais/salts de línia sense acceptar arguments permutats ni el booleà `false`.

## Propietat i concurrència

- #166, `c85b6ea14abed733e10046d8aa34d0abf82bce52`, comparteix tres dels fitxers. Contrastats els patrons d'AEAT i regal: conserven la interpolació errònia.
- #217, `92c232a06dbc3f8ca504b4afbc281e79dd043251`, i #223, `493f911e424b1fb9bf1a50e1233b20a59a1cfdb7`, comparteixen el test de canvi de curs. #217 modifica el flux i afegeix un altre argument; no s'ha copiat el test complet ni s'han traslladat aquestes decisions funcionals a main. El seu fragment de comunicacions també interpola variables.
- #442 (regressions AEAT), #454 (auditoria d'esquemes) i #457 (PAY-DEV) no modifiquen cap dels quatre tests, segons les llistes de fitxers consultades.
- Consultats els dossiers vigents UC-001/006/009; el test del panell continua contrastant la còpia `codi-drive`, sense acreditar ni activar l'overlay candidat de #331.
- `main` recontrastat abans de publicar a `ebee4d34b01edf27a6aa2dc9d8d68a8dd5ce0ac4`: els canvis nous afecten configuració/llocs privats d'AEAT i eines; cap dels 22 fitxers llegits en aquesta prova ha canviat. La base funcional d'aquest lot continua sent el SHA indicat a dalt.

Les branques de les UC no s'han modificat. Si #217 o #223 integren el test en el futur, cal conservar les seves signatures funcionals i aplicar només les correccions literals compatibles.

## Proves executades

Entorn Windows, PHP CLI 8.4.22. Preparada una còpia de **22 fitxers amb bytes Git exactes** per evitar que `core.autocrlf` alteri comparacions de font. El runner local selecciona explícitament 12 mètodes de lectura i converteix els warnings en `ErrorException`.

1. **Abans:** 6 PASS / 6 FAIL, exit 1. Causes: variables indefinides `$canReconcile`, `$normalized`, `$status` i `$tipusDesc`.
2. **Després:** **12 PASS / 0 FAIL**, exit 0, sense warnings.
3. **Checkout Windows real:** els mateixos **12/12 PASS**, sense comptar-los com a cobertura addicional.
4. **Controls negatius:** sis alteracions de fonts a la còpia QA provoquen exactament el FAIL del mètode esperat: substituir la capacitat de conciliació per `true`, retirar el guard `secret` de factura, retirar `merchant_key` de regal, canviar la variable d'estat acadèmic, substituir l'últim argument `true` per `false` i permutar els dos arguments de descompte.
5. **Control de format:** tabs i CRLF entre els mateixos arguments mantenen **12/12 PASS**. Cada font de QA s'ha restaurat en `finally` i se n'ha comprovat el digest.
6. Lint dels quatre PHP i `git diff --check`: correctes.

Només s'han llegit fonts als tests seleccionats. De `InvoiceIssuePreproductionVerificationTest` **no** s'han executat `testVerifierRequiresInvoiceUuidBeforeTouchingDatabase` (subprocés CLI) ni `testVerifierDetectsTamperedVisibleNumberAndBrokenFiscalChain` (MySQL); la resta de classes s'ha executat completa. No s'ha iniciat cap BD, procés AEAT ni enviament de correu.

Els sis controls negatius són comprovacions de sensibilitat d'aquests tests estàtics, no proves d'autorització, privacitat ni recuperació en un servei real. El runner general no s'ha canviat i encara pot permetre warnings en altres tests.

## Relació amb l'evidència anterior

Aquest lot tracta els patrons associats als FAIL F09, F11 i F23 del [registre de #399](https://github.com/orgmeriemprismacat-del/verifactu/blob/1058f46be8b0b46f3d2bc5f28bdb5d44db040693/00-control/05-qualitat-i-cobertura/coordinacio-general-2026-10-09-sintaxi-sif.md), i altres comprovacions que el runner general havia comptat com PASS amb warnings. El resultat històric **1.694 PASS / 31 FAIL** i la repetició de pack es conserven: no s'ha repetit la suite global sobre aquesta nova base i no se'n recalcula el recompte.

Continuen pendents les divergències funcionals d'aquell registre, els dos tests que canvien a PREPRODUCTION abans de `TestDatabase::fresh()` i els gates de #391/#399. Aquesta correcció és independent d'ambdues PR; no importa les seves reparacions de migració o càrrega.

## Traçabilitat i estat

Evidència local ignorada a `sif/var/qa-literals-20261010/`; no es publiquen còpies QA ni logs de dades d'entorn.

| Log | SHA-256 |
|---|---|
| `before.log` | `ea8bc154e4c5e678e5ed236bec54bc344bbd41607ea3998b2194fc7dbf40b62a` |
| `after-final.log` | `bbfa1e9091f7387a2afd37b27cc8dd7fc248711df381c5d875dfa5cd0383ad18` |
| `mutations.log` | `9d55ae83f8717517bb1d4400048ba291b35729a01e8b2b09ab0c3d77dbd280eb` |

**DOCUMENTAT / IMPLEMENTAT / PROVAT:** aquest lot de quatre tests i la seva evidència. **VERIFICAT:** 12 mètodes de lectura, sis controls negatius, format i sintaxi. **PENDENT:** CI executable del HEAD publicat, suite global i gates funcionals de cada UC. **DESPLEGAT:** no. Candidata DRAFT, cap merge.

Següent lot general: recontrastar la preparació de fixtures dels dos tests de preproducció, preservant el guard de `TestDatabase`; no desactivar la protecció ni tocar l'entorn real per fer-los passar.
