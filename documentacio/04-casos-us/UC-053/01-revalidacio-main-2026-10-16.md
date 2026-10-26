# UC-053 — Revalidació de main i resultats de projecció (16/10/2026)

**PARCIAL / NO-GO.** Auditoria nova del recorregut detectar/investigar/resoldre divergències SIF–WEB/llegat. El canvi executable d'aquest lot corregeix només el recompte d'un resultat de projecció no persistit. No implementa un segon reconciliador ni autoritza reparacions, migracions o activacions.

## Tall i fonts consultades

| Font | SHA fixat / estat al tall |
| --- | --- |
| main | `ac7ca979e6e9019bf425f60054038c9f60a8b6d4` |
| #918 inspector UC-053 | `cc978ddd4b160e174550ae29a6935f50f4d6ab03`, OPEN, no integrada |
| #980 diagnòstic CSV quatre BD | `3a36a882a924dfd9f4b029fc54b73cb12f0305c0`, OPEN, no integrada |
| #946 resum postcommit UC-047 | `fd058ee01f7279bb1d7ba51ba54f81b7560c2b69`, OPEN, no integrada |
| #926 identitat del lot UC-082 | `0c33b573b661196fa3bace191b8d53b3e5dbd2fe`, OPEN, no integrada |
| #916 conciliació TPV UC-025/a | `8470a7c303087fa778470cadc4a56d7abceb9968`, OPEN, no integrada |
| #883 migració històrica vs sincronització nova | `6a109a837d86187440950c818f682768c66928a6`, OPEN |
| #838 writer/outbox WEB.fact_rels | MERGED, merge `9539fa74eddb3e400434df3e6d68ed56f3698fe5` |

Llegits `AGENTS.md`, `README.md`, `documentacio/README.md`, `sif/README.md`, registre canònic de decisions, protocol **DEC-GOV-2026-10-11-01**, plantilla PR, `sif/config/ENVIRONMENTS.md`, contracte [WEB.fact_rels](../../05-bases-de-dades/CONTRACTE-WEB-FACT-RELS-GRUP-FACTURA-SIF-2026-10-11.md), fitxa i UML històrics UC-053, dossier i comentaris de #918 i deltes de #980. Els SHA de contingut PHP/Python executats consten a l'[evidència](2026-10-16-evidencia-cobertura.json).

La fitxa històrica continua `STRUCTURED_DRAFT_NEEDS_CASE_REVIEW / NOT_COMPLETE`. Les enumeracions de persistència i notificacions de la fitxa són objectiu, no escriptures automàtiques exigibles a aquest diagnòstic offline. El SIF conserva l'autoritat fiscal/econòmica; el pont WEB és grup-document, no atribució individual ni prova de cobrament. Cap nova política fiscal o de reparació queda aprovada.

## Recorregut comprovat i errors

