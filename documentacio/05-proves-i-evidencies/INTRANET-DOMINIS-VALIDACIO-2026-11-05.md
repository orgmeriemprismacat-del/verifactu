# INTRANET DEV/PRE · Conciliació de #1431 després de #1554 i acreditació d'accés

**Data:** 05/11/2026 · **Àmbit:** topologia SIF UC-008/UC-010, shell DEV, recursos i sessions. **Estat operatiu: NO-GO, validació del servidor pendent.**

## Procedència i decisió

- Font històrica: PR [#1431](https://github.com/orgmeriemprismacat-del/verifactu/pull/1431), creada abans de #1546/#1548/#1553/#1554 i divergent de `main`.
- Integració selectiva posterior a `main@50c3232bc9549354f4876b1a3b463d798ab55b80`. No es copia tota la branca antiga.
- Decisió vigent: `DEC-ENV-INTRANET-SEPARATE-ROOTS-2026-10-30-02`. DEV `https://intranet-dev.prisma.cat/`, PRE `https://intranet-pre.prisma.cat/`, PROD `https://intranet.prisma.cat/`. Cap prefix `/intranet-dev/` o `/intranet-pre/`.
- DEV usa `intra_dev` + PAY-DEV/`sif_dev`; PRE usa `intra_pre` + PAY-PRE/`sif_pre`. Aquesta afirmació de contracte no és verificació de la connexió real.

## Codi reconciliat

- `sif/src/Http/IncidentIntranetUrl.php`: hosts exactes, HTTPS i `/`; rebutja path, query, fragment, userinfo, port aliè i host d'altre entorn. Reutilitzat per UC-008 i UC-010, sense nou bypass d'HMAC.
- `sif/config/sif.php`: valors de retorn per defecte separats. **Important:** verificar `SIF_INTRANET_BASE_URL` privat a cada PAY; l'override amb prefix antic continua fallant tancat, no s'ignora.
- Tests SIF adaptats de #1431, i `VersionPanelUiContractTest.php` reconciliat amb `intranet/public/sif-verifactu.php`, `intranet/app/pages/sif-verifactu.php` i `intranet/public/js/sif-verifactu.js`. El workflow UC-010 comprova implementacions canòniques, no JS desaparegut d'`intranet/js/`.
- Test offline `intranet/tests/test-dev-pre-domain-session-asset-contract.php`: comprova la configuració de retorn, les rutes i els fitxers d'assets, el guard de DocumentRoot i atributs previstos de cookie DEV, **no una sessió real**.
- Probe HTTP anònim `intranet/tests/intra_dev_pre_public_http_smoke.py`: GET HTTPS al root de DEV/PRE, assets DEV i HEAD a rutes privades. Sense POST, ni credencials, ni captures de cookies. **No acredita login autenticat**.
- Prova autenticada existent: `intranet/tests/intra_dev_login_http_smoke.py`, amb `--self-test` offline, `--preflight` GET i mode interactiu amb contrasenya oculta.

## Evidència executada i limitacions

- **PASS local:** PHP 8.4.24, `php -l` sobre bytes exactes de `IncidentIntranetUrl.php` de #1431 (Git blob `f4b17774714f9709ca34ef6354a8dbe518dc294a`), i **44/44** casos d'entrada URL vàlida/invàlida amb aquest mateix fitxer en fixture nativa. Inclou host creuat, prefix antic, port, path i URL insegura. La fixture no és la suite oficial completa de PHP.
- **No acreditat:** suites globals del checkout, Playwright, HTTP real i redireccions, login amb usuari autoritzat, logout, Apache, DNS/TLS, fonts/CDN, base de dades, cookie PRE, sessions entre dominis, CSRF/RBAC al servidor, SIF/PAY HMAC, `SIF_INTRANET_BASE_URL` privat.
- L'accés HTTP públic a `intranet-dev.prisma.cat` i `intranet-pre.prisma.cat` **no s'ha pogut obtenir des d'aquest entorn**. Això és un resultat de connectivitat del runner, no una afirmació que la intranet estigui fora de servei.
- Per al manifest DEV V2 existeix un registre previ al [#1576](https://github.com/orgmeriemprismacat-del/verifactu/issues/1576): 48 rutes coherents, 32 SHA de repo contrastats, 27 coincidències, 5 divergències respecte d'un JSON aportat i 16 recursos sense verificar. **El JSON aportat no prova el manifest ni els bytes actuals del servidor**. La correcció de domini no toca cap pin ni relaxa `DEV_ACCESS_PACKAGE_HASH_MISMATCH`.

## Comprovacions que cal executar en entorn amb accés a DEV/PRE

Des de checkout del commit de la candidata, només lectura:
```bash
php -l sif/src/Http/IncidentIntranetUrl.php
php -l sif/tests/Unit/IncidentIntranetUrlTest.php
php -l sif/tests/Integration/VersionPanelUiContractTest.php
php -l intranet/tests/test-dev-pre-domain-session-asset-contract.php
php intranet/tests/test-dev-pre-domain-session-asset-contract.php
node --check sif/tests/browser/incident-panel.cjs
node --check sif/tests/run-uc008-panel-mutations.cjs
node --check sif/tests/uc010-version-panel-recovery.test.cjs
python3 intranet/tests/intra_dev_pre_public_http_smoke.py --self-test
python3 intranet/tests/intra_dev_login_http_smoke.py --self-test
```

Quan DNS, SSL i entorn FTP estiguin verificats:
```bash
python3 intranet/tests/intra_dev_pre_public_http_smoke.py
python3 intranet/tests/intra_dev_login_http_smoke.py --preflight
# Només amb autorització i credencials de la responsable, sense enregistrar-les:
python3 intranet/tests/intra_dev_login_http_smoke.py
```

### Matriu de comprovació manual (DEV i PRE separats)

| Prova | Evidència esperada | Estat |
| --- | --- | --- |
| GET `https://intranet-dev.prisma.cat/` | 200 login DEV o error segur amb manifest desajustat, mai dades privades | PENDENT servidor |
| GET `https://intranet-pre.prisma.cat/` | Login de PRE exclusiu, sense redirecció a DEV ni PROD | PENDENT servidor |
| Login vàlid DEV | 303 a `/`, nova sessió, pàgina home i sense canvi d'entorn | PENDENT |
| Login invàlid DEV | Rebuig segur, sense home ni crear sessió autenticada | PENDENT |
| Logout DEV | POST amb CSRF, sessió invalidada, nou GET demana login | PENDENT |
| Assets DEV | GET 200 de CSS/JS locals, sense 404 ni URL `/intranet-dev/`; verificar fonts i recursos de CDN separadament | PENDENT |
| Cookies DEV/PRE | DEV `PRISMA_INTRA_DEV_SESSION` host-only, Secure, HttpOnly, SameSite=Strict, Path=/; PRE no reutilitza sessió DEV | PENDENT |
| Frontera `public/` | `/app/`, `/private/`, `/templates/` no públics; no exposar secrets o llistats | PENDENT |
| Retorn SIF UC-008/UC-010 | PAY-DEV torna exclusivament a DEV i PAY-PRE exclusivament a PRE, amb HMAC/TTL/rols de cada entorn | PENDENT |

### Noms d'evidència (captures redactades)

`INTRA_DEV_01_LOGIN_GET.png`, `INTRA_DEV_02_LOGIN_303.png`,
`INTRA_DEV_03_HOME.png`, `INTRA_DEV_04_LOGOUT.png`,
`INTRA_DEV_05_ASSETS_NETWORK.png`, `INTRA_DEV_06_COOKIE_FLAGS.png`,
`INTRA_PRE_01_LOGIN_GET.png`, `INTRA_PRE_02_SESSION_ISOLATION.png`,
`INTRA_SIF_01_DEV_PRE_RETURN.png`. No capturar passwords, tokens, IDs de sessió ni dades personals.

**Condició de tancament:** logs de preflight, manifest privat V2 complet i consistent al servidor (no al repo), evidència HTTP de cadascun dels dos hosts, cookies host-only, login/home/logout real i prova de retorn SIF. **No executar FTP, SQL, SMTP, pagaments o AEAT dins d'aquesta tasca.**

## Actualització d'evidències locals · 05/11/2026 (mateixa candidata)

- Validat amb **PHP 8.4.24** el blob `f4b17774714f9709ca34ef6354a8dbe518dc294a` del validador SIF, amb `php -l` PASS i **44/44** casos natives d'origen i URL.
- Nou test `intranet/tests/test-dev-pre-domain-session-asset-contract.php` verificat amb `php -l`, hash Git del fitxer local exactament `7003dc53aa16e87cec07832760e43916e64fba78`. Executat en **fixture sintètica** amb fonts/paths artificials: **67/67** comprovacions PASS; en substituir el default DEV pel prefix antic, falla correctament amb codi de sortida **2** i identifica `SIF_DEV_DEFAULT` / `SIF_OLD_DEV_PREFIX`. No confondre fixture amb execució sobre el checkout complet.
- Nou probe HTTP Python `intranet/tests/intra_dev_pre_public_http_smoke.py` de Git blob `97be001102fa1dde51724f07d8f21c91724ff3a6`: `python -m py_compile` PASS, `--self-test` PASS (`OFFLINE_PARSER_ONLY`), sense POST ni credencials.
- Execució anònima del mateix probe amb `--timeout 2`: DEV i PRE retornen `UNVERIFIED/URLError` per DNS/TLS/connectivitat en aquest entorn; codi de sortida **2**, `http_verified=false` i `login_verified=false`. **No és prova que els servidors estiguin avariats.**
- Relectura de 10 fonts de GitHub de la candidata: **21/21 assertions estàtiques** de URL SIF, sessió DEV, `DocumentRoot`, assets i gateways. `preSessionVerified=false`.
- GitHub Actions de la PR #1578 mostra jobs fallits sense passos executats a la mostra inspeccionada; **no atribuir fallada de codi ni donar PASS a CI**.

**Conclusió:** contracte de domini i shell DEV conciliar en codi, però *NO-GO* per acreditar login/home/logout, atributs de cookie reals, recursos HTTP i segregació de sessions DEV/PRE fins que hi hagi execució de servidor i evidències de Comvive.
