# Reconciliació de notificacions SIF → INTRANET: PR #594 / #597

Estat: **AUDITORIA; NO-GO d'integració funcional i de desplegament** (11/10/2026).

## Fonts revisades

- PR #594: `sif/public/api/incidents/manage.php`, `sif/src/Service/IncidentLifecycleService.php`, `sif/src/Repository/IncidentRepository.php`, `intranet/SifIncidentNotificationBridge.php`.
- PR #597: els mateixos dos fitxers SIF compartits i `intranet/SifIncidentNotificationProjection.php`.
- `main`: les versions dels dos fitxers SIF compartits.

## Col·lisions reals

1. #594 afegeix l'acció HMAC `sync_page`, el mètode `IncidentLifecycleService::syncPage` i la consulta paginada del repositori. L'API valida `after_id` i `limit` i limita el lot a 100.
2. #597 afegeix `notification_projection_page` i `IncidentLifecycleService::notificationProjectionPage`, una implementació de SELECT directe paginat sobre `errors_verifactu`. El mètode accepta fins a 200; el transport invoca per defecte 100.
3. #594 projecta a INTRANET amb `mysqli` i `NotificacionsService`; #597 escriu i consulta la safata amb `PDO`. Les dues vies no s'han demostrat compatibles ni amb l'esquema físic ni entre elles.
4. Cal preservar el control HMAC i el rol de lectura SIF, així com revalidar rols actuals dels destinataris en cada lectura i acció.

## Criteri de consolidació proposat (pendent de proves)

- Escollir **un** endpoint canònic per a paginació d'incidències, amb límit <=100, cursor verificat, entorn d'origen fix i resposta minimitzada; no mantenir dos feeds actius sense necessitat acreditada.
- Reutilitzar el contracte de #594 com a base candidata perquè inclou pont, runner i controls de sessió, però **no activar** fins comprovar compatibilitat real del repositori, roles, esquemes i consumidors.
- Traspassar selectivament tests de privacitat/normalització de #597. No portar el projector PDO si això crea un segon escriptor paral·lel a `notificacions`.
- Dedupe estable per `ORIGEN_SISTEMA` + `ID_EVENT_ORIGEN`, política documentada per UUID d'incidències legacy, i reescaneig d'incidències antigues per capturar resolucions.
- Cal verificar de manera explícita el cas de canvis de status dins del mateix segon, concurrència i idempotència entre reintents.

## Gates abans del merge funcional

- Verificar DDL real de `intra_dev.notificacions`, `notificacions_usuaris`, `intra_user_role`, `rols` i les columnes d'`errors_verifactu`.
- Executar tests unitaris, integració HMAC, MySQL DEV, paginació >100, l'última pàgina, cursors manipulats, error/timeout, UUID nul i versions repetides.
- Verificar que un rol revocat no pot llegir, marcar com llegit ni sincronitzar, i que un usuari no destinatari no veu informació.
- Confirmar que cap dels dos endpoints o runners introdueix doble escriptura i que tots els flags de desplegament es mantenen OFF.

Aquest document **no és una implementació del merge de codi**, ni declara PASS E2E. No modificar dades fiscals o d'alumnes ni habilitar sincronitzacions sobre el servidor només amb aquesta auditoria.
