# Continuació 24 — contractes històrics i diagnòstic INTRA

**Codi i comprovacions locals acreditats; dades en REVIEW.** L'[agregat verificable](migracions-4bd-2026-10-29/continuation-historical-handoffs-intra-c24.json) acompanya la [guia de preparació](../05-bases-de-dades/MIGRACIO-CONTRACTES-HISTORICS-I-POSTFLIGHT-INTRA-2026-10-30.md). Aquesta continuació completa contractes i diagnòstics concrets; no declara completa tota la migració ni acredita l'aplicació al hosting. Els 148 SQL SIF i els 90 passos pendents conserven els bytes.

## Històric econòmic UC011

El productor offline reutilitza els lectors i comprovacions existents i prepara els cinc CSV que espera el reconciliador propietari. No són equivalents als quatre exports anteriors d'identitat, material i lineage. Les 24 proves pures passen. També s'executen 10 casos amb els mètodes PHP reals del propietari: SourcePreflight::inspect i money via Reflection, sense constructor. Són comprovacions pures amb dades sintètiques: cap connexió, CLI propietària, reconstrucció o secret HMAC.

L'execució real del productor sobre els exports pinats acaba amb **sortida 2 i REVIEW**, conserva els cinc CSV i 284.182 files de literals originals. Els CSV contenen 118.703 inscripcions, 63.977 factures, 77.244 relacions, 12.056 pagaments i 12.056 assignacions. Les 146 relacions fora del CSV elegible es conserven al sidecar sense pèrdua. Hi ha cinc identificadors no ASCII amb ordre SQL no acreditat i una diferència de trim PHP/SQL; cap fila s'elimina per amagar-los. No s'emet manifest acceptat ni ordre d'execució. Els cinc CSV coincideixen amb R2; els seus bytes anteriors no es reetiqueten com a prova del codi R3. No s'adopta ni s'executa el writer de la PR #870.

## Còpia original i eina de regals existent

L'auditoria cobreix les 95 taules i 903 camps originals. Hi ha 74 còpies directes executables, 11 còpies base d'INTRA amb les derivacions governades, 7 exclusions i tres fronts diferenciats: paràmetres en revisió, facts_rels sota UC011 i factures amb contracte propietari. Les taules originals ja separen inscripcions, cursos, PACK i responsables de GRUP. Els snapshots, intents i journals actuals necessiten evidència de l'operació original; no es fabriquen amb tarifes presents o flags antics.

La còpia de gestio.regal manté els 21 camps i l'única destinació web_dev.regal. El servei de backfill existent queda inventariat amb tres destinacions SIF i pins del seu codi, en **EXISTING_OWNER_TOOL_REVIEW_ONLY**, automatic_data_write=false i autoritat d'execució no establerta. Les 23 proves de catàleg/planner passen, incloses quatre noves.

L'eina pot crear operacions PAID/BILLABLE, snapshots de preu amb impost EXEMPT/0, drets ACTIVE amb ISSUED_AT actual i events; també pot convertir una operació READY_FOR_PAYMENT, INTENT_CREATED o INVOICED a PAID. Aquests efectes requereixen revisió material, fiscal i d'autoritat UC017/UC018. No és una còpia neutra i no s'ha invocat.

## INTRA: temps, permisos i postflight

El diagnòstic compara un instant literal explícit, sense atribuir-li zona horària. Conserva el contracte inclusiu DATAI<=instant i (DATAF IS NULL o DATAF>=instant); diferencia solapament estricte i contacte de frontera. A 2026-10-30 00:00:00, la font té 91 entitats i 167 versions responsables: 90 entitats amb un candidat actiu i una sense grup/candidat, 35 grups multiversió, un parell amb solapament estricte i 79 contactes inclusius. La destinació inicial pinada és buida en aquestes dues taules. No es canvien dates, persones, permisos o FK.

La passada offline descobreix 226 proves: 213 PASS i 13 SKIP. Les 14 taules originals d'INTRA tenen 109 camps; 11 taules copiables sumen 1.896 files, amb els gates existents per a les tres dates zero, i les tres exclusions conserven 2.344 files d'origen. No hi ha un segon ETL d'entitats o builder RBAC.

MySQL acredita 18 transaccions de només lectura, 16 paràmetres temporals, 176 comparacions de mètriques i 80 comprovacions de NULL. El procés i el collector acaben amb 0; 21 pins es mantenen. La fixture nova té 17 taules i 37 files sintètiques: la preparació i quatre UPDATE acotats entre casos són DML de fixture; les transaccions de diagnòstic fan zero escriptures i conserven cel·les, metadades i comptadors. Les sis taules operatives noves mostren original=NULL encara que tinguin historial sintètic. Els límits físics NOTNULL i rang enter impossibles a la fixture es cobreixen només amb proves pures. No és una prova de tot l'ETL ni del hosting.

## Preparació conjunta i límits

La preparació completa acaba amb 0 en 417.107 s, amb 55 pins de runtime, 36 contractes i 83 evidències de classificació. Es conserven les 95 taules/903 camps, 60 lots, 3.075 candidates i 37 destinacions; els payloads coincideixen amb les continuacions anteriors. Les divergències es mantenen en revisió. Les 43 proves de bindings fixen 439 fonts i mantenen 86 rutes de domini i quatre responsabilitats tècniques compartides, amb zero aprovacions funcionals noves.

UC125 continua parcial: el DDL SIF de consentiment/event ja existeix; el model WEB subscriptors i l'adaptador de confirmació, baixa i propagació requereixen contracte propi. Mailing té còpia implementada: 16.058 files d'origen, 16.038 de destinació, 16.002 iguals, 20 absents i 36 divergents. Cap consentiment o data es deriva d'aquesta llista.

Es conserven la prova vermella real de la finestra de publicació UC011 i el primer harness de bindings fallit. La calibració antiga del CAST temporal retornava NULL amb avís 1292 per entrada invàlida; es corregeix abans del test natiu complet i no s'inventa una fallada d'execució completa anterior. Les proves C23 no es reetiqueten com a C24.

Cap SQL a BD reals, ledger manual, grant, seed, factura modificada o reemesa, cobrament, AEAT, hash fiscal, SMTP, activació, desplegament o merge. El lliurable prepara codi reproduïble; les revisions de dades, l'admissibilitat UC011 i l'aplicació controlada posterior mantenen els seus propietaris i gates.
