# UC-006/015/016/021 — Traspàs PARTICULARS → ESCOLA

Relacions: #679 (PACK/GRUP fraccionament), #702 (cicle lifecycle), #741 (autoritzacions PAY), #747 (revocació/enllaç baixa), #719 (quadratura), #713/#743 (confirmació fiscal).

## Exemple i invariant

Grup amb A = 100 € obligació, 40 € pagats per A; B = 100 €, 0 € pagats. Escola assumeix **160 €**, no 200 €. Els 40 € són un CHARGE i lot històrics de la persona A, que no es mouen ni es reescriuen. El saldo per ID_INSC s'ha de derivar del ledger SIF i dels moviments de lifecycle, no del camp de presentació WEB.

## Contracte d'implementació transaccional (pendent)

1. **Preflight SIF amb locks:** descobrir tota la família UUID_OPERATION/IDPAG/ID_INSC; adquirir locks per ID_INSC ascendent, rellegir-ne l'abast i bloquejar operació, línies fiscals, factures/rectificatives, pagaments/assignacions/lots, crèdits, transferències i intents PAY. Reconciliar imports decimals exactes, titularitat i moviments inversos. No atorgar estat reconciliat des d'un POST.
2. **Autorització d'administració:** resolució de canvi pagador amb actor, evidència, entitat responsable, llista immutable d'inscripcions, versió i hash del snapshot; una única clau d'idempotència. Falta acordar la política de facultats.
3. **Preflight fiscal:** per cada factura ja emesa, distingir pagador vs destinatari; si la factura d'un particular requereix rectificativa, parar en revisió fiscal. No canviar la destinació fiscal dels imports ja cobrats.
4. **Operació indivisible:** dins **una transacció SIF**, versionar l'assumpció de deute per escola i revocar les autoritzacions individuals afectades (incloses les que encara no tenen intent), inspeccionant callbacks i cobrament previ. Qualsevol error -> rollback, sense traspàs parcial. Una confirmació fiscal PAY posterior haurà de portar la versió nova.
5. **Callback tardà i carreres:** sota el mateix lock, si hi ha cobrament anterior o resultat bancari desconegut, 409/REVIEW i reconciliació. No fer cancel·lació neta d'un cobrament efectuat.
6. **Nou pagament escola:** emetre **només** el que permeti la cobertura fiscal ja validada (F1 pel descobert si escau o cobrament de F1 anterior correcta), un CHARGE, N assignacions i lots per ID_INSC. Projection WEB postcommit amb comprovació de ledger complet #719. Cap emissió doble per DS_ORDER.
7. **Notificació i operacions WEB:** outbox dins commit, sincronització idempotent posterior i mai abonament/reassignació a l'alumne que ja havia pagat.

### Planificador pur preparat a la PR

`sif/src/Service/GroupSchoolPayerTakeoverPolicy.php`: només amb snapshot canònic **originat a SIF** i decisió administrativa fiable, calcula l'import pendent per inscripció, preserva explícitament els cobraments històrics i produeix `snapshot_sha256`. Si no hi ha deute, la família és incompleta, hi ha REVIEW, un callback pendent o un link no bloquejat: 409. Una F1 a particular i nou destinatari escola => `PENDING_FISCAL_REVIEW`. Fins i tot `PENDING_ATOMIC_EXECUTION` **no és autorització de cobrament**.

**Limitació actual:** no hi ha encara reader que construeixi aquests camps amb dades fiscalment reconciliades ni escriptor de canvi pagador, revocació atòmica, checkout nou ni worker escola. No alimentar aquesta política amb booleans enviats pel navegador.

## Matriu de proves abans de GO

