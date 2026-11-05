# INTRANET-DEV — reconciliació de canvis singulars de les PR de migració (05/11/2026)

**Rama de treball:** `refactor/intranet-physical-unification-20261104-v1` — PR #1554.
**Estat:** **DRAFT / NO-GO** per fusionar a `main` o desplegar.
**Entorn real confirmat:** `https://intranet-dev.prisma.cat/`, `DocumentRoot = intranet/public/`. Sense Alias, prefix `/intranet-dev/` ni host compartit.

Aquest document reconcilia el contingut singular de #1546, #1547, #1548, #1552 i #1553 amb la candidata #1554. Comparar el nom d'un fitxer no demostra equivalència funcional: es distingeixen fitxers byte-idèntics, eliminacions intencionades, versions posteriors i validacions pendents.

## Procedència

| PR | Canvi singular | Conciliació |
| --- | --- | --- |
| #1546 | 83 gateways AJAX, 53 de pàgina, classes d'accés i auditoria de seguretat | Els gateways i la separació pública/privada evolucionen a #1554. Auditoria de 04/11 recuperada com a **arxiu històric**, no com a GO. |
| #1547 | `require` de sessió, plantilla privada UC-023, rutes PHP | Les pàgines canòniques són a `app/pages/` i mantenen `require` repetible a `app/inc/`. La plantilla UC-023 segueix estrictament fora de `public/`. |
| #1548 | 85 duplicats CSS/JS retirats, 3 CSS nous, auditoria d'actius/manifest | La retirada de 23 CSS i 62 JS privats es conserva; els JS es troben byte-idèntics a `public/js/`. El probe original no es copia: s'utilitzen les eines actuals amb proves V2 de regressió. |
| #1552 | Arbre consolidat amb 136 gateways, 27 CSS, 63 JS, sessions i plantilles | Cap ruta modificada desapareix de l'arbre de #1554; diversos fitxers són diferents perquè els gateways passen directament a `app/`. |
| #1553 | 53 pàgines i 83 AJAX en `app/`, més classes i ponts privats | És avantpassat directe de #1554. Es manté la ubicació canònica; els ponts privats continuen transitòriament. |

**No fusionar individualment** les PR antigues a `main` ni recuperar els seus ponts/URL obsolets. La comparació de SHA no equival a una prova HTTP autenticada.

## Auditoria de seguretat de #1546 (SEC-01 a SEC-08)

L'informe original de #1546 es conserva a `SECURITY_REVIEW_2026-11-04.md` amb un avís explícit d'històric.

