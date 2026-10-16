# UC-106 — Evidència local de lectura de matrícula pendent de pagament

**Data:** 16/10/2026. **Abast:** lector `LegacyCourseSnapshotRepository` i verificació de la preservació d'ID_INSC/IDPAG en relectures; control de capacitat UC-115 **PAUSAT**. Cap accés a WEB/INTRANET/SIF de DEV, PRE o PROD; cap secret, SMTP, Redsys, migració, FTP, merge ni flag.

## Codi auditat per blob Git

Els fitxers s'han reproduït en una carpeta temporal local i s'ha contrastat cadascun amb `git hash-object` i el blob obtingut de la branca de la PR #933:

| Fitxer | SHA de blob verificat |
| --- | --- |
| `sif/src/Repository/LegacyCourseSnapshotRepository.php` | `06cdb4f2bfb550e9d1c205778849028de2807ce4` |
| `sif/tests/Unit/Uc106PersistentEnrollmentReadTest.php` | `8f8da239e6ea5112dbf9058281459d94b04dfe9f` |
| `sif/tests/run-uc106-persistent-enrollment-offline.php` | `d41d40e20419043ec18e495a9d876eb2a266772e` |
| `sif/src/autoload.php` | `90a706911186688d3f4e81cdcd3ef137dddadbd8` |
| `sif/src/Exception/SifException.php` | `666b776e462322f5112b52908a178e9a026cc979` |
| `sif/tests/bootstrap.php` | `09006c1a13385290e249d24cc0f7306fc6c3b98f` |
| `sif/tests/Support/Assert.php` | `d0d2e652fd7129cc9009d9fd1091e0ef1230721f` |

## Execució real

**Runtime:** PHP CLI 8.4.24 (Linux). `PDO` disponible; `pdo_mysql` i `pdo_sqlite` no instal·lats. Comprovació de sintaxi (`php -l`) de repositori, test i executor: **PASS**.

```text
php sif/tests/run-uc106-persistent-enrollment-offline.php
[PASS] testUnpaidEnrollmentSurvivesRepeatedCheckoutReads
[PASS] testAmbiguousIdpagFailsClosedBeforeCourseRead
[PASS] testInactiveSiblingDoesNotBlockPendingEnrollment
[PASS] testExistingMStatusRemainsEligible
[PASS] testMissingAndInvalidIdpagFailClosedWithoutWriting
[PASS] testMissingCourseDoesNotChangeOrDeleteEnrollment
6 passed, 0 failed
```

La ruta de l'executor s'ha invocat sobre la reproducció local exacta dels fitxers versionats (identitats de blob confirmades), no sobre cap desplegament. Els PDO doubles intercepten SELECT i simulen les files: acrediten el **contracte PHP**, el predicat de detecció d'IDPAG ambigu, la relectura de dades i l'absència d'escriptures en aquest lector; **no executen el motor SQL de MySQL**, no acrediten bloquejos transaccionals ni cobraments reals.

## Verificacions pendents, no confondre amb PASS

- `sif/tests/Integration/Uc106UnpaidEnrollmentLookupTest.php` i el conjunt de regressions MySQL: **NO EXECUTAT**. Requereixen `sif_test*` aïllada, `pdo_mysql` i fixtures reals de base de dades.
- Reintents concurrents de POST WEB sobre una sola matrícula: **NO EXECUTAT**, responsabilitat UC-107.
- Correus SMTP, situació de COMMIT fallit i recuperació posterior: **NO EXECUTAT**, fronts WEB/UC-014.
- Intenció Redsys vencuda i conciliació segura mantenint l'alta: **NO EXECUTAT**, fronts UC-112/014.
- Reconeixement del cobrament, factura correcta i sincronització WEB/SIF: **NO EXECUTAT** en entorn.
- Revisió transversal dels processos que podrien donar de baixa una matrícula per impagament: **PENDENT**.

Aquesta evidència no modifica la decisió DEC-UC106-2026-10-16-01 ni autoritza fusió o desplegament.

## Contrast del resultat virtual de fusió (lectura només)

Consulta GitHub de `refs/pull/933/merge` sobre el `main` vigent en aquest tall: `sif/src/Repository/LegacyCourseSnapshotRepository.php` té blob **`3acc4a837aa66ed69fc1d0e42ba477a7bb0856ab`**, que conté tant el `NOT EXISTS` d'UC-106 com el `DecimalAmount::cents()` de precisió ja integrat a main. **No és cap merge real**; només es llegeix la referència sintètica d'avaluació de GitHub.

S'ha reproduït també exactament aquest blob virtual (verificat amb `git hash-object`), mantenint iguals els blobs de test i executor de dalt, i s'ha executat de nou el runner PHP 8.4.24:

```text
php -l sif/src/Repository/LegacyCourseSnapshotRepository.php
No syntax errors detected
php sif/tests/run-uc106-persistent-enrollment-offline.php
6 passed, 0 failed
```

**Resultat:** PASS 6/6 en el guard després de la combinació virtual; **no acredita** que el codi s'hagi fusionat realment, ni l'execució MySQL, ni el comportament del pagament de principi a fi. Les proves es van executar en una reproducció local dels blobs; no hi ha una còpia íntegra del repositori ni credencials de cap entorn al contenidor.

## Comprovació complementària del predicat SQL amb SQLite en memòria

S'ha extret el SELECT de lectura de `inscripcions` del fitxer de branca (blob `06cdb4f2bfb550e9d1c205778849028de2807ce4`) i s'ha executat amb paràmetre `IDPAG=700` i registres sintètics en una SQLite temporal en memòria. Un primer intent de preparar la cadena SQL del *harness* va donar «incomplete input» perquè l'extractor havia omès l'últim parèntesi; corregit l'extractor, la consulta extreta ha retornat:

```text
[PASS] pending-only [710]
[PASS] two-eligible []
[PASS] inactive-sibling [710]
[PASS] M-status [710]
[PASS] missing []
5 passed, 0 failed (SQLite in-memory SQL predicate; not MySQL)
```

Aquest segon contrast comprova la semàntica del predicat correlacionat en SQLite; **no substitueix** la prova MySQL InnoDB ni el contracte d'idempotència/concurrència dels escriptors WEB.
