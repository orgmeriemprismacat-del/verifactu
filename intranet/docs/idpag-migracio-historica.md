# Migració IDPAG — arxiu històric

Nota de manteniment (24/12/2026): els patches i el prototip descrits a continuació s’han retirat de la còpia de treball. Les implementacions canòniques són a `intranet/app/`. El text següent és una fotografia històrica, no instruccions vigents de desplegament. Es mantenen les comprovacions pendents de hosting, concurrència, MySQL i SMTP; no s’autoritza cap cutover.

---

# IDPAG compartit amb la intranet legacy — adaptació selectiva

**Estat actual (14/10/2026):** fusionat a `main` des de la PR #886, merge `f6f33d3cb3c669fe910001053a8cba4ee7b20e8e`. **NO DEPLOY / NO CUTOVER** fins a validar les comprovacions de l'[issue #887](https://github.com/orgmeriemprismacat-del/verifactu/issues/887). Les referències històriques «NO MERGE» que segueixen són fotografies prèvies ja superades per l'autorització de fusió; no són instruccions per aplicar patches.
Origen comparat: `codi-drive/intranet-actual/Intranet.php` (blob `1c264f683a9030c3e9954e0dd69dd6b42aeeef17`) i `ConnexioWeb.php` (blob `052103d697b65c2836695a35acfb3344ad756d9f`).
`original/` i `codi-drive/` no s'han modificat.

## Aplicació directa al fitxer intranet/Intranet.php

A petició expressa de la responsable, la branca també inclou ara **`intranet/Intranet.php`**,
generat selectivament a partir de `codi-drive/intranet-actual/Intranet.php`
(blob `1c264f683a9030c3e9954e0dd69dd6b42aeeef17`). S'han aplicat
només els tres canvis d'IDPAG que documenta `Intranet-actual-idpag.patch`:
retirar la consulta antiga sense usos, deixar `reserveIdPag()` quan `$idpag == 0`
i eliminar l'alliberament tardà. Quan l'IDPAG ja està assignat es reutilitza.

**Aquesta promoció d'un fitxer de 1,5 MB NO equival a promoure tota la intranet.**
L'aplicació desplegable encara necessita els seus includes reals, permisos,
`IntranetProva.php` i la classe d'escriptura `ConnexioWeb`.
`intranet/ConnexioWeb.php` és un adaptador de lectura UC-001 incompatible amb
`Intranet.php` legacy. Cal reconciliar la dependència i validar el circuit sencer
abans de qualsevol deploy; no copiar el directori `intranet/` en bloc.

Els patches es conserven com a traça i per comparar la versió de producció,
que no s'ha verificat; **no tornar a aplicar el patch sobre `intranet/Intranet.php`
ja modificat**.

## Què es lliura
- `ConnexioWeb.php`: adaptació selectiva del connector legacy **d'escriptura**; usa exactament la mateixa taula WEB `idpag_sequence` i named lock que `web/ConnexioBBDD_PreparedStatment.php`. La reserva persisteix abans d'enviar SMTP i el bloqueig queda alliberat en un `finally`.
- `Intranet-actual-idpag.patch`: còpia del diferencial aplicat a `intranet/Intranet.php`; elimina de l'`Intranet.php` actual el SELECT antic (no utilitzat), la variable de lock i l'alliberament tardà. Manté la crida `$conWeb->reserveIdPag()` del canvi de curs, i conserva `$idpag` quan s'ha de reutilitzar.
- `Intranet-nova-idpag.patch`: patch **alternatiu** per la còpia històrica `codi-drive/intranet-nova-canvis-verifactu/Intranet.php` (blob `85ba427e683281a9649163cf1dc225be7ae098bb`), que encara feia `$lastIdPag+1` (línia 8469).
- `Intranet-original-idpag.patch`: tercer patch **alternatiu** per `original/intranet/Intranet.php` (blob `80ad7ade3df319607e3ce2bcf5a12d9326b4db13`), amb el càlcul antic a la línia 8650. No modificar `original/`; ús exclusivament sobre una còpia de treball que representi la versió real del servidor.
- **No aplicar mai més d'un patch** a un mateix `Intranet.php` ni promocionar versions històriques sense revisar la resta de funcionalitats.

