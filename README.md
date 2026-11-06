# VERI*FACTU / SIF PrisMa

**Actualització posterior al build C51 (06/11):** [acord explícit de la responsable](00-control/01-governanca/DEC-MIGRACIO-SIF-DEV-SUBSTITUCIONS-ACOTADES-2026-11-06-01.md) per substituir únicament els cinc triggers i dos CHECK de la via DEV delimitada. L’excepció general està aprovada; cada destí encara exigeix revisió actual del servidor/pla i permís extern vinculat. Cap SQL real executat, activació, desplegament o merge.

La font executable qualificada continua essent el commit `1ab5b6493a00a7bcecf24f4ee03998f1e399c534`, ZIP SHA-256 `76ecf74acb8bfee812ec9eea6135d30aeeac8c91bd34850776f0c465d21b3cde` i perfil `current91-c51` SHA-256 `e6d5d88bfcd755f2b673a4020c4f80a1db27bee4f09a5f7bf5ab5eaeee5d6302`. Un HEAD documental posterior no substitueix aquests bytes.

**Text històric qualificat al build:** es conserva íntegrament a continuació. La seva pendència d’aprovació queda SUPERADA només per l’excepció finita d’aquests set objectes; el permís del pla físic concret i la resta de límits continuen vigents.

**C51 — via d’aplicació preparada (06/11):** [guia d’aplicació controlada de les quatre BD](documentacio/07-operacio-i-desplegaments/GUIA-MIGRACIO-4BD-C51-APLICACIO-2026-11-06.md). Mateix MigrationRunner i ledger, sense seeds; substitucions limitades a cinc triggers i dos CHECKs amb permís explícit vinculat al destí. Preparació i assaig separats de l’aprovació pendent de l’excepció a DEV; cap SQL real ni activació. C50 es conserva com a reproducció anterior.

**Continuació C50 (05/11; preparació qualificada en branca):** [guia ordenada de migració de les quatre BD](documentacio/07-operacio-i-desplegaments/GUIA-MIGRACIO-4BD-C50-2026-11-05.md). La preparació C50 està qualificada amb la font i el perfil finals R7: 171 proves de font/comparador, prepare, verify i comparació offline completats amb sortida 0. Els vuit productors natius, en els contextos reals C46/R3/R4/R5, acrediten 374 documents SIF (335+39), 368 vincles WEB, nou anotacions de duplicats i tres de llinatge; el lector global acredita 64.351 identitats exactes. El postflight final de les quatre BD ha acabat en REVIEW vàlid (sortida 2), amb els complements de preservació i rols coneguts acotats a la guia; el report genèric i els seus recomptes desconeguts es conserven. Les 121 SL continuen només a GESTIO, sis vincles WEB resten ajornats i els 31 casos administratius coneguts continuen protegits. Els segells de transport i extracció són externs al ZIP. DEV, CI remota, hosting i el guard no lliscant del prefix superior a 14 requereixen els controls posteriors revisats. Aquesta qualificació no recertifica tot el material fiscal antic ni implica que totes les taules estiguin poblades.

Les entrades C46–C49 següents conserven el seu tall històric; els «39 en revisió» d’aquell tall ja no descriuen l’estat de preparació actual.

**Continuació C46–C49 (05/11):** [guia vigent de reproducció i traspàs](documentacio/07-operacio-i-desplegaments/GUIA-REPRODUCCIO-MIGRACIO-4BD-C46-2026-11-05.md). Mateix MigrationRunner, importador UC011 i pont documental; cinc cohorts separades de 72+10+243+2+8 casos qualificades en laboratori. Dels 495 buits d’identitat: 335 preparats i provats localment, 39 en revisió i 121 SL conservats només a GESTIO. Preparació reproduïda i 19 passos offline locals superats; això no acredita aplicació DEV, totes les dades migrades ni CI remota. Les entrades anteriors conserven el seu tall històric.

