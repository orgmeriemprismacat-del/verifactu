# Evidència parcial de revisió — Revocació d'enllaços INTRA DEV (10/11/2026)

**PR:** #1674 (branca fix/intra-dev-payment-link-admin-rbac-20261110)  
**Entorn d'execució real d'aquestes proves:** PHP CLI 8.4.24, sandbox local sense accés al servidor ni a MySQL extern.  
**Fitxer comprovat:** sif/src/Service/PaymentLinkIntranetAcl.php.

## Fidelitat del fitxer provat

- Font llegida directament de la branca a GitHub amb fetch_file.
- Byte-count original: **3641 bytes** (UTF-8).
- Adler32 original: **1713580771**.
- Còpia local exacta: **3641 bytes**, Adler32 **1713580771**.
- php -l: **No syntax errors detected**.

## Control PHP del subflux de deute de baixa preservat

- Fitxer: sif/public/api/withdrawn-course-debt/manage.php (versió de la mateixa branca).
- Bytes GitHub i còpia PHP local: **4261**.
- Adler32 GitHub i còpia PHP local: **819346024**.
- PHP 8.4.24: **php -l PASS**.
- Les accions de deute conserven els seus gates operatius; no hi ha proves MySQL/HTTP del subflux.

## Proves pures executades

Amb una classe PDO fake local i SifException substituïda només per a l'assaig (sense connexió real), **8/8 PASS**:

1. Actor existent amb VIEW + EDIT exactes en la ruta esperada.
2. Actor amb VIEW però sense EDIT: 403.
3. Coincidència parcial de rol (4 respecte de 14): 403.
4. Base de dades diferent de intra_dev: 403.
5. Actor no existent: 403.
6. Actor duplicat/ambigu: 403.
7. Apartat ACL absent: 403.
8. Apartat duplicat: 403.

**Aquests resultats proven la política pura de la classe en aïllament**, no demostren que l'endpoint SIF complet s'autentiqui, que el PHP de pàgina o altres fitxers compilin, que la connexió real intra_dev funcioni, ni que un enllaç PAY/REDSYS sigui efectivament revocat. La còpia local dels fakes no és una dependència de desplegament.

## Altres comprovacions efectuades

- JavaScript de la pantalla: validació sintàctica amb parser JavaScript de Node/V8.
- Revisió de delimitadors de 17 fitxers PHP modificats: cap desequilibri detectat (inspecció estructural, **NO** substitueix php -l).
- PR compatible segons API de GitHub, però **DRAFT** i sense PASS E2E.

## Proves pendents (NO-GO operatiu)

1. php -l de totes les fonts modificades, suites completes de PHPUnit/runner.
2. Validació de la migració de la taula apartats i de l'ACL al MySQL8 real.
3. Connexió SIF → INTRA amb credencials de només lectura i identitat exacta de la BD.
4. HTTP GET/POST real amb sessions i permisos positius, negatius i CSRF.
5. SIF: verificació read-only de ID_INSC/IDPAG, anul·lació, idempotència, callback tardà i absència de canvis fiscals.
6. Validació FTP, desplegament, i GO PRE/PROD separat.

**Estats:** DOCUMENTAT i IMPLEMENTAT a la branca; PROVAT parcialment local; VERIFICAT remot no; DESPLEGAT no.
