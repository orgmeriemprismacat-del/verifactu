# UC-128 · Evidència de correcció mínima PAY → SIF — 16/10/2026

> **EVIDÈNCIA HISTÒRICA — SUPERADA PARCIALMENT PER [dossier 02](../../04-casos-us/UC-128/02-coordinacio-uc087-csp-2026-10-16.md).** Els 41/41 PASS atribuïts al conjunt anterior només pertanyen als blobs indicats aquí, **no** al HEAD actual de #945: s'han retirat els dos canvis de validador per evitar una implementació competidora de #942; els scripts inline també s'han eliminat perquè la CSP els bloquejava. Proves noves de contracte 9+11 pendents d'integració al front propietari, sense PASS del HEAD actual; UI revisada 4/4 amb comprovacions estàtiques sobre blobs reals.

**Abast:** només dada `billing.province` quan el país fiscal confirmat és `ES`. No és una verificació postal CP–població, ni un E2E ni una certificació fiscal.

## Fonts exactes provades i procedència

Els fitxers següents es van reconstruir en un directori temporal aïllat a partir del contingut de la PR #945. Abans d'executar, `git hash-object` de cadascun **coincidia exactament** amb el SHA de blob retornat per GitHub de la mateixa branca:

| Fitxer GitHub | Blob revisat / provat |
|---|---|
| `web/inc/CourseBillingConfirmation.php` | `102a3484a599b52c7c66f124b9056efcff896561` |
| `web/tests/uc128_billing_minimum_test.php` | `0308c99f390b09cdef5799eb6a5174d3902a46c1` |
| `sif/src/Service/CourseBillingConfirmationPolicy.php` | `12f25bdff7be540482e82c6ff96de878df6fd4f5` |
| `sif/tests/run-uc128-fiscal-address-pure.php` | `c525581b1954ccf13a233e1f6608db1784b6d977` |
| `sif/src/Exception/SifException.php` | `666b776e462322f5112b52908a178e9a026cc979` |
| `sif/src/autoload.php` | `90a706911186688d3f4e81cdcd3ef137dddadbd8` |

**Runtime local:** PHP 8.4.24 CLI, sense bases de dades, xarxa ni credencials. Directoris temporals externs al repositori; no són una instal·lació real del projecte.

## Resultats executats

| Comprovació | Resultat |
|---|---|
| `php -l web/inc/CourseBillingConfirmation.php` | PASS |
| `php -l web/tests/uc128_billing_minimum_test.php` | PASS |
| `php web/tests/uc128_billing_minimum_test.php` | **11/11 PASS** |
| `php -l sif/src/Service/CourseBillingConfirmationPolicy.php` | PASS |
| `php -l sif/src/Exception/SifException.php` | PASS |
| `php -l sif/src/autoload.php` | PASS |
| `php -l sif/tests/run-uc128-fiscal-address-pure.php` | PASS |
| `php sif/tests/run-uc128-fiscal-address-pure.php` | **12/12 PASS** |
| Script JS compartit pels 4 formularis: mateixa font exacta a les quatre pàgines; `node --check` sobre còpia textual | PASS sintaxi amb Node 22.16.0 |

Sortides reals:
```text
UC128 PAY minimum fiscal address: 11/11 PASS
UC128 SIF signed billing minimum: 12/12 PASS
```

Cobertura exercitada: país ES i minúscules `es`; província absent, espais i tipus erroni; país FR amb província opcional; regió US; receptor fiscal empresa independent del pagador declarat; adreça obligatòria preexistent; cadena de control inacceptable; manteniment explícit de CP–població *sense* geovalidació; equivalència de snapshot; conflicte quan es canvia la província congelada. Les proves no fan cap escriptura.

## Regressions preexistents UC-014 executades (sense BD)
A més dels 23 nous casos, s'han reconstruït en el mateix directori temporal els tres fitxers de prova/dependència preexistents, amb `git hash-object` **idèntic** als blobs de `main`:
- `web/CourseCheckoutToken.php`: `29e6da71b943837fe7c6d281931829a1bdcde12b`.
- `web/tests/uc014_billing_confirmation_test.php`: `a45503b746170f29cf2026635219e39d3056eef9`.
- `sif/tests/run-course-billing-confirmation-pure.php`: `0691d2741c042de028c7efffeca704095a8f92b5`.

`php -l` dels tres fitxers PASS. Execució local exacta amb els dos validadors UC-128 publicats:
```text
UC014 billing confirmation: 9/9 PASS
UC014 SIF billing policy: 9/9 PASS
```
El test WEB comprova token HMAC sintètic, CSRF, nonce, canvi d'import/inscripció i confirmació de receptor separat del pagador; no contacta passarel·la externa. `UC014` i `UC128` sumen **41/41 PASS de proves PHP locals** (23 noves + 18 existents), sense extrapolar-ho a integració d'entorn. El workflow UC-128 inclou ara també aquests dos runners; pendent de CI efectiva.

