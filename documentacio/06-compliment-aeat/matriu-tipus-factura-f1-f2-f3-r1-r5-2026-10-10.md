# Matriu de compliment AEAT: F1, F2, F3 i R1–R5 (PrisMa)

**Data:** 2026-10-10  
**Tall inspeccionat:** main@236a44d7db2b09bd5f3e3ec05086a2fcee4fcf44  
**Estat:** auditoria estàtica de codi i documents sobre el commit històric indicat. Integració d'aquesta matriu a `main` sense cap canvi executable. NO és certificació fiscal, evidència de BD ni autorització de producció.  
**Abast:** factura de cursos, packs, regals, grups, entitats, cobrament Redsys i emissió manual; UC-005, UC-074 i UC-009.

> **Addenda de política 10/10/2026:** aquesta matriu conserva el diagnòstic del tall històric `main@236a44d7`, en què R2 i R5 figuraven tècnicament al catàleg de validació. La política posterior [DEC-AEAT-R2-R5-2026-10-10](decisio-exclusio-r2-r5-2026-10-10.md) **rebutja noves emissions R2/R5** als guards de PrisMa 1.0.0; no esborra els tipus de la normativa ni els possibles registres històrics. Aquesta correcció no suposa proves integrades, ni certifica l'absència de factures simplificades reals.

## Fonts normatives

- FAQ oficial AEAT — procediments de facturació: https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/procedimientos-facturacion.html
- RD 1619/2012, articles 6, 7 i 15: https://www.boe.es/eli/es/rd/2012/11/30/1619/
- La qualificació del tipus no depèn només del signe de la factura: s'ha de determinar segons document d'origen, causa i requisit de factura completa/simplificada.

## Matriu de cobertura a main

| Clau | Aplicació funcional a PrisMa | Evidència positiva de codi | Limitació / estat | Decisió |
|---|---|---|---|---|
| F1 | Factura ordinària de formació (cursos, packs, regals, grups, empreses) i factura simplificada qualificada amb dades exigibles | Builders de negoci emeten F1; InvoicePayloadValidator i mapper ho admeten | Falta provar els canals i documents a PRE/AEAT contra el mateix commit; no confondre F1 amb qualsevol factura antiga sèrie A | En abast; validació end-to-end pendent |
| F2 | Simplificada ordinària o factures sense identificació del destinatari en els supòsits reglamentaris | InvoicePayloadValidator accepta F2 en sèrie A | Exigeix billing.name i billing.nif per a **tots** els tipus, de manera que la via F2 anònima no és funcional; no consta flux simplificat acreditat | Cobertura tècnica parcial; no proclamar F2 desplegat |
| F3 | Canje d'una simplificada prèviament emesa i declarada, sense anul·lar-la abans | InvoicePayloadValidator rebutja expressament F3; hi ha auditor read-only de TIPUS_FACTURA | No hi ha evidència de BD autoritativa/històric; absència declarada és decisió funcional, no certificació comptable | Fora d'abast 1.0.0 — DEC-AEAT-F3-2026-10-04 |
| R1 | Art. 80.Uno/Dos/Seis LIVA o error fundat en dret, quan s'apliqui; per exemple reducció posterior de preu | Mappers S/I, sèrie R, flux de rectificació i proves sobre R1 | Criteri fiscal de selecció del reason_code no està restringit pel guard; proves finals AEAT pendents | Flux tècnic disponible, classificació legal pendent d'acreditar |
| R2 | Concurs de creditors: art. 80.Tres LIVA, quan realment concorri | Validador, mapper i guard accepten R2 | No hi ha prova específica de supòsit jurídic R2 ni control que el reason_code acrediti concurs | Només habilitar després de política i evidència específica |
| R3 | Crèdit incobrable art. 80.Quatre LIVA, si escau a la naturalesa de l'operació | Validador, mapper i guard accepten R3 | No hi ha prova específica d'impagament i tràmits/terminis; morositat operativa no implica automàticament R3 | Només habilitar després de política i evidència específica |
| R4 | Altres rectificacions i errors de dades no monetàries que afecten la factura | Validador, mapper i guard accepten R4 | Cal distingir correcció de factura, subsanació d'un registre i canvi comercial; mapping del motiu no provat | En abast tècnic; política causa→R4 pendent |
| R5 | Rectificació d'una factura **simplificada** de qualsevol motiu | Validador i serialitzador AEAT accepten la clau | Hi ha una classe FiscalRectificationTypeCompatibility que rebutja F1→R5 i orígens F2, però **NO està cablejada als camins principals ManualRectificationService/RectificationCommandService revisats**; podria existir una escletxa d'emissió R5 amb origen F1 | NO acreditat; P0 verificar i connectar control runtime |

*Les expressions «accepten» i «disponible» descriuen codi present, no un PASS en entorn real.*

## Evidències verificades a fitxers reals

