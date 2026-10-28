# EXEC-UC007-AUDITORIA-CONSOLIDACIO-2026-10-28-01

> **SUPERADA PARCIALMENT PER [DEC-UC007-INTEGRACIO-MAIN-2026-10-28-01](DEC-UC007-INTEGRACIO-MAIN-2026-10-28-01.md)** la restricció de merge: l'ordre expressa posterior autoritza la integració del recorregut UC-007 complet i el tancament documental verificat. La resta de límits i la fotografia històrica següent es conserven, inclosos els ajornaments de proves i la manca d'autorització de desplegament/FTP/DDL/flags.

- **Data:** 28/10/2026 (Europe/Madrid).
- **Estat:** encàrrec exprés de la responsable; aplicació tècnica de regles vigents.
- **Font:** nou xat d'auditoria: «Auditar el UC-007 del recorregut i deixar resolta, quan sigui possible, la consolidació del codi i la documentació necessaris», amb instruccions explícites de fixar SHA, no duplicar fronts i publicar el canvi sense merge/desplegament.
- **Abast:** consulta interna de factures UC-007 i les dependències de lectura necessàries; base `ebc252d5fbe687741405b14262c1feddb821b272`.
- **Motiu:** el validador de cerca convertia tipus no vàlids i IDs desbordats a un altre identificador; l'endpoint podia exposar missatges interns d'excepció; el preflight pendent de #219 no existia a la ruta canònica i contenia requisits obsolets.
- **Aplicació:** validar tipus/rang abans de cast, conservar IDs decimals vàlids/zeros inicials i el contracte de cerca; adaptar la redacció de 5xx i excepcions inesperades mantenint els 4xx de domini; promocionar selectivament un inspector de configuració/esquema sense efectes de negoci. Text UTF-8 sense controls, source_ids com a llista. No és una nova política fiscal ni d'identitat.
- **Regles preservades:** DEC-GOV-2026-10-11-01; DEC-UC001-INSC-FACTREL-2026-10-18-01 i DEC-UC001-FACTREL-COMPARTIDA-2026-10-18-02 (arguments d'API positius separats dels marcadors històrics); autoritat SIF, lectura immutable, permisos resolts al servidor.
- **Alternatives descartades:** copiar #219/codi-drive en bloc; restaurar writers/PDF legacy; corregir els fitxers propietaris en una implementació paral·lela; imposar versions d'assets, path per defecte o retenció de config obsoleta; atribuir proves històriques al nou HEAD.
- **Dependències:** #945/#1363 i altres fronts comparteixen proxy/JS/clients; defectes documentats sense mutació d'aquests fitxers. #715 conserva els pendents no absorbits.
- **Proves:** casos nous de criteris, preflight i catch de l'endpoint, amb sentinella/doubles/fixtures CLI i sense BD/HTTP/HMAC reals. 16 + 48 + 17 casos/mètodes PASS i lint dels vuit PHP del lot PASS; baselines negatives separades a l'evidència. Es mantenen expressament ajornats #444, #1376 i crash #696; no s'executen els seus runners/lint.
- **No autoritzat:** merge, desplegament, FTP, DDL, migració, flags/pins, dades/serveis reals, SMTP, Redsys o AEAT.
- **Traçabilitat i estats:** [dossier, fonts, proves i límits](../../documentacio/04-casos-us/UC-007/2026-10-28-auditoria-consolidacio.md); branca `audit/uc007-consolidacio-20261028`. DOCUMENTAT/IMPLEMENTAT EN BRANCA/PROVAT LOCALMENT segons evidència; no integració a main, hosting ni desplegament.
- **Vigència:** SUPERADES PARCIALMENT les fotografies documentals de 09–18/10 només en els punts revalidats al dossier. Històric i decisions preservats. UC-007 continua oberta pels pendents de codi compartit, integració i verificació; l'informe no la declara acabada.
