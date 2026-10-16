# UC-106/16 — Les dues pantalles de canal, integrades selectivament al codi

**Revisió:** `main@094250c2f6c4a2628de351429d81ea3b97642814` (16/10/2026); fitxers originals/fonts conservats intactes. El canvi només promou els dos HTML d'entrada existents i hi integra els adaptadors UC-106. **No inclou cap altra pàgina o JS de negoci llegat.**

## Delimitació: què s'ha integrat

| Pantalla | Font contrastada | SHA git de font | Canvi executable |
| --- | --- | --- | --- |
| `intranet-alumne/meus-cursos.php` | `original/intranet-alumne/meus-cursos.php` = `codi-drive/intranet-alumne-actual/meus-cursos.php` | `f409d45f582c9b51a36d82caff2bc9448054084a` | `<script defer src="/intranet-alumnes/js/course-payment.js?ver=uc106-2"></script>` darrere el JS original |
| `intranet/alumnes-mostrar-alumne.php` | `codi-drive/intranet-actual/alumnes-mostrar-alumne.php` | `83d6165b3e0fb243e475cbf5663b0dd6cc316e69` | `<script defer src="/js/uc106-course-payment-navigation.js?ver=uc106-1"></script>` després dels blocs de flags existents |

S'afegeixen únicament capçaleres privades `Cache-Control: private, no-store`, `Referrer-Policy: no-referrer`, `X-Content-Type-Options: nosniff` i es canvien els enllaços fixos **d'aquests dos HTML** `https://campus.prisma.cat/intranet-alumnes/` i `https://intranet.prisma.cat/` per rutes del mateix origen; les redireccions de login també segueixen la instància actual. No es toca `original/`, `codi-drive/`, `Intranet.php`, el menú BD, la política de rols, l'IDPAG, els handlers PACK/GRUP/TALLER ni el procés de correu.

### Portal alumnes

Conserva `config.php`, `inc/comprovarSessio.php`, el llenç `.mainpanel`, la càrrega `general.js/meus-cursos.js` i els altres recursos llegats. El nou `course-payment.js`, ja integrat a main per #1031, insereix l'enllaç «Pagaments dels meus cursos» i intercepta **només CURS I/R** amb captura; l'endpoint existent `obtenirUrlPagament.php` torna a validar sessió Moodle/WEB i emet `CourseCheckoutToken`. Un botó G/P/T continua amb el seu codi antic. Aquesta inclusió HTML no acredita cap funcionalitat fiscal o de l'aula oberta.

### Secretaria

S'usa la versió **millorada** de `codi-drive`, no el shell antic d'`original/`: conserva meta CSRF `csrf_alumnes_lifecycle`, el JS de consulta i els blocs condicionats d'UC042, canvi de curs, baixa, USOC i UC111. `uc106-course-payment-navigation.js`, existent a main, només incorpora un enllaç al modal `#modalConsultaInformacio`, utilitzant `#id-insc` i sense alterar el modal original. El destí `enllac-pagament-curs.php?idInsc=...` exigeix sessió/permís actual i relectura de la matrícula al servidor. L'enllaç no crea cobrament, matrícula, factura ni SMTP.

### Procedència de dependències i límits

**Integrat en Git / NO auto-desplegable:** els dos HTML encara requereixen del servidor instal·lat els controladors i assets **històrics** (`config.php`, `inc/comprovarSessio.php`, `general.js`, `meus-cursos.js` i `alumnes-mostrar-alumne.js`), alguns absents del checkout canònic. Promocionar només aquestes pantalles, **no copiar tot el portal o intranet antics**. No s'han canviat rutes absolutes que hi pugui haver **dins dels JS històrics no promocionats**; abans d'habilitar DEV/PRE aquests JS han de passar el seu contrast de host/origen. La identificació real WEB–Moodle, la dependència USOC/AP i les proves amb sessions, permisos, xarxa i dades continuen pendents de les fases respectives.

