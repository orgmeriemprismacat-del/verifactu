# Paquets de migració de codi DEV — WEB, SIF/PAY i Intranet

**Data:** 29/10/2026. **Decisió:** [DEC-REL-THREE-CHANNEL-DISCOUNTS-2026-10-29-01](../../00-control/01-governanca/DEC-REL-THREE-CHANNEL-DISCOUNTS-2026-10-29-01.md).  
**Estat:** implementació candidata a la branca de packaging; proves sintètiques parcials; **NO-GO d'ús operatiu**.

**Auditoria actual (30/10/2026):** [auditoria del codi dels tres canals](../05-proves-i-evidencies/AUDITORIA-MIGRACIO-CODI-TRES-CANALS-2026-10-30.md). El flux GRUP de WEB manté un **NO-GO específic per PII enviada via GET**; no considerar el paquet físic apte per a FTP/HTTP fins a corregir-lo.

## Propietat i composició

La branca `feature/three-channel-dev-code-packages-20261029` és una **candidata de coordinació**, no un tercer emissor fiscal i no un merge de les PR originals:

- **#1409**: builder base WEB/PAY, integritat FTPS, inventaris, aïllament UC090, comprovacions PHP i ZIP combinat intern.
- **#1424**: overlay INTRA de 35 fonts per UC019 (USOC), UC116 (justificants 5–8) i UC020b (projecció comercial).
- **#1410**: propietària de migracions SQL additives i migració de dades comercials/administratives. No s'invoca en aquest builder.
- **UC-011 / #870**: propietat d'històric fiscal i de pagaments. No es reimporten factures, hash ni cobraments aquí.

La composició ha preservat els blobs de #1409 i #1424; no és una còpia de `original/` o `codi-drive/` ni un substitut de les seves revisions. Es fixa l'arbre de Git i no es pressuposa que cap PR estigui integrada a `main`.

## Contracte dels tres ZIP

| Fitxer final | Directori de codi al ZIP | Abast | Límit |
|---|---|---|---|
| `web-dev.zip` | `web-dev/htdocs/` | WEB: inscripcions, càlculs, descomptes i inici de compra | WEB DocumentRoot físic pendent |
| `sif-dev.zip` | `pay-dev/htdocs/` | PAY/SIF: APIs, Redsys, cobrament, factura i dependències privades revisades | Mai executar SQL ni workers des de packaging |
| `intra-dev.zip` | `intra-dev/htdocs/` | 35 fitxers de validació i projecció de descomptes | Overlay, no Intranet completa; requereix login/sessió existents |

Els tres ZIP es generen del **mateix commit exacte** i cadascun té un `.zip.sha256`.
`release-index.json` relaciona els SHA-256, les rutes, les dependències i els flags **OFF**.
`build-evidence.json` deixa evidència de la construcció local. `release-index.json.sha256` protegeix també l'índex.

Els ZIP WEB i SIF incorporen un `release-manifest.json` d'auditoria, **no** destinat al DocumentRoot.
El ZIP INTRA manté `release-manifest.json`, `transfer-plan.json` i la guia de l'overlay.
Només són transferibles els fitxers sota els prefixos de host explícits, mai els inventaris o la configuració d'exemple.

### Barrera de compatibilitat

El preparador compara les **8 dependències externes** declarades per l'overlay d'Intranet amb els bytes reals que aniran a WEB i SIF:

- SIF: `public/api/usoc/manage.php`; `public/api/discount-evidence/manage.php`, `queue.php`; `public/api/discount-sensitive/intake.php` i `projection.php`.
- WEB: `ajax/calcularPreu.php`, `ajax/enviarInscripcio.php`, `ajax/enviarImatgeCarnetInscripcio.php`.

Si falta algun fitxer, el SHA no coincideix o hi ha una versió diferent, **no publica cap paquet**.
La coincidència de SHA Git no substitueix les proves HMAC, rols, esquema o contractes HTTP.

## Construcció local (sense servidor)

Fer servir un **checkout complet i net** d'aquesta branca de coordinació, amb Git autenticat, Python 3.10+, Node, PHP CLI 8.2+ i les dependències normals del projecte. Per a Windows, mantenir `core.autocrlf=false` i `core.eol=lf`; no fer passar fonts alterades per la verificació de blobs Git.

