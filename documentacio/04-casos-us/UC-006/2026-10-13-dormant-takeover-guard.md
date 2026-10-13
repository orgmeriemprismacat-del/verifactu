# UC-006 - guard durador d'assumpcio escolar, preparat sense wiring (13/10/2026)

Font exacta del servei: PR #790 (b7dd0b2202d0d79875d892d71189006de82da11f), GroupSchoolPayerTakeoverGuard.php. S'afegeix la classe com a infraestructura aillada, sense invocacio des dels circuits de pagament ni migracio executada.

El servei distingeix un grup sense assumpcio d'un grup amb assumpcio COMMITTED, valida la pertinença d'inscripcio al scope i requereix revisio d'un callback bancari tardà que encara no tingui CHARGE confirmat. En entorns fora del subconjunt DEV/TEST no dona autoritat per executar assumpcions. Tota excepcio continua tancant l'operacio.

El test d'origen s'ha adaptat exclusivament per provar directament GroupSchoolPayerTakeoverGuard: les cinc crides que esperaven wiring a PaymentLinkSourceBlockGuard han estat redirigides al nou guard. Aquesta integracio NO prova ni incorpora el wiring original. Runner optatiu: php sif/tests/run-uc006-takeover-guard-pure.php. Proves reals PDO/InnoDB i del callback Redsys NO executades.

No activar SIF_GROUP_SCHOOL_TAKEOVER_COMMIT_ENABLED ni desplegar el nou guard en cap checkout, SIF, PAY o intranet sense aplicar DDL controlat, confirmar locks, reconciliar el scope i fer E2E. PR #790 continua en DRAFT. No acredita operacio escolar, cobrament, emissio, revocacio o validacio fiscal.