| ID | Situació revisada a #1554 | Estat/acció |
| --- | --- | --- |
| SEC-01 | `app/inc/comprovarSessio.php` fixa `PRISMA_INTRA_DEV_SESSION` per al host DEV dedicat i cookie `Path=/`, `Secure`, `HttpOnly`, `SameSite=Strict`. | Codi preparat; falta prova real de rotació, cookies i aïllament DEV/PRE. |
| SEC-02 | `LegacyInvoiceReadContext::open()` continua exigint `$_SESSION['intranet']` a més de `usuari`, mentre que el login inicial només prepara `usuari`. | **NO-GO de consulta legacy**: no inventar un objecte `Intranet` ni desactivar el 401. La fixture UC-001, adaptada a `app/`, comprova l'absència de context. Falta provar la vinculació del principal abans d'habilitar-la. |
| SEC-03 | `IntranetPublicBoundary` comprova host, HTTPS, `SCRIPT_FILENAME`, DocumentRoot i URL exacta. Els controladors privats mantenen els seus controls/flags, però els gateways no invoquen globalment `IntranetDevAccess::scope()`. | Requerida matriu per endpoint de mètode, RBAC, sessió, CSRF, 410/503 i pins abans d'activar funcionalitats. No inferir autorització a partir del gateway. |
| SEC-04 | `public/.htaccess` té `RewriteBase /` i rewrites seleccionades, sense catch-all. | Codi corregit; validar els rewrites amb Apache real (no amb suposicions d'Alias). |
| SEC-05 | `LegacyInvoiceMutationAuthorization::assertSameOrigin()` conserva el fallback PROD **només fora del host DEV**. En `intranet-dev.prisma.cat` ara exigeix explícitament la configuració exacta `INTRANET_ALLOWED_ORIGINS=https://intranet-dev.prisma.cat` i rebutja l'herència de PROD o una llista mixta. | **Corregit en codi i fail-closed** per al host DEV; operador ha de configurar l'origen segur abans d'autoritzar cap mutació. Es conserven `Origin`/`Referer` i `X-Requested-With`. Prova sintètica de 10 casos. |
| SEC-06 | `sifIncidents.php` i `sifPanelLaunch.php` encara feien `unserialize` sense allowlist. | **Corregit**: comparteixen `SifAuthenticatedActor::fromSerializedSession` (`Usuari`, `Text`, límit 65.536 bytes, profunditat 64, classe final tipada); `finally` només serialitza un `Usuari` admès. Prova de 11 assertions sintètiques. |
| SEC-07 | Limitador de 5 intents/15 min al login continua per sessió i es pot reiniciar amb una cookie nova. | **Pendent** un limitador central servidor/identitat/origen sense registrar secrets; no considerar-ho resolt pel trasllat de fitxers. |
| SEC-08 | `IntranetDevAccess::scope()` exigeix `PRISMA_INTRA_DEV_ACCESS_V2` amb 48 SHA-256 i fail-closed. | Probe CLI `cli/preflight-dev-login-only.php` + 8 proves de fixtures (absència, paritat, alteració, JSON, conjunt de claus, symlink, rewrite, asset). **Manifest real i bytes Comvive no verificats; no repinar automàticament.** |

## Plantilles i codi original

- `app/Uc023PassarPagamentsPageIntegration.php` resol l'HTML UC-023 dins de `templates/` i rebutja destins fora d'aquest directori o symlinks. Els `require` canònics de la nova ubicació són a `app/`.
- Les tres plantilles d'inscripció històriques no estaven als ZIP comparats. La versió de `app/Template.php` actualment elimina els mètodes legacy `getTemplate_Inscripcions_EnviamentInscripcio` i `getTemplate_Inscripcions_EnviamentNovellUsoc`, en comptes d'inventar contingut.
- `tests/test-private-template-dependencies.php` comprova ara la presència dels includes privats **i** detecta crides a aquests mètodes retirats a `app/` i `public/`. S'ha d'executar sobre el checkout complet. Si falla, conciliar consumidors amb `original/` i `codi-drive/` abans de qualsevol fusió.
- `templates/`, `app/`, `private/`, `config/`, `cli/` i `tests/` han de quedar fora del DocumentRoot.

## Eines de #1548 i cobertura equivalent

El probe històric `scripts/intra_dev_asset_manifest_probe.php`, la seva guia i la prova `tests/test_intra_dev_asset_manifest_probe.py` ja són presents perquè la conciliació de `main` els ha incorporat. A #1554 es mantenen també `scripts/intra_dev_asset_sha_probe.php`, `scripts/intra_dev_legacy_sources_probe.php` i `cli/preflight-dev-login-only.php`. Les eines no són equivalents byte a byte, i per això s'ha reforçat expressament la cobertura del control de manifest amb `tests/test_dev_login_v2_manifest_probe.py`. Cap de les eines autoritza desplegar.

Proves locals de fixture amb PHP 8.4:
- `python3 intranet/tests/test_dev_login_v2_manifest_probe.py`: **8 casos passats** en un arbre temporal sintètic.
- `php intranet/tests/test-sif-incident-session-serialization.php`: **11 assertions** verificables en fixture (cap petició HTTP/BD); incorporat al preflight físic.
- `php intranet/tests/test-uc001-legacy-read-context-security.php`: **12 casos** de fixture amb rutes canòniques `app/`.
- `php intranet/tests/test-intra-legacy-origin-allowlist.php`: **10 casos** sintètics d'origen i capçaleres.
- `php intranet/tests/test-private-template-dependencies.php`: **pendent execució al checkout complet**.

Aquestes proves no acrediten les versions exactes del hosting, la identitat real, les factures, les sessions ni el panell SIF.

## Conciliació amb `main` (05/11/2026)

La PR #1554 **ja apunta a `main`**. Els 35 commits nous de `main` respecte al seu merge-base modificaven 26 fitxers: la branca de migració només coincidia en quatre camins, un dels quals era byte-idèntic. S'han preservat a la branca les versions més recents de la prova estricta de login i del document de seguretat; s'ha conciliat `public/README.md` amb els tres CSS, els sis JS i les eines d'inventari reals. Els altres fitxers de `main` (incloent les addicions de #1548, `original/`, `codi-drive/` i `web/`) s'han incorporat sense descartar la migració.

Commit de conciliació: `e9566d7948d09106b2d3817e8fa5c07cffe78efa`, amb `main` com a segon pare. Després del merge, GitHub informa **177 commits per davant / 0 per darrere i `mergeable=true`**; l'estat de comprovacions és `unstable`, per tant **DRAFT / NO-GO**. No s'ha fusionat la PR a `main`.

## Seqüència d'acceptació abans de la fusió amb `main`

1. Executar `php intranet/cli/preflight-physical-cutover.php` i els tests de fixtures sobre un checkout complet amb PHP 8.4 (la suite Python per separat).
2. Conciliar `original/` + `codi-drive/` + `app/` per als consumidors detectats del `Template`, així com el JS i els endpoints legacy ajornats (issue #1568). No publicar candidats sense proves.
3. Al mirror privat fidel dels fitxers instal·lats a Comvive, executar `php intranet/cli/preflight-dev-login-only.php` i reconciliar **manualment** els 48 SHA del manifest V2. Mai copiar el manifest privat a Git, ni desactivar `DEV_ACCESS_PACKAGE_HASH_MISMATCH`.
4. Validar en l'Apache real `https://intranet-dev.prisma.cat/`: DocumentRoot públic exacte, 404/403/410/503, cookies host-only, CSRF, login → home → logout, aïllament DEV/PRE i permisos.
5. Revisar el diff complet de #1554 contra `main` després del commit `e9566d79`; la branca està al dia amb `main` però **continua draft i no té acceptació funcional**. No fusionar fins a revisar les comprovacions i les evidències d'Apache/HTTP/manifest.
6. Acceptar expressament només el flux mínim d'accés que s'hagi provat. La resta de funcionalitats continuen 503/flags OFF fins a proves d'integració amb SIF.

**Cap desplegament, login real, canvi de secrets, BD, SQL, mutació AEAT/TPV, re-pin automàtic ni fusió a main.** La reconciliació és de codi, proves i documentació; **DRAFT / NO-GO** fins a evidència real.
