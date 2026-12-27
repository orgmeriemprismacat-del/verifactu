# DEC-UC004-LINIA-AGRUPADA-2026-12-25-01 — Una línia fiscal amb participants

**ACORDADA expressament per Meriem, 25/12/2026:** a Generar factura abans de pagar, una única línia fiscal amb nom del curs, detall automàtic «Realitzat per: Anna Garcia, Pol Fernandez i Marta López.» ampliable per l'operador, i import total. No mostrar convocatòria. Mantenir matrícula individual, mateix curs/edició, estil comú, mode transitori i flags intactes.

**SUPERADA PER aquesta decisió** la regla de desglossament visual/fiscal per matrícula de DEC-UC004-QUATRE-PASSOS-2026-12-25-01 (#2315). No s'altera la restricció del mateix curs/edició, ni la classificació fiscal E1, la confirmació explícita, el recipient, el lliurament o els gates.

## Contracte i abast

- Directe UC004-V5 a la pantalla de quatre passos; camp addicional signat i verificat en preview/confirm, prefix de participants construït des de matrícula al servidor i no editable (afegir text al camp addicional). El nom exacte del curs és el concepte. No es concatena «Convocatòria» ni es posa la convocatòria al detall; any/mes continuen al context intern. Una línia, quantitat 1 i preu total net de les inscripcions.
- Idempotència per entitat/selecció original; canvis de detall exigeixen un nou fingerprint i consentiment. V1–V4 preservats per compatibilitat de clients i reintents històrics; V5 obligatori a la pantalla. No modificar factures ja emeses. Workspace manual UC004 independent amb possibles línies de descompte no canvia.
- Es conserven origens INSCRIPCIO i claims UC004 individuals; els imports exactes de cada matrícula es congelen al camp `uc004_amount` de les relacions del registre fiscal i perfil UC069. Totes les relacions apunten a la mateixa línia fiscal quan són diverses; quan només n'hi ha una, conserva el seu SOURCE_ID. Una línia agrupada porta tipus CURS i no atribueix un SOURCE_ID fals a un participant.
- Validar totals, membres, claims, relacions i snapshot/audit. Lector de cobraments ordinaris obté la capacitat individual del snapshot congelat (mai A_PAGAR actual com a autoritat), filtra moviments segons ID_INSC_DESTI/ORIGEN, admet un rebut repartit i reconcilia el total. Projecció ordinària WEB vincula línia i membre. El SIF segueix sent l'emissor únic. Sense DDL, secrets ni flags.
- Alternatives descartades: agrupar només HTML/PDF; usar l'import de la línia com a límit de cada matrícula; crear línies fiscals amagades; reescriure factures anteriors. No s'amplien rutes especialistes que requereixen cobertura exclusiva (p.ex. terminal manual vinculat d'una sola matrícula, rectificacions/reemborsaments complexos, conciliació històrica); mantenen revisió/bloqueig fins a qualificació específica. No declarar-les validades.
- PENDENT VALIDACIÓ FISCAL i QA física: validar PDF/registre, emissió de 3 matrícules amb preus diferents, cobrament ordinari únic/parcial, reintents i reconciliació, baixes/rectificacions i projecció WEB; permisos/path/gates existents. No GO de release.

## Evidència

PHP WASM 17 comprovacions pures agrupades PASS, incloent validació de claims/ancoratge, imports i signatura; node --check, lint PHP WASM i regressió estàtica UC004. Cap HTTP/MySQL real ni PDF efectiu; no s'han creat factures ni cobraments. Desplegar conjuntament PAY i Intranet, inclòs el nou helper `GroupedUc004Coverage.php` registrat al manifest PAY. No activar cap flag.

**SUPERADA PARCIALMENT PER [DEC-UC004-MULTILINIA-2026-12-27-01](./DEC-UC004-MULTILINIA-2026-12-27-01.md), 27/12:** la responsable aprova línies addicionals d'entitat i descomptes editables, mantenint una línia agrupada del curs i els vincles individuals. V7 previsualització implementada; emissió i propietaris econòmics/rectificació pendents. V5/V6 sense canvis, cap flag activat.
