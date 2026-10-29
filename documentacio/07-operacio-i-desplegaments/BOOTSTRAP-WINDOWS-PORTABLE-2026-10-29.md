# Bootstrap Windows sense PHP, Python ni Node instal·lats

**Data:** 29/10/2026. **Abast:** preparació local de codi DEV (WEB, SIF/PAY i Intranet), **sense desplegament**. Candidata de la PR #1426. La generació real encara no s'ha provat en Windows.

## Motivació i ús

La responsable ha indicat que el PC Windows no disposa de PHP ni Python. La preparació no ha d'exigir-ne la instal·lació, modificar variables del sistema, activar serveis, muntar bases de dades ni transferir fitxers.

S'ha lliurat un **kit de PowerShell autònom a la conversa del projecte**, amb un llançador `OBRIR-PREPARADOR.cmd` i `PREPARAR-TRES-PAQUETS-DEV.ps1`. El kit pot descarregar versions portàtils oficials de les eines, verificar-les per SHA-256 abans d'executar-les, clonar la branca de coordinació amb les credencials Git ja configurades, executar les proves i els generadors canònics, i deixar tres ZIP finals per a revisió. **El kit i els ZIPs generats no es versionen al repositori**: són lliurables locals temporals; el codi canònic de packaging continua a `scripts/release/`.

Els binaris no s'instal·len ni requereixen administrador; el launcher utilitza `powershell.exe -NoProfile -ExecutionPolicy Bypass` exclusivament en aquell procés (la política persistent del sistema no canvia). Recomanat revisar el fitxer `.ps1` abans d'executar-lo. No descarrega ni gestiona credencials Git, ni inclou secrets o dades personals.

## Orígens portàtils i SHA-256 fixats (29/10)

| Runtim | Fitxer ZIP oficial | SHA-256 |
| --- | --- | --- |
| PHP 8.4.27-1 NTS VS17 x64 | `https://downloads.php.net/~windows/releases/archives/php-8.4.27-1-nts-Win32-vs17-x64.zip` | `dbae154a0a89791f36c3d48e68bae797878333e7d6cb5721e74617de59b63ab7` |
| Python 3.14.10 embeddable x64 | `https://www.python.org/ftp/python/3.14.10/python-3.14.10-embed-amd64.zip` | `90905e64a840557d8c1bc4f5b74db3d7ee85e3ffb217611cac1c7813acea4159` |
| Node 22.23.4 x64 ZIP | `https://nodejs.org/download/release/v22.23.4/node-v22.23.4-win-x64.zip` | `cbc74b5e0982c9dbb41525fd8fb5dcd32fbee237863f7829072f4639a1ce5f20` |

Fonts dels SHA: pàgina oficial PHP Windows, Python Release Python 3.14.10 i `nodejs.org/download/release/latest-jod/SHASUMS256.txt`. Les versions són deliberadament **fixes**: mai baixar `latest` amb un SHA antic. No desactivar la validació HTTPS ni ignorar un hash discordant.

## Seqüència del llançador

1. Validar Windows x64 i disponibilitat de `git.exe` amb accés a `orgmeriemprismacat-del/verifactu`.
2. Descarregar els ZIPs portàtils a la carpeta pròpia de l'operador; SHA-256 abans d'extracció. En reexecució reutilitzar només ZIPs amb hash correcte.
3. Descomprimir en una **carpeta de treball nova**, afegint rutes al `PATH` temporal **d'aquest procés** i passant `PHP_BINARY`, `PYTHON_BINARY` i `NODE_BINARY`.
4. Fer `git clone --filter=blob:none --sparse --single-branch` de la branca `feature/three-channel-dev-code-packages-20261029`; expandir només `00-control`, `documentacio`, `gestio`, `intranet`, `scripts`, `sif` i `web`. Excloure els enormes dumps de `fitxers-bd`; mantenir `core.autocrlf=false` i `core.eol=lf`.
5. Capturar el SHA complet de `HEAD`, rebutjar working tree modificat, executar els tests sintètics i `scripts/release/build_three_channel_dev.py --double-build`.
6. Executar `scripts/release/verify_three_channel_dev.py`, comprovar `sourceCommit`, `deployAuthorized=false`, `readyToActivate=false` i tres paquets; obrir la carpeta final només després de superar tots els gates.

Resultats previstos: `web-dev.zip`, `sif-dev.zip`, `intra-dev.zip`, `*.sha256`, `release-index.json` i `build-evidence.json`. El llançador conserva errors i fitxers de treball per diagnòstic; no manipula el servidor ni elimina còpies d'un altre operador.

## Bloquejos i estat

- El kit de PowerShell **s'ha creat**, però **no s'ha executat en un Windows amb Git autenticat**. No declarar construïts/verificats els tres ZIP d'aplicació fins que les proves reals passin.
- El filtratge sparse/partial clone depèn de la configuració Git disponible a l'operador; si falla per permisos o filtre, el llançador ha de fer NO-GO.
- PHP Windows pot exigir un Microsoft Visual C++ Redistributable ja present; el llançador no instal·la dependències del sistema.
- Es manté el NO-GO de FTPS, MySQL, Redsys, factures, AEAT, SMTP, flags, workers i qualsevol merge/activació automàtica. El login Intranet i els DocumentRoot WEB/INTRA s'han de validar al hosting per separat.
- Les PR #1410 i UC-011 mantenen en exclusiva les migracions de BD i la reconstrucció de l'històric fiscal.
