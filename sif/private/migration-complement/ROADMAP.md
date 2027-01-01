# Treball complementari després del cens PROD

Origen: coverage-prod-20270101-01, informe FINISHED, observació d'una passada no global. 118.986 matrícules en ambdós sentits (2 divergències; 118.986 claims en REVIEW UTC); 63.277 de 64.674 factures amb claim concordant; 1.397 sense cobertura observable. La taula historical_pending_issue absent en la foto; 15 diferències de recompte dels originals WEB i una taula absent. No identifica quines de les factures ja estan en plans segellats ni acredita cobraments.

| Bloc | Propietari i reutilització | Estat / proper lliurament |
|---|---|---|
| Taules WEB originals | Lector complement (aquesta PR) | 10 taules, SELECTs exactes; altres tres manual per Meriem, dues excloses |
| REGAL | Propietari del flux regal, original GESTIO i cobertura fiscal | Cens d'indicis en lectura implementat; definir cohort imprescindible amb prova (no 623 originals indistintament) |
| 1.397 originals no coberts | Lector complement + auditor final de set plans; D17 separat | Llista privada implementada; separar PENDING_ISSUE, ja seleccionats, arxiu, original acreditat i conflicte. No emetre ni importar sense prova |
| Claims WEB i dues divergències | Lector complement + `WEB-PROD-PHASE2-EXECUTION.md` | Diagnòstic implementat; comparar resultats amb la quarantena preexistent; no reparar claims per defecte |
| Camps documentals WEB | `web-prod-phase2-*cron.php` ja existent | Reutilitzar pla/preview, flux online existent. No sobreposar un UPDATE general ni deduir domicili/USOC |
| Documents i rectificacions | INITIAL_DOCUMENTS plans 1–7 + `final-sif-audit-cron.php`; conservar originals | Verificar finalització i manifests + correspondència específica de línia/pont/factura_rectificacio; PDFs en procés independent quan hi hagi originals |
| Rebuts, assignacions, moviments i procedència | Propietaris canònics payment_transaction, payment_allocation, enrolment funds; auditor final i plans existents | Qualificar evidències font GESTIO (cobraments, dates_cobraments, factures) i rebut real. No inventar CHARGE/REFUND/credit_balance ni duplicar moviments; saldos diferits |
| Projeccions WEB (11) | propietaris WEB, fase 2 i contractes de pricing/quotes/campus/discounts | DDL físic a contrastar DEV/PROD, revisar historical_course_change_evidence existent, generar només derivacions deterministes amb prova |
| Projeccions SIF (22) | propietaris comercials/fiscals, canonical links, historical fund, uc090/uc004, legacy summary | Reutilitzar repositoris/lògica canònics, preparar cohorts després de conciliació de documents i rebuts; no omplir taules d'estats natius per recompte |
| Inicialització (13), actius (77), natius (101), no classificats (9) | DDL/seed/propietaris de servei | Separar configuració, execució real i històric; verificar esquemes i invariants, no fabricar flags/AEAT/cues/journals |
| Normalització PACK | DEC-MIG-PACK-FINAL-2027-01-01-02, `PROD-PACK-FINAL-NORMALIZATION-2027-01-01.md` | Reutilitzar procés existent PREPARE/APPLY/RECONCILE, pas final; cap aplicació autoritzada |

## Fites de lliurament

1. Obtenir report del complement DEV i PROD i SQL privat de les deu taules; confirmar els imports manuals. Retenir originals existents i preservar claus.
2. Contrast real dels set plans i els seus resultats; delimitar residuals no inclosos i elaborar pla documental disjunt només si cal. No iniciar nova numeració, emisió, cobrament o PDF sense contracte i autorització.
3. Completar prova de cobertura de documents i rebuts. Acreditar fonts originals, famílies, membres, import, procedència i assignacions. Cada cohort amb política idempotent, reversibilitat/compensació, guard de concurrència i previsualització separada. No reconstruir saldos acreditats en aquesta fase.
4. Reconstrucció WEB/SIF per propietari després de revisar 33 objectius amb evidència: cada pla segellat amb dependències, validació de DDL i consistència, prova DEV i autorització separada. Els 77 actius/natius no es converteixen automàticament en una cua de backfill. Identificar els 9 no classificats.
5. Normalització final PACK i conciliació econòmica i fiscal definitiva en fotografia estable. No canviar els plans anteriors ni autoritzar execució només per haver-los integrat.

Aquest full és una cua de programació, no declara implementats tots els executors. No hi ha autorització per modificar les BD, activar flags ni executar crons reals des d'aquesta PR.
