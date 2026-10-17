# UC-116 — Reauditoria independent posterior al merge (17/10/2026)

**Baseline immutable inspeccionada:** `main@5e201bf307a53944bf8139250bd1d4f06792aa26` (PR #1117 fusionada, no només mergeable).  
**Tipus de revisió:** inspecció de codi real i inventari de dependències de repo, NO validació funcional/hosting ni execució de tests per instrucció expressa.  
**Estat d'entrada:** codi UC-116 integrat a main.  
**Conclusió corregida:** `CODI INCORPORAT A MAIN` **SÍ**; `IMPLEMENTACIÓ COMPLETA DE TOTS ELS CONSUMIDORS` **NO ACREDITADA**. Cal una correcció de comunicació: no confondre aquests dos estats.

## A. Evidències de la fusió

- GitHub retorna #1117 `merged=true`, `closed`; merge SHA i HEAD `main` al tall: `5e201bf307a53944bf8139250bd1d4f06792aa26`.
- Les fonts següents existeixen realment a `main`: `web/ajax/uc116-submeter-justificant.php`, `web/js1619773569/uc116-upload.js`, `sif/public/api/discount-evidence/enrollment.php` i `manage.php`, `DiscountEvidenceEnrollmentStager`, `DiscountEvidencePrivateStorage`, revisió de Secretaria, projector, acceptació denegada, notices, retenció i lector de procedència al checkout.
- WEB `mostrarInscripcions.min.js@a872576c10a64c03f669c114e7a357172021583b` preserva l'alta UC107 V2 i crida l'upload privat **després de COMMITTED**, sense el POST anterior a `enviarImatgeCarnetInscripcio.php`. La ruta pública antiga es bloqueja a nivell de fitxer PHP i `.htaccess` privat.
- SIF `RedsysCoursePaymentIntentService.php@7c6a287268362e550a429fd50e189ae34827bb55` i `PrismaStudentCourseCheckoutService.php@a13b4367e1ce4ac15c7ca38256e2b12e1e0ada48` invocen `DiscountEvidenceCheckoutProvenanceGuard` abans del DS_ORDER i sota el lock propietari de pagament. La revisió de procedència inclou `UC116_DOC`, document, decisions, work, projector WEB i acceptació si s'ha denegat.
- Manifest PAY integrat `sif/config/pay-domain-deployment.json@63ceaac7b7af98a474d58a39c9fb898f425a3ed4`: 956 rutes SIF, 124 WEB principals i 673 WEB runtime, preservant addicions d'UC020.
- La decisió `DEC-UC116-CONSULTA-HISTORIC-DESCOMPTES-2026-10-17` també hi és, amb Intranet `UC116DiscountSummaryAccess`, lector WEB de només metadades, consulta directa i històrics 5–8. No es fabrica cap `UC116_DOC` per a les matrícules antigues.

## B. Dèficits de completitud demostrables en codi, sense executar proves

### B1 · Consulta alumne original: consumidor incomplet **[bloqueig de canal]**

La font integrada `intranet/alumnes-mostrar-alumne.php@f6d71bef7054793722997ae456f9db0134ab026c` encara referencia `/js/general_v5.js` i `/js/alumnes-mostrar-alumne.js`, que **no consten a `intranet/js/` del main inspeccionat**. El mateix passa amb recursos funcionals addicionals de l'editor i d'UC042/USOC/UC111. El JS original obre `ajax/alumnes/mostraModalConsultaInformacio.php`, absent de l'inventari `intranet/ajax/alumnes/` de main. Aquests recursos existeixen com a referències a `original/` o `codi-drive/`, però aquestes carpetes NO són el canal publicable i no s'han de copiar automàticament.

**Efecte:** la nova consulta **directa** de descompte, implementada amb JS `uc116-descompte-consulta.js` i endpoint canònic, no depèn del monòlit per iniciar-se, però **la pàgina sencera de Consulta alumne i el modal legacy no es poden qualificar de completats a partir de la presència de la PHP**. El seu circuit de cercador/edició continua sent dependència dels altres fronts d'Intranet; la reparació necessita promoció selectiva, callbacks i proveïment de rutes sense restaurar mutadors obsolets.

### B2 · Tipus 5–8: arxiu incompatible detectat tard **[millora publicada en PR correctora]**

La comprovació abans del POST d'alta WEB validava només que hi hagués un File de 1–2 MiB; `uc116-upload.js` rebutjava més tard els MIME diferents de JPEG, PNG i PDF, **després de crear la matrícula UC107**. Aquesta discrepància podia deixar una matrícula pendent sense document per a un format ja rebutjat localment. La correcció a la branca d'auditoria afegeix la mateixa allowlist MIME a la validació prèvia, abans de `capability.prepare('CURS')` i del POST. No implica que el MIME del client sigui font d'autoritat: el backend conserva la verificació real de bytes amb finfo.

**Owner del nou pegat:** `audit/uc116-postmerge-readiness-20261017`; `web/js1619773569/mostrarInscripcions.min.js` nou blob `3307e2969fadf30e960c036af24ce7ac2dadb71e`. **No està a main** fins a integració de la PR correctora.

### B3 · L'operativa de PROD continua desactivada **[límit conscient, no bug de seguretat]**

`UC116SecretaryAccess::assertEnabled()` només habilita `SIF_ENV=development` amb flag d'host. `sif/scripts/purge-discount-evidence.php` rebutja qualsevol `SIF_ENV=production`, inclòs `--apply` amb flag. Són barreres conservadores expressament presents; acrediten que **la UC no és operativa a producció** amb aquests cossos de codi i no s'han de suavitzar abans del runbook, dels grants i de la validació global. L'acord funcional dels rols de consulta no concedeix accés a bytes ni a la supressió.

### B4 · Esquemes de BD / decisions de retenció **[pendent de campanya i decisió concreta]**

`sif/database/migrations/2026_10_16_000116_add_discount_evidence_review_work.sql` i `web/database/migrations/2026_10_17_000116_discount_documentary_projection.sql` + `000117` són fitxers preparats però no s'han executat. `DiscountEvidenceRetentionGate` bloqueja correctament casos en què tres mesos després de la decisió no existeix el mateix dia de mes; el criteri de final de mes i la política d'excepcions no es poden inventar. Això no invalida el registre manual de la decisió: guarda `DELETE_AFTER=NULL` per evitar purga indeguda.


### B5 · Necessitat prèvia d'InnoDB a la matrícula WEB per al bridge real

`DiscountEvidenceEnrollmentStager::stage()` consulta `information_schema.TABLES` i **rebutja** l'alta documental si `inscripcions` no és `InnoDB`, perquè exigeix bloquejos transaccionals `FOR UPDATE`. Els exports de l'esquema WEB llegat documentats a `documentacio/05-bases-de-dades/CATALEG-DEV-TEST-PRE-2026-10-10.md` descriuen `gestio` històric amb taules `MyISAM`, mentre que la nova BD `web` i `web_pre` tenen un pla de transició/estructura separada. El merge de #1117 **no executa** aquesta transició. És un requisit de dades i infraestructura, no un error que s'hagi de corregir debilitant els locks.

**Conseqüència:** no afirmar que l'alta documental és operativa a qualsevol instal·lació llegat; la política fallarà tancada fins a validar que la BD WEB real té `inscripcions` InnoDB amb índexs i dades reconciliades. La migració i la validació queden a la campanya d'entorn, sense cap alteració automàtica de la BD.

## C. Estat del recorregut revisat

| Recorregut | Font integrada? | Completitud |
|---|---|---|
| Alta UC107 V2, preflight document i càrrega WEB→SIF | Sí | Codi present, pegat MIME pre-POST pendent d'integrar |
| Custòdia privada, versió/bytes, permisos per expedient | Sí | Codi present; configuració i validació física ajornades |
| Revisió manual Secretaria, work/recovery/projector | Sí | Codi present; UI DEV restringida i validació ajornada |
| Denegació → nova oferta 0/1 → consentiment → pagament | Sí | Codi present; coherència transaccional per validar globalment |
| Lectura de descompte històric 5–8 (consulta directa i validació) | Sí | Codi present; lectura real amb rols actuals per validar globalment |
| Modal original i resta de Consulta alumne | Parcial | **Depèn de JS/backend absents a la carpeta canònica** |
| Purga real en producció | No activable al tall | Barrera deliberada + política de retenció no tancada |

**No es fa cap suposició que els 138 fitxers del merge equivalen a una aplicació Intranet completa.**

## D. Validació, deploy i traçabilitat

Per instrucció expressa, **NO S'HAN EXECUTAT** proves locals, PHPUnit/PHP, GitHub Actions, HTTP, MySQL, correu, navegació, desplegament o purga. Aquest estat continua **PENDENT DE VALIDACIÓ GLOBAL**. La reauditoria és estàtica i de repositori; no aporta certificació de prod, connexions ni dades reals.

**Conclusió formal:** `UC-116 — NUCLI DE CODI INTEGRAT A MAIN, AMB DEUTES CONFIRMATS DE CONSUMIDORS I RECONCILIACIÓ; VERIFICACIÓ/DESPLEGAMENT PENDENTS`. No marcar `IMPLEMENTACIÓ COMPLETA` en un inventari que inclogui tota la Consulta alumne sense la seva migració canònica. No executar duplicadament #1098, #1114 ni les PR propietàries ja consumides per #1117.
