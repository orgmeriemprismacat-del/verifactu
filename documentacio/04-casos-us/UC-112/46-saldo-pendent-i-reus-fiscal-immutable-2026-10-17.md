# UC-112/46 · Tancament de la foto comercial pre-TPV i reús immutable CURS

> **ADDENDA VIGENT 18/10/2026 (SUPERADA PER aquesta addenda la fotografia de blobs i recomptes anterior):** la PR #1096 incorpora el suport del separador decimal llegat `A_PAGAR='50,00'` amb dos decimals exactes (sense floats), i completa els guards de reús: `OPERATION_TYPE`, `SOURCE_CHANNEL`, `CLASSIFICATION`, `CLASSIFICATION_REASON`, estat `READY_FOR_PAYMENT/INTENT_CREATED`, procedència immutable del participant, línia de tipus `PRODUCT` sense pare, estat `READY_FOR_PAYMENT`, preus, TAX/E1 i snapshots. Un `CANCELLED/REVIEW` no es converteix en pagable pel sol fet de tenir `UUID_INTENT=NULL`; la retirada bancàriament verificada integrada a main restaura explícitament `READY_FOR_PAYMENT` per al seu propi procés.
>
> **SHA de codi actuals de la branca, NO de main:** `CourseIntentSnapshotValidator.php@d99702609e8d87d8049ca6308ea210c342baba32`; `CoursePaymentCommercialStager.php@fc1e1765fd505709d2ff5a64a6596a54e82904e6`. **Proves PHP 8.4.24 realment EXECUTADES en dos mètodes exactes:** saldo i coma decimal **10.110 PASS / 0 FAIL**, FNV `b2ad8539` (2.501 bytes); reús/estat de l'operació **21 PASS / 0 FAIL**, FNV `d360cefe` (2.153 bytes). **15 comprovacions estàtiques GitHub PASS.** Evidència [18/10: saldo i reús CURS](../../05-proves-i-evidencies/UC-112/2026-10-18-saldo-i-reus-cur-php-exacte.json).
>
> **Tests PUBLICATS, NO EXECUTATS sobre els fitxers complets actuals:** runner validador 70 casos + 10.100 cèntims; stager de rebutjos 38 casos + 10.100 cèntims; runner nou positiu amb fake PDO i comprovació de modificacions; Node 6 fixtures; suite offline total **34 subprocessos**. No és un resultat PASS d'aquestes suites completes. **NO-GO d'entorn** mantingut, UC-115 places PAUSADA, PR #1096 DRAFT, sense merge, DDL, flags ni desplegament.


