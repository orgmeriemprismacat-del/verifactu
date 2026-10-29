# Decisió canònica — rectificatives, subsanacions, anul·lacions i recuperació AEAT

**Reconciliació UC031 integrada a main:** #1392, merge `ef345ce3bc0a1d329a9bc6b85d808d1dcbf14bcc`. [Autorització i verificació de la integració](../04-casos-us/UC-031/06-integracio-main-2026-10-28.md). **SUPERADA PER aquesta integració** la menció «en candidata / encara no main» del tall següent; la regla tècnica i la història de política es conserven. No acredita validació fiscal operativa ni entorn.

## Reconciliació vigent per UC031 en candidata — 28/10/2026

**SUPERADES PARCIALMENT PER [DEC-UC031-COMPLETAR-DESENVOLUPAMENT-2026-10-28-01](../../00-control/01-governanca/DEC-UC031-COMPLETAR-DESENVOLUPAMENT-2026-10-28-01.md)** les precondicions de subsanació de §4 i la fila REJECTED→SENT de §6. La fotografia de 10/10 es conserva a sota; el codi canònic UC077 ja persisteix el rebuig com DEAD_LETTER. [Implementació i fonts AEAT revalidades](../04-casos-us/UC-031/04-desenvolupament-complet-2026-10-28.md), continuació #1316/#1296/#922/#924 i composició #1392, encara no main.

| Supòsit acreditat per font immutable i ledger coherent | Mode | Subsanacion / RechazoPrevio |
|---|---|---|
| Registre acceptat, amb o sense errors | SUBSANACION | S / N |
| Alta o corrector rebutjat, sense registre remot acceptat a la mateixa història | SIN_REGISTRO_PREVIO | S / X |
| Subsanació rebutjada d'un registre remot existent | SUBSANACION_RECHAZADA; àlies històric RECHAZO_PREVIO | S / S |
| PENDING/0, estat incert, prova incompleta/contradictòria o duplicat | Revisió; no subsanació nova | — |

La proposta V2 vincula la prova a l'aprovació; no transforma aprovacions antigues pendents ni registres ja emesos. El rebuig conserva REJECTED/DEAD_LETTER; una correcció aprovada encuada pot aportar un certificat atòmic verificable que permet continuar FIFO. No canvia l'original a SENT, no elimina altres bloqueigs, no tanca incidents i no prova acceptació remota. UC075 i la separació entre rectificatives, diners i documents continuen sota les regles respectives. Casos fiscals operatius, configuració i entorn pendents; desenvolupament complet en candidata.

## Fotografia de política del 10/10 — conservar amb la superació parcial anterior

**Data de reconciliació:** 2026-10-10  
**Tall tècnic contrastat:** `main@e6296a5de5d07c169517016f1772f19c497f9e9b`  
**Estat:** documentació canònica de política tècnica i funcional. **No acredita desplegament ni prova real AEAT PRE/PROD.**

## 1. Objectiu i frontera

A PrisMa hi ha quatre mecanismes diferents que no s'han d'intercanviar:

1. **Factura rectificativa R1–R5:** crea una nova factura fiscal, amb número propi de sèrie R i referència a la factura rectificada.
2. **Subsanació d'un registre de facturació:** crea un nou `RegistroAlta` corrector per a la mateixa identitat de factura; no crea una factura R.
3. **Anul·lació d'un registre:** crea un `RegistroAnulacion`; no equival a una factura rectificativa ni a una devolució de diners.
4. **Recuperació/conciliació de transport:** resol un estat remot incert; no autoritza per si mateixa cap rectificativa, subsanació ni anul·lació.

La classificació funcional ha de decidir primer quin dels quatre mecanismes correspon. El text d'un botó, un import negatiu o l'existència d'una devolució bancària no determinen per si sols la figura fiscal.

## 2. Factura rectificativa

El flux executable UC-005 construeix una factura nova de sèrie `R`. El caller no pot aportar arbres AEAT natius: `InvoicePayloadValidator` i `ManualRectificationPayloadBuilder` rebutgen `aeat_fields`, `aeat_header` o `aeat` aportats des de negoci.

El pipeline actiu és:

