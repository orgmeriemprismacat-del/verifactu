# SIF_DEV — instal·lació inicial MySQL 8 (11/10/2026)

**PR #558 · CANDIDAT / NO IMPORTAT AL SERVIDOR · NOMÉS DEV · NO-GO SI HI HA TAULES.**

**Actualització d'estat 11/10/2026:** l'usuària confirma que **`sif_dev` ja conté l'estructura, però cap factura històrica migrada**. Per aquest entorn **NO utilitzar aquest bootstrap**: és només un candidat per a instal·lació nova en BD buida, i no serveix per carregar dades. Cal inventariar migracions i taules existents de manera no destructiva, després seguir l'ETL UC-011 de la [issue #561](https://github.com/orgmeriemprismacat-del/verifactu/issues/561). No s'ha verificat encara el recompte físic en servidor.


El fitxer [`sif_dev_mysql8_empty_bootstrap_2026-10-11.sql`](sif_dev_mysql8_empty_bootstrap_2026-10-11.sql) concatena exactament, en l'ordre lexicogràfic utilitzat per `MigrationRunner::files()`, les **60 migracions SIF** de la branca en data 11/10/2026. Després de cadascuna registra el nom i la petjada SHA-256 a `sif_schema_migration`. Finalment executa la llavor `seeds/2026_06_02_000001_seed_sif_core.sql` (`fiscal_chain_state`).

No és una extracció física de dades ni una fotografia certificada de MySQL, sinó una **instal·lació inicial generada a partir del repositori**. El contingut no s'ha executat en MySQL, ni en preproducció ni en producció. No copiar cap dada d'alumnes o empreses de PROD a DEV.

## 1. Abans d'importar (obligatori)

1. Verificar l'entorn i el nom exacte de la BD: `sif_dev` (PAY desenvolupament). **No executar** a `sif_test`, `sif_pre` o `factures`.
2. Crear la BD buida a phpMyAdmin/panell si encara no existeix; verificar que és **MySQL 8**. El fitxer també incorpora `CREATE DATABASE IF NOT EXISTS sif_dev` i `USE sif_dev`. Si l'usuari MySQL no té permís per crear bases, crear-la al panell i retirar **només** la sentència `CREATE DATABASE IF NOT EXISTS`, mantenint `USE sif_dev`.
3. Executar primer el [preflight només lectura](../diagnostics/2026_10_11_sif_dev_empty_preflight_readonly.sql). Verificar que la BD **existeix** i el total d'objectes és **zero**. Si hi ha qualsevol taula, **aturar-se** i preparar un inventari/migració additiva; no reexecutar aquest bootstrap.
4. Guardar exportació/còpia de qualsevol estat físic anterior i obtenir les credencials separades de DEV. **No** eliminar taules d'un entorn que contingui dades.

## 2. Importació per phpMyAdmin

A la instància correcta:

1. Seleccionar `sif_dev` **buida**.
2. Importar el fitxer SQL únic en format UTF-8, amb el servidor MySQL 8 i una sessió amb permisos de crear taules, índexs, claus foranes i triggers.
3. Si alguna instrucció falla, **no continuar ni tornar a executar sobre la BD parcial**. Aturar, conservar el missatge d'error i recuperar/recrear un entorn DEV buit abans de reintentar una instal·lació inicial aprovada.
4. Executar el [postflight només lectura](../diagnostics/2026_10_11_sif_dev_empty_postflight_readonly.sql). Cal revisar el recompte de **60** migracions, les taules esperades i la llavor `fiscal_chain_state.ID=1`.

## 3. Reconciliació amb migracions futures

Els hashes del registre procedeixen del contingut dels arxius font, no d'una reformulació del seu DDL. Així, `MigrationRunner` hauria de poder detectar les 60 migracions ja aplicades i reconèixer els futurs SQL de manera **additiva**, sempre que no canviïn els fitxers font ni s'hagi importat parcialment. Cal verificar-ho en runtime amb `MigrationRunner::inspect()`; tenir les 60 files al registre no demostra per si sol que tot el DDL hagi acabat correctament.

**Atenció:** si la PR #558 evoluciona després de generar aquest candidat o s'integren noves PRs a `main`, el fitxer pot deixar d'incloure migracions posteriors. Abans del desplegament, comparar inventari de migracions i hashes amb la versió de codi que s'instal·larà.

## 4. Què no fa aquest SQL

- No importa `gestio.factures`, `gestio.facts_rels` ni l'històric de WEB.
- No emet factures, no registra cap alta VERI*FACTU nova i no envia dades a AEAT.
- No popula `web.fact_rels`; la migració històrica i la conciliació són tasques pendents a [issue #561](https://github.com/orgmeriemprismacat-del/verifactu/issues/561).
- No prepara usuaris de MySQL, secrets, certificat PRE, HMAC, permisos del servidor ni desplegament.
- No garanteix que el codi ni els esquemes estiguin aprovats per producció.

**Validació actual:** inventari de 60 migracions, ordre de noms i correspondència de les files del registre revisats estàticament. **Execució real MySQL: pendent.**
