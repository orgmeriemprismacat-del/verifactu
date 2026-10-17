# UC-020b — Preflight WEB-DEV de només lectura (17/10/2026)

**Estat: IMPLEMENTAT I PROVAT LOCALMENT A #973, NO FUSIONAT / NO DESPLEGAT.**  
Baseline main@8b7efc6d33391703e711e8cefd4119d20bb31c16, #973@c85b9a0aa5da1f331ae822ede16c14d7b3bac7fa abans del dossier. La política de decisions continua sent DEC-GOV-2026-10-11-01 i el fallback AP després de denegació segueix DEC-UC020-FALLBACK-2026-10-16-01.

## Defecte i objectiu

La fotografia del bootstrap WEB (blob 3bd79d719f7fea584112a419430c0820b1aed395) defineix la taula inscripcions amb ENGINE=MyISAM; els serveis UC-020b d'alta provisional i projecció posterior exigeixen InnoDB, rebuts idempotents i locks. Les migracions noves de rebut **no converteixen inscripcions**. El motor físic del DEV no s'ha consultat ni deduït del bootstrap. Aquest preflight comprova el metadata real d'una sessió WEB-DEV futura, sense aplicar canvis.

## Rutes, dependències, estats i SHA

| Fitxer | SHA Git i funció |
| --- | --- |
| web/inc/UC020bPendingSchemaReadiness.php | 7be965bc37e741acc06660b6332250f537b08f43. Inspector PDO, exclusivament SELECT |
| web/scripts/preflight-uc020b-pending-readonly.php | 2ebede9a92d584a500536041c0e4f90a5bdbffae. CLI DEV amb configuració WEB canònica |
| web/tests/uc020b_schema_readiness_fakepdo.php | 351b596135557ff14bf95023123a867f48b06375. 34 proves FakePDO |
| web/tests/uc020b_schema_readiness_cli_offline.php | 785bd8a2d7f995b6202a2b0022661dbff3de78ba. 10 proves CLI sense accés BD |
| sif/tests/run-uc020b-offline-suite.php | Actualitzat amb 2 nous runners, **33 totals**, encara no executats íntegrament |

El preflight executa quatre consultes de només lectura: DATABASE()/@@autocommit, information_schema.TABLES, information_schema.COLUMNS i information_schema.STATISTICS. Requereix esquema físic web_dev, sessió autocommit, motors InnoDB, columnes necessàries i índexs de columna individual realment únics; **un UNIQUE compost no és un UNIQUE de la primera columna**. No consulta files de matrícula ni utilitza GET_LOCK, FOR UPDATE, INSERT, DDL, credencials visibles o secrets.

Gates independents:
- **pending_schema_ready_for_deferred_tests**: inscripcions + uc020b_pending_enrollment_request InnoDB, columnes i índexs compatibles.
- **projection_schema_ready_for_deferred_tests**: anterior més uc020b_web_projection_receipt i els seus índexs.
- **payment_authorized, migration_authorized, deploy_authorized**: sempre **false**, encara que els dos primers gates siguin true.

Les columnes es comparen sense distingir majúscules/minúscules segons la regla d'identificadors MySQL. Els noms físics històrics Poblacio i usuari són vàlids, encara que PHP els consulti com POBLACIO i USUARI. Aquesta correcció no modifica cap BD.

## Ús futur controlat

Només quan un operador autoritzi un diagnòstic en l'entorn WEB-DEV preparat:

    php web/scripts/preflight-uc020b-pending-readonly.php

No té --execute ni --fix; no accepta PRE/PROD/TEST. Si el motor actual és MyISAM, hi falten taules o índexs, o la connexió falla, retorna codi diferent de zero i resultat genèric. **No** convertir la taula des d'aquesta PR: qualsevol conversió requereix pla propietari de BD/UC-107, còpia, permisos, proves reals i autorització posterior.

## Evidència i límits

PHP 8.4.24 CLI, fitxers exactes verificats amb hash Git:
- 34 PASS / 0 FAIL: FakePDO, diagnòstic MyISAM, taules i claus absents, índexs compostos, errors, sessió física, columnes mixed-case.
- 10 PASS / 0 FAIL: CLI amb PRE/PROD/TEST, opcions de mutació i DEV sense connexió.
- 4/4 php -l PASS. **44 casos PASS** nous en total, a banda dels lints.
- NO EXECUTAT: inspecció real del hosting/BD, MySQL/locks, migració, HMAC/HTTP, Secretaria, SMTP, Redsys, PDF, AEAT, DEV/PRE E2E ni suite global de 33 runners. Actions no acredita PASS del HEAD.

Registre JSON amb SHA i comandos a la carpeta documentacio/05-proves-i-evidencies/UC-020b, fitxer 2026-10-17-schema-preflight-local.json.

## Dependències i criteri NO-GO

UC-116 #958/#972 custodien evidència/revisió; #996 bloqueja cobraments; #963 conserva fallback AP; #978/#1052 gestionen promocions. Cap d'aquestes PR obertes es considera integrada. Continuen pendents els rols/expedients, retenció/còpies, política de textos públics sense causa privada i validació fiscal de rectificacions. Les variants de tipus 5–8 no s'activen per l'existència d'aquest preflight.

**UC-020b continua PARCIAL / NO-GO**. No s'ha fet merge, FTP, desplegament, DDL, activació ni escriptura a dades reals.