```bash
git switch feature/three-channel-dev-code-packages-20261029
git status --short
git rev-parse HEAD
python3 scripts/release/tests/test_three_channel_dev_no_db.py
python3 scripts/release/build_three_channel_dev.py \
  --output=/ruta/fora-del-repo/paquets-dev-revisats \
  --expect-source-commit=<SHA40-COMPLET-DEL-HEAD> \
  --double-build
python3 scripts/release/verify_three_channel_dev.py \
  /ruta/fora-del-repo/paquets-dev-revisats \
  --expect-source-commit=<MATEIX-SHA40>
```

La ruta de sortida ha de ser **nova i no existent**. Dins el checkout només es permet un destí sota `.codex-temp/` ignorat per Git. Aquest flux:

1. Comprova SHA i checkout net; executa les proves/inspectors del builder #1409.
2. Construeix i verifica el ZIP WEB/PAY combinat **intern**, i construeix/verifica l'overlay #1424.
3. Contrasta el pla de transferència i les 8 dependències reals, i separa WEB/SIF en dos ZIPs deterministes.
4. Reetiqueta l'artefacte d'Intranet com a `intra-dev.zip` mantenint-ne bytes i contractes.
5. Executa un verificador separat dels tres ZIPs, inventaris, hashes, rutes i flags, i publica **atòmicament** la carpeta final.

En un error elimina només el seu staging temporal; no esborra un lliurable preexistent, no fa `git reset` i no muta cap servidor.

## Ordre d'instal·lació i validació posterior (NO EXECUTAT)

**Primera fase:** confirmar DocumentRoot físic dels hosts WEB-DEV i Intranet DEV, login preexistent, còpies de seguretat, entorn PHP, permisos, esquemes i connexions de les quatre BD; contrastar #1410 i UC-011 amb els fronts propietaris. Els SQL WEB de revisió continuen **fora** del paquet de codi WEB.

**Segona fase, només amb autorització expressa de transferència:** FTPS controlat per canal, sense sync destructiu, amb flags de compra/validació OFF; verificar cada fitxer remot i accés a privats. Copiar les fonts de `intra-dev/htdocs/` **sobre una Intranet autenticada existent**, no en un servidor buit.

**Tercera fase, autorització d'activació DEV independent:** configurar privadament HMAC, permisos de Secretaria, grants i rutes, provar 401/403/503, aprovar/denegar justificants i USOC, recalcular tarifa UC020b abans del pagament, i executar E2E de compra amb dades sintètiques i Redsys de proves. Registrar SHA, entorn, resposta, idempotència, incidències i rollback. Cap interpretació fiscal nova aprovada per aquest paquet.

**No s'autoritzen:** FTPS automàtic, DDL, migracions, canvis de dades, activació de flags, transferències econòmiques, factures, SMTP, workers, AEAT ni merge a `main`.

## Evidència i bloquejos

- **Proves locals de fixture:** cinc casos de splitting WEB/SIF, SHA, dependències, fitxer no declarat, SHA erroni i path traversal. No són una prova del checkout privat complet.
- **Fonts pinades:** repositori privat, PR #1409 i PR #1424; els builders originals continuen sent necessaris.
- **Encara PENDENT:** construir els tres ZIP físics del checkout complet, executar totes les suites sobre aquest checkout, comparar hashes després d'extracció, validar host, BD, login, HMAC i E2E.
- **GO/NO-GO:** `deploymentAuthorized=false` i `readyToActivate=false` sempre. El resultat del builder és una **candidata inspectable**, no permís d'instal·lació.

Cap execució ni documentació de la candidata es pot presentar com a desplegament complet o com a migració real de les bases de dades.


### Execució en Windows PowerShell (Git autenticat)

Cal construir els ZIPs **al teu ordinador**, on Git sí pot accedir al repositori privat. No baixar només els scripts: cal el checkout complet de les dependències versionades.

```powershell
git -c core.autocrlf=false -c core.eol=lf -c core.longpaths=true clone --branch feature/three-channel-dev-code-packages-20261029 https://github.com/orgmeriemprismacat-del/verifactu.git prisma-release
cd prisma-release
git config core.autocrlf false
git config core.eol lf
git config core.longpaths true
$sha = (git rev-parse HEAD).Trim()
git status --short

py -3 scripts/release/tests/test_three_channel_dev_no_db.py
py -3 scripts/release/build_three_channel_dev.py --output="C:\Prisma\paquets-dev-revisats" --expect-source-commit=$sha --double-build
py -3 scripts/release/verify_three_channel_dev.py "C:\Prisma\paquets-dev-revisats" --expect-source-commit=$sha
```

