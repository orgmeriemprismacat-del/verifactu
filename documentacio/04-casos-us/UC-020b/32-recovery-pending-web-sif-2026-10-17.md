# UC-020b — Recuperació manual de WEB pendent → stage SIF (17/10/2026)

**Estat:** PR #973 **DRAFT, NO MERGED, NO DEPLOY**. Implementació de conciliació, no d'aprovació documental ni de cobrament.  
**Baselines consultats:** main@8b7efc6d33391703e711e8cefd4119d20bb31c16; #973@d4a99fc492b4d50c95d6435c3f2dbf1c19a27b1d abans del dossier.  
**Governança:** DEC-GOV-2026-10-11-01, DEC-UC020-FALLBACK-2026-10-16-01; sense aprovar categories, permisos, fiscalitat o compatibilitats noves.

## Fallada que es recupera

WEB pot haver fet COMMIT de matrícula provisional i rebut immutable sense que s'hagi confirmat el stage SIF, per exemple per timeout. No és segur crear una segona matrícula, reservar IDPAG o interpretar un timeout com a denegació. Ara el CLI llegeix el rebut original WEB i permet, **només amb ordre i configuració posteriors**, repetir el mateix hash per l'API HMAC existent. El SIF ha de revalidar la matrícula i el rebut amb locks propis.

**SUPERADA PARCIALMENT** la limitació dels dossiers 25–27 que descrivien només repetir el token del navegador com a recuperació: ara existeix un diagnòstic/reintent manual de stage. No implementa worker automàtic, custòdia UC-116, alliberament de pagament o finalització fiscal.

## Fitxers i classificació

| Fitxer | Estat i procedència |
| --- | --- |
| web/inc/UC020bPendingStageRecovery.php | Nou a #973, hash Git 1baccdbdf3f09b9d6d1b31288bfc45586c0e7cf5: lectura fail-closed |
| web/scripts/uc020b-recover-pending-stage.php | Nou a #973, hash 232f0ffd9087531b52e457ccf1322f8a3ca22062: CLI DEV, dry-run per defecte |
| web/tests/uc020b_pending_stage_recovery_fakepdo.php | Nou a #973, hash b8da3814e4d48c2803a077ccaa75e1c9fb68f8b6: 33 regressions |
| sif/tests/run-uc020b-offline-suite.php | Adaptat a #973; s'afegeixen els dos runners sense retirar els anteriors (31 totals) |
| web/inc/UC020bWebStageClient.php | Ja a #973; es reutilitza el transport existent sense duplicar HMAC |
| sif/public/api/discount-sensitive/stage-pending.php | Ja a #973; conserva l'autoritat de revalidació i l'idempotència |
| original/ i codi-drive/ | Fonts històriques contrastades; no modificades |

Cap taula nova és necessària per a aquesta eina. El scanner exigeix que **inscripcions** i **uc020b_pending_enrollment_request** siguin InnoDB, sessió amb autocommit, esquema físic web_dev, i claus úniques individuals sobre REQUEST_HASH, ACADEMIC_KEY i ID_INSC. La fotografia bootstrap WEB de main (hash 3bd79d719f7fea584112a419430c0820b1aed395) declara **MyISAM** per inscripcions; no coneixem el motor físic de DEV. Aquesta diferència és un bloqueig P0 de preflight, **no** una autorització per convertir la taula.

## Execució futura, exclusivament autoritzada

- Només diagnòstic DEV: **php web/scripts/uc020b-recover-pending-stage.php --limit=20**. Paginació opcional amb --after=ID, 1–50 files; l'eina no envia HTTP.
- **No executar ara:** el mode --execute requereix SIF_ENV=development, WEB_DB_NAME=web_dev, WEB_UC020B_PENDING_ENROLLMENT_DEV_ENABLED=1 i WEB_UC020B_SIF_STAGE_DEV_ENABLED=1, més URL PAY-DEV exacta, credencial HMAC i rols explícits ja aprovats. Aquest script **no activa cap flag**.
- La sortida només conté quantitats i ID interns de matrícula. No hi ha DNI, causa, import, document, correu, hash de replay, HMAC ni secret. En error, resposta genèrica i exit diferent de zero.
- El scanner és una consulta **no bloquejant**; el stage SIF signat torna a validar sota FOR SHARE i transacció SIF. Un canvi d'import, tipus, documentació, cobrament o rebut fa fallar l'operació. Un replay idèntic reutilitza la mateixa operació; mai habilita factura, IDPAG, SMTP ni cobraments.
- Un resultat de stage ha d'acreditar UUIDv4, matrícula exacta, idempotency_reused booleà i tres negacions explícites: payment_enabled=false, sif_case_created=false i fiscal_authorized=false.

## Proves i estat

**PASS local PHP 8.4.24, blobs exactes verificats:**  
- Runner web/tests/uc020b_pending_stage_recovery_fakepdo.php: **33 PASS / 0 FAIL**.
- Runner web/tests/uc020b_pending_stage_recovery_cli_offline.php: **17 PASS / 0 FAIL** en processos CLI que no arriben a DB. SHA Git 56ee38ea12b97be0bc28f85ae61758621f985110.
- php -l dels quatre PHP: **4 PASS / 0 FAIL**.
- Negatius: MyISAM, sessió/esquema erronis, claus absents, rangs invàlids, import/tipus alterats, inscripció absent, IDPAG/PAGAMENT existent, estat desconegut, hash defectuós, resposta pagable o UUID invàlid. El FakePDO impedeix qualsevol SQL que no sigui SELECT.
- CLI local sense flags d'execució i invocat amb entorn PROD sintètic: refusos correctes abans d'obrir BD (no substitueix HTTP real).

**NO EXECUTAT:** suite de 31 runners del checkout complet, MySQL/privilegis/locks reals, migracions, HMAC HTTP, Secretaria, navegadors, SMTP, Redsys, PDF, AEAT ni DEV/PRE. GitHub Actions no acredita un PASS del HEAD final.

## Dependències i decisions que no es dupliquen

- **#958/#972 (UC-116)** custodien evidència, grants, revisió i retenció; **#996** té el payment fence de tots els canals. Només són branques, cap integració pressuposada.
- **#963 (UC-020/020a)**: després de denegació definitiva, alternativa AP elegible o ordinària, amb reconfirmació; un error tècnic no és una denegació. **#978/#1052** tenen la promoció i el preu.
- P05 de main és ara **USOC-only** sota controls DEV, no executor dels tipus 5–8. **SUPERADA** la frase històrica que el descrivia com a 503 incondicional; això no significa que la via sensible estigui activa.
- **PENDENT DECISIÓ FUNCIONAL/FISCAL:** permisos i evidència per tipus 5–8, retenció i còpies, protecció de textos lliures, component fiscal genèric, compatibilitats i correccions postfactura.

**Resultat:** recuperació manual de transport WEB→SIF **IMPLEMENTADA I PROVADA EN BRANCA** en casos sintètics. No és un E2E, no crea un expedient, no modifica el preu i no finalitza UC-020b. **DRAFT / NO-GO** de merge, flags i desplegament.

## Evidència reproduïble final del lot

[Registre JSON de proves PHP locals i hash exactes](../../05-proves-i-evidencies/UC-020b/2026-10-17-stage-recovery-forwardport-local.json): PHP 8.4.24 CLI, **33 + 17 casos PASS, 0 FAIL**, 4 lints PASS i SHA de cada blob comprovat després de l'execució. Els tests CLI només cobreixen refusos previs a connexió; no hi ha execució MySQL/HMAC, flags, pagaments ni E2E. L'evidència de comparació del writer amb main és **estàtica** i es manté separada.
