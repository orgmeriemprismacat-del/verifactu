# DEC-ENV-INTRANET-SHARED-HOST-2026-10-30-01 — Intranet DEV/PRE en un host amb paths separats

**Estat actual: SUPERADA PER [DEC-ENV-INTRANET-SEPARATE-ROOTS-2026-10-30-02](DEC-ENV-INTRANET-SEPARATE-ROOTS-2026-10-30-02.md)** pel que fa a host/prefix i base URL DEV/PRE. Aquesta fitxa es conserva com a antecedent històric; no s'ha de desplegar la seva topologia.

**Estat històric (abans del canvi):** ACORDADA, confirmació expressa de la responsable del projecte el 30/10/2026.
**Abast:** topologia de desplegament de la intranet i URLs de retorn SIF UC-008/UC-010; cap canvi de política fiscal ni de la separació de BD.
**Antecedent:** `sif/config/ENVIRONMENTS.md` ja advertia que `intranet-pre.prisma.cat` servia selecció DEV/PRE però la implementació continuava requerint l'host DEV fictici i paths arrel. Aquest acord concreta l'adreça i substitueix la hipòtesi anterior, no la política de separació de sistemes.

## Topologia real confirmada

| Entorn | Host de la intranet | Base de l'aplicació | Destí PAY/SIF | BD INTRA | BD SIF |
|---|---|---|---|---|---|
| DEV | intranet-pre.prisma.cat | /intranet-dev/ | https://pay-dev.prisma.cat | intra_dev | sif_dev |
| PRE | intranet-pre.prisma.cat | /intranet-pre/ | https://pay-pre.prisma.cat | intra_pre | sif_pre |
| PROD | intranet.prisma.cat | / | https://pay.prisma.cat | intranet_prisma | factures |

Els dos prefixes són **instal·lacions diferents**, no opcions d'un usuari a l'interior d'una mateixa sessió. No existeix cap host `intranet-dev.prisma.cat` i no s'ha d'inventar o exigir.

## Contracte obligatori

1. `IncidentIntranetUrl::forEnvironment()` es reutilitza per als panells SIF d'incidències i de versions. DEV només accepta `https://intranet-pre.prisma.cat/intranet-dev[/]` i PRE només accepta `https://intranet-pre.prisma.cat/intranet-pre[/]`; els valors canònics retornen sense slash final. PROD continua acceptant només el domini productiu sense path. TEST manté el domini propi existent i resta independent.
2. L'entrada ha de ser HTTPS, host exacte, path exacte, port per defecte o 443, sense credencials, query, fragment, codificació alternativa ni segments addicionals. Un env/path divergent és un error bloquejant, mai fallback a producció.
3. El retorn `/sif-verifactu.php` i els deep-links autoritzats del panell es formen amb la base aprovada, no amb un host inferit pel navegador.
4. Les URLs de CSS/JS/links i d'API AJAX de `intranet/sif-verifactu.php` han de ser relatives a l'aplicació (`./`) perquè ni DEV ni PRE surtin de la seva carpeta. Els URLs de llançament PAY són construïts al servidor i signats amb HMAC, amb host SIF exacte segons SIF_ENV.
5. Els secrets HMAC, `SIF_ENV`, l'accés a la BD, els rols, les sessions i el seu magatzem/cookies són independents. **Compartir un domini HTTPS no acredita l'aïllament de cookies**, que s'ha de verificar a l'host abans d'activar o fer E2E entre els dos entorns. No es canvia el login o la sessió comuna de tota la intranet sense una revisió específica dels seus consumidors. El gate UC-008 roman desactivat per defecte; aquest acord no l'habilita a PRE.

## Alternatives descartades

Crear un domini DEV nou, redirigir DEV a PRE, fer servir links globals `/ajax/...` des de les subcarpetes, acceptar qualsevol URL del mateix host sense revisar el path, o compartir credencials i sessions entre instal·lacions.

## Implementació i lliurament

- Fonts: `sif/src/Http/IncidentIntranetUrl.php`, `sif/config/sif.php`, `intranet/sif-verifactu.php`, `intranet/js/sif-verifactu.js`, tests de l'entorn, runners i workflow UC-010.
- Referències: UC-008, UC-010, `sif/config/ENVIRONMENTS.md`.
- Estat: DOCUMENTAT i IMPLEMENTAT en candidata, proves locals de resolució i UI subjectes al SHA publicat; VERIFICACIÓ del mapatge Apache, cookies/sessions i connectivitat MySQL pendent; DESPLEGAT NO acreditat.
- Cap canvi SQL, secrets, flags, backup, enviament AEAT, desplegament ni autorització de migració. **La PR #1410 continua propietària dels canvis estructurals.**
