# UC-002 — Reconciliació #657 amb rebuts mixtos de #655

Data: 2026-10-12 (Europe/Madrid). Decisió: DEC-IDEMP-2026-10-12-01.
Baseline main: `61168923b4502aa0d4161b5900f497138e479328`.
Origen #657: `5cf3ca20cfdbea745531227a7419434098c46333`.
#655 integrada: `4a0e1db4b320e97880f26c7387fff7ca58b182c9`.
El delta posterior de main (#659) és documental, sense diferències PHP/SQL respecte #655.

## Canvis verificats

- Contrast de les tres referències i BANK_REF històric, sense prioritat excloent.
- Sempre es llegeixen claims i columna del moviment: un claim no amaga metadades
  contradictòries o dos pagaments històrics amb la mateixa referència.
- El camí idempotent també verifica propietari extern, estat CONFIRMED i
  economia/assignacions; un hash coincident no legitima dades persistides corruptes.
- Claims només després de verificar import exacte, tipus de moviment i totes
  les assignacions (UUID factura, import, tipus). StrictMoneyCents evita truncaments.
- Savepoints únics per creació, reús idempotent, reús extern i reclamació.
  El callback queda dins el límit atòmic. El caller pot capturar l'error i
  fer COMMIT de feina independent, sense conservar el cobrament/audit parcial.
- La recuperació de col·lisions cobreix únicament la persistència del pagament;
  una excepció 1062 d'afterPersist no provoca un segon callback.
- registerPayment delega al mateix circuit transaccional que la via interna;
  es conserven els fingerprints v1/v2 i els guards de main.

## Reconciliació de proves obsoletes

Dos tests de #657 requerien PaymentEnrollmentFundAllocationService, absent
tant a main com al HEAD de #657. Cap execució anterior d'aquests tests estava acreditada.

Uc002ConcurrentPaymentIdentityTest ara crida CourseEnrollmentFundAllocationService
real, amb una inscripció/factura de curs. Prova dues connexions MySQL: mateixa clau;
mateix rebut amb clau nova; tres referències simultànies. Una transacció bloqueja
l'altra; després del commit, el retry reutilitza moviment i fons, sense duplicats.

Uc002LedgerAtomicityTest es retira de la candidata, sense esborrar-ne l'històric Git.
No es porta un servei genèric antic ni se simula un contracte de negoci dins els tests.
La cobertura real de ledger, rollback i replay del curs queda a ReviewedCourseReceiptSettlementTest.
**Pendent separat:** reconciliar la capa genèrica enrollment_allocations dels
altres canals i els seus consumidors abans de certificar aquella funcionalitat.

El test legacy de lookup de main s'adapta a la nova regla: la consulta no
reclama el rebut; l'adopció verificada la proven les proves MySQL.

## Execució final

Entorn local aïllat: PHP 8.3.6, MySQL 8.0.46; SIF_ENV=test;
BD sif_test_receipts a localhost, usuari restringit a aquesta BD.
Instància efímera amb binlog desactivat per permetre les migracions/triggers de prova.
El primer intent amb binlog actiu va fallar per privilegis de CREATE TRIGGER;
es va recrear només la BD de proves, sense manipular el ledger de migracions.
Cap connexió a dades reals, Redsys extern o AEAT.

| Comandament | Resultat | Abast |
| --- | --- | --- |
| `php sif/tests/run-uc002-receipt-unit.php` | 29 PASS / 0 FAIL | Identitat, lookup, claims, auditoria i classificador de duplicats |
| `php sif/tests/run-reviewed-course-receipts-mysql.php` | 16 PASS / 0 FAIL | Els 15 casos de #655 i la nova regressió mixta d'àlies |
| `php sif/tests/run-uc002-reconciled-receipts-mysql.php` | 129 PASS / 0 FAIL | Bateria dirigida de 20 classes, integra les proves anteriors i regressions emissió/pagaments |
| `php -l` sobre els 13 PHP de la reconciliació | 13 PASS | Sintaxi; no substitueix proves |

**129 és el recompte conjunt, sense sumar de nou els runners solapats.**
No s'ha executat tota la suite del repositori. Les primeres execucions amb
dependències locals encara incompletes i els tests històrics absents van fallar;
els resultats de la taula corresponen a la bateria final reconciliada.

### Casos nous

1. Claim existent no pot amagar una columna històrica amb un altre UUID o duplicats.
2. Mateixa clau idempotent amb claim corrupte -> 409 sense moviment nou.
3. Semàntica d'assignació incompatible -> 409, cap àlies nou; retry correcte reutilitza.
4. Callback amb 1062 aparent d'idempotència -> una sola invocació, rollback
   de pagament/claims/assignacions, feina externa conservada i retry reeixit.
5. Fingerprint v1 amb assignació corrupta -> 409 sense restaurar claims;
   reparada la fixture, replay conserva UUID i reclama un cop.
6. Rebut mixt 50 EUR: 30 a factura prèvia + 20 a factura nova. Callback fallit
   després d'adoptar àlies -> comparació exacta de totes les files fiscals/econòmiques
   abans/després del COMMIT del caller. Retry i replay SIF/Redsys mantenen UUID,
   factures, numeració, cadena, assignacions i fons; només s'afegeix l'àlies validat.
7. Dues connexions en contenció amb DS_ORDER/PROVIDER_REF/BANK_REFERENCE
   -> un únic pagament, tres claims i un moviment de fons.

## Estat de lliurament

DOCUMENTAT i IMPLEMENTAT a #657; PROVAT/VERIFICAT només en l'abast local indicat.
La candidata s'alinea amb main incorporant #655; els antecedents de #215/#386/#543
no s'importen íntegrament ni es tanquen automàticament.
CI/Actions no està acreditada verda; la incidència coneguda de runners continua separada.
FUSIONAT: no. DESPLEGAT: no. PRE/hosting i la qualificació fiscal general continuen pendents.

## Revalidació i autorització de fusió

Meriem encarrega «fusiona amb el main». Es reconcilia la candidata amb
main@3d72b711d55ee86d2cc6b12420b1fe4305487bd7, que incorpora #660.
Es conserva la seva decisió canònica de callbacks caducats, codi i proves.
El conflicte era només al registre; resolució additiva, sense perdre cap decisió.

Reexecutat amb el nou receptor/repositori: 129 proves UC002 + rebuts mixtos PASS,
65 proves de callbacks/intents/worker PASS; zero fallades. Els 13 fitxers PHP
de #657 conserven exactament els SHA-256 del manifest original.
[Transcript focalitzat](../../05-proves-i-evidencies/2026-10-12-pr657-merge-revalidation.log).

Actions del head original f1e909f: 11 jobs failure amb runner_id=0,
runner_name buit i steps=[]; no executats. No és CI verda ni fallada d'una prova.
Cap review ni thread bloquejant; main protected=false. GO d'integració
de desenvolupament per aquest encàrrec explícit, amb merge normal i SHA esperat.
No autoritza desplegament. El resultat de fusió i SHA final queden al registre Git i #657.
