# INTRA/PAY DEV · Concessions documentals UTC i revisió durant 96 hores

**Decisió aprovada:** [DEC-UC020B-PERMISOS-UTC-96H-2026-11-15-01](../../00-control/01-governanca/DEC-UC020B-PERMISOS-UTC-96H-2026-11-15-01.md)  
**Integrat a codi `main`:** PR #1804, merge `d97ce4004a86cbe7df35a8ac3cd4c072b8ca48bb`; **no desplegat** per FTP.  
**Abast:** SIF-DEV i Intranet DEV. No modificar ni la vista original ni les seves icones, columnes o permisos de secció.

## Què canvia

- El POST propietari `grant-current-case` concedeix permisos de revisió i projecció de **96 h** a l'actor i cas actual, en lloc de 24 h del codi anterior (i 72 h de la proposta inicial). El diàleg diu «96 hores (4 dies)».
- Els tres emissors de `discount_evidence_access_grant` escriuen explícitament **`CREATED_AT=UTC_TIMESTAMP()`**. `EXPIRES_AT` ja es construeix en UTC mitjançant `gmdate()`; els predicats d'autorització usen `UTC_TIMESTAMP()`.
- L'stager legacy de custòdia compara `EXPIRES_AT` amb `DateTimeImmutable` en UTC; no interpreta una cadena DATETIME UTC com si fos la zona local de PHP.
- `SUBMIT_EVIDENCE` és un permís **només per a la pujada**, amb TTL curt independent; no s'amplia a 96 hores. Un document `READY` és custòdia registrada i no depèn de la vigència posterior del grant de pujada.

## Fitxers per a desplegament selectiu per FTP

PAY-DEV, `htdocs/`:
- `public/api/discount-evidence/grants.php`
- `src/Service/DiscountEvidenceGrantAdminService.php`
- `src/Service/Uc020bEnrollmentEvidenceBridge.php`
- `src/Service/DiscountEvidenceEnrollmentStager.php`

INTRA-DEV, mateixa estructura publicada:
- `public/js/validar-descomptes-taules.js`
- `app/ajax/alumnes/manageSensitiveDiscountGrants.php` (comentari de contracte, sense mutació de negoci)

No copiar directoris sencers: preservar els altres canvis de main, la sessió, els secrets, els grants i la configuració.

## SQL de contrast només lectura

Executeu a `sif_dev` des de phpMyAdmin. Mostra el desfasament de sessió i les dates tal com estan emmagatzemades, sense `UPDATE`:

```sql
SELECT @@session.time_zone AS zona_sessio,
       NOW() AS hora_sessio,
       UTC_TIMESTAMP() AS hora_utc,
       TIMEDIFF(NOW(), UTC_TIMESTAMP()) AS desfasament;
SELECT UUID_VALIDATION, ACTION_CODE, GRANTED_BY, CREATED_AT, EXPIRES_AT,
       TIMESTAMPDIFF(SECOND, CREATED_AT, EXPIRES_AT) AS segons_aparents,
       TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), EXPIRES_AT) AS segons_restants_utc,
       REVOKED_AT
FROM discount_evidence_access_grant
ORDER BY CREATED_AT DESC
LIMIT 20;
```

En registres **nous** després de la publicació, amb la vista RAW de MySQL, les dues columnes són UTC. Per a un nou `SUBMIT_EVIDENCE` amb TTL de 1800 segons, `segons_aparents` serà aproximadament 1800 (s'accepten pocs segons de desfasament entre PHP i MySQL). Per a una concessió nova `grant-current-case`, aproximadament 345600 segons. La resta d'autorització es compara amb `UTC_TIMESTAMP()`.

La consulta anterior sobre registres antics pot mostrar `segons_aparents` aparentment negatius: les dades històriques són fruit de zones diferents. **No** corregir per SQL el passat sense migració forense aprovada; tampoc confondre la zona MySQL amb un TTL ja expirat.

## Acceptació funcional

1. Executar `php sif/tests/run-uc116-grant-utc-contract-no-db.php` i `node intranet/tests/discount-validation-documentary-dom.test.cjs` al checkout complet, més lints PHP/JS dels fitxers modificats.
2. Verificar l'HTTP de WEB `/ajax/uc020b-submeter-justificant.php` i el SIF `discount_evidence.STORAGE_STATUS='READY'`. Les cinc inscripcions informades per la responsable el 15/11 són documentals `READY`.
3. Un rol autoritzat de Secretaria concedeix explícitament accés al cas i comprova que la resposta està vinculada a l'actor/expedient. No hi ha concessió automàtica en obrir la pantalla.
4. Comprovar que `READ_EVIDENCE` només dona bytes verificats; `DECIDE_DISCOUNT` permet decidir de forma idempotent; la projecció continua subjecta a grants i polítiques. Repetir amb grants revocats/caducats: denegació.
5. Verificar amb UTC que les noves concessions d'administració duren 96 hores. Comprovar també l'estiu (Europe/Madrid UTC+2) amb una prova de rellotge sintètica; no canviar la zona global del servidor.
6. **Altres incidències:** l'HTTP 503 `UC116_CUSTODY_FAILURE` pot venir de writer/polítiques UC020b incompletes; aquesta PR no canvia l'endpoint `manage.php`, la migració 000117, les variables PAY ni les comprovacions del preflight.

**Limitacions:** els registres ja concedits (inclosos els permisos de pujada del 15/11) no s'allarguen ni canvien; MySQL/HTTP/FTP s'han de provar al servidor quan s'instal·li el canvi.
