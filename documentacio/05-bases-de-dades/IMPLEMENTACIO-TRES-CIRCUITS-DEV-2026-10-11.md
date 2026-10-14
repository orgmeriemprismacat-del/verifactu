> **CONTROL DE VIGÈNCIA — 14/10/2026:** [CORR-DADES-WEB-SIF-2026-10-14-01](ESTAT-MIGRACIO-HISTORICA-I-SYNC-WEB-SIF-2026-10-14.md). Les expressions «principalment DDL», «els quatre exports no contenen...» i els pendents de càrrega del cos descriuen els dumps disponibles l'**11/10/2026**. **SUPERADA PER aquesta correcció la seva extrapolació al dump del 13/10/2026, que ja està poblat segons Meriem.** La càrrega històrica no torna a ser un pendent inicial; la validació dels seus vincles és separada i no autoritza `VERIFIED` massiu.
>
> **Circuit 2, operacions noves:** el writer té un front propi a la **PR #838**, oberta/draft i no fusionada al tall consultat. `RECTIFICATION` és el valor del planificador antic conservat aquí, no el tipus canònic WEB (`RECTIFICATIVA`) ni una dada històrica demostrada. Aquesta nota no duplica ni certifica el writer. No es tanquen els circuits 1 i 3, no es declara recuperat `factura_log` ni s'anul·la la continuació de notificacions del 13/10. El cos següent es conserva íntegre com a antecedent, incloses les seves proves i limitacions datades.

# Implementació dels tres circuits de conciliació — 11/10/2026

**Branca:** `docs/sql-bootstrap-sif-dev-2026-10-11` / PR #597 (esborrany).  
**Fonts:** dumps de quatre esquemes DEV i fitxers PHP de `main` consultats avui. Les BDs lliurades són principalment DDL; els resultats d'integritat sobre registres reals, els rols i les credencials no es poden validar només amb aquests fitxers.

## Estat executiu real, sense donar per aprovat un E2E que no s'ha fet

| Circuit | Completat en codi | Encara pendent abans de DEV verificat / producció |
|---|---|---|
| 1. Notificacions | Endpoint HMAC paginat, projector transaccional i idempotent, assignació per rol actual, consulta i marca de lectura, worker CLI fail-closed, prova unitària sense BD, SQL de postflight | Connectar configuració en DEV, executar MySQL real, establir tasca de sincronització, integrar la vista amb l'autenticació de la intranet i provar casos E2E/roles/CSRF; cap script HTTP obert |
| 2. Factures | `WebInvoiceRelationProjectionPlan`: preview determinista de ponts grup + UUID, suporta N inscripcions, separa F i R, bloqueja factura històrica sense aprovació; unit test de política; SQL de conciliació | Validar les dades origen i mapping real de cada canal, implementar writer WEB autoritzat/atòmic després de la conciliació, idempotència concurrència, comparar `gestio_dev.factures` amb factura històrica; manca evidència SQL |
| 3. `factura_log` | Decisió provisional de custòdia, matriu de destins i cerca `information_schema` per localitzar esquema fora dels quatre dumps | Cal export real de `factura_log`/backups i mapping columna a columna. Sense això **no es pot migrar amb integritat**, ni demostrar inexistència històrica. No s'han creat files falses |

## Circuit 1 — SIF → INTRANET

### Codi incorporat

- `sif/src/Service/IncidentLifecycleService.php`: `notificationProjectionPage` paginat per `ID`; retorna camps **minimitzats**, no `DETAILS`, `RESOLUTION_NOTES`, dades fiscals personals ni `RESOURCE_ID`; filtra per rols de lectura SIF preexistents.
- `sif/public/api/incidents/manage.php`: acció `notification_projection_page` protegida amb el mecanisme de signatura HMAC i control de rols ja existent.
- `intranet/SifInternalApiClient.php`: `incidentNotificationProjectionPage` per HTTPS signat; exigeix URL configurada i `/api/incidents/manage.php` com a ruta signada.
- `intranet/SifIncidentNotificationProjection.php`: transacció per pàgina, `INSERT ... ON DUPLICATE KEY UPDATE` de `notificacions`, `INSERT IGNORE` a `notificacions_usuaris` pels membres actuals de la llista de rols autoritzats, lectura i marca com a llegida que revaliden els rols en cada consulta. El contingut és neutralitzat i no es projecta detall sensible.
- `intranet/scripts/sync-sif-incidents.php`: procés **només CLI**, sense endpoint públic; recorregut complet per pàgines a cada execució per recollir canvis d'estat fins i tot si un worker fiscal actualitza una incidència sense afegir acció; bloqueig MySQL `GET_LOCK` per evitar dos runners simultanis i preflight d'orígens antics.
- `intranet/tests/test-sif-incident-notification-projection.php`: proves de normalització, privacitat, tipus, estats i clau d'origen.
- `intranet/database/diagnostics/2026_10_11_sif_notification_projection_postflight_readonly.sql`: recompte de destinataris, orfes i estat de lectura amb dades agregades.

