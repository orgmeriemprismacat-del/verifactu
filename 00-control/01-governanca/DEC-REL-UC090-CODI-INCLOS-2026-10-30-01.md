# DEC-REL-UC090-CODI-INCLOS-2026-10-30-01 — incloure UC-090 als paquets DEV

**Data de confirmació:** 30/10/2026. **Estat:** ACORDADA per a l'abast de codi. **Aprovació:** instrucció explícita de la responsable, «fets i la 090 ja no esta exclosa». **Aplica:** PR de coordinació #1426 i paquet PAY/SIF-DEV, sense substituir les decisions funcionals ni fiscals UC-090.

## Problema i decisió

La candidata de release #1409/#1426 continuava ignorant 166 fonts UC-090 de `main` (118 classes PHP, 22 endpoints PHP i 26 migracions SQL) malgrat la integració del codi funcional de la UC-090 a `main` documentada a `EXEC-UC090-MAIN-VERIFICAT-2026-10-28-01`. Aquesta exclusió de packaging queda **SUPERADA PER aquesta decisió**.

El paquet **ha d'incloure les 166 fonts UC-090 amb procedència SHA Git acreditada**. La descripció `excludedUc090` i la política `EXCLUDED_FROM_FTP_RELEASE_UNTIL_EXPLICIT_UC090_APPROVAL` ja no poden aplicar-se al nou paquet.

Aquesta inclusió significa **presència dels fitxers PHP en els destins PAY corresponents i dels SQL únicament en directori privat de codi**. No aprova aplicar 26 migracions, fer backfill, modificar el ledger, executar ordres fiscals, activar endpoints, canviar flags, concedir rols, enviar missatges o desplegar. Els endpoints continuen protegits pels seus gates existents, amb flags OFF.

## Alternatives i seguretat

- **Descartat:** conservar l'exclusió de la UC-090 dins del nou lliurable quan la responsable exigeix incloure-la.
- **Descartat:** executar automàticament els SQL en construir o pujar el paquet; migracions propietàries de #1410 i decisions específiques d'UC-090 continuen requerint autorització, QA i estat físic acreditat.
- **Regla fail-closed:** cada font UC-090 ha de ser regular, versionada al mateix SHA, classificada, inclosa al manifest PAY i verificada amb hash d'objecte Git; si falta o canvia una sola, abortar. No convertir una simple llista de 166 en permís d'activació.
- **Fronts independents:** WEB GRUP amb dades personals a query string necessita revisió del codi desplegable abans de GO; INTRA és només overlay i requereix login existent.

## Traçabilitat i estat

- Decisions anteriors: `DEC-REL-THREE-CHANNEL-DISCOUNTS-2026-10-29-01` i `EXEC-UC090-MAIN-VERIFICAT-2026-10-28-01`.
- Repositori: `orgmeriemprismacat-del/verifactu`. Propietària de la preparació conjunta: #1426. #1409 es conserva com a candidata històrica amb política anterior; no alterar-la implícitament.
- **DOCUMENTAT:** en aquesta candidata. **IMPLEMENTAT:** pendent de contrastar amb el codi i manifest en el commit d'adaptació. **PROVAT, VERIFICAT HOSTING, DESPLEGAT:** NO, mentre no constin evidències posteriors.
- **PENDENT VALIDACIÓ FISCAL** dels casos especials UC-090; no s'infereix del codi ni de l'acord de packaging.