- sif/src/Service/InvoicePayloadValidator.php: allowlist F1,F2,R1–R5, F3 explícitament rebutjat, sèries A per ordinàries i R per rectificatives; NIF i nom obligatoris independentment del tipus.
- sif/src/Service/ManualInvoicePayloadBuilder.php: F1 per defecte i possibilitat d'entrada explícita del tipus, que requereix un control de frontera; no prova que F2 compleixi tota la semàntica de simplificada.
- sif/src/Service/FiscalRectificationTypeCompatibility.php: **classe de política aïllada** que autoritza R1–R4 sobre F1 coherent i rebutja F2/F3, R5 sobre F1 i segones rectificacions; **la seva existència i el seu test unitari no garanteixen el control d'emissió**. No s'ha localitzat cap invocació d'aquesta classe als camins revisats InvoiceService, InvoiceRepository, ManualRectificationService i RectificationCommandService. Necessita traçabilitat d'invocació i proves transaccionals.
- sif/src/Service/FiscalCorrectionDecisionGuard.php: exigeix UC-74, motiu no buit, mode coherent i tipus R1–R5; **no** verifica que cada reason_code o causa legal correspongui realment a R1, R2, R3 o R4.
- **Ruta activa d'emissió:** sif/src/Repository/InvoiceRepository.php crida sif/src/Aeat/FiscalSnapshotFactory.php i sif/src/Aeat/RegistrationSnapshot.php, que delega a sif/src/Aeat/FiscalMapper.php. Aquest mapper genera S/I, FacturasRectificadas i ImporteRectificacion (S), i admet agrupar desglossaments fiscals fins al seu límit de 12 detalls. La cobertura funcional real queda més restringida per sif/src/Service/ManualRectificationPayloadBuilder.php: construeix una línia i rebutja orígens amb més d'un desglossament original. Per tant, no es pot donar per provat un flux de rectificació amb múltiples tipus d'IVA ni un canvi de tipus impositiu.
- sif/src/Aeat/FiscalMapper.php informa FechaOperacion si la instantània fiscal conté operation_date; FiscalSnapshotFactory.php la rep del payload original. sif/src/Service/ManualRectificationPayloadBuilder.php **no estableix operation_date explícitament**: comprovar per prova integral que les rectificatives incloguin la data efectiva de prestació original en els supòsits exigits per AEAT, i corregir la font de dades si falla.
- sif/src/Aeat/RecordFactory.php: valida mode S/I i coherència bàsica d'imports rectificats; no acredita per si sol el motiu jurídic. sif/src/Service/AeatRectificationMapper.php i sif/src/Service/AeatFiscalMapper.php **no són l'autoritat activa** d'emissió: InvoiceService conserva AeatFiscalMapper només com a paràmetre de compatibilitat no utilitzat, i l'injecció d'AeatRectificationMapper a RectificationCommandService no es consulta en el cos del servei revisat. No inferir cobertura de producció a partir d'aquests mappers antics.
- sif/tests/Unit/FiscalRectificationTypeCompatibilityTest.php i sif/tests/Unit/FiscalCorrectionDecisionGuardTest.php cobreixen diverses guardes; sif/tests/Integration/ManualRectificationAeatMappingTest.php cobreix exemples R1 I/S però no equival a cobertura provada de R2/R3/R4/R5.
- sif/src/Service/InvoiceTypeCoverageAuditService.php i sif/scripts/audit-f3-scope.php són auditoria només lectura del SIF nou; no proven l'històric llegat.
- documentacio-pendent-validacio/01-compliment-aeat/abast-tipus-factura-aeat.md conté la decisió F3. PR #484 en prepara la versió revisada a documentacio/06-compliment-aeat i l'evidència a 05-proves-i-evidencies: https://github.com/orgmeriemprismacat-del/verifactu/pull/484

## Criteri aplicat als casos de negoci

- Curs/pagament ordinari amb destinatari identificat: F1, sempre que la factura reuneixi els requisits legals; els cobraments posteriors no canvien per si sols el tipus.
- Canvi de curs, descompte o devolució posterior que altera import: estudiar R1 si encaixa en la causa de l'art. 80; una factura rectificativa requereix la seva pròpia sèrie i la data correcta de l'operació original.
- Error en dades del destinatari o en informació de la factura: estudiar R4 quan exigeix nova factura; si només s'ha d'esmenar un registre AEAT, seguir el procediment de subsanació i no inventar una R4.
- Morositat d'una matrícula: no convertir-la automàticament en R3. Abans cal comprovar si existeix una base d'IVA rectificable, els terminis i altres condicions fiscals de l'art. 80.Quatre.
- Concurs del deutor: no emetre R2 sense la causa i les proves fiscals de l'art. 80.Tres.
- Canje de factura simplificada anterior: F3 existeix a AEAT però és fora d'abast declarat; una reimpressió o una rectificativa no equivalen a F3.
- Si alguna vegada s'emeten F2: cal definir identificació opcional/requisits reals, sèries, justificants, PDF i procediment de rectificació R5, abans de declarar el flux implantat.

