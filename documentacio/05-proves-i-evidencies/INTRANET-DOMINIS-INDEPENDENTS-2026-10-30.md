# Intranet DEV/PRE en dominis propis — correcció del retorn SIF

**Data:** 30/10/2026. **Branca:** `fix/intranet-separate-dev-pre-roots-20261030` sobre `main@f5a6c36573026dafb2991957c5b0c7aef90c75f9`. **Decisió:** `DEC-ENV-INTRANET-SEPARATE-ROOTS-2026-10-30-02`. **Àmbit:** rutes/host del retorn UC008/UC010 i regressions, sense SQL/hosting.

## Canvis de codi

El validador **únic** `sif/src/Http/IncidentIntranetUrl.php` manté l'entrada segura `forEnvironment()` (cap autoritzador duplicat) i limita DEV a `https://intranet-dev.prisma.cat`, PRE a `https://intranet-pre.prisma.cat`, PROD a `https://intranet.prisma.cat`. TEST no canvia. Accepta forma host i host+`/`, amb port explícit 443 opcional; retorna la base canònica sense slash. Rebutja subcarpetes, host d'altre entorn, credencials URL, query, fragment, ports diferents, path codificat, HTTP i hosts amb sufix maliciós. La configuració `sif/config/sif.php` usa els mateixos defaults; l'override privat `SIF_INTRANET_BASE_URL` antic es denegarà quan el consumidor l'hagi de validar (no hi ha fallback a PRE/PROD).

S'han adaptat les proves del consumidor UC008/UC010 sense canviar signatures HMAC o la lògica econòmica: `IncidentIntranetUrlTest`, `VersionPanelUiContractTest`, `run-uc010-channel-pure.php`, `run-uc008-panel-mutations.cjs`, `browser/incident-panel.cjs`, `uc010-version-panel-recovery.test.cjs`.

## Evidència executada aquesta sessió

- **PHP 8.4.24 natiu, font exacta:** `sif/src/Http/IncidentIntranetUrl.php` copiat sense canvis a un directori temporal i validat amb el hash Git blob `f4b17774714f9709ca34ef6354a8dbe518dc294a` (1.985 bytes). `php -l` PASS.
- **44/44 comprovacions natives** en un runner temporal, només amb el PHP anterior: 15 URL vàlides (5 entorns × 3 formes), 25 URL rebutjades per domini, host, path i components maliciosos, i 4 entorns desconeguts rebutjats. **No és la suite oficial completa;** les fixtures són sintètiques i no connecten amb HTTP, sessió, MySQL ni HMAC.
- **V8 parse de 3/3 fitxers JS** de regressió amb bytes consultats a GitHub: incident-panel `4c85078920c1ba6a6f21dc18bcc0747e34487b65`, mutacions UC008 `2623ab38ef2fe25e274d2e6901c85b4eb8239ed1` i recuperació UC010 `0958e96515cf1da3d6b1514e16b62eea48ae38cd`. Sintaxi PASS, sense execució dels tests Node/Playwright.
- Les proves oficials de PHP/JS estan **actualitzades però no executades conjuntament sobre un checkout complet**. Cap CI remota amb PASS acreditat.

## Estat del hosting / risc

La responsable informa que ha separat els dominis; **no** s'ha verificat des d'aquesta sessió el DocumentRoot físic de cadascun, el certificat HTTPS, l'origen configurat en PAY, els tokens HMAC, les cookies, els comptes MySQL ni les autoritzacions d'aplicació. Les dues rutes dels panells depenen de la versió nova del SIF al servidor: com que s'havia pujat el SIF de `main` anterior, cal comparar **només** `sif/src/Http/IncidentIntranetUrl.php` i `sif/config/sif.php` amb l'estat remot, fer backup i transferir delta aprovat quan escaigui, mai repujar tot SIF. Si PAY manté un `SIF_INTRANET_BASE_URL` amb subcarpeta, corregir-lo en el fitxer privat d'entorn sota el procediment de desplegament; no copiar valors secrets a GitHub.

La carpeta `intranet/public/` **no existeix al `main` revisat** i aquesta PR no n'inventa una. L'URL a `/` és compatible amb qualsevol DocumentRoot configurat correctament, però no garanteix que els PHP privats quedin ocults; cal auditar les regles del hosting.

**GO només de codi per revisar.** **Desplegat / E2E validat:** NO. Cap FTP, DDL, dades, factures, pagaments, SMTP o AEAT.
