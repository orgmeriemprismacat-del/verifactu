# DEC-WEB-TASTETS-PROD-LECTURA-2027-01-02-01 — Visualització pública i payload d'inscripció del tastet

**SUPERADA PARCIALMENT:** la restricció hard-503 de l'alta i comprovació es reemplaça per [DEC-UC108-ALTA-ORIGINAL-2027-01-02-01](DEC-UC108-ALTA-ORIGINAL-2027-01-02-01.md). Es conserva la política de lectura i els límits d'aquesta decisió.

**Data:** 02/01/2027 · **Estat:** ACORDADA per Meriem, que demana «vull que es mostri com els tastets d'ara en mode production» i indica que el payload mailing ha de ser 1.

**Abast:** WEB, UC-108. Supera la restricció del renderitzador de llistat/fitxa a DEV/PRE només per a GET/HEAD en `production` amb `www.prisma.cat` o `prisma.cat`. Es conserva el renderitzador original, el lector SELECT-only, la BD d'entorn validada per WebDatabaseConfig i els gates DEV/PRE. No s'activen flags. Els documents PROD correctament renderitzats disposen de canonical WWW; errors i previews mantenen noindex. No es canvien rutes PAY, dades, preus ni SIF (DEC-108-06).

El JavaScript envia literal `mailing: 1` en lloc d'una variable indefinida, amb invalidació de cache. Això manté la compatibilitat del payload amb el valor històric, no és una prova de consentiment comercial ni autoritza activar el backend. La ruta original del formulari es manté; l'alta i comprovació duplicada a main continuen hard-503. No s'ha recuperat l'escriptor legacy ni s'autoritza cap alta, correu, subscripció o campus real. La comprovació del consentiment/baixes i la política de comunicacions segueixen pendents de revisar abans d'obrir UC-108 completament.

**Alternativa rebutjada:** restaurar la còpia legacy en bloc o relaxar gates d'escriptura. No hi ha impacte INTRANET.

**Traçabilitat:** `web/app/inc/PublicTastetsReadOnlyPage.php`, `PublicTastetsOriginalLayout.php`, `web/public/js1619773569/mostrarInscripcionsTastets.min.js`, `web/public/pagina_inscripcions_tastets.php`, `web/tests/public_tastets_production_display_no_db.php`.

**Estat:** codi candidat en branca; cap FTP, DML, flag ni validació real a PROD. Prova sense BD de política/render i sintaxi JS; HTTP, MySQL, SEO efectiu i inscripció E2E pendents. No considerar l'alta UC-108 operativa.
