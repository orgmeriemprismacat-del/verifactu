# DEC-UC011-HISTORICAL-LINEAGE-CORRECTION-2026-11-05-01

- **Estat:** ACORDADA expressament per la responsable el 05/11/2026, amb desenvolupament i proves pendents de qualificació. No autoritza aplicació real.
- **Font privada d'autoritat additiva:** SHA-256 `e7680c055ab15c2af8b27edd792fc0c11e8de442732fc9e8419ce92d9c9afd78`. La instrucció física anterior es conserva com a històric i queda **SUPERADA PER aquesta decisió**, exclusivament quant a modificar arestes físiques.
- **Cohort exacte de tres anotacions:** SHA-256 `3797aa99f0b77a971b4e4f4c993910bc155adedde3592ee94bbccafe3f9c8042` de les operacions ordenades revisades. Cossos originals protegits: SHA-256 `522814770247d8778d55b8631be7554e72fd1d24d494077ff44487f1772bb761`.

## Abast aprovat

Tres rectificatives històriques tenen un original documental confirmat diferent del pare tipat que es va guardar amb una regla antiga. La correcció és una anotació additiva `CORRECTED_HISTORICAL_LINEAGE` al parell existent d'esdeveniment operatiu i auditoria SIF. Cada anotació identifica l'aresta original íntegra, l'original que continua guardat i l'original efectiu confirmat, amb referències, proves i pins. El conjunt és atòmic i limitat a les tres identitats exactes de l'artefacte privat; no és una heurística general ni una autorització per a altres documents.

No es modifica `factura_rectificacio`: ID, pare físic, mode, motiu, DETAILS i data continuen literals. Tampoc capçalera, línia, reclam d'identitat històrica ni hash de material idempotent. Així la reexecució de l'importador conserva el contracte original. L'enllaç físic antic no es presenta com a corregit.

## Integració i límits

El servei reutilitza `TransactionRunner`, `OperationalEventRepository` i `SifAuditEventRepository`. Bloqueja determinísticament els documents i arestes, valida la identitat històrica i el cos complet revisat, exigeix absència d'anotacions divergents i afegeix exactament tres parells tècnics. Una reexecució amb els sis esdeveniments vàlids és només lectura i no duplica auditoria. Un conjunt parcial, una identitat o cos divergents, una aresta absent o un destí duplicat queden en revisió i el conjunt es reverteix.

Els lectors històrics exposen el pare físic i el pare efectiu separadament. El lector efectiu només aplica anotacions compilades, amb el parell d'auditoria íntegre i el cos actual coincident. Les consultes físiques originals es conserven. L'anotació no amplia visibilitat, permisos, cobertura UC004, deute, cobrament, retorn ni drets econòmics. No opera cap circuit fiscal, AEAT, comptador o cadena; no modifica el ledger ni crea una migració SQL150.

El CLI és una entrada d'anotació controlada amb fitxer privat i SHA revisat abans d'obrir connexió. L'aplicació posterior exigeix confirmació explícita i destí SIF-DEV. Les proves natives LAB tenen autorització i evidències pròpies. No s'autoritza cap SQL a DEV o producció, activació, desplegament ni merge en aquesta preparació.
