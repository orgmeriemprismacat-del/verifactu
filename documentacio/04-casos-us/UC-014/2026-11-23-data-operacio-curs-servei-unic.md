# UC-014 · Data d'operació per als cursos ordinaris de PrisMa (23/11/2026)

## Criteri operatiu (servei formatiu únic)

Un curs amb preu total, data d'inici i data efectiva de finalització és una prestació única; fraccionar el cobrament no la converteix en servei periòdic. Per als cobraments d'una prestació no completada, la part rebuda és una bestreta i la seva data fiscal és el dia del rebut acreditat. Un cobrament rebut **després** d'haver completat el servei no desplaça la data d'operació: la data fiscal de la prestació completada és la data real de finalització, encara que s'emeti la factura posteriorment.

| Cas | Moment del rebut | Tractament |
| --- | --- | --- |
| Tot abans de començar | Abans de DATAI | Bestreta, data del rebut Redsys signat |
| Tot durant el curs | DATAI <= rebut < DATAF | Bestreta, data del rebut Redsys signat |
| Fraccions abans i durant | Cada rebut abans de DATAF | Cada fracció no coberta: bestreta pel seu rebut |
| Tot després d'acabar | Rebut >= DATAF | Servei completat, data real DATAF |
| Fraccions abans i després | Rebut anterior a DATAF i rebut posterior | Bestreta anterior + servei completat pels imports no coberts |
| Cobrament amb F1 anterior | Qualsevol | Assignar a F1 existent, no emetre'n una de nova |

### Límits i controls

- DATAF de WEB és una **data acadèmica**, no prova absoluta que el servei s'hagi prestat. La política només pot aplicar-se si aquesta data és l'efectiva de finalització del servei facturat, incloent canvis o pròrrogues. Si no està acreditada, revisar i no fabricar dates.
- El mateix dia de finalització no es pot ordenar temporalment amb DATAF que només té dia; es tracta conservadorament com a prestació completada, pendent de confirmar si hi ha serveis amb hores que requereixin major precisió.
- Els pagaments fets després de la finalització no justifiquen automàticament emetre una F1 tardana: revisar els terminis reglamentaris, les obligacions de facturació i si havia d'existir una F1 pendent quan es va prestar el servei.
- Sense factura obligatòria per al particular, el deute no facturat és econòmicament pendent; això no autoritza falsificar ni retardar la data de l'operació quan s'emet factura.
- Els fluxos CURS amb transferència manual UC023, PACK, GRUP, REGAL, TALLER i la F1 manual independent de la PR #1954 tenen emissors diferents, no coberts per aquesta modificació.
- No es reescriuen dates, XML ni PDF de factures ja segellades. Identificar discrepàncies i decidir la correcció fiscal per cas.
- No canviar flags ni desplegar fins a PHP lint, suites natives, MySQL, Redsys callback/replay, fraccions i PDF/AEAT E2E.
- El càlcul automàtic en finalitzar el curs d'un saldo **obligatòriament facturable** requereix un procés separat; aquesta PR només corregeix el càlcul en cobraments Redsys que creen nova factura.

### Canvi en codi

- RedsysCourseSettlementHandler: classificar com ADVANCE si rebut < DATAF i no només si rebut < DATAI.
- RedsysCourseInvoiceService: el rebut classificat com a bestreta pren el dia signat Redsys; la factura de servei acabat pren DATAF.
- InvoiceOperationDate: validació de DATAF contra el rebut signat, rebutjant dates futures respecte del cobrament.
- La data fiscal continua sent immutable en el snapshot de factura, l'AEAT i el PDF.

### Fonts

- Llei 37/1992, art. 75.Uno.2 i Dos: https://www.boe.es/eli/es/l/1992/12/28/37
- RD 1619/2012, arts. 2, 6.1.i i 11: https://www.boe.es/eli/es/rd/2012/11/30/1619
- Consulta DGT V0542-09, 23/03/2009: pagaments a compte durant cursos i accions formatives.

**Estat:** política codificada en branca. No aprovada per a producció ni contrastada amb dades reals. No equival a implementació de tancament automàtic d'edicions.

## Revisió de codi del 24/11/2026

### Correccions dins la PR #1964
- El classificador de cobraments passa per `InvoiceOperationDate::classifyCourseReceipt()`, que comprova les dues dates acadèmiques i el dia del rebut signat, i falla tancat si falta `DATAI` o `DATAF`, si són impossibles o si finalització < inici.
- L'emissor `RedsysCourseInvoiceService` recalcula la mateixa classificació amb el rebut validat, per impedir que una etiqueta `ADVANCE` incoherent entri a l'ALTA fiscal.
- Els fixtures de `RedsysCourseSettlementHandlerTest` ara inclouen `DATAF`, sense la qual la PR original trencava les proves. S'afegeix prova explícita de cobrament durant el curs, anterior a la finalització.
- Les proves d'`RedsysCourseInvoiceServiceTest` cobreixen bestreta en curs, cobrament després de finalitzar i rebuig d'etiqueta fiscal contradictòria; incorporades a la suite selectiva de CURS les proves de `RedsysCourseSettlementHandlerTest`.
- La prova pura `run-uc014-course-completion-operation-date-pure.php` cobreix cinc escenaris i set rebutjos (17 assercions). En una còpia local de les classes revisades amb PHP 8.4 s'ha verificat `php -l` i 17/17 PASS. **No equival a executar la suite MySQL del repositori**.

### Riscs pendents d'acceptació
- No hi ha prova automàtica que `curs.DATAF` sigui la **finalització efectiva** del servei contractat: cursos prorrogats, modalitats d'accés/tutories posteriors o esdeveniments reprogramats requereixen dada acadèmica auditada. Sense aquesta garantia, no activar el canvi.
- Per als cobraments del mateix dia `DATAF`, la classificació pren `POST_SERVICE` perquè només tenim el dia; la data d'operació és la mateixa per avançament i prestació completada, però la qualificació documental exacta pot requerir una hora o validació administrativa.
- Les factures pendents que siguin obligatòries **en acabar el servei** no es creen automàticament per aquesta PR. Les factures emeses quan paga després podrien estar fora de termini. Cal circuit de tancament amb regla de destinatari.
- El mètode històric `RedsysCourseInvoiceService::issueFromValidatedNotification()` no passa per la nova classificació; el worker ordinari `process-redsys-callback-queue.php` sí que compon `RedsysCourseSettlementHandler`. Verificar que no quedi cap via antiga operativa al desplegament.
- No canvia UC023 manual, PR #1954 independent, PACK/GRUP, ni les factures històriques segellades.
- **Verificat a main:** `ManualFirstFractionFiscalPayloadAssembler::assemble()` fixa `operation_date` només quan `fiscal_classification=ADVANCE`; per `POST_SERVICE` la deixa sense assignar per manca de prova de data de servei. UC023 necessita una ampliació independent basada en la finalització efectiva acreditada, no en data bancària.
- La PR ha quedat endarrerida respecte de `main` per altres commits; reconciliar i tornar a executar totes les proves abans de fusionar.

### Evidència i estat
- **Documentat i codificat en branca:** sí.
- **PHP local sobre el component de dates:** 17/17 assercions, `php -l` dels components copiats: PASS.
- **PHP complet del checkout + MySQL + Redsys worker/concurrència + AEAT/PDF/QR:** NO EXECUTAT. No declarar GO.
- **Integrat a main / desplegat:** no.