| Cas | Resultat obligatori |
|---|---|
| A 40 € pagats, B 0 €; escola assumeix resta | 160 € al pendent escola, 40 € històrics immutables |
| Tres fraccions 80+60+60 sobre 200 € | 1 CHARGE per rebut, N assignacions exactes, cap F1 redundant |
| Preemesa 200→80; mixt 30+20 | Només descobert genera F1; import total del CHARGE quadra |
| Baixa amb deute al curs original | Nova autorització diferent; inscripció inactiva no es reactiva |
| Canvi A→B→C amb deute restant | Cap segon CHARGE pels traspassos; saldo real |
| F1 particular abans del canvi escola | Revisió/rectificativa fiscal abans de nova facturació escola |
| Devolució, crèdit, compensació, rectificativa REVIEW | 409 o reconciliació autoritzada explícita; no doble comptabilització |
| Link obert i callback tardà | REVIEW + conciliació, sense F1/CHARGE automàtics duplicats |
| Dos DS_ORDER concurrents, doble clic, retry | Locks i idempotència; no doble liquidació |
| Error abans de COMMIT | Ni assumpció escola ni revocació parcial ni CHARGE ni outbox |

## Validació/deploy

Primera etapa: `php -l` del codi, `php sif/tests/run-school-payer-takeover-pure.php`, suite #702. Segona: MySQL 8 a sif_dev/sif_test amb dues connexions i dades sintètiques; comprovar `SUM(payment_allocation)`, lots, titularitat, reversals, rectificatives, intents i callbacks. Tercera: HTTP/E2E WEB-DEV → PAY-DEV → SIF, Intranet i Redsys TEST.

El desplegament de l'entorn de l'usuària és via **FTP + phpMyAdmin**, no pressuposa Bash al servidor. Preparar manifest i SQL amb ordre i rollback abans de publicar res. **No s'ha executat cap desplegament ni s'han activat flags en aquesta PR.**

## Estat actual després de la fusió de #747

- #747 **MERGED** a main, preservant enllaç específic per deute original de baixa, revocació i controls contra intents/callbacks tardans. L'autorització d'una baixa no canvia el responsable de tot un GRUP.
- A #775 existeix un reader SIF restrictiu per **cas senzill amb totes les F1 originals emeses**; utilitza `ManualSharedGlobalInvoiceScopeRepository`, `EnrollmentPaymentFlowLockRepository`, `SharedReceiptFundCoverageRepository`, comprova tots els `payment_allocation` d'un rebut, les F1 i el ledger de lots per ID_INSC. Tot moviment no estàndard o fiscal incomplet => 409, no una deducció del saldo.
- `GroupSchoolTakeoverPreviewService` inicia i desfà una transacció breu, sense cap escriptura funcional; la idempotència del futur escriptor **encara no està implementada**. Després del rollback, el hash és només referència de visualització; s'ha de tornar a comprovar abans de qualsevol mutació.
- No s'ha connectat al circuit nou d'escola: manca escriptor d'assumpció i revocació de links del grup, gate de creació d'intents GRUP en canviar pagador, facturació de fracció descoberta, confirmació PAY signada específica, outbox i proves E2E. Mantingut NO-GO.

## Empremta immutable de la família econòmica (#775)

El lector ara calcula `family_identity_hash` SHA-256 sobre l'abast, les línies fiscals, les factures originals, identificadors dels rebuts/CHARGE, TOTES les assignacions, moviments de fons, autoritzacions de baixa, intents Redsys (inclòs DS_ORDER pendent), enllaços i parts fiscals. `GroupSchoolPayerTakeoverPolicy` l'exigeix i l'inclou en el `snapshot_sha256`.

**Regressió explícita:** canviar un `UUID_PAYMENT` de 40€ per un altre de 40€ no permet reutilitzar la decisió només perquè el saldo coincideixi; tampoc pot passar desapercebut un nou intent pendent. L'executor futur haurà de recalcular aquesta identitat mentre manté els locks, comparar-la amb la decisió autoritzada i rebutjar qualsevol canvi amb 409, sense efectes parcials.

Aquest hash és una mesura de coherència, **no** una prova bancària o fiscal, ni substitueix el control d'accés, la signatura i la idempotència. Sense execució MySQL real no està validada la cobertura física de tots els moviments. Es manté NO-GO.
