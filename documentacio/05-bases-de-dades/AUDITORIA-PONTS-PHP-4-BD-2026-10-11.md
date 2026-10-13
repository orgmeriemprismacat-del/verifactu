# Auditoria de ponts PHP i dades — quatre BDs DEV (11/10/2026)

**Estat: AUDITAT ESTÀTICAMENT; integracions E2E i dades encara NO VERIFICADES.**
**Fonts:** dumps d'estructura de l'11/10/2026 (`sif_dev`, `intra_dev`, `web_dev`, `gestio_dev`) i rutes del repositori `main` consultades el mateix dia. Aquest informe no acredita el desplegament real, no inspecciona files de producció i no autoritza canvis a `main` o SQL de producció.

- [Mapa Mermaid de les quatre BDs](MAPA_RELACIONS_4_BD_DEV_2026-10-11.md)
- [Inventari de taules](historic/inventari_taules_4bd_dev.source597.txt)
- [Inventari de FKs i ponts lògics](historic/inventari_relacions_4bd_dev.source597.txt)
- [Consultes de diagnòstic READ-ONLY en DEV](diagnostics/2026_10_11_4bd_cross_db_preflight_readonly.sql)

## 1. Matriu d'evidències

| Circuit | Evidència DDL comprovada | Evidència PHP/servei revisada | Veredicte |
|---|---|---|---|
| SIF: incidència autoritativa | `sif_dev.errors_verifactu` + `sif_incident_action` | `sif/src/Repository/IncidentRepository.php`, `sif/public/api/incidents/manage.php`, `sif/src/Service/IncidentLifecycleService.php` | **IMPLEMENTAT al repositori**: obrir, llistar, veure, assignar, evidència, resoldre i reobrir; falta prova de desplegament E2E. |
| SIF: panell incidències | Mateix origen `errors_verifactu` | `sif/public/sif/incidencies/actions.php`: sessió de panell i comprovació CSRF | **IMPLEMENTAT al repositori**, prova d'entorn pendent. |
| INTRANET: safata | `intra_dev.notificacions` (únic `ORIGEN_SISTEMA,ID_EVENT_ORIGEN`); `notificacions_usuaris` (PK combinada i 2 FK) | La base nova `intranet/` consultada disposa de `SifInternalApiClient.php`, però no s'hi ha identificat escriptor/consumidor propi de `notificacions` entre els fitxers revisats | **BD CREADA / INTEGRACIÓ NO ACREDITADA**: no fer un segon CREATE. |
| SIF: missatgeria | `notification_outbox`, `notification_delivery_attempt` | `NotificationOutboxRepository.php`, `NotificationOutboxDeliveryService.php` | **SERVEI PARCIAL**: `SENDING` i `FAILED` exigeixen revisió, no auto-retry; l'enviament no marca llegida una notificació interna. |
| WEB → SIF: referència de factura | `web_dev.fact_rels.SIF_UUID_FACTURA`, `sif_dev.factura.UUID_FACTURA` | `HistoricalInvoiceMigrationRepository.php` insereix factures i `sif_dev.fact_rels`; `LegacySyncRepository.php` actualitza resums a `inscripcions` | **PONT LÒGIC, no FK transversal**. Falta demostrar que l'emissió ordinària omple `web_dev.fact_rels` idempotentment i amb l'estat correcte. |
| WEB: inscripcions agrupades | `web_dev.inscripcions.FACTURA_RELACIONADA` + `web_dev.fact_rels.FACTURA_RELACIONADA` | `LegacySyncRepository::syncInscripcioSummary` manté `FACTURA_RELACIONADA` i un text a `OBSERVACIONS` | **CARDINALITAT NO VERIFICADA**. Un grup pot contenir diverses inscripcions, i una referència pot tenir documents diferents. No crear `UNIQUE(FACTURA_RELACIONADA)` a cegues. |
| INTRANET: accions que arriben al SIF | `intra_dev.intra_sif_action_journal` amb `IDEMPOTENCY_KEY`, `REQUEST_UUID`, `SIF_OPERATION_UUID` | `intranet/SifInternalApiClient.php`; SIF `InternalApiAuthenticator` pel panell API | **CONTRACTE PARCIAL**: la presència del journal no acredita automàticament ús des de totes les pantalles. |
| Canvi de curs | `intra_dev.motiu_canvi.ID_INSC`, `SIF_UUID_EVENT`; `sif_dev.course_change_event` | El repositori té `intranet/CourseChangeReasonProjector.php` | **RELACIÓ LÒGICA**: validar que el `SIF_UUID_EVENT` correspon al tipus d'esdeveniment esperat i no s'escriu sense autorització. |
| Històric de factures | `gestio_dev.factures` i `sif_dev.factura`; `factura_log` absent dels quatre dumps | `HistoricalInvoiceMigrationService.php` i `HistoricalInvoiceMigrationRepository.php` creen importacions amb `ESTAT_FACTURA=HISTORICAL`, `ESTAT_AEAT=NO_VERIFACTU` i esdeveniments d'auditoria | **CODI DE MIGRACIÓ EXISTENT; EXECUCIÓ NO ACREDITADA**. No inferir que `gestio_dev.factures` ni `factura_log` estan importades. |

## 2. Contracte funcional de notificacions a preservar

**Font autoritativa:** el registre de l'incident SIF `errors_verifactu`. Un mateix UUID d'incidència pot visualitzar-se a la intranet i al panell SIF. La intranet en guarda una *projecció* i les preferències individuals dels usuaris.

### Flux correcte

