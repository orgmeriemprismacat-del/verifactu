# Persistència del SIF

> **UC-1764 · validació física pendent (16/11/2026):** [diagnòstic SQL read-only per a les 3 taules/46 columnes, 8 índexs, 9 constraints CHECK i FK opcional](diagnostics/2026_11_16_uc1764_payment_access_schema_readonly.sql). El DDL de creació ja és a `main` via #1768; l'usuària havia indicat que va crear les tres taules manualment, però **encara no se n'ha llegit el DDL físic**. Comprovar `SMTP_DESTINATION_EMAIL` i `sif_schema_migration` abans de tocar res. No executar bootstrap ni migracions a cegues. [Resultats estàtics i pendents](../../documentacio/04-casos-us/UC-1764/03-revalidacio-main-esquema-i-auditoria-2026-11-16.md).


> **Ampliació de persistència UC-1764 (14/11/2026):** el DDL de la candidata incorpora posteriorment `payment_access_challenge.SMTP_DESTINATION_EMAIL` per registrar l'adreça de QA efectiva, distinta del destinatari previst. La responsable comunica haver creat les tres taules; cal **comparar definicions físiques** de `payment_access_*` i `sif_schema_migration` abans de qualsevol migració additiva/flag ON. Una ordre `CREATE TABLE IF NOT EXISTS` no afegeix una columna absent. [Diccionari](../../documentacio/05-bases-de-dades/PAYMENT-ACCESS-OTP-UC1764-2026-11-14.md) · [runbook de diagnòstic SQL](../../documentacio/07-operacio-i-desplegaments/PAY-ACCESS-OTP-DEV-2026-11-14.md).


> **UC-1764 (14/11/2026):** [contracte i diccionari físic/lògic de `payment_access_contact`, `payment_access_challenge` i `payment_access_audit`](../../documentacio/05-bases-de-dades/PAYMENT-ACCESS-OTP-UC1764-2026-11-14.md). DDL d'origen a la branca funcional `feat/payment-access-otp-uc1764-20261114`, **no integrat a main**; la responsable comunica creació de les taules a la seva BD, no verificada per SQL. Inclou índex únic de contacte actiu, FK opcional cap al challenge i auditoria sense FK. [UML](../../documentacio/04-casos-us/UC-014/21-uml-acces-codi-temporal-2026-11-14.md).


**UC-088 (27/10/2026):** migració additiva `2026_10_27_000001_add_recipient_scoped_checkout.sql`, provada només sobre MySQL sintètic local. Separa el binding fiscal per línia (`commercial_operation_line_recipient`) dels participants i persisteix cada intent independent/resultat atòmic (`shared_recipient_payment_request`). [Contracte i evidència](../../documentacio/04-casos-us/UC-088/21-completitud-implementacio-2026-10-27.md). Cap migració aplicada al hosting.

**Auditoria física i lògica amb quatre exports DEV:** [mapa transversal incloses `gestio_dev`, `notificacions` i la deriva UC-010](../../documentacio/05-bases-de-dades/MAPA-RELACIONS-4-BD-DEV-2026-10-11.md). `sif_dev` exportada registra 58/60 migracions del tall; NO fer bootstrap en aquest esquema no buit.

**Diccionari funcional de les 89 taules:** [què fa cadascuna, com s'enllaça i quina migració la crea](../../documentacio/05-bases-de-dades/DICCIONARI-FUNCIONAL-SIF-DEV-2026-10-11.md). [Bootstrap phpMyAdmin només per a `sif_dev` completament buida](bootstrap/sif_dev_full_2026-10-11.sql). **No executar en BDs amb dades ni interpretar el document com a estat desplegat.**

**Contractes canònics de canvi de curs i TPV:** [decisió i justificació funcional/SQL](../../documentacio/05-bases-de-dades/CONTRACTES-CANONICS-CANVI-CURS-I-CONCILIACIO-2026-10-10.md). La migració conservadora del canvi de curs s'ha incorporat des de #391; les taules TPV es regeixen pel primer CREATE de setembre. `MigrationRunner::inspect()` valida contractes crítics, però cap d'aquests canvis acredita l'estat real de MySQL.


**Inventari sense modificar BDs:** [procediment per a tots els esquemes](../../documentacio/05-bases-de-dades/PROCEDIMENT-INVENTARI-FISIC-I-MIGRACIONS-2026-10-10.md), [queries SIF](diagnostics/2026_10_10_readonly_mysql8_inventory.sql) i [gate de col·lisions](diagnostics/2026_10_10_schema_collision_gate_readonly.sql). Cap d'aquests fitxers no executa migracions.



> **Bases de dades (confirmació 10/10/2026):** [Catàleg dels 10 noms físics de BD i límits de les migracions](../../documentacio/05-bases-de-dades/CATALEG-DEV-TEST-PRE-2026-10-10.md). PAY = `sif_dev`/`sif_test`/`sif_pre`/`factures`; WEB = `web_dev`/`web_pre`/`gestio`; INTRANET = `intra_dev`/`intra_pre`/`intranet_prisma`. WEB i INTRANET **no tenen un esquema TEST independent confirmat**. Aquesta informació és de nomenclatura, no acredita el desplegament ni la configuració efectiva.

Aquesta carpeta defineix l'evolució i els controls de persistència del SIF.

## Estructura

- `migrations/`: evolució additiva de l'esquema.
- `permissions/`: plantilles i regles de privilegis.
- `seeds/`: dades de suport quan existeixen.

## Principis

- les migracions aplicades formen part del contracte del sistema;
- no es modifica silenciosament una migració ja registrada;
- les taules d'auditoria o append-only no s'han de tractar com a registres CRUD normals;
- els secrets i comptes reals no es versionen;
- els permisos definits al repo s'han de verificar també a l'entorn real.

## Model objectiu

La BD SIF ha de poder representar, segons el flux: factures i línies, registres fiscals, rectificacions, documents, cadena fiscal, cues, pagaments i assignacions, relacions amb legacy, intents/callbacks Redsys, saldos/drets comercials, incidències i auditoria.

## Validació

L'esquema es comprova mitjançant migracions, preflight i proves. Una migració present al repositori no acredita que estigui aplicada a preproducció o producció.

Vegeu també [`permissions/README.md`](permissions/README.md) i [`../tests/README.md`](../tests/README.md).
