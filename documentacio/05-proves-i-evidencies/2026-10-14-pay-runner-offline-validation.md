# P1 · Runner PAY i evidència offline — 14/10/2026

## Abast i font

Continuació tècnica demanada per Meriem («continua») del bloc **hosting, SMTP, MySQL i Redsys reals — UC-039/040/060/101**. Es millora una eina existent per avançar en les comprovacions de codi sense esperar el hosting; **no és una auditoria completa d'aquestes UC ni un tancament P1**.

**Base llegida:** `7cb5a00398477989263df7ad8bc51eb1a85dcbe8`. Blob original de `sif/tests/run-pay-domain-tests.php`: `9ac2649d6201afd9d22ca3538bc174c4c7207df3`. La preparació local és un **snapshot selectiu**, no un checkout complet: sis dependències llegides pel connector GitHub s'han reconstruït localment i contrastat byte a byte amb el Git blob SHA retornat. No s'ha obtingut accés al hosting ni clonat el repositori des del contenidor.

Aplicació de [DEC-GOV-2026-10-11-01](../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md), [AGENTS.md](../../AGENTS.md) i la [matriu P1](../../00-control/05-qualitat-i-cobertura/matriu-canonica-p1-web-pay-sif-2026-10-14.md). Llegits els apartats pertinents del registre canònic, els README i la plantilla de PR. **Cap nova regla fiscal, comercial, de dades o d'activació**: no es modifica cap servei productiu, migració, configuració ni flag. Es manté intacte l'històric documental.

## Canvi executable

Es modifica `sif/tests/run-pay-domain-tests.php`, conservant exactament les **16 classes del perfil offline** i les **7 classes addicionals amb MySQL**. No se substitueix `run-tests.php` ni `validate-consolidated-main.php`.

- Només CLI, arguments estrictes abans del bootstrap; ajuda i inventari sense carregar classes ni preparar MySQL.
- `--only=ClassNameTest` selecciona una única classe per nom exacte dins l'allowlist del perfil. No accepta paths arbitraris. L'informe diu `selection=subset`; no certifica el perfil complet.
- `--json` genera un resultat per mètode, comptatges, fitxers seleccionats, estat i hashes. No executat, incomplet, setup bloquejat i asserció fallida són estats diferents.
- Les entrades absents es detecten abans de bootstrap/setup. Zero mètodes, classe incompleta, error de càrrega o `exit(0)` dins un test no poden donar un PASS de suite. Si una entrada canvia durant la prova, el resultat queda invalidat.
- Es manté la crida a `TestDatabase::connect()` i el lock exclusiu ja existents quan es demana `--mysql`. **No s'ha executat aquí la seva implementació real.**
- `readyToActivate`, `production_authorized` i `deployment_performed` són sempre `false`. Un resultat verd no jutja la completesa de codi ni valida serveis externs.

S'afegeix `sif/tests/run-pay-domain-runner-contract.php`: regressions del runner amb classes sintètiques, en un directori temporal privat que es retira en acabar. El doble de `TestDatabase` només registra un marcador i rebutja la connexió; **no usa PDO ni una BD real**.

## Defectes reproduïts abans/després

La comparació fa servir el runner original amb blob verificat i el candidat, en fixtures sintètiques equivalents. No afirma que les classes reals de main estiguin buides o invoquin `exit(0)`.

| Escenari de control | Original | Candidat |
|---|---|---|
| Argument desconegut `--typo` | Executa bootstrap i els 16 tests sintètics; exit 0 | Exit 2 abans del bootstrap |
| Totes les classes sense mètodes test | `0 passed, 0 failed`; exit 0 | `INCOMPLETE`; exit 2 |
| `--mysql --help` | Arriba al setup MySQL sintètic; la fixture el rebutja | Argumentació rebutjada abans del bootstrap; exit 2 |
| Primer test amb `exit(0)` | Procés acaba amb exit 0 sense completar suite | `INCOMPLETE_ABORT`; exit 2 |

Addicionalment, un servidor PHP temporal **només a 127.0.0.1** ha retornat **HTTP 403 abans del bootstrap** per al candidat. El procés s'ha aturat en acabar. És una prova local del guard CLI, no del hosting, TLS ni Apache.

## Proves executades i reproducció

**PHP 8.4.24 CLI.** Evidència completa: [JSON de resultats, regressions i hashes](2026-10-14-pay-runner-evidence.json).