**Clau de deduplicació canònica:** `ORIGEN_SISTEMA='SIF'`, `ID_EVENT_ORIGEN='INCIDENT:' + errors_verifactu.ID` (ID numèric de la font). Així no perdem incidents històrics sense `UUID_INCIDENT`. `UUID_INCIDENCIA_SIF` s'omple quan està disponible, però no és obligatori a la projecció. Cal revisar qualsevol projecció prèvia que hagi usat UUID com a clau d'origen, per no crear-ne una segona.

**Propietat d'estats:** la safata pot marcar llegida una notificació; això no modifica `errors_verifactu.ESTAT`. Per resoldre o reobrir incidències cal l'API del SIF amb rol de gestió.

### Configuració necessària al runtime autoritzat (no al repositori)

No compartir cap secret dins de GitHub ni logs. El codi fa servir les variables d'entorn:

| Variable | Ús |
|---|---|
| `SIF_INTERNAL_API_URL`, `SIF_INTERNAL_API_KEY_ID`, `SIF_INTERNAL_API_SECRET` | Configuració obligatòria del client HMAC reutilitzat |
| `SIF_INCIDENT_API_URL` | URL HTTPS completa a `/api/incidents/manage.php`, al servei PAY/SIF correcte |
| `SIF_INTERNAL_INCIDENT_SIGNED_PATH` | Ha de ser `/api/incidents/manage.php` |
| `SIF_NOTIFICATION_SYNC_ACTOR_ID` | Identitat tècnica del job, no un usuari introduït per un navegador |
| `SIF_NOTIFICATION_SYNC_ACTOR_ROLES` | Rols admesos a la lectura d'incidències a la configuració `incidents.read_roles` del SIF |
| `INTRA_NOTIFICATION_DB_DSN`, `INTRA_NOTIFICATION_DB_USER`, `INTRA_NOTIFICATION_DB_PASSWORD` | Connexió MySQL limitada a la BD intranet de l'entorn corresponent |
| `INTRA_NOTIFICATION_RECIPIENT_ROLE_IDS` | Llista explícita d'identificadors de `intra_dev.rols.ID` autoritzats a veure les incidències |

Cal activar l'execució del runner només des d'un mecanisme privat/autoritzat. **No afegir-ne una URL de manteniment oberta per poder-la executar via FTP** sense autenticació i protecció antireplay. El repositori no documenta un cron o llançador administratiu certificat actualment.

### Proves a executar quan el codi estigui disponible a l'entorn

```bash
php -l sif/src/Service/IncidentLifecycleService.php
php -l sif/public/api/incidents/manage.php
php -l intranet/SifInternalApiClient.php
php -l intranet/SifIncidentNotificationProjection.php
php -l intranet/scripts/sync-sif-incidents.php
php intranet/tests/test-sif-incident-notification-projection.php
php intranet/scripts/sync-sif-incidents.php
```

Després, des de phpMyAdmin amb un compte només lectura, executar `intranet/database/diagnostics/2026_10_11_sif_notification_projection_postflight_readonly.sql`. Validar un incident nou, modificació d'estat, repetició de job, usuaris amb dos rols, revocació de rol, incident sense UUID, marca llegida, absència de duplicats i no exposició de dades.

**No s'han executat aquí aquests passos en MySQL/SMTP ni la prova HTTP signada a l'entorn real.**

## Circuit 2 — WEB ↔ SIF ↔ GESTIO

### Política implementada per al preview

`sif/src/Service/WebInvoiceRelationProjectionPlan.php` construeix un pla únic per cada parella **(`FACTURA_RELACIONADA`, `SIF_UUID_FACTURA`)**, sense multiplicar files WEB quan hi ha N inscripcions sota el mateix grup. La llista de `INSCRIPCIONS_SIF` es conserva com a evidència per comprovar a `web_dev.inscripcions`; no s'emmagatzema en un nou `SOURCE_ID` WEB.

- `TIPUS_FACTURA` **F1/F2** → `TIPUS_DOCUMENT=INVOICE`. El projecte exclou F3.
- `TIPUS_FACTURA` **R1/R3/R4** → `TIPUS_DOCUMENT=RECTIFICATION`. El projecte exclou R2/R5 i **no dedueix devolució de diners** del tipus de factura.
- `HISTORICAL` / `NO_VERIFACTU` → revisió abans de projectar, mai alta fiscal automàtica.
- `SOURCE_TYPE` diferent d'INSCRIPCIO, o grup absent → `unmapped_relations`, no inventar origen d'inscripció per REGAL, PACK, USOC o manual.
- `ready_to_write=false` fins a comprovar físicament la correspondència i el cicle SIF. És un **planificador de validació**, no encara una sincronització WEB desplegada.