1. SIF crea o modifica un incident i en conserva `UUID_INCIDENT`, estat i `CORRELATION_ID`.
2. Un projector/consumidor **autenticat** consulta els canvis o rep un missatge segur. No s'ha verificat aquest projector com a executable en la intranet nova.
3. Intranet fa `INSERT` idempotent o actualització controlada de `notificacions` identificant `ORIGEN_SISTEMA + ID_EVENT_ORIGEN` i mantenint `UUID_INCIDENCIA_SIF`.
4. Assigna destinataris segons rol i permisos a `notificacions_usuaris`; registra per separat `VISTA_AT`, `LLEGIDA_AT`, `DESCARTADA_AT`, `CONFIRMADA_AT`.
5. La lectura d'un usuari **no resol** automàticament la incidència SIF. Els canvis d'estat canònic són ordres autenticades al SIF.
6. Reintents i errors de projecció requereixen cua o traça operativa i reconciliació, no una duplicació de l'error fiscal.

**Punts de prova:** duplicats, simultaneïtat, firma/autenticació, revocació de rol, usuaris no autoritzats, XSS en `TITOL/MISSATGE`, validació de `URL_DESTI` (no URL externa arbitrària), sincronització resolució/reobertura, cap PII innecessària a la projecció. El `UNIQUE(ORIGEN_SISTEMA,ID_EVENT_ORIGEN)` ja cobreix part del dedupe de BD però no els conflictes de payload o polítiques de destinatari.

### Outbox de correu ≠ safata interna

`NotificationOutboxDeliveryService` reclama una fila `PENDING`; si troba `SENDING` retorna `AMBIGUOUS_IN_FLIGHT_REQUIRES_REVIEW` i si troba `FAILED`, `FAILED_REQUIRES_REVIEW`. Per tant, no descriure aquesta implementació com a retry automàtic complet. La traça d'email és diferent de l'estat `LLEGIDA_AT` de la intranet.

## 3. Contracte WEB ↔ SIF i històric

- **WEB:** `web_dev.fact_rels` és el pont simplificat amb `FACTURA_RELACIONADA`, `SIF_UUID_FACTURA`, `TIPUS_DOCUMENT`, `FORMA_PAGAMENT`, `SYNC_STATE` i `IDEMPOTENCY_KEY`. No té `SOURCE_ID`; una factura pot vincular múltiples inscripcions a través del grup.
- **SIF:** `sif_dev.fact_rels` és la traça d'orígens amb `UUID_FACTURA`, `SOURCE_TYPE`, `SOURCE_ID`, `RELATION_TYPE`, `ID_FACTURA_LINIA`, `FACTURA_RELACIONADA`, `IDPAG` i `DS_ORDER`. És una altra responsabilitat: no sincronitzar estructures per `INSERT SELECT *`.
- **GESTIÓ:** `gestio_dev.factures` és històric i no té FK a `web_dev.fact_rels` ni a `sif_dev.factura` als dumps. El camp `factura_relacionada` només és candidat a mapping després d'una reconciliació semàntica (sèrie, any, número, persona jurídica i imports).
- **Retencions fiscals:** `HistoricalInvoiceMigrationService` deixa constància de `NO_VERIFACTU` i de l'acció auditada; una importació d'una factura antiga **no ha de fabricar una tramesa AEAT retroactiva**.
- **`factura_log`:** no hi ha DDL ni dades d'aquesta taula en els quatre fitxers. Resta decidir si existia en una BD anterior, si s'han de custodiar les seves files, mapar-les a `sif_audit_event`/`operational_event`, o deixar-les arxivades. Cap de les decisions queda tancada només perquè el SIF nou ja tingui logs.

## 4. Execució i classificació de les comprovacions

La consulta [`2026_10_11_4bd_cross_db_preflight_readonly.sql`](diagnostics/2026_10_11_4bd_cross_db_preflight_readonly.sql) revisa: UUID web que no apareixen al SIF; fonts `INSCRIPCIO` orfes; avisos amb referència SIF sense incident; avisos sense destinatari; motius de canvi sense inscripció; grups de factura sense pont; factures històriques de gestió sense referència WEB; factures històriques no VERI*FACTU; distribució d'estats d'outbox i incidències.

**Les comprovacions no s'han executat sobre dades.** Els quatre dumps només contenen estructura. Cada comptatge requereix revisió de negoci: una fila històrica no migrada o una factura abans de cobrar pot ser vàlida encara que un pont no estigui complet. Verificar `EXPLAIN`, accés a totes les BD i temps d'execució sobre DEV abans de llançar les JOINs.

## 5. Decisions de treball, sense mutar la BD encara

1. **NOTIFICACIONS:** mantenir l'esquema físic, implementar/verificar projector de SIF a INTRANET, lector amb filtres per rol i prova d'extrem a extrem; panell SIF continua llegint la font canònica.
2. **FACTURES:** validar que totes les vies (manual INTRANET, CURS, PACK, GRUP, REGAL, USOC, rectificativa) deixen un pont `web_dev.fact_rels` correcte quan correspon, sense suposar 1 factura = 1 inscripció. Incloure cas de factura agrupada i diverses rectificatives.
3. **HISTÒRIC:** fer inventari de `factura_log` i `session_log` d'antics backups/BD, diferenciar factures emeses històriques de les noves, conservar hash/traça i prohibir reemissió com a nova factura.
4. **VALIDACIÓ:** després d'executar el diagnòstic, etiquetar cada pont `VERIFICAT_DEV`, `ORFE_REAL`, `HISTÒRIC_ACCEPTAT`, `PENDENT_MIGRACIÓ` o `SENSE_DADES`. No marcar-lo completat per l'existència de la taula.

**No s'ha provat MySQL ni SMTP, ni s'ha modificat cap BD en aquesta auditoria.** L'únic canvi és documentació i SQL de lectura preparatori a la branca de revisió.
