## Seguiment DEV 30/12/2026 · Continuïtat del grup

[DEC-UC118-GROUP-DRAFT-CONTINUITY-2026-12-30-01](../../../00-control/01-governanca/DEC-UC118-GROUP-DRAFT-CONTINUITY-2026-12-30-01.md): correcció del pas de tres participants a zero abans del resum. Sessió UC118 aïllada de la clau legacy, persistència abans de l'ACK, conservació del recompte anterior si es detecta divergència. Proves locals PASS; FTP i resum DEV postdesplegament pendents. Sense flags ni efectes econòmics.

## Seguiment DEV 30/12/2026 · Resum GRUP i desplegament CURS

[DEC-UC118-READONLY-SUMMARY-DEV-2026-12-30-01](../../../00-control/01-governanca/DEC-UC118-READONLY-SUMMARY-DEV-2026-12-30-01.md): tres participants de prova, HTTP 503 abans de POST; compatibilitat read-only i recuperació del resum sense perdre grup. CURS logs encara antics, cal verificar FTP/OPcache; no es confirma matrícula o pagament. Cap flag.

# UC-118 — Alta pública WEB de grup, reconciliació main

**Data de revisió:** 27/10/2026. **Abast:** un curs i una edició. **Estat codi:** DESENVOLUPAMENT COMPLET EN CANDIDATA SELECTIVA. **Validació funcional/d'entorn:** AJORNADA, [issue #1368](https://github.com/orgmeriemprismacat-del/verifactu/issues/1368). **Desplegament/flags:** NO.

## Arquitectura integrada

La inscripció de 3..500 participants de grup s'origina a `web/DescompteGrup.php`; els tres endpoints `web/ajax/{afegirAlumne_desompteGrup,mostrar_resum_dades_descompte_grup,enviaDades_DescompteGrup}.php`, el JS i els 17 helpers UC118/091 realitzen comprovacions estrictes sobre participants/document tipat, edició i ID_PREU, tram de preu vigent, acord explícit i HMAC de l'oferta.

El POST registra `group_enrollment_attempts`, responsable/matrícules i `uc091_group_quote_snapshot` al mateix COMMIT WEB, després de comprovar tarifes/dates sota lock. Reintents d'una alta ja confirmada retornen la identitat persistent, sense nova reserva d'IDPAG; incertesa 202/503 requereix consulta sense reenvii automàtic. Les notificacions continuen síncrones postCOMMIT amb estats durables, no un outbox nou.

El SIF autoritatiu `sif/src/Service/RedsysGroupPaymentIntentService.php` conserva les rutes UC016/088/130 de main. Només en **DEV/TEST i amb el flag privat explícit**, la UC091 llegeix la quota acceptada de WEB amb transacció RR, construeix el payload comercial, fa staging, bloqueja la cobertura fiscal SIF i verifica el preu, participants/relacions i `paid_before` abans de crear DS_ORDER. Amb el flag OFF es conserva el contracte anterior. Cap cross-DB COMMIT ni cobrament en aquest lliurament.

Les tarifes amb scope `CURS/MES` ambigües es rebutgen, sense inventar precedència general/específica. Després d'un cobrament el SIF conserva la seva autoritat UC016/UC088. El multicurs/gestió de grup a Intranet és UC130.

## Procedència i compatibilitat

- Main base: `bb9437827a3a8c3df985efeb6b63c31231320f07`.
- Font seleccionada #1370: `99f5d0fbd5ccedc6a0a23b599f5eaea64c1a0528` (només blobs validats per path, cap merge de la història).
- Codis WEB: `b2486c879cf884a960a0f7505d21ac189f06aac6`.
- SIF: `504bf8cafb5ff82ac8ce2249a197e66a4a9747ac`.
- 32 contractes WEB: `aefb25c45fab97866d39de94a4300556ed740afb`.
- Manifest unit i gate compost: `9cf995780e401f4f59af230baaa924a898d21a49`.
- Manifest després de la unió, **1.284 SIF / 141 WEB / 746 runtime WEB**, cap ruta antiga eliminada, seccions sense duplicats.
- Les 25 inspeccions estructurals del codi font: [JSON](../../05-proves-i-evidencies/UC-118/2026-10-27-main-selective-static.json), **no equivalen a suites superades**.

## QA i desplegament — diferits

Quan la responsable ordeni reprendre la validació: `node scripts/uc118-uc091-native-gate.cjs` i totes les proves MySQL8 de concurrència i dues connexions, HTTP GET→POST/CSRF, reintents/timeout, SMTP, WEB→PAY→SIF/Redsys i fiscalitat AEAT. Confirmar permisos i secret HMAC privat, aplicar només migracions aprovades i provar l'entorn. La [issue #1368](https://github.com/orgmeriemprismacat-del/verifactu/issues/1368) continua oberta independentment d'una fusió de codi.

**Cap aplicació de DDL, FTP, canvi de flags, SMTP real, banc, factura, AEAT o desplegament.** El desenvolupament complet significa fonts preparades en una candidata reconciliada, no un GO operacional.


## 30/12/2026 · Continuïtat d'edició del grup

[DEC-UC118-GROUP-PARTICIPANT-VIEW-2026-12-30-01](../../../00-control/01-governanca/DEC-UC118-GROUP-PARTICIPANT-VIEW-2026-12-30-01.md): ACK amb vista i recompte persistits, restauració del canal/Altres i etiqueta documental. Sense flags ni canvi de tarifes. Proves locals 5 i 10; hosting de la nova release pendent.