La prova `sif/tests/Unit/WebInvoiceRelationProjectionPlanTest.php` cobreix agrupació, R4, històric, origen no mapable, UUID aliè i grup contradictori.

### Evidència pendent per a l'escriptor definitiu WEB

Abans d'emetre una mutació a `web_dev.fact_rels`, el writer haurà d'exigir: factura SIF confirmada, correspondència de cada `SOURCE_ID` amb `web_dev.inscripcions.ID`, mateix `FACTURA_RELACIONADA`, absència de parella ja existent amb contingut contradictori, identitat de factura/rectificativa i clau idempotent calculada de grup + UUID. Per concurrència, usar UNIQUE compatible només després de provar que no hi ha duplicats o bloqueig transaccional equivalent. No imposar `UNIQUE(FACTURA_RELACIONADA)` i no afegir `SOURCE_ID` a WEB sense nova decisió.

Diagnòstic read-only: [factures agrupades, enllaços, orfes i GESTIO](diagnostics/2026_10_11_factures_multinscripcions_factura_log_readonly.sql). Les xifres encara NO s'han observat, perquè els quatre exports no contenen el conjunt necessari de dades de negoci.

## Circuit 3 — custòdia i decisió de `factura_log`

Vegeu [DECISIO-FACTURA-LOG-LEGACY-I-TRACABILITAT-2026-10-11.md](DECISIO-FACTURA-LOG-LEGACY-I-TRACABILITAT-2026-10-11.md). **No tenim l'esquema o registres antics**, de manera que no podem construir una migració fila a fila, ni assegurar que tots els esdeveniments estiguin coberts, ni justificar un `DROP`. Les taules SIF noves aporten mecanismes d'auditoria però no acrediten equivalència semàntica dels logs antics.

## Gates abans de tancar el paquet

- [ ] Validació sintàctica PHP/SQL i unit tests sense GitHub Actions, amb evidència guardada.
- [ ] Execució MySQL DEV de les consultes agregades i classificació d'anomalies.
- [ ] Execució HMAC E2E del job de notificacions amb rol mínim, i lectura intranet autentificada amb revocació.
- [ ] Escriptor WEB de ponts només després de reconciliació real i comprovacions de concurrència/multi-inscripció.
- [ ] Export original de `factura_log`, mapping o decisió documentada de custòdia/absència.
- [ ] PRE i validació fiscal/funcional abans d'obrir canvis a producció.

**No-GO producció** mentre faltin aquests punts. Aquestes modificacions són preparació real en una PR en revisió, no desplegament declarat.

## Evidència local d'execució, sense accés MySQL (11/10/2026)

**PASS verificat i reproduïble:** el PHP 8.4 ha validat amb `php -l` els fitxers versionats `intranet/SifIncidentNotificationProjection.php` i `sif/src/Service/WebInvoiceRelationProjectionPlan.php`; els seus tests unitaris de normalització/privacitat i factures multi-inscripció/rectificatives han passat. S'ha contrastat que el SHA Git dels dos fitxers provats coincideix amb el de la branca PR.

**PASS estructural dels dumps aportats:** 187 taules (SIF 90, INTRA 17, WEB 67, GESTIÓ 13), 141 FK declarades, sense cap camp crític absent en els circuits proposats. **No implica prova de dades de negoci.**

**PASS conciliador offline:** quatre tests Python amb CSV sintètics; al GitHub es troba el programa exactament provat (`reconcile_4bd.py`), el test, quatre SQL de només lectura per servidor i els hashes del DDL, a [`diagnostics/exports_4bd_2026_10_11/`](diagnostics/exports_4bd_2026_10_11/README.md). Aquesta és la ruta recomanada quan cada BD viu en un servidor diferent. Els SQL antics amb `JOIN` inter-BD només són aplicables si les BDs estan al mateix servidor i el compte disposa de permisos sobre totes elles.

**PENDENT:** no hi ha credencials d'accés a les files MySQL de DEV, ni les vuit exportacions CSV de les dades reals, ni esquema/arxiu de `factura_log`. Per tant, ni l'assignació real dels usuaris, ni la integritat de cada factura històrica, ni els reintents/evolucions del SIF estan verificats funcionalment. No tancar el punt com a E2E PASS ni fusionar com a desplegament de producció.

## Continuació 13/10/2026

Foto històrica de #597: notification_projection_page i el seu runner alternatiu no són el feed candidat vigent. Es conserva la classe per comparació i el runner retorna exit 2 abans de dependències/connexions. sync_page de #817 és la candidata desactivada que es preserva; mapping de claus, incidents sense UUID, diagnòstics i offline pendent a #819. Cap DDL/SMTP/sync executat.