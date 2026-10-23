# UC-002 — Correcció del compte lector WEB per a avisos de rebuts

**Data:** 18/10/2026 · **PR funcional propietària:** [#903](https://github.com/orgmeriemprismacat-del/verifactu/pull/903) · **Estat:** IMPLEMENTAT EN BRANCA / PROVES UNITÀRIES EXECUTADES / NO INTEGRAT / NO DESPLEGAT.

## Defecte verificat i correcció

L'adaptador `sif/src/Service/Uc002ManualNoticeWebReader.php` havia heretat una comparació de *DSN*: rebutjava `SIF_UC002_WEB_NOTICE_READER_DSN` quan era idèntic a `SIF_LEGACY_DB_DSN`. Una connexió MySQL es pot fer amb usuaris i permisos diferents **al mateix host i esquema**; per tant, aquesta comprovació bloquejava el cas legítim de lectura de `web_dev` amb un usuari `web_notice_reader` quan el writer llegat també apuntava a `web_dev`.

La correcció no afluixa les autoritzacions econòmiques ni les barreres HTTP:

- `Uc002ManualNoticeWebReader::assertDedicatedAccount()` valida el DSN `mysql:` i exigeix un usuari específic diferent —també ignorant majúscules/minúscules— dels usuaris `db`, `legacy_db` i `legacy_intranet_db`. **Una coincidència de DSN sola no és una coincidència de permisos.**
- `connect()` conserva els noms d'esquema fixats per entorn, rebutja producció, exigeix credencials privades, preparacions natives PDO i no accepta heretar una transacció oberta.
- Afegeix `SET SESSION TRANSACTION READ ONLY` a la connexió WEB. MySQL 8.4 documenta que aquesta ordre aplica el mode read-only a **les transaccions posteriors de la sessió**: [MySQL 8.4 — transaction_read_only](https://dev.mysql.com/doc/refman/8.4/en/server-system-variables.html). És defensa addicional; els **GRANT SELECT** del compte SQL són la frontera real de mínim privilegi.
- No es reutilitza cap credencial fiscal/legacy ni s'escriu cap fila de WEB, SIF, INTRA o factura.

## Evidència reproduïble

Font PHP Git blob `c23b760125c7ca7ed77a7e894f2ec5c30900762b` i test `c93ffb4378fdadc80d64077daadd05082c0644d8`; igualtat comprovada amb `git hash-object` als fitxers exactes del directori temporal. PHP 8.4.24:

```bash
php -l sif/src/Service/Uc002ManualNoticeWebReader.php
php -l sif/tests/run-uc002-web-reader-isolation-no-db.php
php sif/tests/run-uc002-web-reader-isolation-no-db.php
```

**RESULTAT EXECUTAT: 10 PASS / 0 FAIL**, i sintaxi PASS en quatre fitxers canònics/dependents. Casos: DSN WEB igual amb compte diferent acceptat; escriptors fiscal/WEB/INTRA rebutjats; capitalització diferent rebutjada; DSN no MySQL rebutjat; usuari buit rebutjat; producció denegada i credencials absents denegades **abans de crear PDO**.

[Evidència completa amb SHA i sortides](../../05-proves-i-evidencies/UC-002/2026-10-18-reader-account-isolation-local.log).

## Límits i gates posteriors

La prova és deliberadament sense BD i no acredita un compte configurat, ni `SHOW GRANTS`, servidor, MySQL real, TLS, HMAC, SMTP o credencials provisionades. La fase d'entorn haurà d'acreditar:

1. L'usuari efectiu del DSN lector només pot fer SELECT del mínim necessari a `WEB.inscripcions`; sense permisos d'escriptura ni accés a altres esquemes.
2. `SELECT DATABASE()` retorna `web_dev` amb `sif_dev` a DEV, `web_pre` amb `sif_pre` a PRE, i una parella de fixtures física a TEST; no unir entorns ni accedir a dades productives.
3. `SET SESSION TRANSACTION READ ONLY` s'ha acceptat realment al servidor i el procés del consumidor no introdueix un altre writer WEB.
4. Les rutes del UC-002 segueixen **503** i els dos mutadors GET **410** fins al cutover explícit amb ACL/CSRF/HMAC, concurrència, outbox i modal verificats.

**SUPERADA PER aquest canvi:** la regla tècnica antiga «DSN igual = compte/privilegi reutilitzat». **No superada:** la manca de prova de grants de l'entorn o els bloquejos de #903/#929/#946/#976. No hi ha nou criteri fiscal, cap merge, migració, FTP, flag o enviament real. El UC-002 global continua **PARCIAL / NO-GO**.