Substituir el directori `C:\Prisma\paquets-dev-revisats` per un **destí nou**, sense secrets i que no existeixi. Fixar el SHA complet de la branca revisada abans de construir; si es modifica la PR mentre es prepara el paquet, tornar a revisar el HEAD. El codi no fa cap trucada de xarxa, però la **clonació autenticada** sí que requereix connexió a GitHub.

Aquest procediment crea els tres ZIPs de codi **per a inspecció i eventual transferència autoritzada a DEV**. Els passos de configuració i desplegament es fan separadament; no es desbloquegen pel fet de tenir ZIPs.


### Precisió sobre les migracions SQL incloses físicament

`web-dev.zip` **no** incorpora el catàleg de SQL offline de WEB. La PR #1410 continua sent la propietària de l'estructura i les migracions de dades de les quatre BD. El paquet `sif-dev.zip` sí que pot conservar, **en ruta privada i sense executar**, els fitxers `sif/database/migrations/` que formen part de l'inventari PAY/SIF revisionat de #1409. No són una execució de la PR #1410 ni una importació d'històric UC-011. Abans del desplegament cal revisar l'estat del ledger de migracions i aplicar només els procediments canònics autoritzats.

Els camps de destinació del nou manifest indiquen **rutes de staging previstes**, no certificacions de DocumentRoot WEB o Intranet. La confirmació física del hosting continua pendent.


## Revisió 30/10/2026 — UC-090 ara inclosa al codi, mai activada

**SUPERADA la descripció antiga d'«aïllament UC090» per a aquest paquet.** La decisió expressa [DEC-REL-UC090-CODI-INCLOS-2026-10-30-01](../../00-control/01-governanca/DEC-REL-UC090-CODI-INCLOS-2026-10-30-01.md) requereix **166 fonts UC-090 incloses**: 118 serveis, 22 APIs i 26 SQL privats. La candidata conjunta ha incorporat `main@25d45eeb2ac412a3871e9df3c0c547c65ac31360` amb commit de reconciliació; preserva el codi avançat UC010. El manifest base `sif/config/pay-domain-deployment.json` declara ara 1.505 fonts SIF; les extensions UC053/091 s'apliquen additivament quan no consten en aquest manifest, i `sif/config/pay-release-uc090-included.json` registra els 166 pins Git. L'helper `uc090-release-inclusion.cjs` aborta si manca o canvia un blob; el catàleg SQL els considera **incloses com a fonts privades sense execució**.

La política `EXCLUDED_FROM_FTP_RELEASE_UNTIL_EXPLICIT_UC090_APPROVAL` del paquet històric #1409 és **superada exclusivament per la inclusió de codi a #1426**. El manifest antic i el helper d'exclusió s'han retirat d'aquesta candidata; la PR #1409 original continua separada i no s'ha reescrit silenciosament. La UC-090 **no està activada**, i els SQL només es poden aplicar sota el procediment/propietari #1410, prerequisits de la UC i aprovació posterior.

**Comprovacions estàtiques realitzades aquí:** 166/166 pins comparats amb els blobs de l'arbre Git de la branca, zero diferències. 22/22 APIs mostren `SIF_ENV`, flag `SIF_UC090_*`, verificació de mètode i autenticació `InternalApiAuthenticator`; la suite `sif/tests/uc090-release-inclusion-no-db.cjs` exigeix aquestes invariants en una execució posterior sobre checkout complet. Això **no és** una prova HTTP, de rols o d'efecte MySQL.

**Barrera WEB GRUP no certificada com a corregida:** el tall `main@25d45...` i la branca de release encara contenien tres peticions amb PII via GET; no hem localitzat les correccions dins d'aquests HEAD. S'ha afegit `web/tests/group-personal-data-transport-release-guard.cjs` com a gate estricte del preparador: exigeix POST, CSRF, mateix origen i absència de lectura de PII des de query string abans de publicar un ZIP. Fins que el codi funcional corregit estigui integrat al mateix HEAD i passi el gate, **NO-GO de la construcció**. Les correccions fetes en altres branques no s'han de donar per publicades fins al contrast dels blobs.

**Evidència pendent:** execució Node/PHP/Python sobre checkout real, ZIP triple, SHA del paquet integral, configuració d'host/DocumentRoot, permissions/DB i E2E. Cap FTP, SQL, dades, pagaments, SMTP, AEAT, activació ni merge a main.

## Continuació 30/10 — GRUP corregit i SIF de main ja pujat

