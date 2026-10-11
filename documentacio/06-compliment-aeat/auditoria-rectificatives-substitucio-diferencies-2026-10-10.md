# Auditoria AEAT · Rectificatives S (substitució) i I (diferències)

> **Port selectiu històric (11/10/2026).** Aquest document prové de la PR #496 i reflecteix el seu tall d'auditoria. No certifica la classificació legal dels casos ni les proves, migracions o desplegament actuals; les matrius i decisions més recents de `main` prevalen en cas de divergència.


**Data/tall contrastat:** 10/10/2026, main@8f74b7bd7e2575dcf35b05ff6c6514734af64eea, abans de #510.  
**Norma:** FAQ VERI*FACTU «Com registra l'emissor una factura rectificativa per substitució/per diferències?» i RD 1619/2012 art. 15.  
**Estat:** comparació numèrica i de codi; tests de mapper proposats. **Cap prova MySQL/AEAT/PROD executada en aquest lot.**

## 1. Distinció normativa innegociable

- **S/opció 1:** nova rectificativa R amb base i quota **finals corregides**. Informar `ImporteRectificacion.BaseRectificada` i `CuotaRectificada` amb els **imports de l'original rectificat**. El total és el final vàlid. Amb un original positiu, la simple diferència negativa **no** pot passar per S.
- **I:** nova rectificativa R amb **increment/decrement**, signes positius o negatius, i `TipoRectificativa=I`. **No** informar `ImporteRectificacion`.
- **S/opció 2:** una F1 amb signe contrari + una R amb imports finals; **NO es declara implementada** en aquesta versió (requeriria emissió de dos registres, atomicitat/idempotència, cadena i evidències). Per al model actual, elegir explícitament **S/opció 1**.
- AEAT permet ometre `FacturasRectificadas` en determinats registres, però el **document rectificatiu** té obligacions d'identificar l'original segons l'art. 15; conservar les referències actuals és prudent i traçable.
- **FechaOperacion:** data de prestació/operació de la factura original; per a diverses, la més recent. No és automàticament la data d'expedició.
- **R sobre R:** l'AEAT en contempla la correcció amb R4; no impedir-la globalment ni permetre-la sense política sobre l'original rectificatiu i la cadena de correccions.

## 2. Exemples numèrics oficials traslladats a proves

Imports en euros, IVA d'exemple al 21 %. Els supòsits R3 depenen de la causa legal; **no s'ha d'inferir que qualsevol deute de PrisMa compleixi R3**.

| Supòsit | S (base final / quota final / total final) | S imports originals rectificats (base/quota) | I (base diferència / quota diferència / total diferència) |
| --- | --- | --- | --- |
| Original 1.000 + 210; rebaixa 200 base | 800 / 168 / 968 | 1.000 / 210 | −200 / −42 / −242 |
| Original 1.000 + 210; puja 200 base | 1.200 / 252 / 1.452 | 1.000 / 210 | +200 / +42 / +242 |
| Impagament gravat elegible legalment, s'elimina 210 de quota | 1.000 / 0 / 1.000 | 1.000 / 210 | 0 / −210 / −210 |
| Rectificar R anterior −1.000 / −210 cap a −800 / −168 | −800 / −168 / −968 | −1.000 / −210 | +200 / +42 / +242 |
| Rectificar R anterior −1.000 / −210 cap a −1.200 / −252 | −1.200 / −252 / −1.452 | −1.000 / −210 | −200 / −42 / −242 |
| Rectificar R anterior −1.000 / −210 cap a +500 / +105 | +500 / +105 / +605 | −1.000 / −210 | +1.500 / +315 / +1.815 |

No són exemples de la fiscalitat pròpia de PrisMa: són **vectors tècnics de la FAQ AEAT**. Per a la formació **exempta**, utilitzar proves separades amb base/exempció E1, quota 0, i verificar la causa aplicable. **R2 i R5**, excloses a #510, no s'utilitzen com a tipus operatius de cap vector.

## 3. Conclusions sobre el codi real