| Pas / consumidor | Comportament acreditat al codi | Límit o recuperació |
| --- | --- | --- |
| Redsys → `RedsysLegacySyncingProcessor` | Delega settlement al processor; separa deute retirat, rebut compartit, CURS i `legacy_sync` PACK/GRUP/resum | No extrapolar una projecció especialitzada a tot UC-053. #946 porta els guards postcommit del resum; no tocar-los aquí |
| `LegacySyncService::syncAfterSifSuccess` → repositori | Actualitza `inscripcions.FACTURA_RELACIONADA` amb COALESCE i afegeix marcador UUID a OBSERVACIONS; REGAL només marcador | UUID ja present evita repetir nota però també pot retenir un estat antic. COALESCE pot conservar un grup incompatible; no prova row matching ni convergència. #946 és propietària del verificador |
| `RedsysCallbackWorker` | Valida èxit i UUID factura/pagament abans de PROCESSED; 409/422 → INCIDENT, altres errors → RETRY fins màxim; incident amb journal | Lock DS_ORDER i fencing abans del processor. Recuperar per la via autoritzada; no repetir factura/CHARGE per compensar una projecció fallida. Inspecció estàtica, no E2E |
| Outbox SIF → `sync-web-invoice-relations.php` → `WebInvoiceRelationWriter` | Claim amb lease; llegeix factura/orígens SIF, bloqueja grup WEB i crea/verifica `WEB.fact_rels`; rectificatives via `factura_rectificacio` i origen original | DomainException → REVIEW_REQUIRED; incidència tècnica → RETRY; sense origen explícit → SKIPPED. `finish` exigeix token i lease vigents i desa event. No transacció distribuïda |
| Resultat del worker WEB | Abans: si `finish=false`, encara incrementava DONE/RETRY/REVIEW_REQUIRED/SKIPPED i `processed` | **Corregit aquí:** incrementa `lease_lost`, no compta un resultat no persistit i continua amb el següent claim. Conserva el log existent i tota la SQL/fencing. Un write WEB pot haver acabat abans de perdre el lease; el recompte no nega aquest efecte |
| HTTP `POST /api/payments/reconcile.php` | HMAC intern, rols configurats, acció `reconcile_tpv_file`; servei/repositori TPV persisteixen runs/items | És conciliació TPV_FILE/REDSYS, no coordinador UC-053. Precisió/replay són a #916; no duplicar-los |
| CLI #918 → inspector | Només stdin JSON, identitats `factura` → relacions INSCRIPCIO → inscripció; `uc053_complete=false`, NOT_VERIFIED; exit 3 diagnòstic, 2 invàlid | No SQL, imports, WEB.fact_rels, autorització HTTP ni reparació. El bucle d'items només recorre relacions existents: omissions reproduïdes més avall |
| Diagnòstic quatre BD | CSV locals de fonts separades; main té comparació de tipus antic per R1 | #980 corregeix RECTIFICATION → RECTIFICATIVA. Les mètriques estructurals no proven saldo, procedència rectificativa ni convergència |

**Documents/notificacions:** no hi ha emissió PDF/XML, cua AEAT ni correu executats pel diagnòstic #918 o per aquesta prova. El worker del pont no crea factura, pagament ni dret de descàrrega. El journal d'incidències del worker Redsys i els events de projecció són peces existents, no un workflow UC-053 de resolució/notificació verificat.

**Absència delimitada:** als arbres canònics SIF/INTRANET revisats no s'ha acreditat el coordinador general UC-053 amb lectura de dues fonts, decisió autoritzada, reparació i tancament per relectura. Hi ha reconciliadors especialitzats (TPV, AEAT, baixes, USOC, etc.); no es declaren inexistents. La presència de `reconciliation_run/item` a la migració de setembre no implementa el coordinador: la clau única del run i UUID_ITEM no dedupliquen per si sols una discrepància equivalent ni preserven una resolució durant un retry.

## Consolidació i procedència