**Data:** 17/10/2026. **Estat de codi:** implementat **únicament a la [PR #1096](https://github.com/orgmeriemprismacat-del/verifactu/pull/1096), DRAFT / NO MERGED**. S'han executat controls PHP reals sobre mètodes byte-idèntics, però ni la suite completa del checkout ni les proves amb MySQL i Redsys. No es demana cap decisió funcional nova.

## Fonts i decisions que es preserven

- **main examinat:** `c7d65cc28fa4481cf4776028415af65e15f53b91`. La recuperació bancària selectiva UC-112 de #1077 ja hi és; l'absència de callback no justifica renovar cap intent. La [decisió DEC-UC112-RENEWAL-2026-10-16-01](../../../00-control/01-governanca/DEC-UC112-RENEWAL-2026-10-16-01.md) continua intacta.
- **Fraccionament DEC-FRAC-2026-10-11-01..06:** cap segon cobrament o factura fictícia; cada import s'imputa a la cobertura real i el saldo contractual no pot ser superat. Aquest treball comprova una fotografia *abans del TPV*; **no emet factures**.
- **Productors consultats:** `RedsysCoursePaymentIntentService.php` de main congela en `payment` els camps `idpag`, `amount`, `pending_before`, `paid_before`, `contract_total`; l'inscripció llegada aporta `A_PAGAR`. `PrismaStudentCourseCheckoutService.php` produeix `contract_total/paid_before` però no `pending_before`. El `LegacyCourseSnapshotRepository` antic pot ometre el contracte: **no s'inventa cap dada per omplir aquests camps**.
- **No interferències:** promocions i acumulació UC-020c/#978, escolar F-03/#852, GRUP/#976 i PACK F-01/#856 romanen als seus fronts propietaris; reserva UC-115 **PAUSADA**.

## Codi executable nou (PR #1096)

| Consumidor | Fitxer i blob Git | Defensa implementada |
| --- | --- | --- |
| Intenció Redsys CURS | `sif/src/Service/CourseIntentSnapshotValidator.php@3b2a47b7de6b3934874baa1a3241c46ffe7a9f06` | `pending_before >= receipt`; si hi ha `contract_total + paid_before`, `pending_before = contract_total - paid_before`; si existeix `inscription.A_PAGAR`, ha de coincidir exactament en cèntims amb `contract_total`. Aplicat **abans** de la branca amb/sense descompte, preservant formes llegades sense camps opcionals. |
| Preparador comercial | `sif/src/Service/CoursePaymentCommercialStager.php@a9a0ae3251bc32974ff15d91b504ec0100631398` | Denega preu `A_PAGAR` diferent de `contractTotal` **abans del primer SELECT/INSERT**. En reús d'una operació ja existent torna a contrastar `PRICE_SNAPSHOT_JSON` **i `TAX_SNAPSHOT_JSON`**; també valida descripció, quantitat, import brut/net, unitat, descompte, règim/rate/amount, causa E1 i `SNAPSHOT_JSON` de la línia. Les discrepàncies retornen 409, no es reescriuen silenciosament. |

**No s'ha canviat** cap regla E1 ni l'import de la factura: només s'ha establert que, quan es recupera una intenció, la mateixa operació comercial ha de conservar els bytes/valors de la foto congelada. Una rectificació o canvi posterior ha d'utilitzar el seu propi recorregut, no un reús d'IDPAG/DS_ORDER.

### Seqüència sense banc

```mermaid
sequenceDiagram
    participant WEB as WEB / inscripció
    participant PAY as PAY RedsysCoursePaymentIntentService
    participant ST as CoursePaymentCommercialStager
    participant V as CourseIntentSnapshotValidator
    participant DB as SIF operació comercial
    WEB->>PAY: IDPAG, oferta confirmada, import sol·licitat
    PAY->>PAY: Rellegir A_PAGAR, PAGAMENT i conciliació SIF
    PAY->>ST: stage(context, rebut, paid_before, total)
    ST->>ST: Validar A_PAGAR = total i rebut ≤ saldo
    ST->>DB: Bloquejar operació o crear fotografia
    DB-->>ST: PRICE_SNAPSHOT_JSON, TAX_SNAPSHOT_JSON i línia
    ST->>ST: Reús? Verificar tax, quantitat, descripció, imports i E1
    alt Foto alterada o saldo incompatible
        ST-->>PAY: 409; sense nou intent
    else Foto coherent
        PAY->>V: Validar intenció CURS i frozen payment
        V->>V: A_PAGAR = contract_total i pending = total - paid
        V-->>PAY: Vàlid; sense mutar el snapshot
    end
```

El diagrama descriu el contracte de les peces, **no és una prova E2E del pas per banc**. L'ordre real de crides de `V` és a `RedsysPaymentIntentService::create` després del staging i abans de registrar el nou intent; cada consumidor conserva les transaccions pròpies.

## Proves executades i preparades — tall exacte

**EXECUTAT en local amb PHP 8.4.24, sense BD real ni cap secret:**

| Mètodes exactes del blob candidat | Controls | Resultat | Empremta |
| --- | --- | --- | --- |
| `assertFrozenCourseBalance` i `moneyToCents` | 10.100 combinacions monetàries + 8 casos de saldo, preu i compatibilitat | **10.108 PASS / 0 FAIL**, exit 0 | FNV-1a32 `03dbf335`, **2.006 bytes** |
| `ensureLine`, `assertOperationMatches`, `moneyEquals`, `canonicalJson` | 21 casos: reús correcte, dos JSON equivalents amb ordre diferent i camps fiscals/comercials alterats | **21 PASS / 0 FAIL**, exit 0 | FNV-1a32 `f3920ba8`, `ac4dc3ca`, `47d3d717`, `277406bc` |

**Esquema SIF contrastat per lectura estàtica:** `commercial_operation.TAX_SNAPSHOT_JSON` i `commercial_operation_line.SNAPSHOT_JSON` són JSON NOT NULL; `TAX_RATE DECIMAL(5,2)`, import, quantitat i preu de línia `DECIMAL(...,2)`. Això evita una falsa incompatibilitat de format decimal en els guards que reutilitzen el parser exacte de cèntims; **10/10 comprovacions d'esquema PASS**, cap migració aplicada.

**21/21** comprovacions estàtiques addicionals sobre 10 fitxers exactes Github PASS, incloses les consultes SQL esperades pels repositoris. Són **estàtiques**, no processos PHPUnit/PHP executats.

**PUBLICATS, PENDENTS D'EXECUTAR SOBRE ELS BLOBS ACTUALS:**

- `sif/tests/run-uc112-course-frozen-nondiscount-no-db.php`: **63 exemples + 10.100 casos** de cèntims (classe completa).
- `sif/tests/run-uc112-course-staging-balance-no-db.php`: **35 exemples + 10.100 casos** de cèntims (classe completa + rebutjos abans de SQL).
- **Nova** `sif/tests/run-uc112-course-staging-replay-fakepdo.php`: executa el `stage()` amb repositoris de producció i PDO sintètic, comprovant inserció inicial de 3 files, reintents idempotents, snapshots PRICE/TAX, 409 davant alteracions de tax i línia, enllaç immutable d'intent i nova fracció diferenciada.
- `sif/tests/run-uc112-selective-offline.php`: ampliat a **34 subprocessos** (13 comprovacions de sintaxi, 15 runners PHP i 6 escenaris multizona); **no executat íntegrament** en un checkout complet.
- `sif/tests/uc112-pre-tpv-frozen-snapshot-contract.cjs`: font estàtica ampliada, **no executada en aquest blob**.

[Evidència JSON amb SHAs, FNV, stdout i limitacions](../../05-proves-i-evidencies/UC-112/2026-10-17-frozen-pending-and-tax-replay-native.json). Els PASS de les versions anteriors en UC-112/43..45 són **històrics**, i no s'han traslladat al nou SHA.

## Pendents reals, cap canvi ocult

- **No executat:** MySQL 8 en dues sessions/locks, REDSYS real i verificació de banc, callback HMAC HTTP, worker/CHARGE, factures F1/rectificatives/AEAT, PDF/QR, correus SMTP, DEV/TEST/PRE/PROD, migració, paquet físic, desplegament i verificació fiscal.
- **Capacitat UC-115:** roman PAUSADA; els sis stagers examinats conserven `capacity_snapshot_json = null` i **no hi ha reserva de plaça implícita** en el staging.
- **#852 genèric:** la seva correcció de rang `IDPAG` ja és en branca propietària, **no en main**. Manté una forma decimal canònica més estricta; no fusionar-la indirectament des de #1096. Les dependències del manifest PAY canònic de main (més de 900 fitxers SIF) s'han de conservar quan algun dia s'autoritzi la integració.

**Conclusió:** són nous controls implementats i coberts per prova de mètodes exactes sense participació de la responsable. **El cas complet segueix PARCIAL / NO-GO d'entorn; #1096 NO MERGED.**