## Inspecció estàtica de UI

S'han llegit els quatre blobs de formulari amb el codi del branch:
- CURS: `b2716a8852f6b1a427a785c11c4bfdc4031b40e1`.
- GRUP: `119ae70a11c9781bec8b80d8aced6f4288ca649f`.
- PACK: `9d2d92fe5eddd2385e96c9d0db874b4c85559709`.
- REGAL: `a63dacd23ecb9bf4c89a99fcec00928192bf13fd`.

Els quatre mostren «Província (obligatòria si país ES)», tenen els camps `billing_country`/`billing_province` i el mateix JS per a `required` segons país. El JS és **ajuda al navegador**: PAY i SIF imposen la mateixa restricció al servidor. **NO EXECUTAT**: `php -l` dels quatre fitxers PHP de pàgina, HTML/navegador real i política CSP del hosting.

## CI remota — no comptar com a prova de fallada PHP

GitHub Actions `UC-128 minimum fiscal address (PAY and SIF)`, run inicial **38830180381** sobre `f73fc4aaa8621005df5dbd05da60b03ac3d1cbad` i nova execució **38831188198** sobre `eb5cc4852270c68fd11c4a0944f8bf035f8d7307`, van retornar `failure` per als jobs PHP 8.2 i 8.4. Tant la revisió del primer run com la comprovació del segon mostren **0 passos per job**; els logs del primer no estaven disponibles (404 BlobNotFound). Per tant, **CI REMOTA = FAIL sense evidència d'execució**, no pas prova de regressió funcional. No atribuir els 23 PASS locals al CI.

## Contrast amb codi-drive i original

- `original/web/ajax/enviarInscripcio.php` blob `2c730d9193ff36b698d341e329a8f77273e3f089` capturava dades amb GET i inseria candidats a `poblacions_validar`; `codi-drive/web-actual/ajax/enviarInscripcio.php` blob `8bbb14c764ca4e576ef5da61812e7a3775a5c970` usa POST; canònic `web/ajax/enviarInscripcio.php` blob `e07c92e348e414e16296e76194e1a8450722facd` preserva POST i té evolució addicional. **Classificació: canònic adaptat**, no substituir-lo amb la versió font. La inserció a `poblacions_validar` **no acredita validació** de correspondència postal.
- `original/intranet/ajax/alumnes/guardarDadesFactura_Factures.php` blob `bf502220098c3f5151bc28c80b36c27ec0dc77b2` delegava una edició via GET; `codi-drive/intranet-actual/ajax/alumnes/guardarDadesFactura_Factures.php` blob `9c460c5f50cc575f85dbb93b0a492a7ce01bf812` migrava a POST amb guard; `intranet/ajax/alumnes/guardarDadesFactura_Factures.php` blob `20548601e3e226e056567daea0d6f6125ac2d7e2` desactiva l'edició directa del llegat. **Classificació: substituït/retirat intencionadament**; no tornar a promocionar l'editor antic.
- Els fitxers nous de confirmació `CourseBillingConfirmation.php` i `pagina_confirmar_facturacio_*.php` **no tenen homòleg amb el mateix nom** a `codi-drive/` o `original/`; són un circuit modern nou. Classificació: ja consolidats com a entrada, adaptats en aquesta PR; no inferir que manquen perquè no existeixin a l'origen.

## Pendents sense GO

- SIF manual/intranet i altres orígens que entren a `InvoicePayloadValidator` **no estan coberts per aquesta nova comprovació**.
- UC-069 i UC-087: decisions de confirmació i camps aprovats només a les seves PR de documentació #944/#942; no afirmar-les a `main` fins a fusionar.
- El lector GRUP i REGAL preomple `province='' / country='ES'`: després de l'enduriment, l'usuari haurà d'introduir la província abans de confirmar. Revisar missatges reals, UX i protecció CSP a DEV abans de desplegar.
- Intencions Redsys preexistents amb província ES buida poden requerir tractament de compatibilitat/revisió; no reescriure el snapshot per evitar-ho.
- Inspecció exhaustiva dels altres 17 writers llegats i dels executors intranet, concurrència, permisos, persistència, PDF/QR, SMTP, AEAT i E2E: pendents i verificacions d'entorn ajornades.

**Cap merge, FTP, canvi de flags, migració ni dada real modificats. UC-128 continua parcial.**
