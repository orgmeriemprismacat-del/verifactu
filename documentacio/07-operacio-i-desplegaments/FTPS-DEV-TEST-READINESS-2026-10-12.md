# Gate de preparació DEV i TEST per FTPS — 2026-10-12

**Estat: BLOQUEJAT PER ENTORN.** Aquest procediment només prepara i valida el servidor. No acredita pagaments, E2E, AEAT, ni autoritza PRE/PROD. Sense consola al hosting: **FTPS amb interfície gràfica, navegador HTTPS, phpMyAdmin i panell de control**. Cap Bash/SSH.

## 0. Baseline i verificació del paquet

- Registrar el **SHA de main aprovat** abans de generar res. Construir l'artefacte en un executor **fora del servidor** que disposi de Node i PHP; el hosting FTP no construeix paquets.
- `sif/scripts/build-web-pay-ftp.cjs` utilitza `build-pay-dev-overlay.cjs --require-complete`. La versió d'aquesta branca elimina els sis marcadors de conflicte i impedeix empaquetar un nou `src/**/*.php`, `public/api/**/*.php` o `database/migrations/**/*.sql` si no figura a `sif/config/pay-domain-deployment.json`.
- Comprovar l'execució real, sintaxi PHP/JS, `manifest.json`, `bundle-integrity.json`, `dependency-report.json` i `sif-code-report.json`. Comparar els SHA-256 dels **bytes finals**; no utilitzar com a PASS els 2.021 hashes de snapshots anteriors.
- Aquesta revisió del manifest porta **720 entrades SIF, 87 WEB PAY i 592 WEB runtime**. Els recomptes dels artefactes poden variar en futures integracions. Les 18 fonts SIF runtime omeses pel manifest de `main` s'han declarat juntament amb dos scripts privats d'operació PDF. Els fitxers de `codi-drive/` i `original/` no són fonts de publicació.
- **No pujar una simple còpia del repositori fent-la passar per un artefacte verificat.** El paquet final encara no està generat ni certificat en aquesta tasca.

## 1. Transferència segura DEV

1. Verificar l'empremta/certificat de l'endpoint FTPS del hosting per una font fiable. No desactivar la verificació TLS per una alerta de certificat. Confirmar còpia de seguretat i llista de canvis abans de reemplaçar.
2. Confirmar al panell el DocumentRoot de `pay-dev.prisma.cat`: `/furanet/sites/pay-dev.prisma.cat/web/htdocs/public`. L'arbre ha de ser:
   - `htdocs/public/`: únic DocumentRoot PAY i **només** contingut publicat de `sif/public/`.
   - `htdocs/src/`, `config/`, `resources/`, `scripts/`, `vendor/`, `database/`: carpetes germanes de `public/`.
   - `htdocs/private/checkout-release/`: runtime WEB PAY revisat.
   - `htdocs/private/config/`, `certificates/`, `documents/`, `aeat-evidence/`, `logs/`: privats; no esborrar secrets, certificats, factures ni evidències existents.
3. Transferir per FTPS **els continguts de la release validada**, no una carpeta `htdocs/sif/` ni `public/public/`; incloure `.htaccess` i fitxers ocults. Confirmar el DocumentRoot de `web-dev.prisma.cat` des del panell: és un lloc separat. Comparar abans de sobreescriure.
4. Deixar les plantilles de `configuration/` com a guia local; NO copiar-les a `public/` ni reemplaçar automàticament cap `runtime-secrets.ini` real.

## 2. Configuració privada, extensions i permisos

- PAY DEV: `SIF_ENV=development`; BD fiscal `sif_dev`; `WEB_DB_NAME=web_dev`. El carregador INI de PAY només importa `SIF_*`: cal configurar `WEB_DB_*` al procés PHP WEB **i** PAY; confirmar també els adaptadors legacy de `SIF_LEGACY_DB_*`.
- Confirmar `pdo_mysql`, `mysqli`, `openssl`, `mbstring`, `dom`, `iconv`, `json`, `ctype` i els mòduls PHP utilitzats pels preflights. Apache: rewrite/headers, `AllowOverride`, DNS/HTTPS i directives de `.htaccess`.
- PHP ha de poder llegir `src/`, `config/`, dependències i certificat autoritzat, i escriure **només** a les carpetes de custòdia, logs, cues/evidències que ho requereixin. Comprovar denegació HTTP real de `private/`, `config/`, certificats, SQL i logs.
- Revisar horaris i compte del cron/planificador de workers Redsys, documents i AEAT al panell de control. **No crear endpoints GET per arrencar workers.**
- Mantenir `readyToActivate=false`, cutover desactivat i Redsys en sandbox. No usar targetes, dades fiscals ni emails reals a DEV.