| Bateria executada | Resultat | Què acredita |
|---|---|---|
| `php -l` | **8 PASS** | Els dos PHP nous/modificats i les sis fonts baseline del snapshot |
| Contracte del runner | **25 comprovacions PASS, 0 FAIL** | Control de l'executor amb fixtures, no 25 circuits de negoci |
| `RedsysSignatureValidatorTest` existent | **9 mètodes PASS, 0 FAIL** | 7 proves de comportament amb vectors sintètics i 2 inspeccions de font |
| Frontera HTTP del runner | **403, bootstrap no executat** | Rebuig de la invocació web en servidor PHP local |

Comandes des de l'arrel del repositori en un executor de desenvolupament, **no al hosting**:

```text
php sif/tests/run-pay-domain-runner-contract.php
php sif/tests/run-pay-domain-tests.php --list --json
php sif/tests/run-pay-domain-tests.php --only=RedsysSignatureValidatorTest --json
```

Sense `--only`, es conserva el perfil complet offline; amb `--mysql` es conserven els requisits i riscos destructius anteriors. **No executar-lo sobre DEV amb dades a conservar ni sobre PRE/PROD.** L'ajuda s'obté únicament amb `--help`; arguments invàlids retornen exit 2 i ús a stderr, encara que s'hagi escrit `--json`.

**Criteri de lectura:** exit 0 amb `INVENTORY_ONLY` o ajuda no és una prova. Cal llegir `status`, `selection`, els comptatges i els fitxers. Exit 1 indica assercions fallides; exit 2 indica ús invàlid, setup, fonts o execució incompleta/invalidada.

**Hashes del lot provat:** runner `2ab36cfef97f2baeaf36244ff1e64cb527771282`; regressió `4804fde5eb97d9ccfd5b12f019ed25de014961da` (Git blob). El JSON conté també SHA-256 de les fonts. El validador de signatures, l'Assert i el bootstrap **no s'han modificat**.

## Límits i feina que segueix oberta

El perfil offline real complet **no s'ha executat en aquest lot**, perquè només s'ha recuperat i revisat el subconjunt indicat. Aquesta omissió no s'atribueix a la manca de MySQL. No s'han executat la suite general, MySQL real/concurrència multiprocés, SMTP, Redsys sandbox, AEAT, FTPS, navegador comercial, construcció de release completa ni CI. Les proves criptogràfiques no acrediten cap cobrament.

Els hashes abans/després cobreixen el bootstrap i els tests seleccionats. Els hashes dels PHP carregats s'observen **al final**: no són un manifest immutable complet de totes les dependències transitives. El runner no és un sandbox del sistema operatiu o de xarxa. El JSON omet l'stdout capturat i els missatges d'excepció, però això no és una garantia absoluta contra dades escrites a stderr o buidades explícitament pels tests: treballar només amb fixtures sintètiques i evidència privada.

### A · Codi i integració

La PR **#841** és el front existent del consumer SMTP. En la consulta d'aquest lot estava oberta, draft i sense fusionar, HEAD `12383c9009d3e1a744bf3d47df5f2bcd7e7ca09f`. No es duplica ni es dóna per integrada; tampoc s'executen aquí les seves proves MySQL. El present lot només reforça la validació PAY, no completa notificacions, writer WEB–SIF ni totes les variants de P1.

### B · Configuració, dades i proves posteriors

Reutilitzar **#720** per FTPS/hosting i **#699** per E2E PAY–Redsys–worker. Cal una release fixada i autoritzada, entorns aïllats i evidències pròpies. No es tanca cap d'aquestes incidències. Es preserva la migració històrica comunicada com a feta: no hi ha bootstrap, importació, backfill ni `VERIFIED` massiu.

## Estat del lliurament

**DOCUMENTAT:** dossier i evidència del lot. **IMPLEMENTAT:** candidat de runner i regressió, pendent d'integració a main. **PROVAT:** només les execucions locals detallades. **VERIFICAT:** hashes de les fonts baseline i resultats conservats; no verificació del hosting. **DESPLEGAT:** no. La publicació en una branca/PR no altera aquests límits.

**NO-GO d'activació PRE/PROD.** Aquest lot no dóna un GO de completesa P1 ni autoritza fusionar altres fronts. Abans de fusionar el runner: revisar el diff i executar el perfil PAY complet sobre un checkout complet; contrastar també els consumidors que interpretin la sortida de l'executor.