## Integració controlada (no executada)
1. Fer còpia de seguretat i validar la versió real del servidor. No copiar la carpeta `intranet/` sencera (té un `ConnexioWeb.php` de **lectura** que NO substitueix aquest connector legacy).
2. En un **checkout/còpia temporal de la intranet legacy completa**, escollir **un sol** patch segons l'SHA de procedència (`Intranet-actual-idpag.patch`, `Intranet-nova-idpag.patch` o `Intranet-original-idpag.patch`) i executar `patch -p1 --dry-run < nom-del-patch.patch` des de la carpeta on es troba `Intranet.php`; només després de revisar diferències, aplicar-lo. Les comprovacions estàtiques dels dos patches sobre els tres blobs de referència passen, però no garanteixen que siguin aplicables al servidor.
3. Substituir **només** el `ConnexioWeb.php` legacy ubicat al costat de `Intranet.php` pel fitxer preparat aquí; conservar al servidor `parametres-connexio-web.php`, credencials i resta de dependències reals. Aquest connector mai no s'ha de substituir per `intranet/ConnexioWeb.php` (adaptador de lectura UC-001).
4. Aplicar la migració **a la mateixa BD WEB** de l'entorn després d'aturar tots els escriptors d'IDPAG, revisar màxims històrics d'`inscripcions` i `respGrups`, i verificar-los abans del reinici. No crear cap comptador independent a `intra_dev`.
5. Fer el cutover WEB+INTRANET conjunt i provar dues sessions de reserva concurrent i canvis de curs: nova ID només si `$idpag == 0`, reutilització explícita de l'ID quan és no-zero, revertir inscripció sense reutilitzar el número, errors de BD i SMTP. No remetre confirmacions a alumnes fins el punt funcional establert.

**Limitacions:** no s'ha comprovat que el fitxer desplegat coincideixi amb la còpia de GitHub, no s'ha executat cap migració/MySQL/SMTP i la intranet canonical `intranet/` continua parcial, sense `Intranet.php` complet. La font copiada és només el connector específic revisat, no l'aplicació sencera.

**Regal:** `codi-drive/web-actual/RegalCurs.php` fa servir `regal.CODI` i un token de pagament GIFT; no reserva `inscripcions.IDPAG`. El bescanvi de regal sí que usa el comptador WEB a `web/ajax/enviarInscripcioBescanvia.php`. `web/ajax/enviarInscripcioRegal.php` inclou `../RegalCurs.php`, que no està promocionat a `web/`; això és un **gap de dependència WEB** diferent del problema d'IDPAG.


## Continuació — aplicació directa i separació dels connectors (14/10/2026)

**Aplicat directament a la branca #886, no com a patch pendent:**
- `intranet/Intranet.php` conté la reserva `reserveIdPag()` en lloc de `MAX+1` (ja incorporada prèviament) i ara crea `LegacyConnexioWeb` a totes les 264 instanciacions d'escriptura (commit `deb39af`).
- `intranet/IntranetProva.php` existeix ja a la branca, promocionat selectivament del blob històric `46bf0785`; retirat `buscarIdPagInsc` i el càlcul `$lastIdPag+1`, substituïts per `reserveIdPag()` i 260 instanciacions de l'escriptor amb nom diferenciat (commits `cd652b0` i `215aab5`).
- `intranet/LegacyConnexioWeb.php` és el connector d'escriptura preparat com a classe **LegacyConnexioWeb** (commit `804bde8`), perquè `intranet/ConnexioWeb.php` és el lector UC-001 i es preserva sense canvis. Els dos poden coexistir a nivell de nom de classe; això encara no prova que totes les pantalles i scripts legacy cridin la classe correcta.
- `intranet/legacy-idpag/ConnexioWeb.php` i els tres patches històrics es conserven **exclusivament com a antecedents de procedència**, no com a fitxers que calgui aplicar. No executar `patch` sobre `intranet/Intranet.php` o `IntranetProva.php` de la branca.
- Contracte estàtic reproduïble: `node intranet/tests/idpag_writer_boundary_static_contract_test.cjs`. Contrastats els dos blobs complets (1,49 MB i 1,46 MB): 25 assercions de frontera conformes en simulació de lectura dels fitxers GitHub, sense PHP real.

**Continua pendent abans de desplegar:** confirmar contra el codi real del hosting (SHA/procedència, includes i classe carregada), la configuració externa `parametres-connexio-web.php` i totes les dependències de la intranet legacy. No copiar la carpeta `intranet/` en bloc, no desplegar l'adaptador de lectura com a substitut del legacy i no aplicar cap migració en PROD sense tall dels escriptors i backup. Les proves PHP lint, MySQL i E2E continuen pendents.
