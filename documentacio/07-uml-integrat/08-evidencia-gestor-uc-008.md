# UC-008 · Evidència E2E del flux gestor

**Objectiu:** acreditar en preproducció que un usuari amb rol gestor real pot completar el lifecycle del panell SIF sense convertir el verificador en un script mutador.

## 1. Principi

El verificador `sif/scripts/verify-incident-manager-evidence.php` és **CLI-only i read-only**. No crea, assigna, resol, reobre ni elimina incidències.

La mutació que es vol acreditar s'ha d'haver fet **des del panell SIF** amb un usuari gestor real sobre una incidència sintètica dedicada a aquesta prova.

## 2. Preparació segura de la incidència de prova

La incidència utilitzada com a evidència ha de tenir:

- `TIPUS_INCIDENCIA = UC008_E2E_MANAGER`;
- `SOURCE_TYPE = UC008_E2E`;
- severitat `LOW`;
- cap factura, pagament o registre fiscal real com a objectiu de reparació;
- una correlació estable dedicada a la prova.

Per preparar-la de forma idempotent:

```bash
export SIF_ENV=preproduction
export SIF_E2E_INCIDENT_MANAGER_ROLE="<ROL_GESTOR_REAL>"
export SIF_UC008_MANAGER_E2E_PREPARE=YES

php sif/scripts/prepare-incident-manager-e2e.php 2026-10-02-A \
  | tee uc-008-manager-e2e-prepare.json
```

El valor `2026-10-02-A` és només un exemple de `run_id`; cal usar un identificador propi de l'execució. Repetir el mateix `run_id` reutilitza la mateixa incidència en lloc de crear-ne una de nova.

El preparador:

- només admet `test` o `preproduction`;
- falla si no hi ha confirmació explícita `SIF_UC008_MANAGER_E2E_PREPARE=YES`;
- exigeix que el rol indicat sigui dins `SIF_INCIDENT_MANAGE_ROLES`;
- crea/reutilitza únicament una incidència sintètica `UC008_E2E_MANAGER / UC008_E2E`;
- no emet factures, no registra pagaments i no processa cua fiscal;
- deixa la incidència en `OPEN` perquè el gestor real faci la prova des del panell.

No s'ha d'utilitzar una incidència productiva o funcional real per satisfer aquest control.

## 3. Flux que ha de fer el gestor al panell

Amb un usuari inclòs als `SIF_INCIDENT_MANAGE_ROLES` reals de preproducció:

1. anotar l'`incident_id` retornat pel preparador;
2. obrir el panell des de **intranet-pre** mitjançant el handoff;
3. confirmar visualment que el destí és **pay-pre.prisma.cat** i mai `pay.prisma.cat`;
4. obrir la incidència sintètica;
5. comprovar que els deep-links disponibles apunten a **intranet-pre.prisma.cat**;
6. fer **Assignar / triage**;
7. afegir una **evidència** identificable de prova;
8. executar **RESOLVED** amb criteri de tancament, notes i evidència;
9. comprovar visualment que el timeline mostra les tres accions i que l'estat final és `RESOLVED`.

## 4. Verificació read-only posterior

Des del servidor SIF de preproducció:

```bash
export SIF_ENV=preproduction

php sif/scripts/verify-incident-manager-evidence.php <INCIDENT_ID> \
  | tee uc-008-manager-e2e-evidence.json
```

El JSON només és vàlid si retorna `ok=true`.

El verificador comprova:

- entorn `test` o `preproduction` i mai producció;
- rols de gestió configurats;
- incidència existent;
- marcador sintètic `UC008_E2E_MANAGER / UC008_E2E`;
- estat final `RESOLVED`;
- responsable assignat;
- `RESOLVED_AT`, notes i criteri de tancament presents;
- accions `ASSIGN`, `ADD_EVIDENCE` i `RESOLVE`;
- actor present a cadascuna;
- `ACTOR_ROLE` pertany als rols gestors configurats;
- correlació de cada acció igual a la de la incidència;
- evidència JSON present a `ADD_EVIDENCE` i `RESOLVE`;
- consulta exclusivament read-only;
- `ASSIGN → ADD_EVIDENCE → RESOLVE` en aquest ordre dins del mateix cicle lifecycle;
- les tres accions executades pel mateix `ACTOR_ID` gestor;
- el `RESOLVE` acreditat és l'última acció del journal.

## 5. Gate final

El tancament UC-008 necessita ara **tres** evidències:

1. `uc-008-preproduction-evidence.json` — preflight + E2E read-only;
2. `uc-008-menu-evidence.json` — menú intranet en estat `ALREADY_PRESENT` **i** bloc `bridge.ok=true` amb API interna, handoff i same-origin en verd;
3. `uc-008-manager-e2e-evidence.json` — lifecycle real del gestor verificat read-only.

Validació:

```bash
php sif/scripts/validate-uc008-evidence.php \
  uc-008-preproduction-evidence.json \
  uc-008-menu-evidence.json \
  uc-008-manager-e2e-evidence.json \
  | tee uc-008-closure-validation.json
```

El resultat final només pot retornar `ok=true` si les tres evidències són de preproducció/contracte correcte i superen tots els checks. En particular, el JSON de menú no és suficient amb la fila `ALREADY_PRESENT`: ha d'acreditar també `scope=uc-008-intranet-bridge-contract`, `environment=preproduction`, `internal_host=pay-pre.prisma.cat`, `panel_host=pay-pre.prisma.cat`, `production_authorized=false`, `internal_client_contract=true`, `panel_launch_contract=true` i `same_origin_surface_contract=true`. L'evidència gestor, a més, ha de tenir `manager_flow_same_cycle=true`, `manager_flow_order_valid=true`, `manager_flow_same_actor=true` i `manager_flow_final_resolve_is_last_action=true`.

## 6. Traçabilitat

`uc-008-closure-validation.json` incorpora:

- `validated_at`;
- SHA-256 de l'evidència de preproducció;
- SHA-256 de l'evidència de menú;
- SHA-256 de l'evidència E2E del gestor.

Això permet demostrar exactament quins tres fitxers van ser validats sense incorporar secrets ni paths locals.

## 7. Estat actual

- preparador sintètic idempotent i protegit: **implementat**;
- verificador read-only del gestor: **implementat**;
- proves automàtiques del verificador: **implementades**;
- gate final de tres evidències: **implementat**;
- execució amb usuari gestor real de preproducció: **pendent d'entorn**;
- `uc-008-manager-e2e-evidence.json`: **pendent de generar a preproducció**.


## 8. Runbook operatiu

Per a l'execució real, seguir [10-acceptacio-operativa-uc-008-preproduccio-2026-10-03.md](10-acceptacio-operativa-uc-008-preproduccio-2026-10-03.md). El flux gestor s'ha de fer des de `intranet-pre.prisma.cat` i el panell ha d'obrir `pay-pre.prisma.cat`; no s'accepta evidència generada contra producció.
