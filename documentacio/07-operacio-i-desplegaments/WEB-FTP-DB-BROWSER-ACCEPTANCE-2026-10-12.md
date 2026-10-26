> **SUPERADA PARCIALMENT PER la reconciliació del 26/10/2026:** la divisió 24/5 i l'absència atribuïda a `pagina_descompte_grup.php` ja no descriuen main. Hi ha 24 pàgines informatives preparades, 4 handlers absents amb el seu guard 404 i 1 pàgina GRUP present al codi però fora del manifest. El guard directe de GRUP és separat; es conserva sense modificar Apache. Els tests i el preparador s'han reconciliat amb aquesta distinció. Llegir el [procediment actualitzat](PAQUET-FTP-WEB-PAY-2026-10-12.md) abans d'utilitzar l'antecedent següent. Les comprovacions físiques d'aquest document es mantenen pendents per després de la pujada a DEV.

# WEB completa: preparació FTP, navegador i phpMyAdmin (NO-GO)

Data: 2026-10-12 · WEB #697 · BD #558 · **cap acció executada al hosting**. 
Aquest document és una matriu d'evidències i no substitueix l'aprovació del desplegament.

## Estat de les 29 destinacions

- **24 PHP informatius**: codi preparat a la branca #697, tots amb gates de lectura OFF per defecte i només destinats a `web-dev.prisma.cat`. Falta prova de MySQL, Apache/HTTP, CSS, paritat de contingut, SEO i navegador.
- **5 transaccionals**: `pagina_confirmacio_inscripcio.php`, `pagina_pagament.php`, `pagina_efectuar_pagament.php`, `pagina_descompte_amic.php`, `pagina_descompte_grup.php` **no s'inclouen** al paquet i han de donar 404 per les regles Apache. Tampoc es recuperen `confirmacio_antic`, `pagament_antic` ni `efectuarPagament_antic` a partir de tokens legacy.
- L'acceptació de pagaments nous exigeix identitat/autorització real del comprador, factura/deute vigent al SIF, confirmació fiscal server-side (#713/#743), descomptes aprovats, ordre/CHARGE original i idempotència Redsys. Un 404 és una protecció intencionada, **no** una validació de recuperació completa.

## 1. Comprovacions de codi abans de preparar qualsevol paquet

En una còpia local íntegra de la **branca #697** amb Node i PHP CLI (mai al hosting si només hi ha FTPS/phpMyAdmin):

```text
node web/tests/web_full_release_route_plan_test.cjs
node web/tests/web_remaining_unresolved_routes_test.cjs
node web/tools/prepare-full-web-staging-audit.cjs --output=.codex-temp/web-full-staging-audit.json
php sif/scripts/inspect-web-pay-release.php
```

No donar PASS als resultats fins a executar-los i custodiar-los. L'auditoria nova verifica 24/5, fonts WEB del manifest, absència dels cinc handlers, 404 abans del redirect PAY, hashes SHA-256 dels 24 fitxers, i grava `readyToActivate=false`. **No** comprova connexió MySQL, HTTP, JS dinàmic ni dades reals.

Per preparar el paquet WEB/PAY principal complet (codi, no base de dades), usar el constructor existent de la branca reconciliada:

```text
node sif/scripts/build-web-pay-ftp.cjs .codex-temp/web-pay-ftp-review
```

Aquest constructor exigeix els inspectors de dependències; un error de completitud és **NO-GO**, no s'ha d'ignorar. Es pot conservar el report de l'auditoria de les 24 pàgines com a annex; no copiar només aquestes pàgines sense els seus `inc/`, CSS, AJAX, `.htaccess` i fitxers de suport. El ZIP només es considerarà preparat després de comparar `manifest.json`, `bundle-integrity.json` i `sourceCommit` amb el checkout exacte. No afirmar que aquest ZIP s'hagi creat en aquesta sessió.

## 2. Mapa físic dels entorns i BDs

