# Estat vigent — 07/12/2026

**Correcció de vigència** CORR-DADES-WEB-SIF-2026-10-14-01, reconciliada amb main `596adf51808ac3d6af894368988190d54653233a`. Font: aclariment de la responsable del 14/10, reiterat el 07/12; [matriu P1](../../00-control/05-qualitat-i-cobertura/matriu-canonica-p1-web-pay-sif-2026-10-14.md), [PR #883](https://github.com/orgmeriemprismacat-del/verifactu/pull/883) i [PR #838](https://github.com/orgmeriemprismacat-del/verifactu/pull/838). No és una nova regla funcional o fiscal.

| Front | Estat vigent | Treball restant |
|---|---|---|
| Càrrega històrica inicial | **EFECTUADA segons la responsable; dump DEV del 13/10 poblat.** | No repetir la càrrega inicial. La cobertura total i PRE/PROD no es dedueixen del dump. |
| Conciliació històrica | **PENDENT de verificació completa** (no és una importació inicial). | Inventari per entorn, emissor i període; correspondències grup/UUID/origen/línia, duplicats, índexs, documents i estats. Revisió individual, sense `VERIFIED` massiu. |
| Writer de noves operacions | **IMPLEMENTAT I INTEGRAT A MAIN**: #838 fusionada el 15/10/2026, merge `9539fa74eddb3e400434df3e6d68ed56f3698fe5`. | Validar configuració, migració additiva, flags, workers, reintents, concurrència, productors i E2E per entorn. No duplicar el writer ni reemetre factura/cobrament. |

**Verificació estàtica (07/12):** existeixen a main `sif/src/Service/WebInvoiceRelationWriter.php`, `sif/src/Service/WebInvoiceRelationOutbox.php`, `sif/scripts/sync-web-invoice-relations.php` i `sif/database/migrations/2026_10_14_000001_add_web_invoice_relation_outbox.sql`. Vegeu [contracte operatiu del writer](WEB-SIF-FACT-RELS-WRITER-POSTCOMMIT-2026-10-14.md). No s'ha comprovat l'estat viu de MySQL ni l'activació, el desplegament o els resultats E2E; no s'ha executat cap script, DDL, backfill, flag o acció fiscal. No es tanca #561 ni UC-011 automàticament.

**SUPERADA PER aquesta actualització** la lectura actual de les referències d'octubre a #838 oberta/draft/no integrada i al writer absent de main. A continuació es conserva la nota original íntegra com a fotografia del 14–15/10; els seus estats i SHA no són els actuals.

---

# Migració històrica carregada i sincronització nova WEB–SIF

**ID de correcció:** CORR-DADES-WEB-SIF-2026-10-14-01.  
**Data:** 14/10/2026. **Tipus:** correcció de vigència documental, no nova decisió funcional, fiscal o de desplegament.  
**Baseline documental llegit:** `main` `7cb5a00398477989263df7ad8bc51eb1a85dcbe8`.  
**Origen:** aclariment explícit de Meriem en el fil «Migració presentada com a pendent»: «Les notes del 11/10 descriuen els dumps disponibles llavors. El dump del 13/10 ja està poblat. La sincronització nova continua sent un problema separat.»

## 1. Quina conclusió queda superada

**SUPERADA PER CORR-DADES-WEB-SIF-2026-10-14-01:** l'ús de les notes de l'11/10/2026 per descriure avui la càrrega històrica com a no executada, `WEB.fact_rels` com a buida o els dumps posteriors com si només continguessin DDL.

Les notes de l'11/10 es conserven com a fotografia dels exports disponibles aquell dia. No s'anul·len els seus resultats estructurals ni s'esborren els riscos identificats. El dump del **13/10/2026 ja està poblat**, segons la confirmació explícita de la responsable. La [matriu canònica P1](../../00-control/05-qualitat-i-cobertura/matriu-canonica-p1-web-pay-sif-2026-10-14.md), apartat 1.7, ja reconeix la migració de `WEB.fact_rels` com a efectuada.

**Contrast addicional del 15/10/2026 amb dumps disponibles a la biblioteca privada del projecte (sense reproduir dades personals):** `web_dev (2).sql` conté `INSERT INTO fact_rels` amb grup, UUID SIF i `SYNC_STATE=PENDING`. `sif_dev (3).sql` conté `INSERT INTO factura` amb registres `HISTORICAL/NO_VERIFACTU/SOURCE_CHANNEL=MIGRACIO`, `INSERT INTO fact_rels` amb origen `HISTORIC_WEB_FACTURES`, i registres en `factura_rectificacio` i `payment_transaction`. Un UUID mostral de `web_dev.fact_rels` també apareix a la secció de factures del dump SIF. **És evidència que les dades existeixen, no una conciliació fila a fila ni la demostració que totes les factures legacy han estat importades.** No es publiquen recomptes globals, identificadors personals, hashes d'exports o cobertura completa sense verificació. No hi ha hagut accés al MySQL viu ni a phpMyAdmin; un dump DEV no acredita PRE/PROD.

## 2. Tres estats diferents

| Àmbit | Estat que s'ha de reflectir | Què no se'n pot deduir |
|---|---|---|
| Càrrega històrica del dump del 13/10, inclòs el pont `WEB.fact_rels` | **Poblada / migració comunicada com a feta**. Preservar dades i identitats existents. | No repetir la càrrega inicial, buidar taules ni reinstal·lar el bootstrap per les notes de l'11/10. |
| Integritat i conciliació de l'històric | **Validació separada**, amb evidència per document/vincle i abast de dades identificat. | Poblat no equival a tot conciliat, `VERIFIED`, cobrat o desplegat. |
| Projecció de factures i rectificatives noves | **Circuit executable independent** de la càrrega històrica. | La migració feta no demostra que el writer, els reintents o la recuperació postcommit funcionin. |

`SYNC_STATE=PENDING` és estat de verificació del **vincle WEB–SIF**: no significa taula buida, factura pendent d'emetre, import impagat ni migració no executada. No marcar l'històric `VERIFIED` en bloc. Conservar les claus d'idempotència existents; una reconciliació ha de reutilitzar identitats compatibles i portar contradiccions a revisió, no sobreescriure-les silenciosament.

## 3. Writer nou: reutilitzar el front existent

La [PR #838](https://github.com/orgmeriemprismacat-del/verifactu/pull/838) ja conté el front de writer durable. Metadades consultades el 14/10/2026: **oberta, draft, `merged=false`**, branca `fix/web-sif-fact-rels-durable-writer-20261014`, HEAD `a34ace7af463409bf9fb43616672c80bd8edb37b`. Aquest estat és un tall i s'ha de reconsultar abans d'integrar.

La PR declara outbox SIF, worker CLI postcommit, reintents, conflictes i preservació de claus històriques. La llista de fitxers canviats identifica el writer, l'outbox, el runner, la migració additiva i les proves. **Aquesta revisió documental no n'audita ni certifica l'execució:** no dir «writer absent a tot el repositori», «integrat» o «E2E provat» a partir de la descripció de la PR. No implementar-ne un segon en aquest lot.

Es manté el [contracte de dades](CONTRACTE-WEB-FACT-RELS-GRUP-FACTURA-SIF-2026-10-11.md): WEB relaciona **grup–document**; SIF conserva **origen–línia**. El tipus canònic WEB és `RECTIFICATIVA`. L'antic `RECTIFICATION` del planificador és una discrepància de codi/contracte tractada al front del writer, no prova que els registres històrics continguin aquest valor ni autorització d'un reemplaçament massiu.

L'acceptació del writer ha de demostrar projecció durable i reintentable després del commit SIF, idempotència, conflictes i recuperació: **una fallada WEB no pot provocar una segona factura ni un segon pagament**. La correcció documental no activa flags, executa DDL, fa backfill ni modifica el writer de la #838.

## 4. Classificació P1 sense barrejar pendents

**A — Codi, integració i decisions:** revisar/consolidar el writer existent i els productors necessaris per als casos P1 actius; corregir els defectes funcionals que es demostrin. No declarar aquest treball resolt pel dump poblat, ni declarar-lo complet perquè hi ha classes o una PR. Els pendents exclusius de la intranet completa no invaliden automàticament tots els circuits WEB–PAY–SIF.

**B — Dades, configuració i proves d'entorn:** comprovar la integritat de les dades ja carregades, correspondències WEB/SIF/GESTIO, duplicats, índexs, àmbit any/emissor, procedència i documents; comprovar estats històrics i absència d'efectes fiscals nous per mera importació. Per al writer candidat: parella WEB/PAY del mateix entorn, permisos, configuració privada, migració additiva específica, dos workers, caigudes/reintents i E2E autoritzades. Un defecte de codi descobert en aquestes proves torna a A; B no l'oculta.

**Es retira únicament el fals pendent «fer la migració històrica inicial perquè el dump encara és buit».** No es tanquen automàticament la UC-011, la [issue #561](https://github.com/orgmeriemprismacat-del/verifactu/issues/561), la conciliació històrica, la #838 ni el GO P1. La transició productiva de `gestio` a la futura `web` té el seu abast i autorització propis; no queda completada per aquesta confirmació DEV.

## 5. Contrast amb `main` del 15/10/2026

El `main` consultat és `d3a7f647770f2b9995502af99eb3f537f4d0399d`, 255 commits després de la base de la PR #883 (`7cb5a00398477989263df7ad8bc51eb1a85dcbe8`). Els quatre fitxers documentals antics modificats per la PR conserven a aquest `main` el mateix SHA de blob de la base; aquesta nota encara no hi és. El REST de GitHub retorna per #883 `mergeable=true`, `mergeable_state=clean` en la consulta específica, encara que algunes respostes de metadades agregades mostren momentàniament un valor diferent. Aquesta coincidència de fitxers i l'estat clean **no substitueixen revisió semàntica, ni autoritzen merge/desplegament**.

El `main` consultat conté `WebInvoiceRelationProjectionPlan` i `WebSifInvoiceBridgePlanner`, però **no** els fitxers canònics `WebInvoiceRelationOutbox`, `WebInvoiceRelationWriter`, `sync-web-invoice-relations.php` ni la migració d'outbox de la #838. La #838 continua oberta/draft i no fusionada. Per tant, **no atribuir a `main` el writer nou** ni classificar-lo com a «totalment absent al repositori»: existeix a la branca de la PR #838 i requereix proves i revisió pròpies.

## 6. Traça i límits d'aquesta correcció

| Font revisada | Lectura correcta |
|---|---|
| [Pla del 11/10](PENDENT-MIGRACIO-FACTURES-HISTORIQUES-NO-VERIFACTU-2026-10-11.md) | Antecedent conservat. «PENDENT», «projecció buida» i «no executada» descriuen el tall antic, no el dump del 13/10. |
| [Tres circuits del 11/10](IMPLEMENTACIO-TRES-CIRCUITS-DEV-2026-10-11.md) | Resultats dels quatre exports antics. Els pendents de notificacions i `factura_log` continuen separats; no s'infereix que el dump nou els resolgui. |
| [Contracte WEB](CONTRACTE-WEB-FACT-RELS-GRUP-FACTURA-SIF-2026-10-11.md) | Cardinalitat i responsabilitats vigents; les afirmacions d'execució del 11/10 són històriques. |
| [Matriu P1](../../00-control/05-qualitat-i-cobertura/matriu-canonica-p1-web-pay-sif-2026-10-14.md) | Es concreta la separació ja registrada entre migració feta, conciliació i sincronització nova. No es reauditen totes les variants. |

**DOCUMENTAT:** correcció en la branca/PR que la publica, pendent d'integració mentre no es fusioni. **IMPLEMENTAT en aquest lot:** només documentació, cap canvi funcional. **PROVAT/VERIFICAT:** comparació amb `main` i inspecció puntual d'estructura i presència de registres als dumps WEB/SIF; no hi ha validació completa de contingut, integritat transversal, tests PHP/MySQL, SMTP, Redsys, AEAT o hosting. **DESPLEGAT:** no. No s'atribueix aquesta revisió a les proves antigues ni es concedeix autorització fiscal o operativa.

