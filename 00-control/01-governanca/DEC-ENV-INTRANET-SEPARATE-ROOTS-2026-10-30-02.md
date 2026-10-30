# DEC-ENV-INTRANET-SEPARATE-ROOTS-2026-10-30-02 — dominis independents a l'arrel

**Data:** 30/10/2026. **Estat:** ACORDADA. **Origen:** confirmació directa de la responsable al xat «ja he separat els dominis», després d'acordar que DEV es publicarà amb `intranet-dev.prisma.cat` i PRE amb `intranet-pre.prisma.cat`, amb la mateixa estructura URL que producció.

## Decisió i abast

La topologia que substitueix l'anterior és:

| Entorn | URL base canònica | BD INTRA | PAY | BD SIF |
| --- | --- | --- | --- | --- |
| DEV | `https://intranet-dev.prisma.cat/` | `intra_dev` | `https://pay-dev.prisma.cat` | `sif_dev` |
| PRE | `https://intranet-pre.prisma.cat/` | `intra_pre` | `https://pay-pre.prisma.cat` | `sif_pre` |
| PROD | `https://intranet.prisma.cat/` | `intranet_prisma` | `https://pay.prisma.cat` | `factures` |

Les URL de l'aplicació no incorporen `/intranet-dev/` ni `/intranet-pre/`. Les carpetes del sistema de fitxers poden conservar aquests noms si **cada vhost té el seu DocumentRoot separat**, però això no determina la URL pública.

**SUPERADA PER AQUESTA DECISIÓ:** `DEC-ENV-INTRANET-SHARED-HOST-2026-10-30-01` per a la topologia d'entorns i els paths de retorn UC008/010. No se n'esborra l'acta ni les proves històriques. Es conserva el principi que cap consumidor pot saltar d'entorn, que les rutes han d'usar l'URL base aprovada i que el SIF governa les signatures HMAC.

## Seguretat i contracte exacte

- `IncidentIntranetUrl::forEnvironment` ha d'acceptar només HTTPS + host estricte de l'entorn + path buit o `/`. `dev` és àlies de `development`. Rebutjar altres hosts, subpaths, ports aliens a 443, query, fragment, userinfo i variants de path codificat.
- El retorn cap a Intranet des dels panells d'incidències i versions s'ha d'enllaçar amb la base server-side de l'entorn, no amb una URL d'usuari. Els links interns continuen sent relatius al root de cada aplicació. TEST no canvia.
- `SIF_INTRANET_BASE_URL` pot estar definit al privat del PAY existent: un valor antic de prefix compartit **ha de fallar de manera explícita** quan es validi la URL, mai redirigir silenciosament a PRE o PROD. Cal revisar-lo abans d'activar UC008/010.
- A DEV, credencials, sessions, cookies, HMAC i connexions de BD continuen separades de PRE. Host diferent facilita l'aïllament, **però la configuració física del hosting, cookies (Domain), certificats i BD queda pendent de verificació**.
- Les rutes/constructors del paquet d'Intranet han de registrar `publicOrigin=https://intranet-dev.prisma.cat`, `applicationPath=/`, `preproductionApplicationPath=/` (a un host diferent), `targetHost=intranet-dev.prisma.cat`, `expectedIntranetDatabase=intra_dev`. El prefix intern `intra-dev/htdocs/` del ZIP no és un URL ni implica un DocumentRoot comprovat.
- No crear `intranet/public/` per decret: el repositori `intranet/` de `main` no té una carpeta pública pròpia i l'empaquetador actual és un overlay; la segregació física de codi, permisos i secrets és una revisió/acció separada.

## Alternatives

Descartat mantenir dues aplicacions sota un domini amb prefixos diferents; augmenta el risc de rutes absolutes i de cookies compartides. Descartat posar DEV a l'arrel de `intranet-pre.prisma.cat` mantenint PRE en una subcarpeta. Descartat usar un host PRE per a DEV només perquè una ruta antiga encara ho faci.

## Traçabilitat, límits i autoritzacions

Fonts propietàries: `sif/src/Http/IncidentIntranetUrl.php`, `sif/config/sif.php`, proves UC008/UC010 i documentació d'entorns. La candidata de tres paquets #1426 ha de consumir la decisió, actualitzant l'overlay INTRA i els verificadors, sense convertir-lo en una Intranet completa ni copiar tot SIF.

**DOCUMENTAT:** aquesta proposta versionada. **IMPLEMENTAT/PROVAT:** segons les revisions de codi i evidències associades a la PR. **VERIFICAT AL HOSTING:** NO. **DESPLEGAT/ACTIVAT:** NO acreditat per aquesta PR. La responsable ha informat separadament que havia pujat el SIF de `main`; aquesta afirmació no acredita quin commit ni que el SIF actual incorpori la nova topologia.

**No autoritza:** FTP, SQL, DDL, migracions, permisos, canvis de secrets/flags, càrrecs bancaris, factures, SMTP o AEAT. Amb SQL/UC090 les validacions fiscals segueixen independents.