**Nou punt de partida de desplegament:** la responsable confirma que ha pujat `sif/` de `main` al servidor PAY-DEV. Aquesta dada **no és** una certificació del SHA remot ni del funcionament de SIF. [Procediment de conciliació no destructiu](SIF-MAIN-PUJAT-PAY-DEV-RECONCILIACIO-2026-10-30.md). El següent pas no és tornar a pujar tot SIF; comparar primer el runtime actual i, si es justifica, preparar un delta acotat. L'únic runtime SIF diferent a la PR #1426 respecte al `main@25d45e...` consultat és `sif/public/pay-web.php`, amb bloqueig DEV de callbacks V1 CURS/REGAL.

**Correcció WEB feta a la candidata:** [evidència GRUP](../05-proves-i-evidencies/WEB-GRUP-PREVIEW-PRIVADESA-2026-10-30.md). Els tres AJAX de previsualització passen a POST same-origin/CSRF amb token emès al primer pas; el pas 2 ja no envia dades de contacte innecessàries; email de consulta del GRUP sense GET. La suite PHP pura sobre blobs Git exactes ha donat **9/9 PASS** i lògica estàtica V8 **9/9**, sense executar cap sessió/MySQL/HTTP real.

**Buit nou localitzat:** el mòdul newsletter general conserva GET amb email i efectes entre altres clients; seguiment específic [issue #1429](https://github.com/orgmeriemprismacat-del/verifactu/issues/1429). La compatibilitat GET global no s'ha retirat silenciosament de `mailingNou.php`: s'ha afegit POST segur per al GRUP. El desplegament de la WEB completa continua requirint revisió.

**No certificar GO:** no ZIPs integrals, no E2E de navegador ni PAY/WEB/INTRA coordinats al hosting, no migracions #1410 aplicades, cap flag ni ús de Redsys/AEAT activats. La separació de codi, BD i activació es manté.


## Addenda 30/10 — conciliació amb main #1430 i Intranet compartida

La PR #1426 ha incorporat els 19 blobs modificats/afegits per la PR #1430 a `main@f5a6c36573026dafb2991957c5b0c7aef90c75f9`, reconciliant també el registre de decisions sense descartar UC-090 o l'acord dels tres canals. La topologia canònica de DEV és **`https://intranet-pre.prisma.cat/intranet-dev/`**; PRE comparteix host però no carpeta ni BD.

El paquet d'Intranet és un **overlay sobre una instal·lació autenticada**: el builder `build-discount-validation-dev.py` exigeix les rutes públiques conegudes, executa el test estàtic de rutes relatives i conserva el DocumentRoot físic com a desconegut. El verificador independent rebutja dades que apuntin a `/intranet-pre/`, a un host DEV fictici o que declarin cookies verificades sense proves. [Evidència completa](../05-proves-i-evidencies/INTRA-DEV-SHARED-HOST-OVERLAY-2026-10-30.md).

**SIF ja pujat per la responsable:** no repetir un FTP global. El `main` posterior al que es va consultar anteriorment ha canviat `sif/config/sif.php` i `sif/src/Http/IncidentIntranetUrl.php` per reconèixer l'Intranet compartida; no es pressuposa si aquesta versió és al host. A més, el delta de release `sif/public/pay-web.php` és diferent de `main`. Qualsevol actualització haurà de ser un **delta de fitxers revisat, amb còpia de seguretat, SHA i proves**, no una reimportació de tot SIF.


## Nota vigent 30/10 — subdominis independents i paritat amb producció

**SUPERADA l'addenda anterior de host compartit.** DEV Intranet `https://intranet-dev.prisma.cat/`, PRE `https://intranet-pre.prisma.cat/`, PROD `https://intranet.prisma.cat/`. La PR específica [#1431](https://github.com/orgmeriemprismacat-del/verifactu/pull/1431) actualitza la validació de destinació del SIF UC008/UC010 i les proves, i la candidata #1426 ha incorporat exactament aquestes fonts i ha adequat el paquet de 35 fitxers INTRA. No cal tornar a pujar tot SIF que la responsable ja havia instal·lat; comparar l'estat remot i preparar només el delta necessari (config/SIF resolver, si falta), amb còpia de seguretat.

L'URL pública a `/` **no** demostra que el DocumentRoot físic, index/login, permisos, sessions, HMAC o bases de dades siguin correctes. El paquet INTRA continua **overlay** i no inclou un login autònom. La política de UC090 inclosa al codi, SQL privats no aplicats i flags OFF es manté intacta. [Evidència d'overlay](../05-proves-i-evidencies/INTRA-DEV-SEPARATE-ROOT-DOMAINS-2026-10-30.md). No s'han construït ni desplegat els tres ZIP reals.
