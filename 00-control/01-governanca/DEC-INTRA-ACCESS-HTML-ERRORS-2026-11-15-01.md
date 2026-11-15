# DEC-INTRA-ACCESS-HTML-ERRORS-2026-11-15-01 — Errors HTML al login i a Notificacions DEV

**Data:** 15/11/2026 (Europe/Madrid).
**Estat de decisió:** ACORDADA expressament per la responsable: «SEGUEIX SORTINT {"status":"DEV_ACCESS_CONFIGURATION_OR_CONNECTION_FAILED"} I AQUEST ERROR HAURIA D'ANAR TAMBÉ A LA PAGINA D'ERROR CREADA».
**Canals:** exclusivament INTRANET-DEV; cap canvi de PAY, WEB, SIF, PRE o PROD.

## Problema verificat al codi

El dispatcher `intranet/app/IntranetDevAccess.php` utilitza `fail()` per a la navegació de `/` i `/notificacions/`. El mètode retorna incondicionalment `application/json` amb `{"status":"DEV_ACCESS_CONFIGURATION_OR_CONNECTION_FAILED"}` en errors de configuració, inclòs quan la petició és una navegació HTML. La pàgina aprovada `IntranetErrorPage.php` ja existia però encara no era consumida per aquest dispatcher. El codi també oculta la causa interna de la major part d'excepcions darrere el mateix codi genèric: no és possible deduir el motiu real del 503 a Comvive només amb el JSON.

## Regla acordada

1. Les navegacions servides per `IntranetDevAccess::serve()` han d'utilitzar el component **existent** `IntranetErrorPage::render`, preservant codi HTTP, títol «Error {codi}», descripció neutra, tema de login INTRA DEV i retorn a `/`. L'apartat `/notificacions/` s'identifica com a «Notificacions».
2. No modificar les comprovacions d'host exacte, HTTPS, sessió/cookie/CSRF, credencials, menú ni `apartats`. Les denegacions d'accés continuen essent 401/403, no èxits 200.
3. `IntranetDevAccess::serveAvatar()` continua retornant JSON o imatge segons el seu contracte; els endpoints AJAX i altres serveis no s'adapten automàticament a HTML. No fer cap redirecció que amagui el codi HTTP.
4. Registrar al `error_log` del servidor, en capturar un error de navegació, **només** fase, causa normalitzada/allowlist, categoria d'excepció, nom base del fitxer i línia. Mai missatge lliure, consulta SQL, credencial, IP, query string, cookie, document privat ni sessió.
5. Si el component visual no està disponible en un desplegament parcial, enviar un HTML neutre de seguretat amb el codi d'error. No retornar JSON cru ni revelar detalls.
6. `IntranetErrorPage` admet els estats que ja generava el dispatcher (400, 401, 403, 404, 405, 413, 415, 426, 429 i 503); no transformar-los per defecte en 503 si ja són coneguts.

## Diagnòstic i límits

Aquesta correcció **resol el format de la resposta** i facilita descobrir el motiu del 503, però no certifica ni repara encara el problema concret del hosting. El codi de `main` admet `INTRA_NOTIFICACIONS_ENABLED=0|1`, sense tocar PAY. Cal reproduir l'error en DEV després del desplegament i revisar una línia `INTRA_DEV_ACCESS_FAILURE stage=... reason=... class=... source=... line=...` al log de PHP/Apache. Si hi ha `INTRA_RUNTIME_...`, investigar el fitxer privat d'INTRANET; si hi ha `DATABASE_QUERY_FAILED` o `PHP_RUNTIME_ERROR`, revisar l'etapa i el fitxer, sense convertir-ho en un canvi de rols.

## Proves i traçabilitat

- Fonts: `intranet/app/IntranetDevAccess.php`, `intranet/app/IntranetErrorPage.php`.
- Regressions: `intranet/tests/test-dev-access-error-routing.php` (HTML navegador 401/403/404/405/426/503, apartat Notificacions, JSON avatar, raons de log minimitzades); ampliació de `intranet/tests/test-intranet-error-page.php`.
- Decisió d'estil anterior preservada: [DEC-INTRA-ERROR-PAGE-2026-11-15-01](DEC-INTRA-ERROR-PAGE-2026-11-15-01.md). Aquesta decisió **amplia l'abast**, no el substitueix.
- Sense DDL, flags nous, enviaments, activació de notificacions ni modificacions de dades.
- **Estat de lliurament:** DOCUMENTAT; IMPLEMENTAT en branca; proves natives/HTTP i hosting pendents de verificació; sense FTP ni desplegament.

## Acceptació a INTRANET-DEV

Després de publicar el conjunt revisat, una navegació a `/` o `/notificacions/` amb una fallada controlada ha de retornar HTML «Error 503», no JSON. Els permisos insuficients han de donar «Error 403» i una sessió no autoritzada «Error 401». L'avatar i l'API AJAX segueixen el seu format propi. Confirmar el CSS real i l'entrada al log abans de diagnosticar la incidència original.
