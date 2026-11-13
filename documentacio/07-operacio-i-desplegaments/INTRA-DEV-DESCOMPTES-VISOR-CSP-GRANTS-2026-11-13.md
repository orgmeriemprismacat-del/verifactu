# INTRA DEV: correcció del visor després de #1745

**Data:** 13/11/2026 (Europe/Madrid). **Origen:** Meriem comunica «segueix sense funcionar i els canvis no estan aplicats» després de #1745. És una correcció tècnica de [DEC-INTRA-DESCOMPTES-DUES-VISTES-2026-11-13-01](../../00-control/01-governanca/DEC-INTRA-DESCOMPTES-DUES-VISTES-2026-11-13-01.md); no introdueix política comercial, fiscal o d’autorització nova.

## 1. Què s’ha observat al servidor

Les peticions GET sense sessió a tres recursos públics d’INTRA DEV han retornat HTTP 200 i bytes exactament iguals als de #1745:

| Recurs | SHA-256 observat |
|---|---|
| `/js/validar-descomptes-taules.js` | `ac7b37a0d98cdcdc837663e9f5c2c391248b0368d59a4f95c91376419c3a8ec4` |
| `/css/validar-descomptes-taules.css` | `34eac62b44eb2623ee59417cb3a4ff3591cbca88f6893781f1d661748ca5d762` |
| `/css/validar-descomptes-alternatiu.css` | `ff37ccea27cf1143a565da526808b7fa66fcd6195f77727e69e1a71b12f4e470` |

Això acredita la publicació d’aquests recursos, no la versió del PHP executat ni el funcionament d’una matrícula. La ruta `/alumnes/validar-descomptes-alternatiu/` ha retornat 401 amb el missatge de sessió requerida, no 404. El navegador compartit també ha mostrat el requisit de sessió en entrar a la pantalla original i el formulari d’accés a l’arrel. No s’ha acreditat una sessió autenticada.

L’arbre INTRANET de main `fa869899f50383efea67765f1f8e0ad455cc0d77` continua essent `729f3621f14ec4f84f69ebfcb12dcf1eeaac2299`, el de #1745. No hi ha un mirall privat INTRA equivalent a `sif/private/checkout-release`.

## 2. Dos defectes reproduïts i corregits

### CSP del visor substituïda per les notificacions

`renderDiscountPortal()` envia una política que permet els documents privats `blob:`. Després `page()` tornava a enviar la política genèrica quan `INTRA_NOTIFICACIONS_ENABLED=1`, sobreescrivint la capçalera i eliminant `img-src blob:` i `frame-src blob:`.

La política de notificacions només s’aplica ara quan no hi ha pàgina de descomptes. Es conserva la política específica del visor, `object-src 'none'`, les APIs del mateix origen i els assets de notificacions. Els portals d’accés i pagament no incorporen permisos de blob.

**Reproducció:** el test HTTP real a loopback falla en sis comprovacions amb el codi anterior, tres a cada presentació amb notificacions ON. Després de la correcció passen les 68 comprovacions de vuit combinacions de portal/flag.

### Lectura autoritzada bloquejada pels permisos de validació

Un actor pot tenir WRITE d’apartat i READ_EVIDENCE de l’expedient, però no tots els permisos de decisió/projecció. El servei retorna `needs_case_access=true` i `allowed_actions=[preview, download]`. El controlador s’aturava per la primera dada i impedia la lectura autoritzada.

Ara el visor continua només si preview i download estan explícitament permesos. Les dues crides tornen a validar l’accés al servidor. Es conserva `needsCaseAccess=true`, no es crida review-state i ENVIA continua desactivat. Obrir el document no concedeix permisos ni valida res. La pantalla indica que el justificant està obert però que l’accés per aplicar la validació continua pendent.

**Reproducció:** abans del canvi, la suite nova falla perquè no es crea el visor en aquest cas. Després passen 70 comprovacions sobre original i alternativa, incloent permisos parcials/absents, 403 en previsualització/descàrrega i revocació posterior.

## 3. Dos fitxers de runtime per aplicar aquesta correcció

Sobre una instal·lació que ja inclogui #1745, substituir les dues fonts del mateix commit:

| Repositori | Destí relatiu a l’arrel de la instal·lació INTRA |
|---|---|
| `intranet/app/IntranetDevAccess.php` | `app/IntranetDevAccess.php` |
| `intranet/public/js/validar-descomptes-taules.js` | `public/js/validar-descomptes-taules.js` |

`public/` continua essent el DocumentRoot. No instal·lar els tests, l’evidència o la documentació dins del DocumentRoot. No cal modificar CSS, base de dades, secrets, gates ni grants per aplicar aquesta correcció. Els permisos pendents d’un cas real continuen requerint el seu circuit autoritzat.

SHA-256 del PHP corregit: `98f23799ff63f399cfa7949d1f5fa4dd6beb30b8e7328b2910dca5f3ab6b23c2`.

SHA-256 del JS corregit: `f9365c821ebe602e8cbe0f2d0c3c85f7b45e10aade5ef4e581b4525210c834ca`; el shell n’ha de generar `?v=f9365c821ebe` en carregar de nou la pàgina.

## 4. Proves i límits

**8 suites / 1.207 comprovacions PASS**: CSP HTTP 68, lectura amb grants parcials 70, entrada pública 76, bootstrap real de pàgina 125, documental 136, dues vistes 461, refresc/recuperació 156 i taules 115. Sintaxi de dos PHP i dos JS: PASS.

Les proves HTTP usen el renderer real sobre un servidor PHP temporal de loopback. Les proves DOM usen les vistes PHP i el JS reals amb APIs i documents sintètics. Cap prova valida una matrícula real ni envia correu. [Ordres, hashes, observacions i resultats](../05-proves-i-evidencies/INTRA-DEV/descomptes-visor-csp-grants-2026-11-13.json).

**DOCUMENTAT / IMPLEMENTAT / PROVAT LOCALMENT:** aquesta correcció i evidència. **OBSERVAT AL HOSTING:** recursos públics anteriors i resposta de sessió requerida. **PHP AUTENTICAT / CAS REAL / DESPLEGAMENT D’AQUESTA CORRECCIÓ / SMTP REAL:** pendents de verificació; no deduïts dels recursos públics.

Per distingir una pantalla anterior, el HTML de #1745 ha de contenir «Vista original» i «Vista alternativa» i el JS ja no conté la frase genèrica «La validació d’aquesta inscripció encara no està disponible.». Si la pantalla autenticada no ho reflecteix, cal contrastar aquella resposta PHP i la URL efectiva abans d’atribuir-ho a memòria cau o a manca de publicació. L’estètica de la ruta original es conserva expressament; el disseny alternatiu és a la segona ruta.

