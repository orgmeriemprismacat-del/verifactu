# UC-008 — Claim de dispatch d'un sol ús (PROTOTIP OFF/DEV, 21/10/2026)

**Estat:** implementat únicament a #1176 OPEN/DRAFT, no a main, sense desplegament. **DEC PREPSUBMIT PENDENT, NO APROVADA.** Històric 20–23 preservat.

## Defecte

El controlador només feia assertPrepared, una lectura. Dos POST mutadors directes de la mateixa reserva podien superar-la abans d'entrar al lifecycle. La UI ja rebutja reused=true, però això no protegeix el servei davant un client diferent o dues peticions paral·leles.

## Correcció publicada

IncidentCommandPreparation::claimDispatch valida sessió/actor/rol a través del controlador, flag DEV exacta, esquema efectiu sif_dev i clau, correlació, tipus, incident i hash JSON byte-exactes. En estat de preparació encara actiu i sense una altra transacció oberta, executa un sol UPDATE compare-and-set: DISPATCH_CLAIMED_AT passa de NULL a CURRENT_TIMESTAMP(6), amb COMPLETED_AT IS NULL i tots els camps d'identitat i payload al WHERE. Requereix execute=true i rowCount=1. Una segona petició retorna 409; un error SQL retorna 503 sanititzat a l'API.

El controlador sif/public/sif/incidencies/actions.php utilitza claimDispatch en comptes de la lectura assertPrepared només en les cinc mutacions de gestor i només quan el prototip es troba activable en DEV. No s'ha tocat el lifecycle/journal propietari #920, cap worker fiscal ni el projector #819/#1193. Sense retry, compensació, cancel·lació de claim ni escriptura a factures.

## Proveniència amb SHA del blob publicat

| Fitxer | SHA |
| --- | --- |
| sif/src/Service/IncidentCommandPreparation.php | 0fb22a7f1b4c2d06c1a481ffb72a987dca650815 |
| sif/public/sif/incidencies/actions.php | 2a5ab1c4d182f3c009c29e9a12dddce190df7a40 |
| sif/tests/run-uc008-durable-prepare-no-db.php | 8ba8f8463fe958e17dd2109c301468a6d1a9fae2 |
| sif/tests/run-uc008-durable-source-contract.cjs | c927ca8d83be26b0e121ffe0cd4cdf86c30c0622 |
| sif/database/diagnostics/2026_10_21_uc008_durable_prepare_schema_readonly.sql | 1318bf562f343dfba262c62517440ff85159875f |

## Evidència executada

- **PHP 8.4.24 CLI**, fitxers amb blobs exactament idèntics als de GitHub: tres lints PASS i FakePDO **30 PASS / 0 FAIL**, exit 0. Inclou manca de preparació, primer claim únic, segon claim 409, altre actor 409, payload alterat 409, UPDATE que retorna false 503 i REVIEW_REQUIRED després d'un claim sense journal.
- **Control negatiu** amb el mateix runner nou però el servei anterior recuperat byte-idèntic al blob Git f3facfe8a6d16f9bdffa3cff75303e4d112dff02: **24 PASS / 6 FAIL** precisament en les sis noves comprovacions del claim.
- Auditor estàtic, executat sobre el codi publicat: **41 PASS / 0 FAIL**. Última verificació JS prèvia del panell, sense canvis de frontend en aquest lot: **152 PASS / 0 FAIL** amb DOM/HTTP/Storage simulats.
- **NO EXECUTAT:** MySQL 8/InnoDB amb dues connexions reals, autocommit del hosting, cursa concurrent de dos POST, HTTP/CSRF/rols reals, projector/notificacions, PRE E2E, DDL, migracions ni activació. GitHub Actions sense passos executats acreditats no és una prova PASS.

## Límits del prototip i schema pendent

La proposta física de la DEC-UC008-DURABLE-PREPSUBMIT-PENDENT incorpora ara DISPATCH_CLAIMED_AT DATETIME(6) NULL. **És text de proposta, no una migració aplicada o aprovada.** El diagnòstic de només lectura d'information_schema inspecciona la columna però no s'ha executat. Una taula sense columna falla tancada. No s'han canviat DSN ni flags.

Aquest UPDATE hauria de confirmar-se abans de la transacció lifecycle original, no com una transacció conjunta. Una fallada posterior o resultat HTTP incert deixa la reserva reclamada sense reintent: cal acordar revisió manual, retenció, i quina evidència acredita la finalització. Encara no existeix un hash compartit immutable que vinculi PAYLOAD_SHA256 del JSON preparat i PAYLOAD_HASH del journal d'UC-081; #920 és el front propietari d'aquesta garantia.

**Conclusió: nou claim implementat i provat offline en una candidata DEV/OFF, NO-GO d'activació ni de UC-008 completa.** Pendent decisió i migració autoritzada, concurrència MySQL, contracte de payload amb #920, #819 i validació PRE. Sense merge, DDL/DML, FTP ni desplegament.