`intranet-alumne/config/uc106-channel-module.json` assenyala `layout_deltas[].applied=true` en **codi canònic**, amb `original_patch_directly_applied=false` per aclarir que s'ha incorporat el mateix hook juntament amb normalització d'origen, i `runtime_dependencies_verified_on_hosting=false`. Els fitxers `integration/*.patch` i les proves originals de patch es conserven com a procedència **SUPERADA EN CODI**; no reutilitzar-los sobre les noves pantalles perquè duplicarien els scripts.

### Proves i gates

Nou runner `python3 intranet-alumne/tests/course_payment_canonical_layout_test.py`: verifica SHA de les dues fonts, transformació **exacta** del HTML, integritat de CSRF/flags, una sola injecció, URLs de recursos sense host PROD, `php -l` de cada fitxer, execució PHP en carpeta temporal amb comprovSessio falsificat (autoritzat/no autoritzat) i preservació dels scripts condicionats en mode de prova. No dóna accés a dades reals.

**NO EXECUTAT/ajornat**: autentificació real a Moodle/Secretaria, fitxers i JS legacy efectius al servidor, modal/AJAX de navegació en navegador, BD i collation WEB, permisos, HOST DEV/PRE, SMTP, Redsys, SIF/AEAT i E2E. No alterar DDL, flags, FTP ni hosting.

**Estat d'aquestes dues pantalles:** **IMPLEMENTADES EN CODI CANDIDAT**, pendents de publicació/contrast d'entorn. **Estat global UC-106:** parcial fins tancament de contracte WEB–Moodle, variant USOC/AP i acceptacions finals; UC-115 continua pausada.

## Inventari per al paquet de canal

Els dos fitxers s'han afegit també al manifest UC-106 (versió 3):
`portal_public_files` inclou `meus-cursos.php` i
`intranet_public_files` inclou `alumnes-mostrar-alumne.php`.
Les dependències privades ja existents del codi compartit i els serveis
HTTP de recuperació de link mantenen la seva ubicació i permisos.
La presència al manifest **no** aplica cap fitxer a la instal·lació real.

**Proves offline executades sobre fitxers amb blobs Git exactes:** `meus-cursos.php`
`1797857208b3f15bdba32f3bdaf46f5358a86c3e`,
`alumnes-mostrar-alumne.php` `e5963a2d16321f82285a67583d6cb6d192c30d76`,
runner Python `748e97d56872158e22572d19a976ecdf05303804`.
El runner inicial ha donat **30/30 PASS** en PHP 8.4.24
(2 `php -l`, fonts històriques SHA intactes, render amb sessió
simulada autoritzada i denegada, controls de CSRF/flags i recursos same-origin).
Una segona passada amb inventari de paquet explícit afegeix dues assertions
sense alterar cap dels dos HTML. [Evidència JSON](../../05-proves-i-evidencies/UC-106/2026-10-16-layouts-canonic-no-hosting.json).

### Reexecució del runner publicat, sense serveis

**PASS 32/32 assertions** amb `python3` i PHP 8.4.24 local, `python3 -m py_compile` PASS, `php -l` dels dos HTML PASS. Els blobs locals del codi i del runner han coincidit amb els tres blobs **exactes** publicats a GitHub:
- `intranet-alumne/meus-cursos.php` `1797857208b3f15bdba32f3bdaf46f5358a86c3e`;
- `intranet/alumnes-mostrar-alumne.php` `e5963a2d16321f82285a67583d6cb6d192c30d76`;
- `intranet-alumne/tests/course_payment_canonical_layout_test.py` `408bd87298ad200191988199eb894eb14bd0fcf9`.

Les dues fonts històriques també s'han verificat per SHA de blob; el runner comprova exactament els deltes mínims, que una sessió sintètica denegada no rep l'HTML de pagament i que els clients de Secretaria condicionats es conserven. L'inventari de pàgines és al JSON de mòdul. **Les dependències antigues del servidor real no s'han provat.**