| Peça | Troballa contrastada | Estat i acció |
| --- | --- | --- |
| `sif/src/Aeat/FiscalMapper.php` | Genera `TipoRectificativa=S/I`, `FacturasRectificadas`, `ImporteRectificacion` només en S, `FechaOperacion` si es rep al snapshot; conserva detall i imports d'entrada | Mapper correcte en l'estructura **declarada**, sotmès a prova dels vectors. No valida per si mateix si un import d'entrada és final o delta |
| `sif/src/Aeat/RecordFactory.php` | Exigeix imports rectificats en S i els prohibeix en I | Contracte tècnic de camps correcte; no prova coherència semàntica del negoci |
| `sif/src/Service/ManualRectificationPayloadBuilder.php` | `fiscalTotals()` consumeix `input.amount` o `input.fiscal`; en `SUBSTITUCIO` no obliga explícitament que representin imports **finals**. Tests vigents de canvi de receptor usen total negatiu `-120` encara que el valor de la factura original és positiu | **P0:** acordar contracte `S corrected_final / I delta` i corregir builder, preview i fixtures abans del cutover; no transformar silenciosament una diferència en import final |
| `ManualRectificationPayloadBuilder` → `FiscalSnapshotFactory` | No es veu una assignació explícita de `operation_date` original en la construcció de la rectificativa. `FiscalSnapshotFactory` només copia `payload.operation_date` si hi és | **P0:** derivar de snapshot original immutable i provar que `FechaOperacion` sigui data d'operació, no emissió |
| `FiscalRectificationTypeCompatibility.php` | Rebutja origen `R*` de forma general | **P0:** incompatibilitat amb exemples AEAT R-sobre-R per rectificació d'una rectificativa anterior; definir admissió R4 concreta amb auditoria i evitar cicles |
| `FiscalCorrectionDecisionGuard.php` i #500 | Guarden tipus/raó/mode, però no demostren la matriu de causes legals R1/R3/R4 ni la semàntica monetària | **P0:** validador legal de motiu i import per versió, i prova a PRE; R2/R5 bloquejats per #510 |
| `sif/scripts/process-manual-rectification.php` | Emet directament via `ManualRectificationService` fora del flux HTTP UC-074; rebutja production però pot afectar dev/test/pre | **P1:** alinear validació fiscal i contracte S/I, i impedir un altre camí no classificat en entorns qualificats |
| `ManualRectificationPayloadBuilder` en rectificacions de dades no monetàries | Refusa imports nuls o total zero; els canvis de receptor amb S poden reutilitzar imports de manera ambigua | **P0:** prova de correcció purament descriptiva (R4 o procediment segons supòsit), amb import final inalterat en S i identitat autoritzada |
| `sif/src/Aeat/FiscalMapper.php` | Pot serialitzar rectificativa amb base 0 i quota negativa independent en el vector R3 | **P1:** comprovar XML/XSD/AEAT amb el supòsit legal concret; no assumir que el desglossament és sempre base × percentatge |

## 4. Proves proposades

- `sif/tests/Unit/AeatRectificationExamplesTest.php`: **12 vectors** sobre el mapper fiscal central, dos per cadascun dels sis supòsits. Verifica base, quota, total, imports d'origen en S, absència en I i `FechaOperacion`.
- Proves end-to-end **encara pendents** sobre builder → InvoiceService → factura_registres → XML/XSD; han d'incloure la semàntica de `amount`/fiscal, desglossament exempt, una rectificativa sobre una R i el canvi només de dades.
- No usar `run-tests.php` en BD real o producció: és una suite destructiva en `sif_test`. Cap vector demostra homologació de PRE sense evidència del transport real.

## 5. Dependències per implementació

1. #510 exclou R2/R5 en emissió; #484 manté documentada l'exclusió F3; decidir F2 separadament.
2. #500 afegeix classificació fiscal UC-074 (no fer una segona versió que se superposi).
3. Corregir `ManualRectificationPayloadBuilder` i contracte dels inputs S/I juntament amb tests i dades originals sota lock, després de revisar els canvis finals de #500.
4. #502 reforça el worker; #503 mou l'adaptador UI intranet. Revalidar contra el nou contracte S/I abans de qualsevol activació.
5. Corregir fitxes UML i casos afectats: UC-005, 074, 016a/b, 026/027, 071–073, 075/076, 089/093 i 012/095. La resta es troba al [cribratge complet de 142 UC](matriu-transversal-142-uc-impacte-fiscal-2026-10-10.md).

## Fonts normatives
- https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/procedimientos-facturacion.html
- https://www.boe.es/eli/es/rd/2012/11/30/1619/con

**Veredicte:** generació formal dels camps S/I identificada; **no acreditada** la correcció de les dades de negoci que hi arriben. Producció NO-GO.
