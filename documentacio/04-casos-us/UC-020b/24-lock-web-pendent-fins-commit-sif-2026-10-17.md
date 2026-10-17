# UC-020b — Bloqueig compartit WEB durant la creació de l'expedient SIF

**Data:** 2026-10-17 · **PR:** #973 DRAFT · **main revisat:** `489c2bcff4a1dae1b95c369c171e817f199a1142`.

## Defecte corregit

El primer guard de `SensitiveDiscountPendingEnrollmentGuard` llegia la matrícula WEB amb una consulta independent sense lock. Mentre `SensitiveDiscountCaseRegistrationService` encara mantenia el lock SIF sobre la `commercial_operation`, un altre procés podia modificar `WEB.inscripcions` abans del commit SIF. El cas PENDING resultant podia quedar vinculat a un estat WEB que ja no era pendent.

## Implementació

1. `SensitiveDiscountPendingEnrollmentGuard::assertPendingHoldingLock()` inicia **una transacció WEB pròpia**, comprova `DATABASE()=web_dev`, motor InnoDB, fila única per ID, `TIPUS_DESC=5..8`, `VALID_DESC=0`, producte, edició, import, moneda i absència d'intent/factura/pagament, i afegeix `FOR SHARE` al SELECT de la matrícula. Un `SELECT FOR SHARE` d'InnoDB bloqueja les actualitzacions exclusives de la mateixa fila mentre aquesta transacció està oberta i és compatible amb un usuari WEB de lectura.
2. `SensitiveDiscountCaseIntakeAuthority` continua fent servir el servei de registre existent: **l'ordre SIF→WEB** és `commercial_operation FOR UPDATE` → `WEB.inscripcions FOR SHARE` → concessió d'operació SIF `FOR UPDATE` → INSERT idempotent de `discount_validation.PENDING` i commit SIF.
3. Després del commit SIF, l'authority crida `releaseHeld(true)` i confirma també el commit de lectura WEB. Si el registre SIF falla, `releaseHeld(false)` desfà i allibera la transacció WEB; l'error es propaga. Un BEGIN WEB fals, una matrícula canviada, la pèrdua del lock o un COMMIT WEB fals són errors fail-closed. **No** es declara `PENDING` confirmat quan el resultat de la lectura bloquejada és ambigu: cal reconciliar el mateix `request_id`.
4. `assertPending()` continua disponible com a validació de lectura ordinària sense lock per a usos no escriptors, i mai no concedeix drets.

## Abast i limitacions

Aquest lock impedeix una cursa **durant la finestra de registre**, però WEB i SIF segueixen en dues BD separades i no tenen una transacció distribuïda. No impedeix que WEB canviï *després* d'alliberar el lock, no substitueix l'exclusió de duplicats ni el payment fence universal del front #996. Els passos posteriors segueixen obligats a rellegir la matrícula, validar el rebut, aplicar CAS amb locks i mantenir una barrera de pagament duradora per a tots els canals.

Si el servidor no disposa de MySQL 8 amb transaccions InnoDB i permisos per `SELECT ... FOR SHARE`, el nou camí falla tancat. **No** s'han concedit permisos nous al hosting ni s'ha passat de read-only a UPDATE. Aquest canvi no obre l'alta pública bloquejada per 5–8 ni crea matrícules, preus, URL o factures.

## Proves executades

| Codi/runner | SHA exacte del blob Git publicat | Prova PHP 8.4.24 |
| --- | --- | --- |
| `SensitiveDiscountPendingEnrollmentGuard.php` | `dd311e5d4742a197a5d79aa36b102e5efb2ff2b6` | `php -l` PASS |
| `SensitiveDiscountCaseIntakeAuthority.php` | `d0c51989b90c25d5377e600cf36ebf181855f8d8` | `php -l` PASS |
| `run-uc020b-pending-web-enrollment-fakepdo.php` | `d9a6095586cddaadc51dc5f2802984923903d7ca` | **36/36 PASS**, lint PASS |
| `run-uc020b-case-intake-authority-fakepdo.php` | `eea0d28e8313124e9da607e7f625c4951099a067` | **28/28 PASS**, lint PASS |

**64/64 PASS, 0 FAIL, 4/4 PHP lint PASS** sobre els fitxers locals exactes. Inclou lock mantingut fins al commit SIF, release en error de concessió, llegat en estat no pendent, begin/commit false i lock perdut. FakePDO **no prova els locks reals d'InnoDB**; caldrà una prova amb dos processos MySQL 8 a DEV quan hi hagi connexions i DDL.

## Pendents de completitud

Continua faltant el productor segur d'una **nova** matrícula WEB pendent amb política funcional documentada; aquest guard només accepta matrícules existents. També falta integrar l'UC-116 #958/#972, el payment fence compartit #996, les regles comercials i fiscals no aprovades, els permisos per cas i les proves d'entorn. Sense merge, migracions, SMTP, Redsys ni activacions. UC-020b **PARCIAL / NO-GO**.