```text
ManualRectificationPayloadBuilder
  -> snapshot rectification normalitzat
  -> FiscalSnapshotFactory
  -> RegistrationSnapshot
  -> FiscalMapper
  -> RecordFactory
  -> XML/XSD + hash/cadena
```

Regles vigents:

| Regla funcional | Registre AEAT |
| --- | --- |
| `DIFERENCIES` | `TipoRectificativa=I` |
| `SUBSTITUCIO` | `TipoRectificativa=S` |
| factura original | `FacturasRectificadas.IDFacturaRectificada` |
| substitució | `ImporteRectificacion` obligatori |
| diferències | `ImporteRectificacion` prohibit |
| dades fiscals | `Desglose` generat centralment des de línies/snapshot normalitzats |
| original | no s'edita fiscalment; es conserva i queda funcionalment `RECTIFIED` |

`RecordFactory::checkAlta()` reforça que R1–R5 portin `TipoRectificativa`, que S porti `ImporteRectificacion` i que I no el porti.

### 2.1. Fail-closed fiscal

Un únic `amount` no és suficient per reconstruir qualsevol cas fiscal. El builder exigeix dades fiscals explícites quan la factura és subjecta a IVA i falla tancat quan no pot determinar el perfil fiscal amb seguretat. No s'ha de deduir un `Desglose` complex des d'un total comercial.

Els casos jurídics R1/R2/R3/R4/R5 i el seu abast funcional es governen separadament a la matriu de tipus de factura; aquesta decisió no converteix l'allowlist tècnica en autorització funcional.

## 3. Rectificació fiscal ≠ devolució de diners

Una factura R positiva o negativa és un document fiscal. **No crea automàticament cap moviment bancari ni de caixa.**

El flux UC-005 no crida `PaymentService::registerPayment()`. La suite d'integració comprova que l'emissió d'una rectificativa no crea cap fila a `payment_transaction`.

Per tant:

- una rectificativa negativa no prova que s'hagi retornat diners;
- una devolució real s'ha de registrar com a moviment econòmic separat, amb la seva evidència i idempotència;
- una rectificativa positiva no prova que s'hagi cobrat cap import addicional;
- un canvi de curs pot requerir rectificació fiscal, transferència interna, cobrament addicional, devolució, saldo o cap moviment econòmic, segons el fet real;
- els camps econòmics de la factura original no s'han de copiar a la rectificativa com si fossin un nou cobrament.

Aquesta separació és coherent amb la traçabilitat actual: les relacions de scope es poden heretar, però no es copien `IDPAG`, `DS_ORDER` ni `ID_FACTURA_LINIA` com si la R fos el mateix moviment econòmic.

## 4. Subsanació d'un registre

`FiscalRecordPayloadBuilder::subsanation()` admet quatre modalitats internes. `RecordFactory::correct()` genera sempre un nou `RegistroAlta` amb `Subsanacion=S` i conserva la mateixa identitat de factura.

| Modalitat interna | `Subsanacion` | `RechazoPrevio` | Precondició local |
| --- | --- | --- | --- |
| `SUBSANACION` | S | N | registre anterior `ACCEPTED` o `ACCEPTED_WITH_ERRORS` |
| `RECHAZO_PREVIO` | S | S | registre anterior `REJECTED` |
| `SIN_REGISTRO_PREVIO` | S | X | `PENDING`, cua `PENDING`, `ATTEMPTS=0` |
| `SUBSANACION_RECHAZADA` | S | S | subsanació anterior rebutjada / estat anterior `REJECTED` |

Invariants:

- una subsanació no pot canviar `IDEmisorFactura`, `NumSerieFactura` ni `FechaExpedicionFactura`;
- una factura `CANCELLED` no admet una nova subsanació;
- `REVIEW` o `PROCESSING` bloquegen una nova correcció fins que l'estat remot es reconciliï;
- `SIN_REGISTRO_PREVIO` només és admissible quan es pot demostrar localment que no hi ha hagut cap intent.

## 5. Anul·lació d'un registre

`RecordFactory::cancel()` conserva la identitat de la factura anul·lada i crea un `RegistroAnulacion`.