| Fitxer o família necessària | Classificació i actuació |
| --- | --- |
| `sif/scripts/sync-web-invoice-relations.php` | **ADAPTAT** des de main blob `0f439056fd5691c8b6dba5119ada4f8af6291a10` (veure hash exacte a evidència). Només recompte després de `finish`; conserva preflight, flags, parelles BD, escriptures i recuperació |
| `sif/src/Service/WebInvoiceRelationWriter.php`, `WebInvoiceRelationOutbox.php`, planner/projection plan | **JA CONSOLIDATS** a main (#838). Revisió de writer, outbox i consumidor; no copiar versions antigues ni declarar entorn verificat |
| `LegacySyncService.php`, `LegacySyncRepository.php`, `RedsysLegacySyncingProcessor.php` | **JA CONSOLIDATS parcialment** a main; millores **PENDENTS DE PROMOCIÓ** a #946. Fitxers preservats |
| API/servei/repositori TPV | **JA CONSOLIDATS** per UC-025, deltes #916 **PENDENTS DE PROMOCIÓ**; preservats |
| Inspector, CLI i runner #918 | **PENDENTS DE PROMOCIÓ**; no modificats. La nova acceptació els consumeix només si se'n proporciona una còpia local |
| `reconcile_4bd.py`, tests i README #980 | Codi main existent, correcció **PENDENT DE PROMOCIÓ** a #980. No modificats aquí |
| `sif/tests/acceptance/uc053-inventory-coverage.php` | **ADAPTAT/NOU**: fixtures sintètiques de cobertura i seguretat, cap detector ni via de reparació alternativa |
| `sif/tests/run-web-relation-worker-summary-no-db.php` | **ADAPTAT/NOU**: executa el bucle de reporting del fitxer real amb I/O simulat; prova recompte, errors i continuació |
| `codi-drive/intranet-actual/facturacio-comprovar-idpags.php` i `original/intranet/...` | **SUBSTITUÏT com a candidat UC-053**: pàgina UC-025a, no reconciliador general; no promocionada. PHP igual `9a0a9f18b64cb6b74755f69ece102f19aa5a06a9`, JS igual `ba39e4dedfed02de02c245ab5e6d0f73b72dead5`, CSS igual `5e90317486347b9b6785ba63afbb6f50677f9f38` |
| JS de comprovar IDPAG | Només GET `mostrarMain.php`, navegació i URLs productives fixes. Igualtat d'origen no acredita correcció ni completitud; dependències de sessió/AJAX no promocionades |
| UI/API UC-053, exportadors de dues fonts, repositori de resolució i outbox de notificacions UC-053 | **PENDENT DE DETERMINAR/IMPLEMENTAR** el contracte, permisos i wiring complet; no restaurar writers fiscals legacy |

Cap classe equivalent a LegacySync/inspector/reconciliation s'ha trobat pels noms als arbres `codi-drive`/`original` revisats. És un resultat d'inventari, no una prova semàntica sobre cada script legacy. No s'han editat aquests arbres. S'han contrastat els fitxers modificats de les **98 PR obertes** (amb paginació quan cal): cap coincideix amb els paths d'aquest lot; snapshot de heads a l'evidència. #930 és propietària del diagnòstic UC-044 i tampoc es modifica.

## Proves executades

Entorn local: PHP **8.3.6**, Python **3.12.14**. Còpies dirigides dels blobs fixats, no checkout complet ni execució al hosting. [Ordres, sortides, exits i blobs](2026-10-16-evidencia-cobertura.json).

| Prova | Resultat |
| --- | --- |
| Reporting del worker main amb I/O simulat | **FAIL reproduït:** 5 PASS / 4 FAIL per lease perdut |
| Mateixa prova sobre worker adaptat | **PASS: 9/9** (cap claim, DONE, SKIPPED, REVIEW, RETRY, pèrdua de lease i continuació) |
| Lint dels 3 PHP #918 i dels 3 PHP d'aquest lot | **PASS: 6/6** |
| Runner original #918 amb bytes exactes | **PASS: 15/15** |
| Acceptació d'inventari complet sobre #918 | **8 PASS / 3 FAIL**, exit 1. Límits coneguts, no regressió introduïda aquí |
| Acceptació sense inspector a main | **NO EXECUTAT**, exit 77; mai PASS |
| CLI #918 nominal / JSON invàlid | **PASS restringit:** exits 3 / 2 esperats, només diagnòstic |
| Python quatre BD main | **PASS: 4/4**; no cobreixen el defecte següent |
| Regressió #980 R1/RECTIFICATIVA sobre main | **FAIL reproduït**, fals conflicte 1 en lloc de 0 |
| Python quatre BD #980 | **PASS: 6/6**, encara en branca |

El test de reporting llegeix i executa el fragment real entre inicialització dels comptadors i sortida JSON amb doubles d'outbox/writer. **No executa bootstrap, PDO/MySQL, locks ni CLI completa**; si canvien els delimitadors, cal revalidar el test. No s'ha desactivat cap comprovació d'entorn per fer-lo passar.

Reproducció després de checkout d'aquesta branca:

```sh
php sif/tests/run-web-relation-worker-summary-no-db.php
php sif/tests/acceptance/uc053-inventory-coverage.php
# L'anterior retorna 77 mentre #918 no estigui integrada.
php sif/tests/acceptance/uc053-inventory-coverage.php /ruta/local/LegacyDivergenceSnapshotInspector.php
# Sobre el blob de #918 fixat: exit 1, 8 PASS / 3 FAIL.
```

## Defectes/dependències que no es dupliquen

| ID | Fitxer propietari / prova | Pendent |
| --- | --- | --- |
| COV-01 | Inspector #918; inventaris no buits amb `sif_relations=[]` → `items=[]` | Fer visible cobertura absent abans d'usar-lo com a reconciliació completa |
| COV-02 | Inspector #918; segona factura sense relació → cap item seu | Revisar abast/origen/història; no concloure factura fiscal incorrecta |
| COV-03 | Inspector #918; segona inscripció sense relació → cap item seu | Revisar cobertura; no presumir que tota inscripció ha de tenir factura |
| TYPE-R | Diagnòstic CSV, regressió de #980 | Integració posterior coordinada; no crear un segon patch |
| SUMMARY | `LegacySync*`, prova/guards propietat #946 | Verificar files, grup, motor transaccional i política d'estat versionat; no reparació cega |
| RUN/ITEM | #926 i #916 | Identitat/abast del lot, deduplicació d'items, RESOLVED preservat, relectura de dues fonts i recuperació parcial encara no acreditats |

Les tres COV són criteris de cobertura per a **UC-053 completa**, no una infracció del contracte parcial declarat per #918. El test deixa FAIL visible sense imposar codis d'error nous ni classificar com a fallida fiscal una factura sense origen INSCRIPCIO. Ampliar el detector correspon a la PR propietària.

## Vigència documental, decisions i entorn posterior

- **SUPERADA PER aquesta revalidació**, només quant a estat actual: la menció «#838 encara oberta» del dossier #918. Ja fusionada; no equival a flags activats o writer desplegat.
- **SUPERADA PER el contrast del codi main**, només per la concatenació incondicional d'OBSERVACIONS que descriu l'UML històric UC-053: hi ha guarda LOCATE(UUID). Persisteix la manca de verificació d'estat i grup; no declarar idempotència completa.
- La regla WEB és `RECTIFICATIVA`; l'etiqueta antiga del diagnòstic és defecte de codi, corregit a #980. La resta d'històrics i referències es conserva, sense promoció literal.
- El dump poblat del 13/10 i la migració històrica comunicada no es classifiquen com a pendents basant-se en notes de l'11/10. Convergència de dades i sincronització de noves operacions requereixen verificació separada (#883).
- **PENDENT DE DECISIÓ:** tipus de reparació autoritzada, actors/rols, política de resum versionat i resolució econòmica/fiscal segons causa. No registrar com a aprovada una proposta. La correcció de reporting materialitza un resultat durable ja exigit; no canvia imports, esquema ni política de reparació.
- **NO EXECUTAT:** suite global/CI, MySQL i dues connexions, HTTP/HMAC/rols, exportadors reals, comparació econòmica per inscrit, fallades parcials entre hosts, Redsys/banc, AEAT, PDF/XML, SMTP, DEV/TEST/PRE/PROD. No es reprèn cap verificació expressament ajornada.
- Configuració posterior: verificar parella BD/entorn i motors/índexs, permisos mínims, custòdia dels snapshots i consistència temporal. El worker accepta `sif_test→web_test`, però WEB TEST no està confirmada al catàleg; també exigeix `factures→web` mentre el catàleg conserva `gestio` fins a cutover. **No crear BD ni canviar parelles/flags aquí.**
- Prova d'entorn posterior autoritzada: provocar caducitat de lease després del commit WEB, comprovar nou claim/event únic, recompte `lease_lost` i relectura de l'enllaç; el test simulat no ho certifica. Verificar consumidors del JSON additiu abans d'operar-lo.

**Lliurament:** codi/test/documentació només en branca de revisió. DOCUMENTAT: sí acotat; IMPLEMENTAT: reporting en branca; PROVAT: segons matriu; VERIFICAT a entorn real: no; DESPLEGAT: no. Cap merge, FTP, desplegament, migració ni flag. La UC continua incompleta.
