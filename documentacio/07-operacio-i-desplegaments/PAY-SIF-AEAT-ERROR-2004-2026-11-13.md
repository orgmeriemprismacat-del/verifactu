# SIF / UC-077 — Gestió de l'avís AEAT 2004 sense subsanació

**Data:** 13/11/2026. **Decisió canònica:** [DEC-AEAT-2004-NO-SUBSANACIO-2026-11-13-01](../../00-control/01-governanca/DEC-AEAT-2004-NO-SUBSANACIO-2026-11-13-01.md). **Estat:** canvi de codi preparat en branca; pendent de validació MySQL8/Comvive/AEAT TEST i desplegament.

## Què significa

L'error **2004** correspon a una validació del camp `FechaHoraHusoGenRegistro`. En el document tècnic oficial de l'AEAT, versió 1.2.2, §3.1.3 punt 20, §3.1.4 punt 6 i §4.3.1 (pàgina 21), l'error admissible per una data/hora **posterior a l'hora del sistema de l'AEAT** més enllà del marge autoritzat es registra però **queda expressament exempt de subsanació**.

**Font oficial:** [AEAT, Validaciones y errores VERI*FACTU v1.2.2, 08/04/2026](https://www.agenciatributaria.es/static_files/AEAT_Desarrolladores/EEDD/IVA/VERI-FACTU/Validaciones_Errores_Veri-Factu.pdf). El marge de **240 s** consta al missatge d'error observat a DEV, però no és una regla SIF per corregir/recrear marques temporals.

## Taula de decisions del worker

| Resultat de recepció | Estat fiscal que es conserva | Incidència nova | Subsanació | Cua |
| --- | --- | --- | --- | --- |
| `ACCEPTED`, sense anomalies | `ACCEPTED` | No | No | `SENT`; seguir el temps d'espera |
| `ACCEPTED_WITH_ERRORS` + només `2004` vàlid | `ACCEPTED_WITH_ERRORS` | **No** (avís tècnic a les evidències) | **No** | `SENT`, no bloquejar les posteriors |
| `ACCEPTED_WITH_ERRORS` + altres errors (p. ex. `IDType=07`) | `ACCEPTED_WITH_ERRORS` | **Sí** | Segons el cas fiscal | `SENT`, incidència pendent |
| `2004` amb duplicat, discrepància o avís `flow_control_warning` | Estat real de l'AEAT | **Sí** | No presumir-la | Retenció/revisió segons el problema |
| `REJECTED` / resposta incerta / integritat incorrecta | Estat real | **Sí** | Segons gestió d'incidències | `DEAD_LETTER`/`REVIEW` i procediment separat |

**Condicions simultànies** per no generar incidència: `estado_envio=ParcialmenteCorrecto`, `estado_registro=AceptadoConErrores`, `error_code=2004`, CSV existent, no duplicat i cap avís de flux ni revisió addicional. Qualsevol incertesa falla tancada.

Aquesta distinció **no modifica la resposta remota** a `ACCEPTED`, no esborra el missatge d'error i no desactiva el temps de cortesia/flux de l'AEAT. `SENT` indica enviament tancat, mentre que `ESTAT_AEAT` continua sent `ACCEPTED_WITH_ERRORS`.

## Evidències i persistència

Preservar, en les ubicacions que ja existeixen al SIF:

- `fiscal_queue`: `STATUS=SENT`, `AEAT_CSV`, `AEAT_ERROR_CODE=2004`, `AEAT_ERROR_MESSAGE`, `FLOW_WAIT_SECONDS`.
- `factura_registres`: `AEAT_RESPONSE_JSON`, `XML_PAYLOAD`, `ESTAT_AEAT=ACCEPTED_WITH_ERRORS`.
- `factura`: `ESTAT_AEAT=ACCEPTED_WITH_ERRORS`.
- `aeat_submission_attempt` i els fitxers d'evidència privats ancorats: estat terminal, hash de resposta, ID d'evidència i hora de remissió.

No modificar `FechaHoraHusoGenRegistro`, `HASH_FACT`, cadena fiscal, numeració ni factures emeses. No reenviar, anul·lar ni crear una subsanació exclusivament per aquest 2004.

## Prevenció de recurrències

1. Comprovar rellotge del servidor i sincronització NTP, especialment que no vagi avançat respecte del temps de referència.
2. Comprovar el fus horari i el format `FechaHoraHusoGenRegistro` (offset) a l'instant de generació del registre, sense modificar registres ja emesos.
3. Contrastar la seqüència temporal del registre fiscal, de l'intent i de la remissió; diagnosticar les diferències, però **no regenerar** cap payload fiscal.
4. Monitorar la freqüència de 2004 com a advertència tècnica agregada, independent de les incidències fiscals pendents. No confondre-la amb correcció fiscal obligatòria.

## Verificació de DEV abans de promocionar

1. Revisar la PR i executar el smoke sense BD: `php sif/tests/run-aeat-2004-policy-no-db.php`.
2. Executar la prova d'integració MySQL `AeatWorkflowTest` a una BD **efímera i autoritzada**; confirmar cas positiu i negatius.
3. Amb flags AEAT TEST i crons controlats, verificar una resposta **real** i comparar `fiscal_queue`, `factura_registres`, `aeat_submission_attempt` i `errors_verifactu`; una resposta fictícia no prova el compliment real.
4. Confirmar que l'incident no s'obre en un 2004 aïllat, que el següent registre pot sortir després del `TiempoEsperaEnvio`, i que duplicats/rebutjos/altres avisos mantenen la seva política.
5. Conservar evidència de versió del worker, resultats, hora del servidor i identitat del registre **sense publicar dades personals**.

**Sobre el 2004 ja existent:** cap tancament/desactivació d'incidències, UPDATE SQL ni reclassificació retroactiva es produeix amb aquest canvi. Cal conciliar la incidència històrica amb prova de resposta terminal i journal, en una actuació separada i auditable; mai esborrem l'evidència original.

**Dependències relacionades:** [Continuació de cua després de rebuig definitiu](PAY-DEV-AEAT-REBUIG-DEFINITIU-CONTINUAR-CUA-2026-11-13.md). Aquesta excepció per avís **acceptat** és independent de la continuació de rebuig verificat.

## Fonts de codi

`sif/src/Aeat/AeatError2004Policy.php`; `sif/src/Aeat/ResponseParser.php`; `sif/src/Service/FiscalQueueProcessor.php`; `sif/src/Repository/FiscalQueueIncidentRepository.php`; `sif/src/Service/AeatTerminalResponseConsistency.php`; `sif/tests/run-aeat-2004-policy-no-db.php`; `sif/tests/Integration/AeatWorkflowTest.php`.
