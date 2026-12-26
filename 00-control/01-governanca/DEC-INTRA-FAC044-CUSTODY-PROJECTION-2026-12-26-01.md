# DEC-INTRA-FAC044-CUSTODY-PROJECTION-2026-12-26-01

Acord de Meriem: completar atribució amb WEB no conciliat i saldos residuals, terminals especialistes i UC071 multiàmbit, integrar main en mode transitori, cap flag activat. Base 6e58bccb8583. Increment de DEC-INTRA-FAC044-ENROLLMENT-CUSTODY-2026-12-26-01, no tancament global.

## Atribució CURS amb WEB pendent i romanent

CUSTODY_ASSIGN_ENROLLMENT_REMAINDER exigeix doble sobre independent, mateix CHARGE, receipt_sha256, import brut, saldo bancari positiu inferior al brut, retorn acumulat i digest dels retorns originals. El saldo exacte coincideix amb l'import esperat de la intenció CURS i la capacitat de la F1 prèvia. Els retorns acreditats continuen sense assignació ni lot; no es reescriu IDPAG, hash, claim o pagament. Si el rebut no té retorn, es manté el contracte brut anterior. Primer cobrament complet o fracció, una matrícula i F1 prèvia amb una línia, sense altres diners o rectificatives. No s'inventa titularitat monetària o una factura alternativa.

WEB admet l'import exacte ja conciliat o zero sense data de pagament anterior. Amb zero, una transacció SIF registra assignació, arrel EXTERNAL_ALLOCATION, expedient FISCAL_REVIEW i journal compartit FUND1986_WEB_V1, tipus CUSTODY_CHARGE (custody_case_id), target absolut zero → saldo. Es reutilitza el mateix PREPARE/ACK, no una nova cua ni un segon ledger. Els propietaris existents bloquegen noves mutacions amb PREPARE pendent. Després del commit SIF, el consumidor recupera exactament el journal amb ordre Redsys, edició CUR010, CURS, FLOW i WEB leases; rellegeix l'intent, ALTA congelada, arrel, rebut, retorns, contracte/edició, data i estat WEB. La CAS actualitza PAGAMENT; quan completa el contracte, aplica data i estat M→1 segons projector ordinari. Si WEB ja és exactament el target i la resta coincideix, no es torna a aplicar. Tant la projecció com el tancament de l'expedient són recuperables després d'una interrupció. Si hi ha divergència, REVIEW. Els consumidors existents localitzen també el cas amb projecció pendent; cap cron activat.

La quarantena de l'ordre pot considerar-se resolta per al control UC071 només amb l'expedient tancat, saldo de custòdia zero, registre immutable i ACK causal (si WEB era zero). Això no acredita el titular ni autoritza el traspàs multiàmbit. No es canvien els contractes de TRANSFER/REFUND existents ni la política de rectificatives.

## Verificació i límits

9 fitxers amb lint PHP WASM i 11 grups de proves pures PASS: romanent CURS, retorns alterats, target absolut, zero inicial, reexecució i causalitat PREPARE/ACK, contracte anterior de transferència. No executat MySQL8 real, WEB HTTP ni cron. No DDL, flag, desplegament, AEAT o transferència bancària.

Pendents: WEB amb saldo preexistent diferent del target o altres arrels, atribució multipersona i acreditació consumible del titular; terminals PACK/GRUP/USOC alumne/REGAL sense reserva o dret monetari acreditat; executor UC071 ordinari multiàmbit amb aprovació fiscal real i connexió pública d'anul·lació. Es mantenen els propietaris ja integrats de reserva especialitzada, UC013 quota entitat, REGAL custòdia fiscal i UC071 multiàmbit privat per anul·lació. NO GO operatiu.
