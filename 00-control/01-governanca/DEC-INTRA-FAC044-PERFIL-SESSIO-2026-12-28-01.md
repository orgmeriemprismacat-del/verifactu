# DEC-INTRA-FAC044-PERFIL-SESSIO-2026-12-28-01 — Perfil autenticat de l'operador i pins UC080

**28/12/2026 · ACORDADA:** Meriem demana «CORREGEIX» després del retest autenticat de DEV de FAC044 i AL-012. Abast: reparar el perfil de sessió i identificar la dependència PDF, mantenir el mode transitori, cap flag activat, cap simulació ni moviments al hosting.

## Evidència i causa

- Després de penjar #2689, la factura A2026/2947 s'obre al modal contextual (F1, total 180 EUR); desapareix el 409 anterior. El canal PDF indica `READ_GATE`; no s'ha verificat el PDF físic ni els secrets de DEV.
- La preparació nativa de baixa de la matrícula DEV 125458, pagada 180 EUR, arriba al missatge «El nom de l’operador no està informat al perfil de la intranet». El perfil visible d'INTRA sí mostra nom, cognoms, departament i rols. No hi ha cap preparació desada anterior ni s'ha confirmat una baixa, reserva, rectificativa o retorn.
- El login `IntranetDevAccess.php` desa intencionadament un Usuari mínim amb identificador i credencial. La pàgina de perfil llegeix NOM, COGNOMS i DEPARTAMENT des d'INTRA separadament. El bootstrap comú només refrescava rols i menú; la signatura privada de la baixa rebia tres camps null.

## Implementació

- `intranet/app/inc/comprovarSessio.php`: recuperar els tres camps del mateix SELECT parametritzat i unívoc d'INTRA que acredita la credencial i els rols. Després de les comprovacions actuals (inclosa integritat de credencial), substituir el perfil al mateix Usuari i serialitzar-lo. Serveix per sessions existents i noves. No canviar el login, allowlist, identitat, credencial, caducitat, ACL, CSRF, HMAC, rols o permisos.
- `intranet/app/Usuari.php`: `replaceProfile` substitueix, no acumula; valors absents o buits es converteixen en null. No omplir-los amb el login ni amb dades del navegador. La baixa segueix denegant una signatura sense nom/cognom real; no cal un departament fictici. Complementa DEC-FAC044-BAIXA-OPERADOR-FACTURA-CONTEXTUAL-2026-12-28-09 i DEC-INTRA-COMMON-BROWSER-AUTH-2026-12-25-01. Sense nova regla fiscal ni efecte econòmic.
- UC080: `Uc001ReadChannelGate` i el proxy existent intactes. En mode transitori, el pin del bootstrap ha de correspondre als bytes revisats exactes del release. La diagnosi READ_GATE després d'haver habilitat prèviament el canal indica revisar pins/entorn, no és prova d'un document absent. No eliminar la validació, aprovar altres versions, activar flags ni concedir permisos.

## Proves i evidència

PHP WASM 8.5.13, lint 3/3 PASS. `intranet/tests/intra-session-profile-no-db.php`: 22 comprovacions PASS amb Usuari i Text canònics, serialització segura, signatura de baixa real del servei, refresc/neteja de camps, actor/credencial/rols intactes i ordre de bootstrap. No és una prova HTTP/MySQL. `intranet/tests/cancellation-command.php`: PASS complet; `intranet/tests/fac044-case-invoice-contract.php`: 16 assertions PASS. Repetides sobre el main que inclou #2697 i #2698. Aquesta darrera corregeix la lectura individual amb fallback INTRA acreditat; la sessió comuna ara arriba populada, i el consumidor individual real reutilitza el perfil sense una segona consulta. No es modifica el fallback de #2698. No s'han usat dades fictícies al hosting ni creat expedients operatius en aquest lot.

## Desplegament DEV

Penjar junts del mateix main a INTRANET DEV `app/Usuari.php` i `app/inc/comprovarSessio.php` (classe primer), sobre l'arbre privat existent. No PAY/WEB, SQL, cron o secrets nous. El perfil s'actualitza al revalidar sessió. Verificar de nou Inici, baixa 125458 amb revisió econòmica pendent i FAC044; no saltar gates ni executar cap moviment.

Per al canal PDF **ja habilitat** a INTRA DEV, comprovar els blobs Git dels fitxers desplegats i requalificar explícitament els pins de release a `htdocs/private/config/runtime-secrets.ini` (o ruta efectiva), sense duplicar claus:

```ini
SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB="5852b3560787d877a6c6a3373c72fe26097bf46d"
SIF_UC001_APPROVED_SIF_READ_CONTEXT_BLOB="14e20c6ea27cf042eda2a7e7bf955d6a1b54e99d"
```

El segon és de `app/SifInvoiceReadContext.php`, no modificat en aquest lot; si el fitxer desplegat divergeix, comparar amb el main i penjar la versió revisada abans de requalificar. No són flags; els valors no activen UC007/UC080. No copiar a PRE/PROD. El canal segueix exigit: ACL, URL exacta/HMAC de DEV i PDF custodiat READY/ARCHIVED. Si encara retorna READ_GATE, comprovar bytes i entorn; si TARGET_CONFIG, revisar transport; si NO_RECORD/NOT_READY, revisar document existent. Vegeu [guia PDF](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-CONSULTA-FACTURES-PDF-2026-12-28.md).

**DOCUMENTAT/IMPLEMENTAT:** aquest lot. **PROVAT:** proves locals indicades. **VERIFICAT:** retest anterior en DEV, causa de codi i regressions; canvi nou i PDF físic encara NV. **DESPLEGAT:** no. Els 15 expedients i recorreguts econòmics reals segueixen pendents de verificació.