**Continuació C45 (05/11):** [pont documental històric i revisions](documentacio/07-operacio-i-desplegaments/MIGRACIO-PONT-HISTORIC-I-REVISIONS-C45-2026-11-05.md). Mode acotat dins del writer/outbox existent per als 72 casos, perfil pur de deu R addicionals i integració de dos commits de main. La qualificació de material deixa 292 revisions; els reports C43/C44 es conserven. Preparació i proves locals separades de l’aplicació real, CI i hosting.

**Continuació 44 (empaquetat reproduïble):** [kit privat i reproducció offline](documentacio/07-operacio-i-desplegaments/MIGRACIO-KIT-REPRODUCCIO-C44-2026-11-04.md). Conserva el nucli C43 i els 90/58 pins; afegeix les fonts i la procedència externa necessàries per regenerar i verificar els artefactes. Preparació, postflight REVIEW, assaig natiu i traspàs real són estats separats. Reproducció real completada: 860 artefactes comparats (856 idèntics i 4 metadades validades); postflight independent REVIEW. Cap aplicació DEV.

**Continuació 43 vigent (04/11):** [guia ordenada de traspàs](documentacio/07-operacio-i-desplegaments/MIGRACIO-TRASPAS-CONTROLAT-C43-2026-11-04.md). Paquet offline de860 artefactes verificat; mateix MigrationRunner amb149 fonts i registre natural. En laboratori:65 factures amb permís acotat i7 R ordinàries importades/repetides, històric i comptadors preservats. [Pont documental WEB pendent d'UC011](documentacio/05-bases-de-dades/MIGRACIO-CONTRACTE-PONT-DOCUMENTAL-HISTORIC-UC011-2026-11-04.md),302 casos materials en revisió i121 SL excloses de SIF. Cap migració DEV, desplegament o validació de hosting acreditats.

**Antecedent C41 (preparació, 04/11):** [cobertura històrica i assaig complet](documentacio/05-bases-de-dades/MIGRACIO-COBERTURA-HISTORICA-I-ASSAIG-COMPLET-2026-11-04.md). Preparació opt-in dels 495 buits de vinculació original SIF amb els mateixos productors UC011; 121 SL de 2015 excloses de SIF i conservades només a GESTIO-DEV. C40 és un subconjunt. Assaig incremental complet EN CURS, sense resultat global, aplicació DEV o validació del hosting acreditats.

**Antecedent C40 (04/11):** [permisos coneguts i preparació de les factures originals](documentacio/05-bases-de-dades/MIGRACIO-ROLS-CONEGUTS-I-REVISIO-65-FACTURES-2026-11-04.md). 737 candidats de permisos amb READ de navegació i quarantena; opció explícita `--prepare-invoice-migration` per a 65 còpies administratives només absents i 64 JSON PROCESS del migrador històric UC011 existent. Una R continua amb classificació pendent; cap refund executat, aplicació DEV o merge a main. [Guia ordenada](documentacio/05-bases-de-dades/MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md). [Proves C40](documentacio/05-proves-i-evidencies/MIGRACIO-ROLS-I-FACTURES-PROVES-2026-11-04.md).

**Antecedent39 (04/11):** [integració de main a #1410 i postflight complet](documentacio/05-bases-de-dades/MIGRACIO-INTEGRACIO-MAIN-I-POSTFLIGHT-COMPLET-2026-11-04.md). Operació WEB UC118 dins el mateix runner, preservació SIF/WEB i pendents ACL/factures explícits. Preparació i proves locals, sense dades DEV aplicades ni merge a main.

**Antecedent38 (04/11):** [consolidació de branques i tancament tècnic](documentacio/05-bases-de-dades/MIGRACIO-CONSOLIDACIO-I-TANCAMENT-PENDENTS-2026-11-04.md). Historials preservats, cinc resolucions revisades i14 polítiques ja acreditades reflectides al catàleg:146 destins coneguts/155 revisions. Sense aprovació material, dades DEV aplicades o merge a main.

**Antecedent37 (03/11):** [actualitzar les còpies no fiscals amb els originals aportats](documentacio/05-bases-de-dades/MIGRACIO-ACTUALITZACIO-NOFISCAL-DES-DELS-ARXIUS-2026-11-03.md). Autoritat expressa C37; abans/després privat, mateix runner i guards, PK/IDPAG preservats i tercer estat en revisió. UPDATE separat dels INSERT; factures, configuració i permisos protegits. Preparació per a aplicació posterior.

**Antecedent36 (03/11):** [revisió final i perfil global vinculat al servidor](documentacio/05-bases-de-dades/MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md). El runner exigeix també UUID al perfil global; la intranet GESTIO retirada queda preservada/exclosa segons EXEC04. Guia amb fases INTRA i diagnòstic ACL complet. Quatre proves amb dos MySQL8.0.40 reals, només laboratoris sintètics; cap aplicació DEV.

**Antecedent35 (03/11):** [contracte UC011 consolidat i paquet requalificat](documentacio/05-bases-de-dades/MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md). Tres fitxers exactes de #1410 actualitzen el contracte de nou fonts afcda, separat del perfil de factures126b/32 pins. Suite propietària existent:146/146 proves natives amb fixtures sintètics. Mateix preparador, MigrationRunner i ledger; dades i aplicació real pendents.

**Antecedent34 (01/11):** [plans vinculats al servidor i transport del paquet preparat](documentacio/05-bases-de-dades/MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md). Quatre executors existents incorporen BD/UUID al pla revisat i rebutgen un altre servidor abans del lock. Plans antics regenerats i postflight additiu complet obligatori; SQL canònics i política de dades conservats. Preparació i transport privats, sense aplicació real.

**Antecedent33 (01/11):** [preparació, materials i verificació del paquet complet](documentacio/05-bases-de-dades/MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md). El mateix preparador verifica un paquet generat o transferit amb SHA extern, pins i tots els artefactes; sense connexió ni aplicació. Plantilla documental sense secrets i funcions de destins aclarides. L’encàrrec actual és preparar; dades i aplicació real continuen separades.

**Antecedent32 (31/10):** [inventari de tots els destins i instruccions completes](documentacio/05-bases-de-dades/MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md). El mateix planificador enumera 301 taules previstes; la cobertura de 95 fonts no acredita totes les dades de destí. El mateix runner de lots admet servidors diferents amb perfils complets per esquema i UUID esperat. Polítiques de població i revisions materials pendents explícites; cap migració real o activació.

**Antecedent31 (31/10):** [procediment únic, preparació tancada i gates](documentacio/05-bases-de-dades/MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md). Contracte WEB de35 operacions i diagnòstic GESTIO de 13 actives/opcionals qualificats.95 fonts/903 camps,31 polítiques i20 regles amb mecanisme o exclusió explícita; revisions materials i aplicació separades. SIF>14 continua LAB-ONLY; cap SQL real a DEV/producció o merge.

**Antecedent30 (31/10):** [postflight offline unificat](documentacio/05-bases-de-dades/MIGRACIO-POSTFLIGHT-OFFLINE-UNIFICAT-2026-10-31.md). El preparador compon còpies, referències, factures administratives i RBAC estricte sobre quatre exports explícitament pinats. Report vàlid en REVIEW, sense autoritat d’aplicació; permisos postcòpia i dades materials pendents. Mateixos 148 SQL, MigrationRunner i ledger; cap SQL real, activació o merge.

**Antecedent29 (30/10; comparació temporal conservada per C30):** [equivalència temporal en la conciliació](documentacio/05-bases-de-dades/MIGRACIO-CONCILIACIO-EQUIVALENCIA-TEMPORAL-2026-10-30.md). Els generadors i el dossier reutilitzen el comparador del runner també per a files preexistents. Preparació offline completa revalidada; 976 divergències reals continuen en revisió. Mateixos 148 SQL, MigrationRunner i ledger; cap SQL real, activació o merge.

**Antecedent28 (30/10; integritat conservada per C29):** [integritat del paquet preparat](documentacio/05-bases-de-dades/MIGRACIO-INTEGRITAT-PAQUET-PREPARAT-2026-10-30.md). El preparador vincula els productes de cada etapa i revalida el conjunt abans/després de publicar el report. Dos guards UC010 consolidats selectivament; mateix MigrationRunner, ledger i 148 SQL. Proves locals i dades en revisió; cap SQL real, activació o merge.

**Antecedent27 (30/10; cobertura dels productes completada per C28):** [preflight compartit i integritat del report](documentacio/05-bases-de-dades/MIGRACIO-PREFLIGHT-COMPARTIT-I-INTEGRITAT-REPORT-2026-10-30.md). La CLI qualifica fonts, estructura i contractes abans de generar dades, i revalida el seu marcador final després de publicar-lo. Commits externs del guard preservats; mateix MigrationRunner, ledger i 148 SQL. Les revisions de dades continuen obertes; cap SQL real, activació o merge.

**Antecedent26 (30/10; preflight només de hashes superat parcialment per C27):** [preparació unificada del handoff UC011](documentacio/05-bases-de-dades/MIGRACIO-PREPARACIO-UNIFICADA-I-HANDOFF-UC011-2026-10-30.md). El preparador general reutilitza el productor dels cinc CSV dins scope=all, amb pins i comprovació del paquet final. Es conserven els quatre CSV d’identitat, material i perfil seleccionat. Dades en revisió; cap importació habilitada, SQL real, canvi de ledger, activació o merge.

**Antecedent25 (30/10; orquestració separada superada parcialment per C26):** [transport UC011 i revisió d’identitats](documentacio/05-bases-de-dades/MIGRACIO-TRANSPORT-I-REVISIO-IDENTITAT-UC011-2026-10-30.md). El preparador emet els cinc CSV i el manifest compatibles amb el lector existent, amb tots els literals conservats. Les 81 identitats no qualificades continuen en revisió; cap importació habilitada. Mateix MigrationRunner, ledger i 148 SQL. Cap SQL real, activació o merge.

**Antecedent24 (30/10; criteri de manifest superat parcialment per C25):** [contractes històrics UC011, postflight temporal INTRA i inventari de transformacions](documentacio/05-bases-de-dades/MIGRACIO-CONTRACTES-HISTORICS-I-POSTFLIGHT-INTRA-2026-10-30.md). Cinc exports privats per al reconciliador existent, amb REVIEW sense manifest acceptat als casos no qualificats; ETL INTRA reutilitzat i permisos sense falsos recomptes d’origen. Els 148 SQL i el ledger es conserven. Cap SQL real, importació fiscal, activació o merge.

**Antecedent23 (30/10):** [lectures qualificades, represa ordinària dashboard i revisió de responsabilitats](documentacio/05-bases-de-dades/MIGRACIO-LECTURES-QUALIFICADES-I-REPRESA-DASHBOARD-2026-10-30.md). Mateix MigrationRunner/ledger,148 SQL i plans88/89/90 conservats. Validació DDL/INSERT abans dels filtres, errors de lectura bloquejats i progrés físic qualificat abans del registre. Cap SQL a DEV, seeds, importació fiscal, activació o merge.

**Antecedent22 (30/10):** [guard de capacitat UC090 al runner ordinari, diagnòstic PACK i postflight WEB](documentacio/05-bases-de-dades/MIGRACIO-GUARD-ORDINARI-I-POSTFLIGHT-PACK-2026-10-30.md).148 SQL i plans88/89/90 conservats; mateix runner/ledger. La revisió de components PACK no modifica preus, marcadors o IDs. Només laboratori i fitxers privats; cap SQL real, seeds o activació.

**Antecedent21 (30/10):** [auditoria del baseline, reconciliació additiva i estat de dades](documentacio/05-bases-de-dades/MIGRACIO-SIF-BASELINE-ESTRUCTURA-I-DADES-2026-10-30.md).148 fonts/58 inicials/90 pendents; mateix MigrationRunner i ledger. Els52 CHECKs absents del baseline es reconcilien amb una migració nova; els146 SQL originals es conserven. Només proves locals, cap SQL a DEV, seeds o activació. Les continuacions anteriors mantenen el seu abast històric.

**Migracions, antecedent20 (30/10):** [procediment consolidat](documentacio/05-bases-de-dades/MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md) i [estructura SIF1–89, transicions CHECK, UC090 i dependències](documentacio/05-bases-de-dades/MIGRACIO-SIF-TRANSICIONS-CHECK-I-COMPLECIO-ESTRUCTURA-2026-10-30.md). Mateix MigrationRunner/ledger; 146 SQL conservats i una correcció additiva nova. Preparació i proves locals; per sobre14 només laboratori. Dades divergents, propietaris i aplicació posterior separats; cap migració real ni certificació del hosting.

**Antecedents superats com a via d'aplicació:** [quatre SQL autònoms](documentacio/05-bases-de-dades/MIGRACIO-NOMES-ESTRUCTURA-SQL-2026-10-29.md) i [paquets per BD](documentacio/05-bases-de-dades/MIGRACIO-ESTRUCTURA-PER-BD-2026-10-29.md). Es conserven per traçabilitat; el DDL SIF autònom no es coordina amb guards/ledger i no s'ha d'aplicar.

**Conciliació entre servidors sense accés SSH:** [SQL de només lectura per a cada BD, 8 exportacions CSV i reconciliador Python provat localment](documentacio/05-bases-de-dades/diagnostics/exports_4bd_2026_10_11/README.md). Els 4 exports originals són DDL, no registres de negoci; no reutilitzar JOIN inter-BD si WEB, PAY i INTRANET són servidors diferents.

**Implementació dels tres circuits (11/10/2026):** [notificacions SIF→INTRANET, pla de ponts WEB i custòdia `factura_log`, amb estat exacte i proves pendents](documentacio/05-bases-de-dades/IMPLEMENTACIO-TRES-CIRCUITS-DEV-2026-10-11.md). Aquest codi és **en branca** i no certifica una execució E2E ni un desplegament.

**Revisió dels ponts amb PHP i diagnòstic de només lectura:** [auditoria WEB–SIF–INTRANET–GESTIÓ](documentacio/05-bases-de-dades/AUDITORIA-PONTS-PHP-4-BD-2026-10-11.md), [mapa detallat amb Mermaid](documentacio/05-bases-de-dades/MAPA_RELACIONS_4_BD_DEV_2026-10-11.md), [inventari històric de taules (text processat)](documentacio/05-bases-de-dades/historic/inventari_taules_4bd_dev.source597.txt), [inventari històric de FKs i ponts (text processat)](documentacio/05-bases-de-dades/historic/inventari_relacions_4bd_dev.source597.txt) i [SQL read-only de contrast](documentacio/05-bases-de-dades/diagnostics/2026_10_11_4bd_cross_db_preflight_readonly.sql). Encara no hi ha evidència de resultats MySQL d'aquestes consultes.

**Foto física de les quatre BDs DEV, 11/10/2026:** [mapa de relacions i discrepàncies](documentacio/05-bases-de-dades/MAPA-RELACIONS-4-BD-DEV-2026-10-11.md). `sif_dev` 90 taules, `web_dev` 67, `intra_dev` 17 i `gestio_dev` 13; aquest mapa distingeix FK reals i referències entre serveis.

**Catàleg complet PAY/SIF (89 taules declarades):** [diccionari funcional per taula, relacions i migracions](documentacio/05-bases-de-dades/DICCIONARI-FUNCIONAL-SIF-DEV-2026-10-11.md), complement dels annexos de columnes. Per a una `sif_dev` **buida**: [bootstrap SQL preparat, encara pendent de prova MySQL](sif/database/bootstrap/sif_dev_full_2026-10-11.sql).


> **Bases de dades (confirmació 10/10/2026):** [Mapa de bases de dades i entorns confirmats](documentacio/05-bases-de-dades/CATALEG-DEV-TEST-PRE-2026-10-10.md). PAY = `sif_dev`/`sif_test`/`sif_pre`/`factures`; WEB = `web_dev`/`web_pre`/`gestio`; INTRANET = `intra_dev`/`intra_pre`/`intranet_prisma`. WEB i INTRANET **no tenen un esquema TEST independent confirmat**. Aquesta informació és de nomenclatura, no acredita el desplegament ni la configuració efectiva.

Repositori tècnic i documental del projecte de centralització de facturació, cobrament i traçabilitat fiscal de PrisMa, amb el **SIF de `pay.prisma.cat`** com a nucli de confiança.

Aquest repositori ja no és només un “projecte pont” documental: conté **codi executable, model de dades, migracions, APIs, workers, proves, documentació funcional, UML, auditories, evidències i còpies legacy de contrast**.

> **Estat:** projecte en desenvolupament i auditoria. La presència de codi, una fitxa o una prova no implica desplegament a producció ni autorització de posada en marxa.

## Objectiu

El projecte busca substituir progressivament les escriptures fiscals i de cobrament disperses entre web, intranets i scripts legacy per una frontera centralitzada:

```text
web / ecommerce / intranet / portals
                 |
                 v
        adaptadors autenticats
                 |
                 v
        SIF · pay.prisma.cat
  factures · cobraments · Redsys
  documents · traça · incidències
                 |
                 v
          BD fiscal / AEAT
```

Principis: immutabilitat fiscal, rectificació en lloc d'edició destructiva, numeració central, cadena de hash, idempotència amb comparació de payload, cues i reintents, auditoria append-only i reconciliació amb sistemes legacy.

**Regla transversal de treball (11/10/2026):** totes les decisions aprovades han de quedar documentades i versionades al GitHub, no solament a les converses. Llegir [protocol de decisions](00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md), [registre canònic](00-control/01-governanca/registre-decisions.md) i [decisions de fraccionament](00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md) abans de modificar els fluxos corresponents. Una decisió en una PR oberta no és encara el contracte integrat a `main`.

## Fonts de veritat

| Àmbit | Font principal |
| --- | --- |
| Codi SIF executable | `sif/` |
| Codi dels canals | `web/`, `intranet/`, `intranet-tutor/`, `intranet-alumne/` |
| Model físic | `sif/database/migrations/` |
| Proves executables | `sif/tests/` i workflows de `.github/` |
| Estat i decisions del projecte | `00-control/` |
| Documentació funcional i fiscal històrica pendent de validar | `documentacio-pendent-validacio/` |
| Fitxes funcionals UC | `documentacio-pendent-validacio/06-fitxes-funcionals/` (històric, pendent de revalidar) |
| UML i auditories UC | `documentacio-pendent-validacio/07-uml-integrat/` (històric, pendent de revalidar) |
| Evidències versionades | `documentacio-pendent-validacio/09-evidencies/` i `documentacio-pendent-validacio/09-proves-qa/` (històric) |
| Codi anterior per contrast | `codi-drive/` |
| Planificació de treball | Trello en directe; el repo només en conserva regles i mapes no sensibles |

## Estructura del repositori

- `sif/`: **nucli executable** del SIF: domini, serveis, repositoris, API, scripts, migracions i proves.
- `web/`: canvis de la web pública i adaptacions dels fluxos de confirmació/pagament cap a PAY.
- `intranet/`: canvis de la intranet de gestió.
- `intranet-tutor/`: canvis del portal de tutors i col·laboradors.
- `intranet-alumne/`: canvis del portal de l'alumne.
- `original/`: referència històrica immutable.
- `documentacio/`: contingut revisat, classificat segons el seu [índex](documentacio/README.md).
- `documentacio-pendent-validacio/`: documentació històrica conservada, encara no revalidada. Els dossiers revisats es publiquen progressivament a `documentacio/04-casos-us/UC-XXX/`, amb estat i evidències diferenciats.
- `00-control/`: estat del projecte, decisions, planificació, auditories i criteris de seguiment.
- `codi-drive/`: còpies de sistemes actuals/històrics per contrastar integració i migració; **no és el nou SIF desplegable**.
- `.github/`: automatització CI i controls del repositori.

Els canvis es fan a la carpeta de l'aplicació corresponent; `codi-drive/` serveix
per comparar, sense editar-lo ni desplegar-lo. La promoció de codi és selectiva:
les carpetes dels canals poden ser parcials i no impliquen una release completa.
Les instruccions persistents per treballar-hi són a [AGENTS.md](AGENTS.md).

Apache (el seu executable s'anomena `httpd`) i MySQL són eines del servidor i de
proves. FileZilla és el client de transferència de fitxers. No són carpetes
d'aplicació del projecte. Els binaris descarregats, bases de dades sintètiques i
paquets generats van a `.codex-temp/`, exclosa de Git, i es retiren en acabar.
Les regles `.htaccess`, plantilles de `sif/config/` i proves sí que són fonts
versionades. No s'ha de pujar `.codex-temp/` al hosting.

Separació WWW/PAY: [arquitectura i verificació](documentacio/01-arquitectura-i-context/SEPARACIO-WWW-PAY-2026-10-11.md)
i [procediment PAY-DEV](documentacio/07-operacio-i-desplegaments/DESPLEGAMENT-PAY-DEV-2026-10-11.md).

## Estat: com s'ha de llegir

Per a qualsevol cas d'ús o component s'han de separar almenys cinc dimensions:

1. **Documentat** — hi ha requisit, fitxa o decisió.
2. **Implementat** — existeix codi executable integrat.
3. **Provat** — hi ha prova automatitzada o validació reproduïble.
4. **Evidenciat** — el resultat està vinculat a commit/CI/preproducció o evidència conservada.
5. **Desplegat** — s'ha aplicat a l'entorn corresponent.

No s'ha de deduir un estat dels altres. Una fitxa completa no prova implementació; una suite verda no acredita producció; un `GO` tècnic no és una autorització operativa.

## Casos d'ús i paquet documental objectiu

El catàleg manté **142 IDs/variants UC canònics**. Cada UC ha de poder traçar, quan aplica:

```text
UC-XXX
├── fitxa funcional
├── fitxa integrada / cas d'ús ACTUAL i FINAL
├── diagrama de classes ACTUAL / FINAL
├── diagrama de seqüència ACTUAL / FINAL
├── activitats ACTUAL / FINAL per pàgina o apartat
├── auditoria i matriu de traçabilitat
├── codi / migracions / API afectades
├── proves
└── evidències
```

L'objectiu no és fabricar diagrames perquè sí: cada peça ha de distingir **què existeix avui**, **què és el disseny final** i **què queda pendent**.

## Desenvolupament i proves

Punt d'entrada tècnic: [`sif/README.md`](sif/README.md).

Per a proves locals, migracions i preflight: [`sif/tests/README.md`](sif/tests/README.md).

Els resultats de CI i les evidències datades són fotografies d'un commit concret. Per decidir si un canvi es pot integrar o desplegar, cal contrastar sempre el **commit actual** amb els checks corresponents.

## Documentació

Documentació revisada per UC: [`documentacio/README.md`](documentacio/README.md). Documentació històrica pendent de validació: [`documentacio-pendent-validacio/README.md`](documentacio-pendent-validacio/README.md). La migració i validació són selectives; la presència d'un dossier a `documentacio/` no acredita per si sola el tancament de la UC.

Les carpetes `*_2026-..`, documents datats i snapshots es conserven com a història/evidència. No substitueixen els documents vius sense una indicació explícita.

## Control del projecte

Punt d'entrada: [`00-control/README.md`](00-control/README.md).

Trello és la font de treball en directe. Els README de control no han d'intentar congelar recomptes massius que queden obsolets: han de descriure taxonomia, propietat de les tasques, traçabilitat i criteris.

## Legacy

[`codi-drive/README.md`](codi-drive/README.md) documenta les còpies de web, intranets i altres sistemes. Aquestes còpies serveixen per entendre comportament actual, detectar mutacions que s'han de retirar i validar la transició al SIF.

**Legacy no és autoritat del disseny final** i no s'ha de desplegar des d'aquest directori.

## Criteri de tancament

Una peça no es considera completa només perquè existeixi. El tancament real exigeix, segons l'abast:

- requisit i decisions resoltes;
- codi integrat a `main`;
- model/migracions coherents;
- permisos i seguretat verificats;
- proves unitàries/integració/E2E pertinents;
- evidència vinculada al commit;
- documentació i UML actualitzats;
- preproducció quan sigui necessària;
- i, separadament, decisió formal de desplegament/activació.

## Històric del projecte pont

Els mecanismes antics de “xat pont”, recuperació de converses i snapshots es mantenen a `00-control/` com a **històric de gestió del coneixement**. Ja no defineixen la identitat principal del repositori.
