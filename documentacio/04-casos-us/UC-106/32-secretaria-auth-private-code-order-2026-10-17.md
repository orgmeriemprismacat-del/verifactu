# UC-106/32 · Secretaria: autenticació abans del codi privat i recuperació segura

**Revisió:** 17/10/2026 · `main@c0f89f37e07c8784fd18b080a992276b56eab98a` (punt d'inici) · [#1101](https://github.com/orgmeriemprismacat-del/verifactu/pull/1101) i [#1102](https://github.com/orgmeriemprismacat-del/verifactu/pull/1102) integrades. Fonts consultades: `AGENTS.md`, `00-control/01-governanca/registre-decisions.md`, `PROTOCOL-DECISIONS-2026-10-11.md`, dossier [UC-106/05](05-tres-vies-acces-pagament-2026-10-16.md), [UC-106/29](29-contrast-identitat-original-i-vinculacio-2026-10-17.md) i [UC-106/31](31-public-endpoints-and-legacy-collisions-2026-10-17.md). El canvi s'ha fet en branca pròpia UC106, no dins de `original/` o `codi-drive/`.

## Defecte concret, sense canvi de regla funcional

A `intranet/enllac-pagament-curs.php`, la via de Secretaria carregava primer `PRISMA_COURSE_ACCESS_CODE_ROOT/inc/ExistingCoursePaymentAccess.php` i la resta de dependències de WEB, i **després** comprovava el mètode GET i `LegacyInvoiceReadContext::open('/alumnes/mostrar-alumne/')`. Només exigia que l'arrel de codi WEB fos absoluta: també podia resoldre dins del directori públic de la intranet (o mitjançant un symlink). Un POST no autoritzat podia executar PHP de dependències abans de ser rebutjat; una sessió sense permisos també arribava al `require_once` del pont privat.

**Correcció:** abans de qualsevol `require_once`, es rebutja el mètode diferent de GET amb 405 i `Allow: GET`. Després es comprova que el helper de sessió existeix i és llegible, se'l carrega dins de `try` i `LegacyInvoiceReadContext::open('/alumnes/mostrar-alumne/')` reautentica la sessió i comprova el **permís històric existent**, sense crear-ne un de nou. Només aleshores es resol `realpath(PRISMA_COURSE_ACCESS_CODE_ROOT)`, es rebutja que sigui `intranet/` o un descendent d'aquest DocumentRoot (també per symlink), es comproven dependències privades i es carrega el pont WEB. Si una dependència falta o té PHP malmès, `catch Throwable` mostra el missatge genèric existent sense ruta, credencial o excepció.

**Recuperació:** 401 sessió no autenticada, 403 permís insuficient, 405 mètode no admès, 409 matrícula/IDPAG no elegible i 503 manca d'instal·lació/fitxer privat. L'enllaç legítim continua sent un `CourseCheckoutToken` HMAC d'IDPAG i matrícula **originals**, només com a credencial de handoff de curta durada: PAY ha de rellegir propietat, estat i saldo abans de cobrar. No hi ha nova matrícula, número IDPAG, correu, factura ni escriptura fiscal.

## Codi i procedència

| Path canònic | SHA revisat | Estat al tall |
| --- | --- | --- |
| `intranet/enllac-pagament-curs.php` | `8ec241521983850c0087dbda8da491d16227ec5d` | Adaptat a la branca: ordre de GET, permís, codi privat |
| `intranet/tests/uc106_secretary_entrypoint_boundary_test.py` | `3603f64120d13753ae90b7075a9cdde3688f8155` | Regressió nova de la pàgina PHP real amb dependències simulades |
| `intranet-alumne/config/uc106-channel-module.json` | manifest v11 | Documenta el guard de Secretaria com a **codi no verificat al hosting** |
| `.github/workflows/uc106-verified-campus-binding-no-db.yml`, `web/tests/uc106_verified_binding_contract_test.cjs` | Versió incrementada | CI offline i contracte de font sense dades reals |

Les fonts històriques `original/intranet/Intranet.php` i les rutes de consulta de pagament de `codi-drive` ja permetien regenerar l'enllaç des de Secretaria. Aquesta PR **no** recrea el xifrat CBC antic, no substitueix `ExistingCoursePaymentAccess::secretaryLink` ni envaeix les PR propietàries #996/#1060/#978, #852/#976, #1019 o UC107.

## Verificació executable, sense dades ni serveis de l'usuari

**PHP 8.4.24, Python 3.13.5**. Els dos fitxers executats s'han comparat localment amb `git hash-object` i concorden byte a byte amb els SHA de la branca. La prova copia el PHP canònic real i carrega un helper de Secretaria fals que simula el permís existent i un pont WEB privat fictici, sense MySQL ni Redsys.

- `php -l intranet/enllac-pagament-curs.php`: **PASS**.
- `python3 -m py_compile intranet/tests/uc106_secretary_entrypoint_boundary_test.py`: **PASS**.
- `python3 intranet/tests/uc106_secretary_entrypoint_boundary_test.py`: **116/116 PASS** sobre múltiples subprocessos PHP, amb GET autoritzat i denegacions de mètode 405 abans de carregar sessió/WEB, 401/403 abans del WEB privat, arrel pública o symlink, dependències absents/malmeses i ID no canònic/no pagable 409.
- **19/19 comprovacions estàtiques V8** de l'ordre de guards/manifest v11 i sintaxi del contracte CJS; **no** equival a executar tota la suite Node/PHP existent.

[Registre de proves i SHA](../../05-proves-i-evidencies/UC-106/2026-10-17-secretaria-private-link-native.json). El workflow UC106 incorpora el nou `php -l` i el runner Python, però **no** és evidència de CI verda si GitHub Actions no executa passos. No s'han passat proves d'entorn ajornades.

## Decisió i dependències realment pendents

`DEC-UC106-2026-10-16-01` i `RAT-UC106-TRES-VIES-2026-10-16-01` continuen vigents: matrícula i IDPAG persistents encara sense cobrament i tres vies originals (correu, Secretaria i Moodle), sense caducitat acadèmica automàtica ni segona alta. El mecanisme històric username Moodle ↔ `WEB.USUARI` existia, com acredita [UC-106/29](29-contrast-identitat-original-i-vinculacio-2026-10-17.md); no restaurar-lo com a prova universal de titularitat.

**Pendent d'aprovació operativa:** `PROP-UC106-IDENTITAT-2026-10-17-01` — qui pot acreditar cada vincle `MOODLE_USER_ID` ↔ `ENROLLMENT_ID`, prova opaca, custòdia i revocació; no s'inventa una aprovació ni s'emplena la taula a partir dels dígits del DNI. Les migracions/grants de WEB, usuaris reals, HTTP/host, SMTP, PAY/SIF/Redsys/AEAT, E2E i l'efecte de revocar un bearer HMAC v1 ja emès continuen sense verificació/decisió.

**Estats independents:** regla funcional acordada; codi de Secretaria endurit en branca, test PHP local PASS, hosting/verificació de dades NO EXECUTATS i desplegament NO autoritzat. **UC-106 global PARCIAL/NO-GO d'operació.** Cap FTP, merge sense revisió, DDL, flag, secret o dada real en aquesta modificació.

## UC-106/32b · Confirmació d'integració en main

**Tall posterior al merge verificat:** `main@620a308eb0c33970d322ab2c30ff8444ca90c6a5`. La [PR #1104](https://github.com/orgmeriemprismacat-del/verifactu/pull/1104) ha estat **FUSIONADA** amb aquest commit. Els SHA rellegits a main són exactament `intranet/enllac-pagament-curs.php@8ec241521983850c0087dbda8da491d16227ec5d` i `intranet/tests/uc106_secretary_entrypoint_boundary_test.py@3603f64120d13753ae90b7075a9cdde3688f8155`, idèntics al codi provat.

**SUPERADA PER aquest tall** la referència anterior «codi en branca» o «pendent de merge» exclusivament per al guard de Secretaria UC106/32. Les **116/116 proves locals amb PHP 8.4 i dependències simulades** continuen sent evidència offline; no són validació d'host, base de dades ni sessions reals.

`DEC-UC106-2026-10-16-01` i `RAT-UC106-TRES-VIES-2026-10-16-01` continuen ACORDADES. `PROP-UC106-IDENTITAT-2026-10-17-01` continua **PENDENT de validació operativa**, però el mecanisme històric de consulta Moodle username ↔ `WEB.USUARI` ja està documentat en UC106/29. DDL/grants i binding VERIFIED reals, revocació de tokens v1, productors SIF compartits dels fronts #852/#976, proteccions documentals coordinades #996/#1060/#978 i SMTP/PAY/Redsys/AEAT/E2E continuen no verificats. **UC-106 PARCIAL / NO-GO d'operació**, sense cap desplegament, FTP, migració, dada real, flag o secret.
