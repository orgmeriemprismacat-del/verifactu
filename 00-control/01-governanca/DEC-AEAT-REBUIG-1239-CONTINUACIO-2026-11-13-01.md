# DEC-AEAT-REBUIG-1239-CONTINUACIO-2026-11-13-01 — Continuació del worker davant un rebuig definitiu individual

**Data i font d'aprovació:** 13/11/2026 (Europe/Madrid). La responsable del projecte indica expressament que el primer objectiu és permetre que el worker AEAT continuï després d'un rebuig fiscal definitiu; en aquesta continuació demana ajornar el gestor d'incidències i resoldre ara el bloqueig.

**Estat:** ACORDADA la distinció funcional entre continuació de cua i resolució de la incidència. **PENDENT VALIDACIÓ FISCAL I PROVA REAL AEAT** per a l'activació operativa fora de DEV. L'habilitació de remeses continua tenint els gates propis. No hi ha autorització de merge, FTP ni producció implícita.

## Problema

El selector canònic de FIFO considera el primer registre fiscal amb STATUS diferent de SENT. Una resposta individual AEAT REJECTED es persisteix com DEAD_LETTER i crea la incidència AEAT_REJECTED, però fins ara bloquejava els registres següents mentre es preparava una subsanació/anul·lació UC-074/075/076 o una revisió UC-030. Els certificats UC-030/031 segueixen sent vàlids per als casos que cobreixen, però no són una condició necessària per a continuar remeses de factures independents després d'un rebuig conegut i classificat segur.

La documentació de l'AEAT reconeix l'acceptació parcial de remeses i la correcció posterior dels registres rebutjats; la cadena fiscal segueix l'ordre de GENERACIÓ, no de resolució d'incidències. Això no és una autorització genèrica per a saltar qualsevol estat incert o fallada local. Fonts:
- https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/caracteristicas-requisitos-sif-trazabilidad.html
- https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/sistemas-verifactu.html
- https://sede.agenciatributaria.gob.es/static_files/AEAT_Desarrolladores/EEDD/IVA/VERI-FACTU/Veri-Factu_Descripcion_SWeb.pdf

## Regla implementable (primera fase acotada)

1. **Només DEV amb AEAT TEST expressament habilitat.** SIF_ENV=development, SIF_AEAT_MODE=test, SIF_POSTPAYMENT_AEAT_TEST_DEV_ENABLED=1 i SIF_AEAT_REJECTED_CONTINUE_ENABLED=1. En absència d'algun gate, la cua conserva l'antic comportament. PRE/PROD mai accepten aquest flag com a autorització.
2. **Tipologia inicial allowlisted: codi de línia 1239.** La resposta de l'AEAT ha de ser REJECTED/Incorrecto per un registre ALTA o SUBSANACIO. Altres codis, ANULACIO, errors de capçalera, casos tècnics, REVIEW/UNCERTAIN, duplicats i reintents esgotats no són elegibles. L'ampliació a altres errors exigeix decisió, classificació i proves AEAT específiques.
3. **Evidència comprovada:** darrer intent AEAT inequívoc amb HTTP 200 i hash de resposta ancorats, identitats, hashes, XML de petició i payload immutables coherents, mateix registre/cua i mateix codi 1239 a resposta, intent i cua; destí preproduction. Fallades de lectura i proves inconsistents mai autoritzen saltar.
4. **Incidència encara oberta:** ha d'existir exactament una incidència durable AEAT_REJECTED de la cua amb estat OPEN/IN_PROGRESS. La continuació no modifica ni l'estat de la cua, ni la factura, ni el registre, ni la incidència.
5. **Selecció única:** worker, claim i mètriques utilitzen FiscalQueueSchedulingHead; es salta exclusivament el terminal elegible en ordre per ID. Un REVIEW/PENDING/RETRY/PROCESSING anterior o un altre terminal insegur torna a frenar el salt. HOLD global, calendari, límit de reintents i mutex del worker intactes.
6. **Comptabilitat explícita:** resolved_terminal només compta certificats UC-030/031; el rebuig continuable es reflecteix separadament. unresolved_dead_letter i la incidència original continuen visibles. Els avisos de bloqueig han d'usar el recompte efectiu de terminals que impedeixen programar.
7. **Cap tancament automàtic:** el rebuig necessita subsanació/actuació fiscal amb les aprovacions i el circuit canònic; el gestor d'incidències del SIF resoldrà aquest expedient més endavant a [issue #1734](https://github.com/orgmeriemprismacat-del/verifactu/issues/1734).

### Alternatives descartades

- Marcar REJECTED/DEAD_LETTER com SENT o acceptat: falsifica resultat remot.
- Saltar globalment qualsevol DEAD_LETTER: confon integritat, falles tècniques i rebuig fiscal.
- Esperar sempre una correcció de l'alumne abans de transmetre qualsevol factura posterior: provoca bloqueig operatiu global innecessari.
- Duplicar un worker o una cua: trenca la selecció canònica i l'auditoria.

## Codi, proves i desplegament

- Nou comprovador: sif/src/Service/AeatConfirmedRejectionContinuation.php
- Selector: sif/src/Repository/FiscalQueueSchedulingHead.php
- Mètriques i alertes: sif/src/Repository/FiscalQueueMetricsRepository.php, sif/src/Service/AeatQueueOperationalAlerts.php
- Manifest PAY i exemples privats de configuració DEV.
- Regressions: sif/tests/run-aeat-confirmed-rejection-continuation-no-db.php més suites UC-030/031/054/077.
- **DOCUMENTAT / IMPLEMENTAT:** en la candidata d'aquest canvi; **PROVAT:** pendent execució nativa completa; **VERIFICAT AEAT/MySQL/FTP:** no; **DESPLEGAT:** no.
- No cal DDL nou ni es modifica el registre original. Prova E2E obligatòria: factura A rebutjada 1239, B acceptada abans de la correcció d'A, A continua oberta, posteriorment correcció pròpia de l'expedient. Provar també fallada de custòdia, AEAT HOLD i concurrència de worker.
- Per al desplegament DEV: afegir la nova classe al conjunt FTP complet del runtime i activar el flag només després de verificar els resultats. No copiar secrets als repositoris ni habilitar PROD.

## Relació amb decisions vigents

Complement acotat de DEC-UC030-CONTINUACIO-CAPCAL-2026-10-28-01 i UC-031; no els supera ni reclassifica els seus certificats com a acceptació. Preserva DEC-UC077-WORKER-2026-10-26-01 (HOLD i incertesa) i la política UC-054 de reintents. L'encàrrec del gestor d'incidències queda diferit explícitament a #1734.