## 3. Revisió de base de dades amb phpMyAdmin (només lectura)

Seleccionar **`sif_dev`**. Abans d'aplicar cap SQL, executar amb l'usuari de consulta:

```sql
SELECT DATABASE() AS selected_database, CURRENT_USER() AS connected_user, VERSION() AS mysql_version;
SELECT TABLE_NAME
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sif_schema_migration';
```

**Només si el ledger existeix**, consultar:

```sql
SELECT MIGRATION_FILE, SHA256, APPLIED_AT
FROM sif_schema_migration ORDER BY MIGRATION_FILE;
```

Confrontar el resultat amb el manifest de migracions del **mateix SHA de release**, detectar hashes desconeguts i els pendents. No aplicar automàticament DDL, TRUNCATE, DELETE, ni un bootstrap complet a `sif_dev`.

Per `web_dev`: comprovar esquema, taules, connexió i dades sintètiques segons el catàleg WEB, sense copiar `gestio` productiva. Comprovar els grants reals amb el panell/usuari adequat. Si falta DDL, preparar un canvi separat amb backup i ordre explícita.

## 4. Preflight i proves

- Només després de completar FTP/config/BD, executar al navegador un preflight de **només lectura** amb token privat i HTTPS, com el documentat a [#698](https://github.com/orgmeriemprismacat-del/verifactu/pull/698). És una eina temporal candidata, **no és integrada ni instal·lada** pel fet d'existir a la PR; validar-ne abans codi/host/rutes. Eliminar fitxer públic i token privat en acabar i provar 404.
- Verificar recursos WEB, rutes i privadesa; després PAY → Redsys sandbox → callback → worker → factura/pagament/assignacions, sempre en DEV aïllat amb fixtures sintètiques. Incidència E2E: [#699](https://github.com/orgmeriemprismacat-del/verifactu/issues/699).
- Proves que utilitzen `TestDatabase::fresh()` o `TRUNCATE`: **només** en executor privat amb BD TEST físicament aïllada. No convertir-les en URL pública.

## 5. TEST no és una còpia cega de DEV

- L'única BD TEST oficial confirmada és `sif_test` per PAY/SIF, amb `SIF_ENV=test` i `pay-test.prisma.cat`.
- No hi ha cap `web_test` ni `intra_test` oficial confirmada. Definir l'aïllament i fixtures abans de connectar un E2E que necessiti WEB o INTRANET.
- Verificar al panell les rutes físiques i DocumentRoot reals de TEST: **no assumir** la topologia de DEV. Secrets/test keys independents, custòdia i permisos segregats.
- No executar tests destructius fins a tenir un executor privat segur i una prova de restauració. PRE i PROD continuen fora d'abast.

## 6. Evidència i decisió

| Gate | Evidència exigida | Estat actual |
| --- | --- | --- |
| Font exacta | Commit SHA i PRs incloses | Branca de reparació; pendent SHA final de release |
| Paquet | Builder executat, manifests i hashes dels bytes | **NO EXECUTAT** |
| FTPS | Certificat TLS, transferència i arrels verificades | **NO ACREDITAT** |
| Config/permís | INI real, extensions, permisos i cron del hosting | **NO ACREDITAT** |
| BD DEV | Connexió, esquema i ledger via SELECT | **NO ACREDITAT** |
| BD TEST | `sif_test` aïllada, permissions i executor | **NO ACREDITAT** |
| E2E | Redsys sandbox, worker, PDF/QR, idempotència, AEAT test | **BLOCKED_BY_ENVIRONMENT** |

**GO restringit:** es pot preparar i revisar font de release. **NO-GO:** traslladar sense paquet validat, activar cutover, executar proves destructives sobre DEV o donar per verificat PRE/PROD. La integració de codi no implica desplegament.
