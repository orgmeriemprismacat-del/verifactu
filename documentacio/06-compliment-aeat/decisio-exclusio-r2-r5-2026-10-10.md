# DEC-AEAT-R2-R5-2026-10-10 — Exclusió funcional d'R2 i R5 (SIF PrisMa 1.0.0)

**Estat:** decisió interna de cobertura fiscal comunicada per l'entitat; modificació del validador central i de la frontera UC-074 extreta de les PR #510 i #511 i integrada per via de PR reduïda; desplegament encara NO-GO fins a proves completes. **No és una declaració signada de conformitat ni evidència de l'històric comptable o dels entorns desplegats.**

## Política del catàleg AEAT vs abast real

| Codi | Significat AEAT | Decisió operativa actual |
| --- | --- | --- |
| F1 | Factura ordinària, o simplificada qualificada en supòsits legals | En abast del flux existent, subjecta a comprovació |
| F2 | Factura simplificada no qualificada / sense identificació en supòsits legals | **PENDENT DECISIÓ**: existeix la frontera tècnica, però no un procediment simplificat acreditat |
| F3 | Substitució de simplificades ja expedides/declarades | Rebutjat; DEC-AEAT-F3-2026-10-04 |
| R1 | Errors fundats en dret i supòsits art. 80.Uno/Dos/Seis | En abast condicionat a motiu real, rebut i prova |
| R2 | Art. 80.Tres LIVA: concurs de creditors | **REBUTJAR**, PrisMa declara no operar aquest supòsit |
| R3 | Art. 80.Cuatro LIVA: crèdit incobrable | **CONDICIONAT** a base IVA gravada i a requisits/terminis; morositat no activa R3 per defecte |
| R4 | Altres errors/rectificacions, incloses dades no monetàries segons causa | En abast condicionat a classificació real |
| R5 | Rectificativa d'una factura simplificada | **REBUTJAR**, no es declara un flux d'origen simplificat rectificable |

**No esborrem la definició AEAT d'R2/R5 ni l'històric llegat.** Es bloqueja la creació de noves factures d'aquests tipus a la frontera d'emissió i el consum d'una classificació UC-074 R2/R5. Si l'activitat/operativa canvia, cal una versió nova, decisió fiscal autoritzada i proves abans d'habilitar-los.

## Condició addicional imprescindible sobre R5

**L'etiqueta AEAT F1 per si sola NO acredita que el document d'origen sigui una factura completa.** Segons la FAQ AEAT, una factura simplificada qualificada amb les dades exigides també es registra amb clau F1. Si en la pràctica hi hagués factures simplificades qualificades, una rectificació d'aquest document podria correspondre a R5 encara que el registre original constés com F1. Per això la declaració «no hi ha factures simplificades» requereix comprovar **els PDF/document realment emesos, les dades obligatòries i el procediment de negoci**, no només cercar F2 en taules de dades. La desactivació R5 és coherent amb l'abast declarat, **però no certifica retroactivament l'absència de simplificades**.

## Implementació del bloqueig

- `sif/src/Service/InvoicePayloadValidator.php` rebutja F3/R2/R5 en qualsevol canal abans de numerar; la resta de l'allowlist és F1/F2/R1/R3/R4.
- `sif/src/Service/FiscalCorrectionDecisionGuard.php` rebutja la classificació R2/R5 en UC-005.
- Proves: `sif/tests/Unit/InvoicePayloadValidatorTest.php` i `sif/tests/Unit/FiscalCorrectionDecisionGuardTest.php`.
- Les definicions de tipus d'`Aeat/FiscalMapper.php` i de l'XML/RecordFactory no s'alteren per poder conservar capacitat de **lectura/reproducció d'evidència antiga**. L'abast d'emissió l'imposa el validador.

## Límits expressos

1. Aquesta decisió no equival a una inspecció comptable històrica. Cap consulta de BD autoritativa no ha estat executada.
2. `F2` queda pendent: el validador actual exigeix NIF i nom fins i tot en F2, i el mapper omet el destinatari en l'XML F2; l'emissió real necessita un expedient funcional abans de donar-se per correcta. Si PrisMa confirma que no emet simplificades, s'ha de preparar una decisió pròpia per bloquejar F2 en una altra PR.
3. Les causes jurídiques R1/R3/R4 no es dedueixen del signe dels imports ni de notes/estats de morositat; cal classificador UC-074 amb política versionada i evidència de la causa, especialment R3.
4. Les rectificatives `S` han d'usar imports **finals corregits**, i les `I` imports **diferencials**. La semàntica dels builders actuals, la data de l'operació original i R-sobre-R s'han de revalidar abans del cutover.
5. No s'ha provat runtime/AEAT PRE/PROD ni la compatibilitat amb #500/#502/#503; les proves noves de la PR són proposades, sense PASS executat sobre el HEAD.
6. No tocar esquemes fiscals, registres emesos, migracions ni `original/`/`codi-drive/` en aquesta decisió.

## Referències

- https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/procedimientos-facturacion.html
- https://www.boe.es/eli/es/rd/2012/11/30/1619/con (especialment art. 15)
- PR de revisió transversal: https://github.com/orgmeriemprismacat-del/verifactu/pull/496
- PR del classificador estrictament autoritzat: https://github.com/orgmeriemprismacat-del/verifactu/pull/500

**Porta de sortida:** sense prova del HEAD final ni validació fiscal amb evidència, el desplegament continua NO-GO.
