# UC-006/015/016/021 — Anul·lació d'enllaços de pagament i deute en baixes

Data: 2026-10-12. Estat: decisió funcional confirmada; implementació parcial en branca, NO-GO PRE/PROD.

## Regla aprovada

Quan una persona es dona de baixa i té un deute pendent, aquest continua associat al curs i a la inscripció originals de la baixa, encara que no hi hagi matrícula activa. La baixa acadèmica no justifica recalcular automàticament el deute ni reactivar un enllaç de pagament. Si el deute ha quedat extingit després de les operacions econòmiques i fiscals pertinents, no es pot cobrar. La quantitat vigent s'ha de reconciliar amb el ledger SIF i les factures / rectificatives corresponents.

L'enllaç PAY autoritza una operació concreta, però no és la font de veritat del deute. Anul·lar l'enllaç no esborra la inscripció, les factures, els pagaments confirmats, les atribucions ni els saldos de crèdit.

## Primera peça tècnica preparada

- Migració additiva redsys_payment_intent_revocation: identitat de la intenció original, DS_ORDER, IDPAG, origen, motiu, actor, data.
- PaymentIntentRevocationService: només backend, transacció pròpia, SELECT FOR UPDATE de la intenció Redsys; mateixa fila de lock que utilitza el callback.
- Rebutja revocar una intenció no PENDING, una notificació ja rebuda, un cobrament existent, o un origen/IDPAG incoherent. Replay idempotent únicament si coincideix exactament amb l'anul·lació registrada.
- La intenció passa a CANCELLED. El callback signat posterior, amb la guarda existent de main, haurà d'anar a REVIEW sense encuar emissió automàtica; **manca prova E2E**.
- RedsysPaymentIntentService no pot tornar un DS_ORDER existent no PENDING com una intenció reutilitzable.
- Flag SIF_PAYMENT_LINK_REVOCATION_ENABLED=1 exclusivament SIF_ENV dev/test i bases sif_dev/sif_test*. Per defecte desactivat. Sense endpoint HTTP nou.

## Què encara NO funciona

Aquest és el primitiu de revocació, no una pantalla operativa. Falta l'adaptador d'intranet amb sessió, rol, CSRF i autorització de l'actor; l'aplicació dels guards en tota l'entrada de PAY; invalidació de confirmació de dades fiscals prèvia; substitució de l'obligació quan un grup passa a pagar-lo una escola; i el nou enllaç de cobrament del deute original d'una baixa sense reactivar matrícula.

No s'ha canviat la taula de matrícules ni creat una nova taula de deute; el registre d'anul·lacions no conté saldo econòmic. El pagador de la transacció i el destinatari fiscal poden ser persones diferents. La decisió sobre rectificatives de factures ja emeses continua fiscalment separada.

## Escenaris obligatoris

1. Baixa amb pendent real: anul·lar l'enllaç antic; conservar inscripció/curs i deute; nou cobrament només després de conciliació.
2. Baixa amb saldo zero o saldo creditor: cap nou CHARGE.
3. Canvi de curs: anul·lació de l'autorització origen, i destí amb saldo justificat.
4. Grup que passa d'individuals a escola: enllaços individuals revocats, cobraments originals intocables i pendent assumit una sola vegada per l'escola.
5. CALLBACK autoritzat després de CANCELLED: notificació REVIEW, sense job ni nova factura; es conserva evidència bancària.
6. Revocació i callback simultanis amb dues sessions MySQL; idempotència i rollback complet.
7. Reintent mateix DS_ORDER CANCELLED: 409 també a la ruta genèrica.
8. Falta de taula, flag apagat o DB PRE/PROD: cap mutació.

## Validació i desplegament

Codi i regressions pures versionats; **execució PHP, MySQL, concurrència, FTP i navegador pendent**. La migració és per revisar a phpMyAdmin en sif_dev/sif_test quan els entorns estiguin complets; no aplicar a sif_pre ni factures. Sense Bash de servidor. No publicar runners com a endpoints. Relacions: #741, #702, #711, #713, #719.