| Modalitat | `SinRegistroPrevio` | `RechazoPrevio` | Precondició |
| --- | --- | --- | --- |
| `NORMAL` | N | N | anul·lació ordinària d'un registre existent |
| `RECHAZO_PREVIO` | N | S | registre anterior `REJECTED` |
| `SIN_REGISTRO_PREVIO` | S | N | registre `PENDING`, cua `PENDING`, `ATTEMPTS=0` |

Una anul·lació de registre no implica automàticament anul·lar una inscripció, retornar diners ni emetre una factura R. Aquestes decisions pertanyen al cas de negoci corresponent.

**Revalidació UC-075, 26/10/2026:** la regla de rebuig previ de §6 s'aplica també
quan el caller omet el mode i el builder selecciona `NORMAL`: si el resultat
anterior és `REJECTED`, la nova anul·lació ha de declarar `RECHAZO_PREVIO`.
El validador compartit s'endureix en la branca d'auditoria, sense nova política
jurídica ni canvis als replays ja existents. [Dossier, SHA, proves i dependències
encara no integrades](../04-casos-us/UC-075/2026-10-26-auditoria-consolidacio.md).

## 6. Estat remot incert i recuperació

No es pot declarar `SIN_REGISTRO_PREVIO` després d'un timeout o d'un intent remot incert només perquè no hi hagi una resposta local neta.

La política implementada és:

| Resultat/estat | Tractament |
| --- | --- |
| `ACCEPTED` | terminal, cua `SENT` |
| `ACCEPTED_WITH_ERRORS` | terminal, `SENT`, revisió si correspon |
| `REJECTED` | terminal, `SENT`; la correcció posterior ha de declarar rebuig previ |
| timeout / resultat remot incert | `REVIEW`; no reintent cec |
| resposta duplicada terminal | conservar resultat; no reenviar |
| `PROCESSING` caducat | recuperar lock i passar a reconciliació |
| error local inequívocament reintentable | `RETRY` segons política |
| esgotament de reintents | bloqueig/revisió segons worker vigent |

La cadena fiscal és ordenada. Un element anterior en `REVIEW`, `PROCESSING`, `RETRY` no vençut o estat terminal pendent de conciliació no s'ha de saltar per enviar registres posteriors.

## 7. Atomicitat i immutabilitat

El risc històric «emetre la R i després fallar en crear `factura_rectificacio`» està resolt al nucli actual:

- `InvoiceService` obre la transacció;
- `ManualRectificationService` rellegeix l'original amb `FOR UPDATE`;
- relació R→original i estat `RECTIFIED` s'escriuen en el callback `beforeCommit`;
- el fingerprint es recalcula sota lock abans de confirmar;
- una fallada de vinculació provoca rollback del graf de rectificació.

Això no converteix el PDF, el transport AEAT o una devolució econòmica en part de la mateixa transacció.

## 8. Evidència de codi i proves

Regles suportades directament per:

- `sif/src/Service/ManualRectificationPayloadBuilder.php`
- `sif/src/Service/ManualRectificationService.php`
- `sif/src/Service/FiscalRecordPayloadBuilder.php`
- `sif/src/Service/FiscalRecordTransitionValidator.php`
- `sif/src/Aeat/FiscalMapper.php`
- `sif/src/Aeat/RecordFactory.php`
- `sif/tests/Integration/ManualRectificationServiceTest.php`
- `sif/tests/Integration/ManualRectificationAtomicityTest.php`
- `sif/tests/Integration/FiscalLifecycleCoverageTest.php`
- `sif/tests/Unit/AeatCorrectionPolicyTest.php`

Aquesta documentació descriu codi versionat. La validació PRE/AEAT real continua sent un gate separat i ha de conservar XML request/response, CSV, hashes, certificat/entorn i SHA exacte de la versió provada.

## 9. Regla d'ús documental

Aquest fitxer és la decisió canònica transversal per distingir **R / subsanació / anul·lació / recuperació / moviment econòmic**.

Els documents de `documentacio-pendent-validacio/` es conserven com a procedència històrica. No s'han d'utilitzar com a font vigent quan contradiguin aquest document o el codi executable actual.