| Entorn | WEB | PAY/SIF | GESTIO/INTRA | Estat |
| --- | --- | --- | --- | --- |
| DEV | `web-dev.prisma.cat` → `web_dev` | `pay-dev.prisma.cat` → `sif_dev` | `gestio_dev`, `intra_dev` | Proves només |
| TEST | segons configuració efectiva del hosting | `pay-test.prisma.cat` → `sif_test` | verificar a hosting | No extrapolar DEV |
| PRE | `web-pre.prisma.cat` → `web_pre` | `pay-pre.prisma.cat` → `sif_pre` | `intra_pre` | NO-GO fins E2E |
| PROD | `www.prisma.cat`: transició `gestio` → futura `web` | `pay.prisma.cat` → `factures` | `gestio`, `intranet_prisma` | **No tocar** |

**Separació de responsabilitats:** WEB `fact_rels` és pont *grup→UUID fiscal emès*; SIF `fact_rels` manté l'atribució granular per inscripció i els documents/autoria fiscals. La WEB no pot usar la mera correspondència de grup com a autorització per descarregar una factura d'una inscripció concreta.

Les rutes protegides amb `SIF_ENV=development` i host WEB-DEV exacte segueixen OFF també si es copia codi a PRE. No canviar aquesta condició per fer passar una prova.

## 3. FTP/FTPS: revisió sense activar

1. Verificar que `web-dev` i `pay-dev` tenen document roots i configuracions PHP **diferents**; PAY només publica `htdocs/public`, mai `src`, `config`, `private`, migracions o certificats.
2. Comparar tots els fitxers pujadables amb els hashes del paquet, fer backup dels existents, transferir fitxers ocults inclosa `.htaccess`, i verificar-los després de la transferència.
3. Mantenir els secrets només en configuració privada. `WEB_DB_*` s'han de carregar efectivament al procés PHP WEB i al PAY que usa legacy; els exemples en fitxers no configuren res automàticament.
4. **No pujar** `configuration/`, `inventory/`, fitxers de prova, informes, SQL d'esquema, `.env`, claus ni certificats al DocumentRoot.
5. SMTP i notificacions deshabilitats o simulats, Redsys sandbox, AEAT TEST sense workers actius, robots `noindex` en pàgines candidates.
6. Si algun SHA, ruta, permís, extensió PHP o `.htaccess` no coincideix, **STOP**. No activar flags.

**La pujada real continua pendent:** aquí només es preparen codi i procediments.

## 4. phpMyAdmin: només SELECT, sense bootstrap indiscriminat

Abans de pensar a importar SQL, seleccionar cada BD explícitament i executar les comprovacions **read-only** de la #558:

- `web/database/diagnostics/2026_10_11_web_domain_split_66_postflight_readonly.sql` a **web_dev** (66 taules, zero mancants/inesperades, columnes del pont, comprovació de grups).
- `gestio/database/diagnostics/2026_10_11_gestio_dev_14_tables_pre_postflight_readonly.sql` a **gestio_dev** (14 taules de domini; pot haver-hi una 15a de staging aprovada, que s'ha d'explicitar).
- `sif/database/diagnostics/2026_10_11_historical_no_verifactu_reconciliation_readonly.sql` a **sif_dev**, després de revisar l'esquema actual i les migracions; **no executar `sif_dev_mysql8_empty_bootstrap`** perquè `sif_dev` ja té estructura.
- Revisar `DATABASE()`, `CURRENT_USER()`, noms d'índex, charset, permisos i dades sintètiques. No copiar PII de PROD ni executar `copy_web_production_to_development.php --execute` sense autorització i aïllament específics.

L'esquema de 66 taules és candidat; la #558 és antiga i s'ha de conciliar amb migracions de `main` abans de qualsevol ALTER/CREATE. Si una BD ja conté taules, **no** tornar a importar un greenfield complet.

## 5. Navegador/HTTP: matriu que cal omplir en DEV

