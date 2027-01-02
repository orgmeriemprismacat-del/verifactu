# DEC-WEB-PERFILS-ORIGINAL-MAIN-2026-11-02-01 — Recuperació original de perfils professionals

> **02/01/2027 — SUPERADA PARCIALMENT PER [DEC-WEB-PUBLIC-PROD-2027-01-02-01](DEC-WEB-PUBLIC-PROD-2027-01-02-01.md)** la limitació anterior a DEV/PRE, només en el perímetre WEB públic exprés de la nova decisió. Conservar les validacions de negoci/dades, els límits PAY/SIF i els estats de desplegament independents.

**Data:** 02/11/2026
**Estat:** ACORDADA expressament per la responsable («integra'l amb el main»), després de demanar recuperar el disseny original.
**Àmbit:** WEB pública `/perfils-professionals`, només DEV a la porta actual. No altera WEB PRE/PROD, PAY, SIF, Redsys o AEAT.

## Regla i abast
La pàgina ha de conservar les seccions i el contingut editorial original de `pagina/contingut`, els quatre slots d'HTML, les targetes de cursos basades en les classes de `original/web/CursActual.php::mostrarCursPerfil`, les caràtules, hores d'edició, nivells, perfils, FAQ TIPUS=3, històric i data d'actualització. El menú únic és `PublicPrismaShell`. El tastet delega al resum canònic `PublicPrismaSummary` / `prisma-resum.js`, no crea un segon modal.

Les acreditacions confirmades procedeixen de `perfils` i les pendents només de `informacio.ID_PERFILS_PENDENT` de l'edició vigent. Mai es promou una acreditació històrica a l'any nou per defecte. Es preserva el control `WEB_PROFILES_READ_ONLY_ENABLED`.

## Decisió d'integració
La #1461 és una PR **apilada** sobre la #1445, que continua DRAFT i conté canvis no autoritzats per a aquesta fusió. Per tant, s'integra en una nova branca basada en el `main` actual el delta concret de #1461 i **només** el seu lector necessari de perfils pendents de #1445; no es fusionen ni el catàleg, ni migracions ni runtime Redsys.

**Alternativa descartada:** fusionar tota la #1445 i després #1461, perquè arrossegaria canvis encara no validats.

## Evidència i estats
- **DOCUMENTAT:** aquest acord, runbook i manifest.
- **IMPLEMENTAT:** codi PHP read-only i CSS/JS de la WEB, tests a repositori.
- **PROVAT:** comprovacions estàtiques del codi/JS i comparacions de fitxers. Tests PHP amb MySQL/DOM, HTTP i navegador: PENDENTS.
- **VERIFICAT EN HOSTING:** PENDENT.
- **DESPLEGAT FTP:** NO. La fusió de GitHub no activa cap flag ni publica els fitxers al hosting.

## Referències
- Original: `original/web/pagina_perfils.php`, `original/web/ajax/mostrar_tots_perfils.php`, `original/web/CursActual.php` i `original/web/js1619773569/mostrarPerfils.min.js`.
- Branca candidata: PR #1461 (depèn de #1445).
- [Runbook i proves](../../documentacio/07-operacio-i-desplegaments/WEB-DEV-PERFILS-PROFESSIONALS-2026-11-02.md).
