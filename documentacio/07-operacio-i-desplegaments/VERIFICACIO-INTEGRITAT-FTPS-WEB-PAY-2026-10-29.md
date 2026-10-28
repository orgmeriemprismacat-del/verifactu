# WEB-DEV / PAY-DEV — control d'integritat pre-FTPS (29/10/2026)

## Estat i abast
Aquest canvi és exclusivament de **paquet i verificació estàtica local**. No modifica el circuit de pagaments, cap API fiscal, els flags, migracions ni certificats. La PR #1404 ja està fusionada: **no es tornen a afegir** les 19 dependències. La UC-090 no s'importa selectivament des de PR incompletes; el codi que ja està integrat a main es conserva, però el circuit no es considera acceptat.

## Fitxers i comprovacions
- `sif/scripts/build-web-pay-ftp.cjs` executa obligatòriament el verificador al final.
- `sif/scripts/verify-web-pay-ftp-bundle.cjs` torna a calcular els SHA-256 dels bytes transferibles i dels informes. Rebutja fitxers sobrevinguts, absents, duplicats, symlinks, destinacions no autoritzades, secrets habituals en rutes públiques PAY, manifests inconsistents i inspectors PHP sense PASS.
- `sif/tests/verify-web-pay-ftp-bundle-no-db.cjs` conté fixtures sintètiques i proves negatives.

Aquest gate requereix **arbre Git net** i que els inspectors locals de codi declarin completitud; no certifica cap connector remot, esquema SQL, HTTP ni configuració d'Apache. `bundle-integrity.json` es verifica per la llista de fitxers i s'exclou del seu propi índex. Per conservar la reproducibilitat, cal partir d'un checkout fixat al SHA i no reusar una carpeta de sortida.

## Execució en màquina de desenvolupament (mai al servidor Comvive)
1. Congelar el SHA de `main`, comprovar el repositori net i executar localment `node sif/tests/release-runtime-inventory-no-db.cjs`, `node scripts/audit-web-pay-sif-migration-catalog.cjs --summary` i `node sif/tests/verify-web-pay-ftp-bundle-no-db.cjs`.
2. Amb Node i PHP CLI disponibles, executar `node sif/scripts/build-web-pay-ftp.cjs /ruta/local/nova/web-pay-ftp`. **No existeix garantia que aquesta execució passi fins que es faci realment.**
3. Reexecutar `node sif/scripts/verify-web-pay-ftp-bundle.cjs /ruta/local/nova/web-pay-ftp`. Només si tots els gates passen es pot crear fora del repositori un ZIP que preservi rutes, .htaccess i bytes; verificar-lo novament després d'extreure'l en una carpeta neta. No declarar ZIP generat si no hi ha artefacte real.

## Mapa de transferència FTPS
| Font del paquet | Destí a Comvive | Acció |
| --- | --- | --- |
| `web-dev/htdocs/*` | WEB-DEV: **DocumentRoot físic pendent de confirmar** | No transferir fins a contrastar la ruta |
| `pay-dev/htdocs/public/*` | `/furanet/sites/pay-dev.prisma.cat/web/htdocs/public/*` | Només endpoints/assets públics |
| `pay-dev/htdocs/{src,config,database,scripts,private,...}/*` | Directoris germans de `public` sota `/furanet/sites/pay-dev.prisma.cat/web/htdocs/` | Només codi privat i migracions inactives |
| `configuration/*` i `inventory/*` | Estació d'operació, **mai** un DocumentRoot | Completar exemples privadament |

**No crear `htdocs/sif` ni `public/public`.** `private/checkout-release` és el checkout WEB privat de PAY: ajustar `SIF_PAY_WEB_ROOT` perquè assenyali el destí físic real. Fer còpia dels originals i registrar SHA-256 abans de sobreescriure; conservar secrets, certificats, logs, factures i evidències existents. Transferir en blocs, primer serveis privats, després recursos WEB i finalment fitxers públics PAY; davant pujada parcial, mantenir activació OFF, restaurar fitxers de la còpia i repetir verificació.

## Validacions físiques pendents (no executades)
- Ruta real WEB-DEV, PHP handler, extensions, URL HTTPS, rewrite, HMAC, ingress i callback Redsys TEST.
- `WEB_DB_*` en ambdós processos i `SIF_DB_*` en el loader privat de PAY; usuaris i permisos DEV, sense dependències a producció. Confirmar `DATABASE()`, `CURRENT_USER()` i esquemes via phpMyAdmin de **només lectura**.
- Migracions SIF i WEB comparades amb l'estat físic i el ledger; cap DDL aplicat.
- Dompdf, QR, PHPMailer, sortides PDF i emmagatzematge privat; SMTP real desactivat.
- Procés programat privat per Redsys, projeccions i AEAT TEST: planificador del hosting; no obrir endpoints públics de treballadors.
- Recuperació i idempotència després del commit; CURS/PACK/GRUP, fraccionats i descomptes sobre fixtures DEV, només en futura fase autoritzada.
- UC-090: les dependències i l'acceptació funcional són un front separat. Intranet fora d'aquest paquet.

**Semàfor:** CODI de verificació afegit; paquet final, ZIP, transferència i activació **NO VERIFICATS / PENDENTS**. Les proves Node/PHP fetes fora del hosting no acrediten la instal·lació efectiva.
