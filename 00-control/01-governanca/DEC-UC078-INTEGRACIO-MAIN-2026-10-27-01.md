# DEC-UC078-INTEGRACIO-MAIN-2026-10-27-01 · Integració selectiva del circuit intern de documents fiscals

- **Estat:** ACORDADA (autorització de fusió del desenvolupament intern).
- **Data i aprovació:** 27/10/2026, Meriem: «SI ESTÀ COMPLET, INTEGRA-HO AMB EL MAIN». L'abast complet confirmat és el circuit documental intern, no l'accés extern.
- **Regla:** integrar els enduriments de descàrrega PDF/QR, custòdia, HMAC i auditoria amb permisos fail-closed segons la decisió de formats DEC-UC078-FORMATS-2026-10-16-01, sense canviar la semàntica fiscal o reemetre una factura en recuperar-la.
- **Antecedents:** #1170 i #1177 ja a main; #1362 integrada amb commit `b97250c3007ea6686fef71985165450e91dea53e`; blobs selectius complementaris #1363 i QA #1288, importats en aquesta branca amb les seves identitats byte a byte.
- **Governança UC-080:** DEC-UC080-AUDITORIA-SENSE-FACTURA-2026-10-27-01 és el contracte de l'auditoria d'intents interns sense UUID fiscal identificat, no de l'accés públic de receptors ni representants. `sif_audit_event` substitueix la invenció d'una factura fictícia.
- **Límits:** no crear grants externs per email, inscripció, UUID o ID_PAG; no obrir cap portal, activar 503/flags, usar dades reals, FTP, DDL, enviar SMTP/AEAT o desplegar; #696 crash físic continua ajornat.
- **Alternatives descartades:** fusió massiva de la branca UC080 desfasada o sobreescriptura del registre de decisions actual de main, reimplementar els serveis owners, o presentar CI fallida sense passos com una prova executada de PHP.
- **Traçabilitat:** branca `integration/uc078-pdf-hmac-main-20261027`, base `b97250c3007ea6686fef71985165450e91dea53e`; originals PR #1363 i #1288, proves/especificacions dins `documentacio/04-casos-us/UC-078/` i `UC-080/`, i manifests existents.
- **Estats:** DOCUMENTAT sí; IMPLEMENTAT en codi intern sí; PROVAT suites locals amb limitacions documentades, no acreditat E2E conjunt; INTEGRAT només després de la confirmació de GitHub; VERIFICAT HOSTING no; DESPLEGAT no.

## Confirmació d'integració postmerge (27/10/2026)

- #1362 fusionada: `b97250c3007ea6686fef71985165450e91dea53e`.
- #1369 fusionada: `3b9dadb5014a99cb8006ab7ed13ee553b8e04c01`, 57 paths.
- Codi efectiu revisat al main: `ResolvedDocumentAuthorizationPolicy.php@4044d82d5f908e7110de404be353c1b9c7ea6cdc` i `InvoiceDocumentAccessService.php@138cf2ff6b9d8a08e5c61285a8f84256e4a7247a`.
- #1288 QA tancada com a superada (11/11 blobs integrats); #1363 UC080 continua DRAFT (no és fusió global UC080 ni aprovació d'accés extern).
- `DESENVOLUPAMENT_COMPLET_INTEGRAT_MAIN_PERIMETRE_INTERN`; CI real, MySQL/HTTP, QR òptic, host i desplegament pendents. [Dossier verificat](../../../documentacio/04-casos-us/UC-078/24-integracio-main-2026-10-27.md).
