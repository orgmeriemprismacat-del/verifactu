# INTRA DEV overlay — paritat d'URLs amb producció, dominis separats

**Data:** 30/10/2026. **Branca:** PR #1426. **Decisió transversal:** `DEC-ENV-INTRANET-SEPARATE-ROOTS-2026-10-30-02` implementada al front [#1431](https://github.com/orgmeriemprismacat-del/verifactu/pull/1431) i incorporada a aquesta candidata sense duplicar el resolutor.

## Contracte per entorn

| Entorn | URL base | BD INTRA | BD SIF |
|---|---|---|---|
| DEV | `https://intranet-dev.prisma.cat/` | `intra_dev` | `sif_dev` |
| PRE | `https://intranet-pre.prisma.cat/` | `intra_pre` | `sif_pre` |
| PROD | `https://intranet.prisma.cat/` | `intranet_prisma` | `factures` |

Els fitxers PHP i JS d'Intranet continuen fent servir rutes relatives a l'arrel pròpia i no cal inserir prefixos d'entorn al codi del front. SIF continua essent autoritat per configurar i validar la URL de retorn; es rebutgen host/scheme/path divergents. L'antic domini compartit amb `/intranet-dev/` i `/intranet-pre/` **ha quedat superat**.

## Canvis de packaging i controls

- `intranet/config/dev-discount-validation-release.json`: `publicOrigin=https://intranet-dev.prisma.cat`, `applicationPath=/`, `preproductionOrigin=https://intranet-pre.prisma.cat`, `preproductionApplicationPath=/`, `expectedIntranetDatabase=intra_dev`. `physicalDocumentRootConfirmed=false` i `cookieIsolationVerified=false`.
- `intranet/scripts/build-discount-validation-dev.py`: comprova aquesta topologia i invoca `intranet/tests/uc116-separate-domain-relative-routes-no-db.cjs`. Manté el codi en `intra-dev/htdocs/` com a **prefix de membres de ZIP**, no ruta visible per HTTP. El transfer plan identifica `targetHost=intranet-dev.prisma.cat` però `documentRoot=null` i `physicalHostConfirmed=false`.
- `intranet/scripts/verify-discount-validation-dev.py`: rebutja qualsevol ZIP o pla que intenti enviar el codi al host PRE, als prefixes antics, a un altre esquema o que afirmi verificades cookies/DocumentRoot sense proves.
- `intranet/tests/verify-discount-validation-zip-no-db.py`: 12 fixtures sintètiques preparades, que inclouen les negatives de host PRE, origen PRE, ruta antiga, falsa verificació de cookies, integritat del ZIP i activació. **No executades com a suite Python nativa d'aquest SHA.**
- `scripts/release/build_three_channel_dev.py` i `verify_three_channel_dev.py`: l'índex dels tres ZIP fixa `intranetPublicBaseUrl=https://intranet-dev.prisma.cat/`, i el verificador exigeix les propietats noves de l'overlay INTRA.
- Les 35 fonts de l'overlay, 8 dependències externes WEB/SIF i 166 fonts UC090 pinades continuen dins els seus respectius manifestos. La UC090 segueix inclosa **com a codi**, amb 26 SQL privats no aplicats. No s'ha duplicat la Intranet completa ni el SIF.

## Proves i evidència

**Comprovat en la sessió actual sobre els blobs de GitHub:** **18/18 comprovacions estàtiques** del resolutor SIF, defaults, inventaris 35/8, host root, bloquejos del builder/verificador, fixture PRE negativa i pins UC090; **V8 parse 1/1** del nou test de URLs d'Intranet. El fitxer nou de test és `intranet/tests/uc116-separate-domain-relative-routes-no-db.cjs` (blob `f0254a2447eaaed1974677b177341157bf93049e`). **No s'ha executat aquest test dins un checkout Node complet.**

**Prova SIF del propietari #1431:** `IncidentIntranetUrl.php` (blob `f4b17774714f9709ca34ef6354a8dbe518dc294a`, 1.985 bytes) natiu PHP 8.4.24: lint i 44/44 URL sintètiques, sense HTTP ni BD. [Evidència de #1431](INTRANET-DOMINIS-INDEPENDENTS-2026-10-30.md).

**Pendent:** executar els 12 tests Python, el Node de rutes, el constructor/ZIP real dels tres canals, verificar el DocumentRoot físic, login, cookies, HMAC, connexions, versions efectives i l'E2E WEB/SIF/Intranet. La responsable ha separat dominis però aquí no s'ha inspeccionat la configuració d'Apache ni s'ha validat el certificat.

## Pla mínim no destructiu

SIF de `main` ja havia estat pujat anteriorment. **No tornar-lo a copiar en bloc.** Comparar els fitxers reals del servidor amb `sif/config/sif.php` i `sif/src/Http/IncidentIntranetUrl.php` del commit aprovat; si encara usa els hosts antics, fer una còpia de seguretat i preparar un delta controlat. Qualsevol valor privat `SIF_INTRANET_BASE_URL` amb el prefix vell ha de ser substituït només sota canvi de configuració autoritzat. L'overlay INTRA apunta a la **carpeta que realment serveix `https://intranet-dev.prisma.cat/`**, no necessàriament a una carpeta anomenada `public/`. El repositori actual no disposa de `intranet/public/` canònic certificat; cal evitar exposar classes, sessions, certificats i secrets per HTTP.

**DOCUMENTAT/IMPLEMENTAT:** sí, en candidata. **PROVAT LOCALMENT:** només els abasts indicats. **E2E, FTP, SQL, migració, activació, Redsys i AEAT:** NO. **GO per desplegar:** pendent de proves i autorització.
