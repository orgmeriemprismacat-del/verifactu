# Release DEV en tres ZIP independents — WEB / SIF (PAY) / Intranet

**Data:** 29/10/2026  
**Objectiu acordat:** disposar de codi transferible per FTPS a WEB-DEV, PAY-DEV/SIF i una Intranet autenticada amb validació de descomptes de Secretaria per fer proves reals del recorregut WEB → SIF.  
**Estat:** CANDIDATA DE CONSTRUCCIÓ, no desplegada; la generació completa a partir del checkout privat encara és pendent.

## Fonts i composició

S'ha preparat sobre `main@bb95be488c51ab96be01252af434f083fad696b6` mitjançant la composició selectiva de les PR #1409 (integritat WEB/PAY) i #1424 (INTRA validació descomptes). No pressuposa que cap de les dues PR originals estigui a main. Les 12 rutes editades per la PR #1409 sobre main s'han inspeccionat; els fitxers de packaging i gates es promocionen, preservant l'arbre recent de main, amb nova composició de `pay-domain-deployment.json` (1.344 fonts SIF i 756 fonts WEB-runtime). Set fonts SIF canòniques UC053 incorporades al manifest i sis dependències GRUP revisades al WEB-runtime. Les 166 fonts UC090 identificades pel denylist SHA continuen **excloses** de la release PAY ordinària.

`intranet/config/dev-discount-validation-release.json` incorpora 35 fitxers per UC019 (USOC), UC116 (justificants documentals 5–8) i UC020b (projecció de tarifa després de resoldre l'expedient), més la sessió i els adaptadors. **No és tota la Intranet**: la prova necessita un login existent i verificat, connexió a `intra_dev`, `web_dev` i `sif_dev`, permisos de Secretaria i HMAC.

## Construcció local en un sol pas

Requereix **Git, Node, PHP 8.2+, Python 3** i un checkout net i complet de les carpetes `web/`, `sif/`, `intranet/`, `scripts/`, `documentacio/` i `00-control/`. Treballar sempre sobre el **SHA exacte del commit de la candidata**, no `main` automàtic. Amb la branca de release extreta per Git i un directori de sortida nou fora de l'arbre d'origen:

```bash
python3 sif/tests/verify-three-dev-ftps-no-db.py
python3 intranet/tests/verify-discount-validation-zip-no-db.py
node intranet/tests/uc116-secretaria-denied-copy-no-db.cjs
python3 sif/scripts/package-three-dev-ftps.py \
  --expect-source-commit=SHA_DE_40_CARACTERS \
  --output=/ruta/absoluta/release-dev-tres-paquets \
  --double-build
python3 sif/scripts/verify-three-dev-ftps.py \
  /ruta/absoluta/release-dev-tres-paquets \
  --expect-source-commit=SHA_DE_40_CARACTERS
```

El builder invoca el **preparador WEB/PAY complet** (gates, inspecció de PHP, inventaris i el ZIP combinat de treball) i el preparador de **35 fonts INTRA**, comprova que els 8 serveis compartits WEB/SIF tenen exactament el SHA esperat per l'Intranet i divideix el lliurable de codi en **tres arxius físicament separats i deterministes**:

| Fitxer | Aplicació i contingut |
|---|---|
| `web-dev.zip` | només destinacions WEB, arrel interna `htdocs/` |
| `sif-dev.zip` | SIF/PAY més checkout privat WEB, arrel interna `htdocs/`, amb `public/` com a únic DocumentRoot PAY |
| `intra-dev.zip` | només 35 fonts INTRA de descomptes, arrel interna `htdocs/`, sobre un login existent |
| `*.zip.sha256` | checksums SHA-256 de cada ZIP |
| `inventory.json` | sourceCommit únic, destinacions, origen Git, hashes, bytes, dependències fixades, caps de permisos NO-GO |
| `build-evidence.json` | evidència dels builders i verificació independent |
| `INSTRUCCIONS-FTPS-NO-GO.txt` | guia de còpia i reversió; **no inclosa als ZIP** |

`sif/scripts/verify-three-dev-ftps.py` obre independentment **els tres ZIP**; exigeix llista exacta de membres (sense duplicats, symlinks o path traversal), noms `htdocs/...`, hash i mida de cada fitxer, SHA extern dels 8 serveis consumits a INTRA, segell del commit, política per host i `readyToActivate=false`. Un ZIP amb checksums regenerats però rutes desviades o pins creuats no passa la verificació.

El `--double-build` exigeix dues construccions iguals del paquet WEB/PAY previ; no és una certificació de codi o host. El checkout no pot tenir fitxers no versionats ni modificats. Els scripts **no** fan FTP, SQL, connexions HTTP, Redsys, factures, SMTP o AEAT.

## Ordre d'instal·lació per poder fer E2E a DEV

1. **Abans del primer FTPS:** confirmar físicament l'arrel de `web-dev.prisma.cat` i de la Intranet autenticada que llegirà `intra_dev`. PAY-DEV conegut: `/furanet/sites/pay-dev.prisma.cat/web/htdocs`, DocumentRoot `htdocs/public`. **No pressuposar** que `intranet-pre.prisma.cat` és un host DEV diferent o que obre `intra_dev`.
2. Comprovar l'estat de les migracions amb els seus fronts propietaris (estructurals #1410; historic econòmic UC011 separat), fer **backup dels fitxers** de destí i revisar diferències. No pujar dades, secrets, certificados, claus ni documents dels entorns reals.
3. Transferir el **contingut** de `htdocs/` de cada ZIP a la seva arrel FTP confirmada, sense crear un segon `htdocs/htdocs`, sense sync destructiu, sense tocar aplicacions productores no incloses. SIF PRIVAT fora de `public/`; els fitxers d'Intranet no substitueixen el login.
4. Comprovar que el procés PHP de DEV obre `web_dev`/`intra_dev`/`sif_dev` (segons rol), HMAC i permisos correctes. **Amb flags OFF**, comprovar respostes negatives 401/403/503 de les rutes restringides.
5. Amb autorització específica per a proves **i dades sintètiques**, activar només les gates DEV pertinents d'UC019, UC116 i UC020b i comprovar l'aprovació/denegació documental/USOC, revisió de prova, actualització autoritativa de tarifa i protecció del cobrament. El consumidor Redsys TEST, PDF/QR i AEAT TEST tenen gates i proves independents.
6. Després del E2E i evidències, decidir l'activació posterior. No inferir GO de PROD del fet de tenir codi desplegat a DEV.

## Límits i bloquejos del tall

- No s'ha construït **aquest ZIP real** des d'aquest contenidor: la clonació del repositori privat continua bloquejada per DNS i no hi ha artefacte CI verificat. Les proves sintètiques versionades no substitueixen l'execució real.
- L'Intranet no té instal·lador de login complet dins de les 35 fonts; és un overlay verificable sobre una instal·lació existent.
- El DocumentRoot WEB i el host físic de la INTRA continuen sense confirmació; aquests dos punts impedeixen autoritzar FTPS efectiu sense comprovació humana.
- Els formularis GRUP amb dades personals via GET i el circuit V1 de callbacks requereixen revisió funcional/privadesa abans de provar amb persones o notificacions reals.
- No s'han executat migracions, flags, pagaments, factures, SMTP, AEAT ni FTP i la PR continua DRAFT. El codi **es pot preparar per provar**, però el verificador marca sempre `readyToActivate=false`.

**No donar per DESPLEGAT allò que només està IMPLEMENTAT en candidat.** Sense equiparar l'absència de prova d'entorn a un defecte de codi, ni declarar el paquet verificat fins que els tests i el builder complets produeixin les seves evidències.