| Prova | Esperat abans d'activar | Evidència pendent |
| --- | --- | --- |
| `https://web-dev.prisma.cat/contacte` | candidat **503** amb flags OFF; GET/HEAD únicament en gate habilitat | HTTP status, headers, captura, CSS, taula `contacte` |
| `https://web-dev.prisma.cat/docents` | **503** amb flags OFF | HTTP, lectura `personal`/`honoraris`, privadesa |
| `https://web-dev.prisma.cat/tallers` | **503** amb flags OFF | HTTP, catàleg, data, CSS, enllaços |
| `https://web-dev.prisma.cat/confirmacio_antic/EXEMPLE` | **404** (sense redirigir a PAY) | GET/HEAD/POST |
| `https://web-dev.prisma.cat/pagina_pagament.php` | **404** encara que accidentalment s'hagi pujat un PHP antic | GET/HEAD/POST |
| `https://web-dev.prisma.cat/private/config/prova.ini` | **404** / inaccessible | cap fitxer privat real, només ruta sintètica |
| `https://web-dev.prisma.cat/pagament/EXEMPLE` | redirecció WEB→**pay-dev**, sense validar token ni cobrar | GET/HEAD; no posar token real |
| `https://pay-dev.prisma.cat/` | resposta de PAY segons la ruta real, sense exposar carpetes privades | HTTP, TLS, no dades personals |

També provar rutes candidates de catàleg, perfils, autors, trobades, jornades, descomptes informatius i pàgines CMS; verificar CSP, cookies/analytics, inexistència d'URLs productives, recursos estàtics i accessibilitat. Un **503 correcte amb flag OFF** acredita només l'aïllament, no la funcionalitat. Un **404 correcte** de les cinc transaccionals acredita la protecció, no la recuperació.

## 6. Condicions de desbloqueig

- **WEB informativa:** decidir paritat visual, contingut, privadesa, SEO, URL/canonical i enllaços; provar PHP/MySQL/Apache/navegador sobre cada fitxer amb fixtures i proves negatives.
- **WEB transaccional:** implementar cinc adaptadors aprovats i el seu E2E complet amb PAY/SIF; no acceptar links/tokens V1 com a autorització.
- **BD:** corregir diffs respecte de `main`, postflights reals, validació dels lectors/escriptors, pont `fact_rels`, UC-011 i `mailing`.
- **FTP:** evidència de bytes desplegats i hashes, configuració efectiva, permisos i control de secrets.
- **Decisió final:** PRs #697 i #558 **DRAFT / NO-GO** fins que aquests punts tinguin evidències. No fer merge automàtic ni tocar producció.

## 12/10 — URLs informatives amb UTM, sense heretar tokens legacy

A la #697, quinze renderers WEB read-only comparaven l'URI completa (o n'acceptaven el query string sense restricció). Això provocava 404 per a URL informatives amb `?utm_source=...` o comportaments inconsistents. Nou `web/inc/PublicReadOnlyRouteUri.php`: extreu el **camí d'una petició origin-form**, amb longitud i caràcters restringits, i només ignora les claus `utm_source`, `utm_medium`, `utm_campaign`, `utm_term` i `utm_content`, cadascuna com a màxim una vegada, amb valors ASCII limitats.

**No** accepta `token`, `idpag`, cap query desconeguda, valors codificats amb `%`, camins escapats ni autoritats externes; no desxifra tokens, no fa redireccions ni aprova cobraments. S'ha connectat als 15 renderers (inclosa `PublicGenericContentPage`) i incorporat al manifest FTP WEB/PAY. Els cinc PHP transaccionals i les URLs `*_antic` segueixen protegits amb HTTP 404 per Apache, independentment de l'allowlist informativa.

**Evidència:** `web/tests/public_readonly_route_uri_test.php` ha passat **21/21 casos PHP 8.4.24 locals**, contrastant abans els hashes Git exactes del helper i el test. `web/tests/public_readonly_utm_routing_test.cjs` prepara **45 casos sobre 15 handlers** amb processos PHP i gates OFF o query de token rebutjada; està inscrit al workflow, però no hi ha execució acreditada de les 45 proves ni MySQL, HTTP/Apache, navegador o FTP. No activar flags en producció per aquesta correcció.
