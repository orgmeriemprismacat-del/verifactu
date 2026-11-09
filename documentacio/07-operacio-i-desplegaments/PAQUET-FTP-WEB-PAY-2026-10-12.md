> **Actualització de layout WEB-DEV · PR #1439 (30/10/2026):** les instruccions
> antigues de copiar WEB directament a `htdocs/` queden **SUPERADES** per la
> [migració física public/app/vendor](WEB-DEV-ARBRE-PUBLIC-PRIVAT-2026-10-30.md). El builder FTP canònic
> selecciona `htdocs/public/` com a DocumentRoot WEB; les fonts reals viuen a
> `web/public/`, `web/app/` i `web/vendor/`. El checkout PAY privat conserva el seu
> contracte. SIF ja està instal·lat: no se'n demana reinstal·lació ni nova pujada.
> La validació local de codi no resol els recursos absents de #688 ni acredita
> hosting/E2E; els recomptes i pendents datats següents són històrics.

# Paquet FTP WEB/PAY DEV i verificació física

**Procediment per a la responsable (12/10/2026): NOMÉS FTPS + navegador + panell de hosting/phpMyAdmin, sense SSH ni Bash.** Les ordres Node/PHP d'aquesta guia són exclusivament per a qui prepara i verifica el paquet **fora del servidor**; no són passos que hagi d'executar la responsable. La prova de preflight UC-014 temporal es detalla a [la fitxa E2E FTPS](../04-casos-us/UC-014/09-verificacio-e2e-checkout-pay-2026-10-12.md). No considerar PASS cap prova CLI que no s'hagi executat.

**Integració local al projecte oficial (12/10/2026):** el codi promogut viu ara
a `verifactu/web/` i `verifactu/sif/`. Es conserva el nucli de main `0f689afab`,
incloses les migracions i classes posteriors a la branca de release. El paquet
és una sortida del generador d'aquest projecte, no la font per editar el codi.
Les configuracions es generen dels exemples versionats a `web/inc/` i
`sif/config/environments/`; els secrets locals no es llegeixen ni s'empaqueten.
`configuration/servidors-dev/` inclou l'INI preparat i els dos fitxers de valors
PHP. Cal completar placeholders i integrar-los amb la configuració existent.

Encàrrec de Meriem del 12/10/2026: inventariar dependències, rutes, connexions i migracions i preparar el paquet FTP sobre la release revisada. Continuació de DEC-REL-WEBPAY-2026-10-12-01. Font: branca `codex/web-pay-release-deps-isolated`, que incorpora main `c85ae5384` i la promoció selectiva de dependències. No altera serveis fiscals ni referències històriques.

## Construcció del paquet per l'entorn de build (NO al hosting; no l'ha d'executar la responsable)

Si un executor de desenvolupament disposa de Node i PHP 8 CLI (`PHP_BINARY` si cal), pot preparar l'artefacte:

```text
node sif/scripts/build-web-pay-ftp.cjs .codex-temp/web-pay-ftp-2026-10-12
```

El generador exigeix els gates de dependències i sintaxi de la release, genera inventaris a partir del codi efectivament empaquetat i conserva `readyToActivate=false`. `manifest.json` identifica les fonts; `bundle-integrity.json` cobreix també els inventaris, instruccions i regles privades generades. El seu propi hash queda fora d'aquesta llista. El ZIP s'ha de contrastar amb aquesta llista abans de transferir.

## Mapa de transferència

| Carpeta del paquet | Destí físic | Accés |
| --- | --- | --- |
| `web-dev/htdocs/` | Arrel WEB-DEV; confirmar el DocumentRoot efectiu abans de copiar | HTTP WEB, amb `.htaccess` inclòs |
| `pay-dev/htdocs/public/` | `/furanet/sites/pay-dev.prisma.cat/web/htdocs/public/` | Únic DocumentRoot PAY |
| `pay-dev/htdocs/config`, `src`, `vendor`, `resources`, `scripts`, `database` | Carpetes germanes de `public` dins `htdocs` | Fora del DocumentRoot |
| `pay-dev/htdocs/private/checkout-release` | Mateixa ruta relativa a PAY | Codi WEB privat consumit pels handlers PAY |
| `pay-dev/htdocs/private/config`, `certificates`, `documents`, `logs`, `aeat-evidence` | Mateixes rutes a PAY | Privades, amb denegació HTTP addicional |
| `configuration/`, `inventory/`, manifests i guies | Local / evidència d'operació | No pujar al DocumentRoot |

Copiar el **contingut** de les carpetes indicades: no crear `public/public` ni `htdocs/sif`. Fer còpia de seguretat dels fitxers existents i comparar-los amb el manifest abans de sobreescriure. Transferir també els fitxers ocults. No esborrar documents, certificats, logs o secrets existents. El paquet no conté `runtime-secrets.ini` real. Preservar propietari i permisos del hosting; PHP necessita lectura del codi i escriptura només als directoris de custòdia/log/evidència corresponents.

## Configuració efectiva

PAY carrega `htdocs/private/config/runtime-secrets.ini`. Integrar-hi les claus de les plantilles `config/environments/development.runtime-secrets.example.ini` i `configuration/pay-domain.development.runtime-secrets.example.ini`, preservant els secrets existents. Confirmar `SIF_ENV=development`, BD fiscal `sif_dev`, `SIF_PAY_WEB_ROOT` absolut i rutes privades de documents/certificats/evidència. Les claus de cutover, drain i autorització fiscal conserven el seu estat.