## Riscos i criteris de tancament

**P1 — Política fiscal UC-074:** establir i provar matriu versionada de causa jurídica + document d'origen → tipus AEAT R1/R2/R3/R4/R5. Evitar que un reason_code arbitrari acrediti la categoria fiscal. Integrar només després de revisar PR pendents i dependències d'UC-005.

**P0 — Evitar R5 d'origen improcedent:** connectar el guard de compatibilitat a l'emissió real, amb identificació de tipus d'origen autoritativa, relectura sota bloqueig, rollback davant un mismatch, test HTTP/CLI i control al worker/registre; no basta una classe sense invocacions. Reconciliar amb PR existents UC-005/UC-074/UC-009, sense crear un bypass alternatiu.

**P1 — F2/R5:** documentar exclusió funcional temporal o desenvolupar conjuntament el flux simplificat complet. El «F2 admès» al contracte no pot etiquetar-se «F2 compliant».

**P1 — FechaOperacion de rectificatives:** crear prova integral que compari la data efectiva de la prestació original amb el XML/registre final; corregir mapper/builder només si es confirma la manca, sense usar com a substitut la data de la factura nova.

**P1 — Proves AEAT:** contrastar per cada tipus realment ofert: factures completes, identificació de destinatari, tipus d'impost, agrupació fiscal, data, S/I, registre XML/XSD, estats i enviament en TEST/PRE; provar explícitament el límit del builder d'una sola línia/origen amb un sol desglossament i un eventual canvi de tipus d'IVA, sense confondre'l amb la capacitat de l'AEAT FiscalMapper d'agrupar línies.

**P2 — Evidència de dades:** en sif_dev, sif_test, sif_pre i factures consultar per lectura la distribució TIPUS_FACTURA, conservant entorn/commit/instant; a les BD llegades no deduir F3 d'un camp inexistent. Una consulta a SIF nou no certifica per si mateixa tot l'històric.

**P2 — Intranet/web:** provar que cap pantalla/manual/checkout ofereixi F3 o un tipus incorrecte i que el flux real passi per la frontera SIF central amb traçabilitat.

## Verificació reproduïble i límits

Comprovació pura proposada a la PR #496, **encara no incorporada ni executada en aquesta integració documental**; quan el runner sigui revisat i integrat, la comanda serà:

    php sif/tests/run-aeat-invoice-types-pure.php

Aquesta prova comprova només l'allowlist, les sèries, el rebuig F3 i el comportament de la **classe aïllada** de compatibilitat. **No comprova que el guard sigui cridat pel servei emissor. Un PASS no autoritza producció ni acredita el motiu jurídic.** La suite completa a sif/tests/run-tests.php necessita una BD sif_test aïllada; no executar-la mai sobre factures ni sobre esquemes reals a conservar.

Consultes de només lectura amb permisos limitats, sobre la BD autoritzada i amb la taula confirmada:

    SELECT TIPUS_FACTURA, COUNT(*) AS total FROM factura GROUP BY TIPUS_FACTURA ORDER BY TIPUS_FACTURA;
    SELECT COUNT(*) AS f3_count FROM factura WHERE UPPER(TRIM(TIPUS_FACTURA)) = 'F3';

No executades en aquesta auditoria. No s'ha llegit cap dada privada d'alumnes ni s'ha modificat cap base de dades.

## Reorganització i traçabilitat

- **Codi SIF correcte: conservar on és.** Els mappers, validadors i repositoris revisats ja viuen a sif/src; moure'ls de lloc sense un problema concret trencaria imports, autoloaders i dependències.
- **F3 ja té trasllat proposat a PR #484:** no duplicar la seva decisió ni moure executables de codi-drive sense justificació.
- **Decisió general reconciliada:** les regles vigents de `documentacio-pendent-validacio/01-compliment-aeat/decisio-rectificatives-subsanacions-i-recuperacio.md` s'han traspassat selectivament a [decisio-rectificatives-subsanacions-anullacions-recuperacio-2026-10-10.md](decisio-rectificatives-subsanacions-anullacions-recuperacio-2026-10-10.md). L'original es preserva com a procedència i no s'ha promocionat íntegrament, especialment les afirmacions d'abast R2/R3/R5 que requereixen política funcional pròpia.
- **Snapshots:** original/ i codi-drive/ continuen com a prova de procedència. No s'han fet trasllats destructius.
- **Àrea vigent:** aquest informe revisat resideix a documentacio/06-compliment-aeat/. L'evidència que generin els tests correspondrà a documentacio/05-proves-i-evidencies/ quan s'executin sobre el HEAD exacte.

**Veredicte:** compliment parcial verificat a nivell d'implementació existent. El control d'origen R5 no està demostrat a la ruta real (P0); producció i conformitat global NO acreditades. Els GAP anteriors són explícits i no es poden tancar només amb documentació.