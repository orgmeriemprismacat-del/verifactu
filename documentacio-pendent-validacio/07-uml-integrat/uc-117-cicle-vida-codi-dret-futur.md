# UC-117 · Cicle de vida d'un codi promocional o dret futur

<!-- graphics-pages-129:2026-10-16 -->
## Contrast gràfic i fronteres del canal · 16/10/2026

**Tall local:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** `CODI_PARCIAL`, parcial.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-117.md) · [Pàgines, permisos i fonts amb línies](../../documentacio/04-casos-us/UC-117/revisio-grafica-pagines-permisos-2026-10-16.md) · [Portada comuna](../../documentacio/04-casos-us/UC-117/README.md).

Els serveis de regal/novell gestionen reserva, aplicació i alliberament dels seus drets; validar titular/preu i preview d'un codi promocional personal exigeix contracte específic i no un motor universal inferit.

**Frontera funcional:** Hi ha 2 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

Les classes mostren signatures i dependències tipades, sense inventar relacions entre peces compartides. La seqüència condensa el contracte del fragment citat, sense representar tots els missatges interns ni connectar automàticament totes les pàgines. L’activitat sintetitza el flux revisat; no és una traça d’execució.

### Classes · signatures locals

![UC-117 classes · contrast parcial](../../documentacio/04-casos-us/UC-117/uml/04-classes-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-117/uml/04-classes-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-117/uml/04-classes-contrast-grafic-2026-10-16.mmd).

### Seqüència · contracte parcial

![UC-117 sequencia · contrast parcial](../../documentacio/04-casos-us/UC-117/uml/05-sequencia-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-117/uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-117/uml/05-sequencia-contrast-grafic-2026-10-16.mmd).

### Activitat · flux i límits

![UC-117 activitats · contrast parcial](../../documentacio/04-casos-us/UC-117/uml/06-activitats-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-117/uml/06-activitats-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-117/uml/06-activitats-contrast-grafic-2026-10-16.mmd).

### Cobertura dels sis tipus

| Tipus | Contrast d’aquest lot |
| --- | --- |
| Classes | Signatures i dependències tipades dels components citats, no model complet de domini. |
| Seqüència | Contracte de fragment amb mètode/línia citats, no call graph exhaustiu. |
| Activitats | Síntesi del flux i frontera de permisos; branques/pàgines completes pendents. |
| Casos d’ús | Objectiu/actors de l’antecedent conservats; rols efectius només on hi ha evidència a la matriu. |
| Estats | Estats anteriors continuen com a antecedent o FINAL; no se certifica que tots tinguin writer/transició executables. |
| Components | Fonts PHP/HTTP concretes a la matriu; una dependència no acredita un adaptador de canal complet. |

<!-- /graphics-pages-129 -->

<details>
<summary>Antecedent íntegre anterior al contrast gràfic: consultar-ne el tall i els pendents</summary>

<!-- detailed-flow-139:2026-10-16 -->
## Contrast detallat del flux · DESENVOLUPAT / FINAL

**Tall:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** CODI_PARCIAL.

Els serveis de regal/novell gestionen reserva, aplicació i alliberament dels seus drets; validar titular/preu i preview d'un codi promocional personal exigeix contracte específic i no un motor universal inferit.

