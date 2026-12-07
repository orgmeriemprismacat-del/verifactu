# UC-013 — checkout confirmat, callback signat i projecció de l'alumne

Continuació autoritzada amb «continua» després del
[tram acadèmic/Moodle](2026-10-26-academic-moodle.md).
Mateixes decisions DEC-SIF-2026-10-12, DEC-FRAC-2026-10-11-04/05 i
DEC-USOC-TARIFA-DESCOMPTES-2026-10-16-01. Sense nova tarifa, aprovació fiscal,
activació de configuració o desplegament.

## Defectes corregits

El worker canònic emetia la factura d'un snapshot USOC_ALUMNE però el decorador
`RedsysLegacySyncingProcessor` només projectava explícitament el pagament de CURS.
Podia confirmar el job USOC sense actualitzar PAGAMENT al WEB ni generar l'avís
de cobrament. No és suficient donar per provat aquest tram amb una notificació
marcada VALIDATED manualment: les proves noves entren pel callback HTTP real.

També hi havia dos errors reals d'idempotència a MySQL: comparació ordenada de
les dades fiscals del checkout i comparació ordenada del JSON de custòdia del
callback. MySQL pot reordenar les claus. El primer provocava un conflicte davant
un reintent idèntic de checkout; el segon retornava HTTP 500 davant un callback
signat duplicat. Ara es comparen els mateixos camps, valors i tipus independentment
de l'ordre de les claus. Es conserven l'ordre de llistes i la igualtat estricta
dels bytes de paràmetres bancaris i signatura, dels hashes, de l'import i de la
identitat. No s'accepten camps addicionals o canvis de destinatari/pagador.

## Recorregut connectat

- `RedsysCoursePaymentIntentService::createForPayCheckout` llegeix WEB real
  sintètic, classificació ENTITY_FINANCING, quota aprovada i confirmació postal
  del destinatari/pagador. Congela un intent USOC_ALUMNE i el reutilitza en replay.
- El callback HTTP `sif/public/api/redsys/callback.php` verifica una signatura
  HMAC_SHA512_V2 sintètica, custodia el sobre, valida l'import contra l'intent i
  encola un sol treball. El callback encara no emet cap factura.
- El worker existent emet la factura de 10 EUR i registra el cobrament SIF.
  Després del commit fiscal/econòmic, `UsocStudentLegacyPaymentSyncService`
  projecta PAGAMENT i DATA PAG sobre una sola matrícula activa, abans de marcar
  el job PROCESSED. La matrícula continua en el seu estat acadèmic anterior.
- La nova projecció valida snapshot, cas USOC, UUID de factura de l'alumne,
  atribució fact_rels i càrrec/assignació confirmats del mateix DS_ORDER. Llegeix
  el saldo SIF després del lock WEB, exigeix l'obligació exacta de 10 EUR i només
  suma assignacions d'aquesta factura. **No suma per IDPAG**: els 90 EUR de
  l'entitat no poden convertir PAGAMENT de l'alumne en 100 EUR.
- El lock de matrícula és el mateix del tram acadèmic. Es rebutgen fonts
  tancades, canviades, casos en revisió, factures rectificades o rebuts ajustats
  que necessitin conciliació de lifecycle. No es redueix PAGAMENT ni es fan
  devolucions des del callback.
- La confirmació de cobrament s'encola una sola vegada després de la projecció
  WEB. El payload identifica USOC_ALUMNE i els imports de l'alumne. No s'envia
  SMTP. Els resums de factura a OBSERVACIONS continuen darrere del writer/gate
  UC-047 existent; la nova projecció no els modifica ni altera
  FACTURA_RELACIONADA.

Les connexions/grants són els ports ja injectats al worker; no hi ha una connexió
nova de producció ni fallback de credencials. La projecció requereix InnoDB.
S'han aplicat les comprovacions només a bases locals sintètiques separades.

## Fallades i proves

9 proves MySQL/HTTP noves:

1. Checkout confirmat i reintent, callback signat i duplicat, worker i replay,
   sense duplicar intent/job/factura/càrrec/notificació.
2. Signatura invàlida: sense custòdia confiada, job o factura.
3. Import signat contradictori: custòdia en revisió, sense emissió.
4. Fallada real de UPDATE WEB amb trigger: factura/cobrament ja persistits,
   job RETRY; recuperació amb els mateixos UUID, sense nova emissió/càrrec.
5. Factura d'entitat i pagaments 30 + 60 EUR fins a FINANCING_RECONCILED. Fins i
   tot forçant el mateix IDPAG als rebuts de l'entitat, el replay projecta només
   10 EUR de l'alumne. Un UUID d'entitat no s'accepta com a factura de l'alumne.
6. Canvi de destinatari fiscal: conflicte, sense segon intent bancari.
7. Contradicció signada després d'encolar: el worker no pot emetre.
8. Font retirada: no es reactiva ni se sobreescriu PAGAMENT. El cas acaba en
   INCIDENT per revisió, d'acord amb el classificador existent. Si la retirada
   externa s'ha produït després del checkout, la factura/càrrec SIF pot haver
   quedat persistit abans del rebuig de projecció: no es desfà ni s'oculta.
9. Execució del **CLI canònic** `process-redsys-callback-queue.php`, no només una
   factory de test: PROCESSED només després del commit WEB i l'outbox.

Regressions addicionals: custòdia bancària 8 proves, confirmació fiscal 6,
contracte de notificació 5 i decorador de projecció CURS 1. El test de confirmació
rebutja tipus/camps nous malgrat permetre reordenació. El de custòdia segueix
rebutjant una signatura crua diferent sota el mateix hash.
La fixture WEB s'ha extret a `tests/Support/UsocCheckoutWebFixture.php` per
reutilitzar la mateixa lectura real en el test de conciliació anterior.

Workflow UC-013 ampliat per aquestes regressions; GitHub Actions no s'ha executat.
Evidència local final i hashes:
[resultats-checkout-callback.json](../../05-proves-i-evidencies/uc013-2026-10-26/resultats-checkout-callback.json).

## Estat i límits

IMPLEMENTAT i PROVAT LOCALMENT el checkout confirmat, el callback HTTP signat,
la custòdia, el worker CLI, la projecció WEB de l'alumne i la conciliació d'entitat.
Això supera el pendent de connexió d'aquests serveis; no acredita navegador ni
connexió/acceptació d'un TPV real. Les claus, els cursos, els destinataris i els
rebuts de les proves són sintètics. Sense campus, banc, SMTP o AEAT reals, sense
activar flags, fer commit/push/merge o desplegar.

La suite global no s'acredita verda. El test antic PACK de
`RedsysLegacySyncingProcessorTest` encara espera una projecció sense UUID de
pagament i amb PAGAMENT=A_PAGAR. La mateixa fallada s'ha reproduït precarregant
la classe exacta de HEAD, sense el nou tram USOC; no s'ha afeblit el guard de PACK
per fer-la passar. [Diagnòstic separat](../../05-proves-i-evidencies/uc013-2026-10-26/diagnostic-pack-baseline.json).