**El carregador privat PAY importa `SIF_*`, quatre variables `REDSYS_*` autoritzades i els namespaces auxiliars `GROUPED_PAYMENT_*`, `WEB_*` (excepte `WEB_DB_*`), `PRISMA_CAMPUS_*` i `UCnnn_*`.** Això no substitueix les credencials del procés: configurar `WEB_DB_*` al procés PHP de WEB **i de PAY** amb `WEB_DB_NAME=web_dev`. Una variable escrita a un fitxer d'exemple no és configuració efectiva. `configuration/web-process.environment.example.txt` enumera les claus sense secrets. Els adaptadors SIF que consulten WEB usen també `SIF_LEGACY_DB_*`; comprovar que apunten a la mateixa BD DEV. Consultar `inventory/runtime-variable-consumers.json` per tots els consumidors literals de `getenv()`; les variables construïdes dinàmicament no queden cobertes per aquest inventari.

WEB requereix mysqli, openssl, mbstring, dom, iconv i les extensions estàndard; SIF requereix també pdo_mysql i les extensions del preflight. Apache necessita rewrite/headers i compatibilitat amb les directives de les dues `.htaccess` (inclosa la regla legacy Order/Allow/Deny de WEB). Confirmar PHP handler, AllowOverride, TLS i DNS. No instal·lar una plantilla de vhost amb paths TLS ficticis.

SMTP té hosts fixos als wrappers existents i credencials proporcionades pels cridadors: no hi ha una configuració universal `SMTP_*`. Revisar els paràmetres reals i limitar destinataris abans de provar. Redsys necessita sandbox, claus, callback i retorn del mateix PAY-DEV. AEAT continua en TEST amb certificat privat; no activar transport ni workers sense validació del seu entorn.

## Migracions i connexions reals

`inventory/migrations.json` enumera cada SQL SIF inclòs amb SHA-256; `appliedOnHosting=null` significa **no inspeccionat**. No reinstal·lar `sif_dev`. Abans de qualsevol migració autoritzada, inspeccionar via phpMyAdmin del hosting (només lectura) les connexions i el ledger; cal obtenir de cada connexió `DATABASE()`, `CURRENT_USER()` i grants, i el ledger `sif_schema_migration` amb `MIGRATION_FILE`, `SHA256`, `APPLIED_AT`. Contrastar tots els noms i hashes, inclosos registres desconeguts. El runner de migracions continua sent CLI-only i **NO s'ha de convertir en pàgina PHP pública**. El DDL MySQL no té rollback transaccional general. Cal backup/restauració i usuari migrador separat abans d'aplicar pendents.

WEB no rep bootstrap automàtic al paquet: el circuit promogut consumeix l'esquema legacy, i la variant greenfield no s'ha d'importar damunt del legacy. Inspeccionar les taules reals de `web_dev` i usar el procediment de bootstrap només si es confirma buida i compatible. No importar dades productives. Les migracions locals incloses no acrediten migracions aplicades al hosting.

## Gates d'acceptació

1. Contrastar hashes, backups, topologia i configuració PHP efectiva.
2. Verificar connexions i esquema/ledger amb comptes DEV; afegir fixtures sintètiques revisades.
3. **Sense terminal al hosting:** pujar temporalment per FTPS `sif/tools/uc014-ftp-preflight.php` a `htdocs/public/uc014-ftp-preflight.php`, amb token únic a `htdocs/private/config/uc014-ftp-preflight.token`. Obrir el formulari HTTPS de PAY-DEV, guardar JSON sense secrets i eliminar els dos fitxers en acabar. És només lectura: comprova 12 fitxers crítics, sintaxi, extensions i flags, però no executa MySQL, Redsys ni cap worker. Altres inspectors CLI segueixen PENDENTS fins que hi hagi executor privat segur.
4. Comprovar HTTP: recursos privats/config/SQL/secrets inaccessibles; rutes WEB, redirects al PAY-DEV, callbacks i retorns sense host productiu. Després d'una compra **Redsys sandbox** sobre dades sintètiques es pot copiar temporalment `sif/tools/uc014-ftp-order-audit.php` a `htdocs/public/uc014-ftp-order-audit.php` i consultar el `DS_ORDER` per POST HTTPS amb el mateix token. El resultat és un **SELECT de només lectura**, no executa cap worker ni prova Redsys per si sol. Retirar tots dos diagnòstics públics i el token privat per FTPS després d'obtenir les evidències.
5. Provar compra sintètica, SMTP controlat, Redsys sandbox, idempotència, PDF/QR privat i cua fiscal/AEAT TEST.

L'abast és la release de codi del circuit principal revisat, no tota la WEB històrica. Continuen pendents `pagina_tallers.php`, assets d'imatge/favicon i mòduls/campus fora de l'inventari. UC-108 té endpoints 503 explícits; el gate de scripts externs dels handlers segueix bloquejant activació. No substituir absències per stubs ni certificar E2E amb gates fallits. Inventaris DOCUMENTATS i paquet PROVAT localment; connexions, configuració física, migracions aplicades, validació hosting i DESPLEGAT queden pendents fins a evidència real.