**Correspondència amb la fitxa:** `UC117-FLOW-001`, `UC117-COMP-001`, `UC117-FISC-001`, `UC117-FIN-001`.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-117.md) · [Traça de canvis](../../documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

**Lectura de l’UML conservat:** contrast de flux textual i components acotat a les fonts citades. Les classes conceptuals, les fletxes i els apartats ACTUAL/FINAL antics continuen requerint revisió per acció; aquesta correspondència no valida íntegrament tots els diagrames.
<!-- /detailed-flow-139 -->

<!-- functional-review-139:2026-10-16 -->
> **Vigència UML 16/10/2026 · UC-117.** Hi ha cicles específics de regal i promoció novell; no equivalen a un motor universal de codis. Les PR de preview personal i CLAIM mantenen dependències de titular/preu.
> [Contrast funcional i components al tall local](../../documentacio/04-casos-us/UC-117/revisio-funcional-2026-10-16.md). Aquesta nota supera només les afirmacions incompatibles amb el contrast indicat; no revalida totes les fletxes ni converteix FINAL en codi executat. Producció no verificada.
<!-- /functional-review-139 -->

**Abast de la fitxa original:** emissió, titular, regla, caducitat, reserva, consum, anul·lació i reversió, amb idempotència i història. **Bloquejant de negoci:** tipus de dret, transferibilitat, acumulació, caducitat, reserva i reversió després de cancel·lació. Un codi de descompte **no és** per definició saldo de diners ja cobrats, i un regal prepagat no s'ha de convertir silenciosament en descompte comercial.

**Evidència:** la migració defineix `commercial_entitlement` (UUID, `ENTITLEMENT_TYPE`, `CODE_HASH`, `HOLDER_PARTY_KEY`, `ORIGIN_UUID_OPERATION`, `CONSUMED_UUID_OPERATION`, `RULE_VERSION/SNAPSHOT_JSON`, `FACE_VALUE`, `DISCOUNT_PERCENT`, `STATUS`, dates, `IDEMPOTENCY_KEY`) i `commercial_entitlement_event` amb origen/destí d'estat i correlació. **No hi ha encara un gestor PHP GENÈRIC de tots els tipus de dret** (reserva, consums, reversió, activació i lliurament) a `sif/src/Service`. **Peces específiques de UC-111 preparades EN BRANCA:** [NovicePromotionGrantService](../../sif/src/Service/NovicePromotionGrantService.php) concedeix el saldo novell després d'una JASOM validada i cobrada, [NovicePromotionCodePreparationService](../../sif/src/Service/NovicePromotionCodePreparationService.php) prepara un codi xifrat, i [NovicePromotionRedemptionService](../../sif/src/Service/NovicePromotionRedemptionService.php) modela reserva per matrícula, confirmació postfactura i alliberament de reserva sense moviment bancari fictici. No són un gestor genèric ni acrediten que el checkout, els correus, els consums o les factures ja s'executin a producció. `LegacyCourseInvoicePayloadBuilder` pot portar codi/import al snapshot fiscal, però no valida ni consumeix el dret.

## 1. Fitxa funcional

| Moment | Dades, validació i resultat |
| --- | --- |
| Emissió | Identificar regla, versió, titular, operació d'origen, productes/edicions admissibles, valor o percentatge **segons tipus**, caducitat i clau idempotent. No afirmar que `FACE_VALUE` és un ingrés bancari. |
| Reserva | Comprovar estat i propietari, bloquejar el dret durant una oferta UC-112 amb identificador d'operació i termini definit per negoci. **La taula té `RESERVED_AT`, però no un camp propi `RESERVED_UUID_OPERATION` ni `RESERVATION_EXPIRES_AT`**: la vinculació/expiració s'ha de dissenyar, no deduir de la data sola. |
| Consum | Després de confirmar l'operació pertinent, passar a consum una sola vegada amb `CONSUMED_UUID_OPERATION`, event i idempotència; verificar que el tipus de dret determina **descompte** o **aplicació de valor prepagat**, que tenen efectes econòmics diferents. |
| Anul·lació/reversió | Registrar event nou amb motiu i situació original; no esborrar event antic ni reescriure factura emesa. Determinar si el dret torna a ser utilitzable i si existeix una devolució monetària **real**. |
| Accés | No revelar `CODE_HASH`, dades del titular ni justificants a tercers. Guardar només la informació necessària a la línia fiscal i als documents visibles. |
| Estats | La columna `STATUS` existeix però **el DDL no imposa enum ni graella de transicions**; `ISSUED/RESERVED/CONSUMED/CANCELLED/EXPIRED` són denominacions funcionals orientatives fins que es tanqui el diccionari executable. |

### Flux i variants

1. Crear o recuperar dret per clau d'emissió i operació d'origen; validar titular, regla i tipus concret.
2. Reservar-lo amb exclusió de compres competidores: dues intencions TPV no poden gastar el mateix dret d'ús únic.
3. En callback denegat/caducitat, alliberar reserva **si** la política ho permet, amb event; no transformar-lo en `CONSUMED`.
4. En compra confirmada, aplicar l'import/percentatge coherent amb el dret, consumir-lo amb referència a la nova operació i registrar event terminal. Si el dret és promocional, el descompte no crea `CHARGE`; si és valor prepagat, la transferència interna ha d'enllaçar el moviment extern **de la compra original** i la inscripció de destinació.
5. Un retry consulta el dret i l'operació de consum anterior; si import, destinació o titular difereixen, conflicte, no reús cec.
6. Una baixa posterior exigeix decisió de reversió/retorn i classificació fiscal separada, sense modificar la factura original.

**Proves pendents:** carrera de dues compres amb el mateix codi, caducitat durant TPV, reintents, titular no coincident, codi multiús (un `CONSUMED_UUID_OPERATION` no representa N consums), descompte vs prepagament i anul·lació després d'emetre.

### 1.1. Pont amb la taula `promocions` del llegat

El circuit real documentat de codis personals conserva `CODI_DESCOMPTE`, `DNI`, `MES`, `CURS`, `PERCENTATGE`, `USED`, `DATAI` i `DATAF` a `promocions`. `cnsSiTePromocioDispo` comprova patró, titular, disponibilitat i vigència, i `updDataFPromocio` pot tancar la promoció en un canvi de curs. El patró `MACABODETITULAR#...` es descriu com a personal, intransferible i d'un sol ús; això no converteix tots els codis en drets d'un sol ús.

La migració a `commercial_entitlement` ha de preservar correspondència amb la fila d'origen, titular, regla, vigència i usos previs. Un codi `USED=1` no pot esdevenir un dret nou disponible només perquè la importació li assigna un UUID nou. Per a un codi de consum limitat cal distingir reserva abans de pagar i consum després de la compra confirmada; la consulta llegada `USED=0` no resol per si sola dues compres simultànies. Aquest coordinador continua com a **disseny pendent**.

Si el codi s'ha tancat durant un canvi de curs, la reversió d'aquest canvi ha de determinar expressament si el dret es recupera i registrar un event nou; no restaurar-lo automàticament amb un UPDATE de dates o d'USED. Un codi de descompte no és un saldo bancari ni un regal prepagat, encara que tots puguin tenir una cadena de bescanvi.

### 1.2. Proves específiques de migració i reversió (no executades)

| ID | Escenari | Resultat |
| --- | --- | --- |
| CE-01 | Migrar codi personal del llegat ja USED=1 | Conservar consum i titular; no reemetre'l com a disponible. |
| CE-02 | Dues compres simultànies sobre el mateix codi d'un ús | Reserva/consum únics; segon intent conflictual sense duplicar descompte. |
| CE-03 | Callback denegat abans de consum | Reserva recuperable només segons política i traça, cap dret consumit fictici. |
| CE-04 | Canvi de curs tanca DATAF i després es desfà | Revisió de dret i nou event, sense reobertura automàtica. |
| CE-05 | Codi públic multiús | Model d'usos individuals, no un sol CONSUMED_UUID_OPERATION per totes les compres. |

### Relació amb UC-111 — concessió aïllada, consum/correu no integrats

La [migració `novice_promotion_grant`](../../sif/database/migrations/2026_09_22_000008_add_novice_promotion_grant.sql) imposa una concessió de **saldo promocional** per persona amb valor original i disponible. `commercial_entitlement.CONSUMED_UUID_OPERATION` és singular i NO representa N consums; la [migració 000012](../../sif/database/migrations/2026_09_25_000012_add_novice_promotion_application.sql) i el [servei UC-111](../../sif/src/Service/NovicePromotionRedemptionService.php) preparen la reserva, l'aplicació i l'alliberament PER MATRÍCULA de destinació, amb import, estat, UUID i idempotència independents. Encara no estan connectats al motor de preus, factura ni cobraments reals de la nova inscripció. La concessió crea inicialment `CODE_HASH=NULL`, però ja existeix una peça interna de preparació xifrada del codi i un worker privat SENSE transport/cron desplegat. No confondre saldo promocional nou amb `credit_balance` de diners ja pagats ni transformar cap aplicació en `payment_transaction`.
### 1.3. UC-111: múltiples aplicacions en un únic dret — tall de desenvolupament 25/09/2026

La [política pura d'import](../../sif/src/Domain/NovicePromotionAmountPolicy.php) descompta DESPRÉS dels altres descomptes ordinaris i conserva el romanent dins del mateix dret i la seva caducitat original. La [taula d'aplicacions](../../sif/database/migrations/2026_09_25_000012_add_novice_promotion_application.sql) té `RESERVED/APPLIED/RELEASED/REVERSED`; **REVERSED és estat del model sense servei de reversió implementat encara**, ja que el canvi/baixa requereix regles i documents fiscals propis. [NovicePromotionRedemptionService](../../sif/src/Service/NovicePromotionRedemptionService.php) pot reservar/descomptar provisionalment en una transacció i confirmar només si la factura FINAL ja emesa i pagada acredita EXACTAMENT el descompte en el snapshot i totals, o retornar saldo únicament si no existeix encara cap intenció Redsys ni factura de destinació. No genera ni rectifica factures.

**Pendents de UC-20d/117:** enllaçar controlador autenticat, adaptador de càlcul de preus, reserves/confirmació amb operació de pagament signada, cas de curs totalment cobert (factura de net zero), destinació amb facturació fraccionada, caducitat de reserves i conciliació de callbacks tardans, baixa/canvi i cadena de saldo derivat. No donar per comprovats concurrència ni integritat referencial: la fase de proves MySQL s'ha ajornat a petició expressa. Les [sis proves UNITÀRIES pures del càlcul](../../sif/tests/Unit/NovicePromotionAmountPolicyTest.php) només estan escrites.
### 1.4. Línia de procedència UC-111 després d'una baixa o canvi de curs (tall 25/09/2026)

[NovicePromotionDestinationAdjustmentPolicy](../../sif/src/Domain/NovicePromotionDestinationAdjustmentPolicy.php) és una peça PURA que separa part promocional i diners reals elegibles per a una baixa, i calcula el traspàs al curs nou sense atorgar un segon dret. [NovicePromotionLineagePolicy](../../sif/src/Domain/NovicePromotionLineagePolicy.php) proposa cancel·lació/reclamació en retornar JASOM llegint una fotografia CONSISTENT de drets originals, derivats i aplicacions; no identifica com a recuperable un consum històric ja substituït per un traspàs o un saldo de baixa. La [migració de procedència 000013](../../sif/database/migrations/2026_09_25_000013_add_novice_promotion_lineage.sql) prepara tres registres: saldos derivats amb `PARENT_UUID_DERIVED_BALANCE`, aplicacions per cadascun i transferències de curs encadenades amb `PREVIOUS_UUID_TRANSFER`, referències fiscals i idempotència. Un dret derivat roman `PENDING_FISCAL_REVIEW` fins a validar-ne la rectificativa i les condicions econòmiques. La baixa no reobre el romanent de JASOM ni n'allarga la vigència; el saldo derivat sí té el seu any propi quan es concedeix.

**Exemple normatiu funcional DEC-23, NO execució en BD:** valor JASOM 90 € → consum 90 € → baixa amb rectificativa crea un dret de baixa 90 € → nou curs utilitza 40 € i el dret de baixa conserva 50 € → en retornar JASOM, immobilitzar els 50 € i proposar recuperar NOMÉS 40 €, sense tornar a reclamar els 90 € històrics. Encara NO hi ha servei fiscal de canvi/baixa, concessions de saldo derivat `ACTIVE`, ús derivat ni endpoint de cancel·lació que executi aquest pla. Els [tretze tests purs de procedència](../../sif/tests/Unit/NovicePromotionLineagePolicyTest.php) i [set de partició/traspàs](../../sif/tests/Unit/NovicePromotionDestinationAdjustmentPolicyTest.php) estan escrits, no executats amb MySQL (fase ajornada).
### 1.5. UC-111 — aprovació interna de baixa i primer traspàs sense nova concessió

La [font d'aprovació de canvis i baixes](../../sif/src/Service/NovicePromotionAdjustmentApprovalSourceInterface.php) és un CONTRACTE intern pendent d'adaptador real amb secretaria: abans de mutar drets cal una decisió fiscal/comercial autenticada i FINAL, coherent amb imports, referències d'aplicació, rectificativa i data. No n'hi ha prou amb un `PENDING_FISCAL_REVIEW`, un actor lliure o una rectificativa que existeixi.

[NovicePromotionDerivedBalanceActivationService](../../sif/src/Service/NovicePromotionDerivedBalanceActivationService.php) pot transformar atòmicament la primera aplicació novell APPLIED en antecedent històric `REVERSED/CONVERTED_TO_DERIVED` i activar el nou dret de baixa amb import PROMOCIONAL aprovat i vigència pròpia +1 any, revalidant JASOM/rectificativa i deixant els diners reals al circuit monetari separat. [NovicePromotionFirstTransferConfirmationService](../../sif/src/Service/NovicePromotionFirstTransferConfirmationService.php) pot tancar la primera aplicació com a `REVERSED/TRANSFERRED_TO_COURSE` i registrar la transferència CONFIRMED amb factura final i cobrament residual conciliat al curs nou. **La transferència NO és un segon consum ni un saldo concedit de nou:** el registre de traspàs representa l'aplicació activa actual. La [migració 000016](../../sif/database/migrations/2026_09_25_000016_confirm_novice_promotion_course_transfer.sql) afegeix factura final, preu anterior/posterior, decisió i traça del primer traspàs.

**Encara NO HI HA gestor genèric UC-117 complet:** manca el connector d'aprovació AUTENTICADA, l'orquestració fiscal/cobraments i el checkout real, les transferències SUCCESSIVES, baixa del curs successor, bescanvi de drets derivats, cancel·lació per devolució JASOM i l'adaptador que converteixi `STATUS=REVERSED` + `REASON_CODE` + registres derivats/traspassos en una fotografia de procedència sense duplicació. Els serveis són interns i no desplegats. [Cinc tests purs de baixa](../../sif/tests/Unit/NovicePromotionApprovedCancellationPolicyTest.php) i [cinc de primer traspàs](../../sif/tests/Unit/NovicePromotionApprovedTransferPolicyTest.php) escrits, sense execució; MySQL ajornat.
### 1.6. UC-111 — dret derivat de baixa amb N consums parcials

Un `novice_promotion_derived_balance.ACTIVE` ja té un primer servei específic de consum: [NovicePromotionDerivedBalanceRedemptionService](../../sif/src/Service/NovicePromotionDerivedBalanceRedemptionService.php). La [migració 000017](../../sif/database/migrations/2026_09_26_000017_harden_novice_derived_application_redemption.sql) afegeix al ledger derivat fingerprint idempotent, preu ordinari, venciment i release. La reserva resta romanent del dret derivat en la mateixa transacció, la confirmació postfactura no el torna a restar i el release només el retorna si no hi ha intent/factura/evidència fiscal. El saldo de baixa es selecciona per titular autenticat + identificador intern, no per un segon codi públic.

**Encara no és un gestor genèric UC-117:** el checkout/pricing/fiscalitat real no està connectat; no hi ha canvi o baixa d'una `derived_application.APPLIED`, traspassos derivats confirmats, descendència de saldos de baixa executable ni cancel·lació del graf en retornar JASOM. La futura projecció al [NovicePromotionLineagePolicy](../../sif/src/Domain/NovicePromotionLineagePolicy.php) ha de convertir aplicacions derivades SQL en nodes ACTIVE/RESERVED/REPLACED_BY_TRANSFER/REPLACED_BY_DERIVED/RELEASED/CANCELLED sense comptar dos cops el valor. [Cinc tests purs d'elegibilitat](../../sif/tests/Unit/NovicePromotionDerivedBalanceEligibilityPolicyTest.php), no executats; MySQL ajornat.

### 1.7. UC-111 — descendent derivat després d'un curs traspassat

El model de procedència ja permet que una baixa del curs ACTUAL després d'un traspàs confirmat generi un nou dret derivat sense tornar a referenciar l'aplicació històrica: [000018](../../sif/database/migrations/2026_09_26_000018_allow_derived_balance_from_confirmed_transfer.sql) introdueix `SOURCE_UUID_TRANSFER`. [NovicePromotionTransferredDestinationCancellationReviewService](../../sif/src/Service/NovicePromotionTransferredDestinationCancellationReviewService.php) prepara la review i [NovicePromotionTransferredCancellationActivationService](../../sif/src/Service/NovicePromotionTransferredCancellationActivationService.php) tanca el traspàs actual i activa el saldo derivat només amb aprovació final i reconciliació renovada. [000019](../../sif/database/migrations/2026_09_26_000019_close_confirmed_transfer_into_derived_balance.sql) conserva el `CLOSE_REASON` del traspàs.

**Interpretació de procedència:** aplicació original → traspàs confirmat → saldo derivat NO són tres consums. L'aplicació antiga i el traspàs tancat són predecessors històrics; només el saldo derivat i els seus usos vius representen valor pendent. En una futura devolució de JASOM, no sumar predecessors substituïts. Encara falta el projector SQL→graf i la cobertura de traspàs successiu o transferència nascuda d'una aplicació derivada.

### 1.8. UC-111 — traspàs successiu i projecció canònica del graf

El cicle de vida ja pot mantenir una atribució a través de N cursos sense convertir cada canvi en consum nou. [NovicePromotionSuccessiveTransferReviewService](../../sif/src/Service/NovicePromotionSuccessiveTransferReviewService.php) crea la revisió des de `DERIVED_APPLICATION.APPLIED` o l'últim `PREVIOUS_TRANSFER.CONFIRMED`; [NovicePromotionSuccessiveTransferConfirmationService](../../sif/src/Service/NovicePromotionSuccessiveTransferConfirmationService.php) tanca el predecessor i confirma el successor amb el mateix import. La [migració 000020](../../sif/database/migrations/2026_09_27_000020_harden_successive_novice_transfer_sources.sql) deixa explícit el tancament de l'aplicació derivada.

[NovicePromotionLineageProjectionPolicy](../../sif/src/Domain/NovicePromotionLineageProjectionPolicy.php) és ara la projecció canònica entre les quatre taules UC-111 i el graf de `NovicePromotionLineagePolicy`; [NovicePromotionLineageSnapshotService](../../sif/src/Service/NovicePromotionLineageSnapshotService.php) el llegeix sota locks i [NovicePromotionRootRefundPlanService](../../sif/src/Service/NovicePromotionRootRefundPlanService.php) calcula el pla sense mutar. Això evita interpretar `REVERSED`, `CANCELLED` o `TRANSFERRED` de forma aïllada.

**Encara no executiu:** falta l'expedient/freeze de devolució JASOM i el motor de cancel·lació/reclamació; pending reviews/reservations bloquegen el càlcul.

### 1.9. UC-111 — freeze del graf abans de retornar JASOM

La devolució del JASOM ja té una frontera explícita entre pla, refund real i conseqüències promocionals. [NovicePromotionRootRefundReviewService](../../sif/src/Service/NovicePromotionRootRefundReviewService.php) persisteix el graf canònic i congela el root com `REFUND_REVIEW`, impedint noves operacions UC-111. El root es manté congelat mentre el circuit extern executa el refund real de JASOM. [NovicePromotionOriginRefundEvidenceSourceInterface](../../sif/src/Service/NovicePromotionOriginRefundEvidenceSourceInterface.php) + [NovicePromotionOriginRefundEvidencePolicy](../../sif/src/Domain/NovicePromotionOriginRefundEvidencePolicy.php) exigeixen evidència exacta, i [000024](../../sif/database/migrations/2026_09_27_000024_add_novice_origin_refund_evidence.sql) la persisteix.

[NovicePromotionRootRefundExecutionService](../../sif/src/Service/NovicePromotionRootRefundExecutionService.php) només després del refund confirmat i reconciliat (`CHARGE_TOTAL=TOTAL`, `REFUND_TOTAL=TOTAL` per factura) torna a projectar/comparar el hash, cancel·la romanents i crea `PENDING_RECOVERY`. El servei NO inicia el refund i NO cobra la recuperació; aquest desacoblament evita convertir un valor promocional en diners o deute sense evidència del circuit fiscal/pagaments.

**Pendent UC-117:** connector real que executi/observi el `payment_transaction.REFUND`, resolució dels recovery items amb evidència externa i notificacions.

### 1.10. UC-111 — tancament auditable dels imports a recuperar

Després d'executar les conseqüències promocionals del retorn JASOM, cada exposició terminal queda en `novice_promotion_root_refund_recovery.PENDING_RECOVERY`. [NovicePromotionRootRefundRecoveryResolutionService](../../sif/src/Service/NovicePromotionRootRefundRecoveryResolutionService.php) no cobra res: només consumeix una [font externa autoritativa](../../sif/src/Service/NovicePromotionRecoveryResolutionSourceInterface.php) i registra `RECOVERED`, `WAIVED` o `CANCELLED` amb evidència exacta.

**Semàntica:** `RECOVERED` = un sistema extern verificat acredita la recuperació; no significa que SIF hagi creat un CHARGE. 000023 conserva resolution id/actor/evidència. El connector real segueix pendent.

### 1.11. UC-111 — refund JASOM confirmat sota freeze

El freeze `REFUND_REVIEW` no és només una espera d'aprovació: es manté fins que el refund real de JASOM queda confirmat externament i conciliat a BD. Només llavors s'extingeix el valor promocional i es generen els recovery items. Això evita cancel·lar el dret si falla el refund bancari.

[000024](../../sif/database/migrations/2026_09_27_000024_add_novice_origin_refund_evidence.sql) i [NovicePromotionOriginRefundEvidencePolicy](../../sif/src/Domain/NovicePromotionOriginRefundEvidencePolicy.php) formalitzen aquesta porta. Refund parcial o no conciliat manté el root congelat.
### 1.8. UC-111 — finalitzar recovery workflow sense confondre resolt i cobrat

Després del refund real de JASOM i de la cancel·lació promocional, cada ús actiu genera un recovery auditable. Quan tots els items tenen resolució externa (`RECOVERED`, `WAIVED` o `CANCELLED`), [NovicePromotionRootRefundRecoveryCompletionService](../../sif/src/Service/NovicePromotionRootRefundRecoveryCompletionService.php) pot marcar el review `RECOVERY_RESOLVED` i conservar un resum per import/estat. La [migració 000025](../../sif/database/migrations/2026_09_27_000025_close_novice_root_refund_recovery_workflow.sql) afegeix data+resum i amplia els CHECKs.

**Semàntica important:** `RECOVERY_RESOLVED` vol dir «cap work item pendent», no «tot l'import cobrat». `all_value_recovered` només és cert quan el total de `RECOVERED` coincideix amb el total congelat; WAIVED i CANCELLED continuen com a resultats finals explícits. El servei de tancament no fa cap CHARGE/refund/factura.

## 2. UML de casos d'ús

```plantuml
@startuml
left to right direction
actor "Titular del dret" as H
actor "Gestió autoritzada" as G
rectangle "SIF · drets comercials" {
 usecase "UC-117\nGestionar cicle del dret" as Main
 usecase "Validar regla, titular i caducitat" as Valid
 usecase "Reservar durant checkout" as Reserve
 usecase "Consumir una sola vegada" as Consume
 usecase "Registrar event de reversió" as Undo
}
H --> Main
G --> Main
Main ..> Valid : <<include>>
Reserve ..> Main : <<extend>> (si checkout)
Consume ..> Main : <<extend>> (compra confirmada)
Undo ..> Main : <<extend>> (cancel·lació aprovada)
@enduml
```

### Vista Mermaid del cas d’ús

```mermaid
flowchart LR
  a_0["Titular del dret"]
  a_1["Gestió autoritzada"]
  subgraph SIF_BOUNDARY["SIF · drets comercials"]
    u_0(["UC-117<br/>Gestionar cicle del dret"])
    u_1(["Validar regla, titular i caducitat"])
    u_2(["Reservar durant checkout"])
    u_3(["Consumir una sola vegada"])
    u_4(["Registrar event de reversió"])
  end
  a_0 --> u_0
  a_1 --> u_0
  u_0 -.->|include| u_1
  u_2 -.-> u_0
  u_3 -.-> u_0
  u_4 -.-> u_0
```

## 3. Diagrama de classes — model SQL i PHP diferenciats

```mermaid
classDiagram
class CommercialEntitlementService {
 <<DISSENY: no acreditat>>
 +issue(command) entitlement
 +reserve(uuidEntitlement,operation) result
 +consume(uuidEntitlement,operation) result
 +reverse(uuidEntitlement,reason) result
}
class CommercialEntitlementRepository {
 <<DISSENY: taules SQL existents>>
 +lockByUuid(db,uuid) entitlement
 +appendEvent(db,event) result
}
class LegacyCourseInvoicePayloadBuilder {
 <<PHP existent: consumeix snapshot>>
 +build(snapshot) array
}
class EnrollmentFundMovementRepository {
 <<PROPOSTA: prepagament, no implementada>>
 +append(db,movement) result
}
CommercialEntitlementService --> CommercialEntitlementRepository : estat i cronologia
CommercialEntitlementService ..> EnrollmentFundMovementRepository : només valor prepagat
```

## 4. Seqüència — reserva i consum (DISSENY)

```mermaid
sequenceDiagram
actor H as Titular
participant S as CommercialEntitlementService [DISSENY]
participant R as CommercialEntitlementRepository [DISSENY]
participant T as Checkout/TPV [UC-112/03]
participant L as Ledger per inscripció [PROPOSTA]
H->>S: Aplicar codi a una compra
S->>R: lockByUuid i comprovar titular/regla/estat
alt Caducat, utilitzat o d'una altra persona
 R-->>S: Conflicte
 S-->>H: No aplicable
else Disponible
 S->>R: Reservar dret i appendEvent(RESERVE)
 S->>T: Congelar oferta vinculada a la reserva
 alt Pagament denegat o operació cancel·lada
  T-->>S: No confirmada
  S->>R: Alliberar segons política + event
 else Compra confirmada
  T-->>S: Operació confirmada, import i destí
  S->>R: Consum idempotent i appendEvent(CONSUME)
  opt Dret de valor prepagat
   S->>L: Registrar aplicació interna d'origen a inscripció
  end
 end
end
Note over S,L: Classes de gestió i ledger no acreditats al PHP actual.
```

## 5. Traçabilitat

[UC-117 original](../06-fitxes-funcionals/uc-117.md) · [UC-20d codi promocional](uc-020d-aplicar-codi-promocional.md) · [UC-111 origen docent novell](../06-fitxes-funcionals/uc-111.md) · [UC-119 regal prepagat](uc-119-cicle-complet-regal.md) · [Esquema de drets i events](../../sif/database/migrations/2026_09_16_000005_add_operation_lifecycle_tables.sql) · [Builder fiscal](../../sif/src/Service/LegacyCourseInvoicePayloadBuilder.php) · [Fons per inscripció](00-revisio-moviments-inscripcions.md).


</details>
