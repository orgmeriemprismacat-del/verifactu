# UC-008 · Lot executat: frontera intranet same-origin i binding d'entorn

**Data:** 09/10/2026. **PR d'origen:** [#236](https://github.com/orgmeriemprismacat-del/verifactu/pull/236), HEAD `9ea52829f4b98d676e47fc973f17d45d3e8fd385`. **Branca pròpia:** `fix/uc-008-intranet-boundary-isolated-2026-10-09`, creada del main `d0bb549aa1d7229ffcc230beca2d1e1fbc651431`.

## Abast implementat en aquest lot

L'extracció es fa a `intranet/`, com a **candidata de codi desenvolupat** separada de les còpies de `codi-drive/`. Es conserven íntegres `original/` i `sif/`. No és un paquet de desplegament; el directori intranet segueix essent un overlay parcial.

| Nou fitxer `intranet/` | Procedència `codi-drive/intranet-actual/` a #236 | SHA blob verificat, mateix contingut | Canvi justificat respecte de main |
|---|---|---|---|
| `SifInternalIncidentClient.php` | `SifInternalIncidentClient.php` | `8fb9b8d9e9e4084adcf0916f2e62d6877ad76ecb` | Valida HTTPS, secret ≥32 bytes, hosts per `SIF_ENV`, signed path exacte, query/credentials/ports, HTTP loopback només opt-in |
| `SifPanelLaunchToken.php` | `SifPanelLaunchToken.php` | `69d9de368ee0aaa576abc360c503b7568e43c259` | Elimina default PROD amb entorn absent; pre/prod/test/dev exacte; exigeix secret fort, TLS i path signat |
| `sif-verifactu.php` | `sif-verifactu.php` | `2fd8df0bd7cf4475f52717c4db4f09fb45ee0641` | Assets CSS/JS, enllaç AEAT i redirecció de sessió same-origin en lloc d'host PROD |
| `js/sif-verifactu.js` | `js/sif-verifactu.js` | `17fc401500ad96c636547168d5e2f430f7127276` | AJAX de lectura i launch amb paths same-origin, `credentials: 'same-origin'`; conservada lògica del resum |

## Dependències noves respecte de ORIGINAL, incorporades després del primer tall

S'ha verificat per inventari que `original/intranet/ajax/`, `original/intranet/css/` i `original/intranet/js/` no tenen les peces `sif` / `sif-verifactu` d'aquest cas. Per completar el paquet mínim sense arrossegar tot `codi-drive/`, s'han incorporat **tres fitxers nous respecte de l'original**, byte-a-byte des de `codi-drive/intranet-actual/` en `main`:

| Nova ruta | Blob SHA | Funció |
|---|---|---|
| `intranet/ajax/sif/sifIncidents.php` | `87aa720f9d4b8aab102a29baacdc75cf2732d20a` | POST autentificat, CSRF i només lectura `summary/list/view` |
| `intranet/ajax/sif/sifPanelLaunch.php` | `482a98e77402cdb9a45fc75c22410ecbc471ca26` | POST de launch signat i validació de sessió/CSRF |
| `intranet/css/sif-verifactu.css` | `538e4fe27aed5a407a17c4617ecd376c452636af` | CSS específic nou no disponible en ORIGINAL |

El transport d'aquests dos endpoints **no s'ha reescrit** perquè no s'ha justificat cap canvi addicional del seu contingut; és una incorporació de funcionalitat **absent** a `original/`, no una duplicació de components compartits existents. Tests d'inventari i de codi han d'acreditar-ne el comportament, i el seu desplegament no està verificat.

**La identitat de blob prova la transferència exacta del candidat, però no valida que el comportament sigui segur en runtime.** No s'ha creat cap còpia per a UC-081 ni s'ha duplicat el SIF. Els fitxers candidats justifiquen copiar contingut sencer perquè difereixen de `codi-drive` a `main` en els contractes de seguretat/URLs; no s'han copiat altres pàgines sense canvis.

## Dependències prèvies a qualsevol deploy

- `intranet/sif-verifactu.php` fa `include('inc/comprovarSessio.php')`, no subministrat a l'overlay: s'ha de muntar sobre l'aplicació intranet original i verificar la sessió real.
- CSS propi `/css/sif-verifactu.css` ja incorporat. Els assets compartits `/css/general.min.css`, `/css/general_v5.min.css`, `/js/general_v5.js` existeixen a la base/còpia, però **no s'han duplicat** a `intranet/`; comprovar SHA i runtime del desplegament base.
- Els endpoints `/ajax/sif/sifIncidents.php` i `/ajax/sif/sifPanelLaunch.php` ja són **candidats incorporats a l'overlay**, però les seves sessions, rols, CSRF i resposta SIF encara requereixen proves sobre la intranet original i PRE abans de cutover.
- `SifInternalIncidentClient.php` i `SifPanelLaunchToken.php` són classes del client intern i del launch; els endpoints han d'importar els fitxers del **mateix** desplegament. No utilitzar codi nou amb endpoints antics no verificats.
- Config PRE: `SIF_ENV=preproduction`, hosts `pay-pre.prisma.cat` i `intranet-pre.prisma.cat`; variables de secret i HMAC de PRE separades i amb rotació adequada. Mai substituir un secret de PROD per provar.
- El panell SIF a `sif/public/sif/incidencies/` encara pot construir retorns cap a PROD a `main`. No autoritzar acceptació PRE fins reconciliar `SIF_INTRANET_BASE_URL` i el panell del costat SIF, objecte d'un altre lot.
- Cal assegurar els permisos/rols del menú i el token CSRF i executar l'E2E real en entorn de prova controlat abans de qualsevol desplegament.

## Proves i límits

- Prova nova a `intranet/tests/test-uc008-intranet-boundary.php`: constructors, hosts, ports, URL/path, secret, entorn desconegut, rol en launch, same-origin PHP/JS, endpoints AJAX POST/read-only/CSRF, CSS i localhost de prova (cap petició de xarxa ni BD).
- Workflow nou únic `.github/workflows/uc008-intranet-boundary.yml`: PHP 8.4 lint dels 4 PHP (inclosa prova), `node --check` i proves de frontera aïllades. Les proves seran `PROVAT` **només** si el workflow realment executa els passos o s'obté un log local sobre exactament aquests fitxers.
- S'han comprovat via API els 4 SHA de bytes contra la #236. Això és una **validació de procedència**, no un E2E o una prova funcional.

## Criteri de merge, sense forçar

El lot pot integrar-se documentalment com a **codi desenvolupat no desplegable** quan el diff es mantingui acotat i s'hagin validat PHP/JS i regressions aïllades. Si CI no executa passos, **mantenir DRAFT** fins tenir evidència alternativa executable. El merge mai autoritza el cutover: dependències d'endpoints, menú, entorns i panell SIF segueixen separadament **NO VERIFICATS**.

**Relació amb #236:** aquest lot és una extracció selectiva i no substitueix els canvis independents `sif/`, les proves AEAT/Redsys, els preflights i l'acceptació PRE de la #236. En revalidar, comparar contra main més recent per evitar que altres UC hagin canviat components compartits.
