# DEC-UC019-SECRETARIA-DEV-2026-10-16-01 · Circuit canònic segur de secretaria

**Data:** 16/10/2026  
**Origen:** petició expressa de completar el recorregut de secretaria UC-019 en aquesta conversa.  
**Estat:** IMPLEMENTACIÓ TÈCNICA EN BRANCA, **PENDENT VALIDACIÓ DE CUTOVER** i permisos/infraestructura. No hi ha autorització de desplegament ni de retirar restriccions a PRE/PROD.

## Regles preservades de negoci

- USOC comunica i acredita l'afiliació. Secretaria pot aprovar/denegar l'afiliació **després de comprovar-ne la confirmació**, en ambdós models comercials.
- `AFFILIATE_DISCOUNT`: alumne paga la tarifa reduïda sencera. **Cap deute USOC**.
- `ENTITY_FINANCING`: curs presentat per a USOC, tarifa contractual i descompte independents, 10 € alumne + resta entitat segons cotització congelada; la validació no autoritza per si sola el cobrament.
- El sentit de la resolució només canvia `WEB.inscripcions.VALID_DESC: 0 → 1/2`, no reclassifica `TIPUS_DESC` ni altera el preu, el pagador, quotes congelades, factures o inscripcions. **No aplica fallback d'Alumne PrisMa sense el front funcional corresponent.**
- Aquest lot no envia correus ni enllaços de pagament. El client mostra expressament l'estat de notificació pendent. **No equival al recorregut complet de notificacions/alta**.

## Disseny proposat (no autoritza producció)

1. Pantalla canònica `intranet/alumnes-validar-descomptes.php` que reautentica sessió contra WEB/INTRANET mitjançant `inc/comprovarSessio.php`, exigeix rols `SIF_USOC_MANAGE_ROLES`, genera CSRF i mostra només una inscripció USOC buscada per ID.
2. AJAX mateix origen `intranet/ajax/alumnes/sendMsgValidatCurosDescomptes.php`: només accions `preview/decide`, rol, sessió, CSRF i identificadors estrictes; no fa `unserialize` general de l'antiga classe `Intranet` (buit al `main` revisat).
3. `SifInternalUsocClient`: HMAC amb actor i rols de sessió, sense acceptar identitat del navegador. SIF `/api/usoc/manage.php` comprova els rols habituals, `SIF_ENV=development`, bandera explícita `SIF_UC019_SECRETARIA_DEV_ENABLED=1` i aparellament físic `sif_dev/web_dev`. **Flag absent/0, TEST sense WEB propi, PRE i PROD → HTTP 503**.
4. El servei SIF utilitza `SIF_LEGACY_DB` exclusivament per llegir i requereix una **connexió WEB DEV dedicada d'escriptura** (`SIF_UC019_WEB_WRITE_DSN/USER/PASSWORD`) amb permisos `SELECT` de camps específics i `UPDATE(VALID_DESC)` només sobre `inscripcions`. Sense aquesta credencial, falla tancat. Crea journal `REQUESTED` lligat a requestId/actor/inscripció/sentit, verifica InnoDB abans de tocar WEB, després escriu una única transició WEB amb `FOR UPDATE` i `UPDATE ... WHERE VALID_DESC=0`; tot seguit passa a `COMMITTED` al SIF. Un error després del commit WEB es recupera reintentant **el mateix requestId**, sense una segona mutació ni reenviament SMTP.
5. El navegador conserva el requestId per actor+inscripció en sessionStorage, sense nova decisió si hi ha una petició incerta. JS dedicat a UC019 i no depenent de `mostrarMain.php` (que ara només serveix UC001). Altres descomptes i UC111 no s'activen.

## Alternatives descartades i qüestions encara obertes

- Retirar el 503 antic mantenint el cos legacy o reutilitzar `Intranet::sendMsgValidatCurosDescomptes` és insegur i no és possible perquè la classe canònica és buida.
- Fer `UPDATE` WEB des de l'AJAX sense journal SIF o deixar el frontend generar import financer també és insegur.
- **Pendents de validació:** permisos d'escriptura de la credencial WEB del PAY-DEV, esquema de serialització SIF, migracions ja preparades, dades de prova amb models USOC classificats, pantalla/menu real en hosting, estratègia de correus/enllaços postdecisió i gestió de denegació/fallback per altres UC. Cap activació automàtica.
- La revalidació de l'afiliació per secretaria **no és una nova aprovació individual de finançament**. Manté les decisions DEC-USOC-JASOM-SALDOS i DEC-USOC-TARIFA-DESCOMPTES, sense alterar la forma fiscal (PENDENT VALIDACIÓ FISCAL quan pertoqui).
- #906 conserva l'experiència de reintents de la pantalla antiga; el JS nou adopta el criteri amb idempotència i persistència de pàgina per aquest tall, sense editar el fitxer de #906. #907 conserva el lector WEB de la ruta legacy, mentre que el tall nou consulta WEB directament a SIF amb identitat autenticada; decidir administrativament el tancament de #907 quan hi hagi proves.
- SMTP/outbox de notificació postdecisió no s'implementa en aquesta PR. Mai declarar COMUNICACIÓ ENVIADA pel sol fet de COMMITTED.

## Traçabilitat de lliurament

**DOCUMENTAT:** fitxa i decisió a PR nova. **IMPLEMENTAT:** prototip segur en branca, no en `main`. **PROVAT:** tests purs/estructurals quan estiguin executats. **VERIFICAT E2E:** no. **DESPLEGAT:** no. Gate de GO: codi revisat + MySQL WEB/SIF DEV + HMAC/rol/CSRF + dues sessions + reintents + missatges/enllaç correctes + validació fiscal/documental quan pertoqui.
