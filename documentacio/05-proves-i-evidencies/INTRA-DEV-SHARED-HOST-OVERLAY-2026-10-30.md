# Overlay de descomptes INTRA — domini compartit DEV/PRE

**Data:** 30/10/2026. **Candidata:** PR #1426, sobre `main@f5a6c36573026dafb2991957c5b0c7aef90c75f9` (PR #1430 fusionada). **Estat:** font corregida i guard preparat; HTTP i ZIP integral no verificats.

## Contracte canònic

La decisió [DEC-ENV-INTRANET-SHARED-HOST-2026-10-30-01](../../00-control/01-governanca/DEC-ENV-INTRANET-SHARED-HOST-2026-10-30-01.md) confirma:
- DEV: **`https://intranet-pre.prisma.cat/intranet-dev/`**, BD `intra_dev`, SIF `pay-dev.prisma.cat` / `sif_dev`.
- PRE: **`https://intranet-pre.prisma.cat/intranet-pre/`**, BD `intra_pre`, SIF `pay-pre.prisma.cat` / `sif_pre`.
- **No existeix** `intranet-dev.prisma.cat`. El nom `intra-dev/htdocs/` és un **prefix local de ZIP**, NO una ubicació FTP confirmada.
- Les cookies, la sessió i els secrets dels dos entorns han de romandre separats; un host HTTPS compartit **no** ho acredita.

## Defectes verificats i canvi de codi

1. `intranet/uc116-justificants.php` contenia `src="/js/uc116-secretaria.js"`, que resolia l'arrel del domini compartit, no la instal·lació DEV. Ara fa servir `src="./js/uc116-secretaria.js"`.
2. `intranet/js/uc116-descompte-consulta.js` contenia `fetch('/ajax/alumnes/uc116ResumDescompte.php',...)`; ara fa servir `fetch('./ajax/alumnes/uc116ResumDescompte.php',...)`.
3. Els altres consumidors inclosos (`uc019-secretaria.js`, `uc116-secretaria.js`, `uc020b-price-projection.js`, i scripts inserits a `alumnes-validar-descomptes.php`) ja usen rutes relatives dins la carpeta de l'aplicació. No es crea una segona capa de routing.
4. `intranet/config/dev-discount-validation-release.json` i el constructor/verificador d'overlay exigeixen `publicOrigin=https://intranet-pre.prisma.cat`, `applicationPath=/intranet-dev/`, `preproductionApplicationPath=/intranet-pre/`, BD `intra_dev`; el pla de transferència identifica el host públic conegut, però manté `documentRoot=null`, `physicalHostConfirmed=false` i `cookieIsolationVerified=false`. Cap ús del prefix PRE com a destinació DEV.
5. `intranet/tests/uc116-shared-host-relative-routes-no-db.cjs` és un gate addicional del builder: URL relatives sota el mateix prefix, 7 referències revisades a DEV i PRE, i detecció de rutes absolutament arrelades. `verify-discount-validation-zip-no-db.py` inclou 3 fixtures negatives addicionals (path PRE, host DEV fictici, falsa verificació de cookies); **el total de fixtures preparades és 11**, no són PASS executats.

## Evidència real, sense atribució de proves futures

- Contrast directe de **11 blobs de GitHub** del mateix HEAD: **16/16 comprovacions estàtiques** de literals de URL, política de host/path, flags de confirmació física, builder/verifier i fixtures. No execució completa del constructor.
- Parse V8 de **5/5 fonts JavaScript** (`uc116-descompte-consulta.js`, `uc116-secretaria.js`, `uc019-secretaria.js`, `uc020b-price-projection.js` i el nou test). Només sintaxi, sense HTTP ni navegador.
- **No executat:** runner Node real `uc116-shared-host-relative-routes-no-db.cjs` en checkout complet, 11 fixtures Python, lints PHP complets, generador de ZIPs WEB/SIF/INTRA, accés a MySQL o host Apache.
- **No verificat físicament:** configuració de sessions i cookies en un mateix domini, aïllament entre `/intranet-dev/` i `/intranet-pre/`, login/rols de Secretaria, permisos de `intra_dev`, HMAC, compatibilitat remota amb SIF ja pujat.

## Condicions per transferència controlada a DEV (pendent d'autorització)

Només després de confirmar la carpeta física servida com `/intranet-dev/`, el login existent, còpia de seguretat i dret d'escriptura limitat: comparar SHA de cada membre del paquet amb el fitxer remot i proposar **delta dels 35 fitxers** sense eliminar els altres. No transferir a l'arrel del host ni a `/intranet-pre/`. Verificar rutes, denegació 401/403/503, cookies i connexions abans d'autoritzar activacions de proves amb dades sintètiques. El SIF ja pujat es reconcilia per versions, no es torna a instal·lar en bloc.

**GO de construcció integral / FTP / activació:** NO. **SQL, Redsys, AEAT, SMTP o pagaments executats:** NO.


## ESTAT HISTÒRIC SUPERAT — dominis independents (30/10/2026)

Aquesta auditoria reflecteix els blobs de la candidata anterior, quan DEV/PRE compartien host i tenien prefixos diferents. La responsable ha creat dominis independents. **No usar aquestes rutes ni els pins antics per desplegar**. Referència vigent: [INTRA-DEV-SEPARATE-ROOT-DOMAINS-2026-10-30](INTRA-DEV-SEPARATE-ROOT-DOMAINS-2026-10-30.md), [decisió](../../00-control/01-governanca/DEC-ENV-INTRANET-SEPARATE-ROOTS-2026-10-30-02.md) i [PR #1431](https://github.com/orgmeriemprismacat-del/verifactu/pull/1431). Els resultats històrics no s'eliminen ni es reetiqueten com a proves del nou SHA.
