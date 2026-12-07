# UC-086 · Workers, exportacions i productors

Continuació del 26/10/2026 de **DEC-UC086-IMPLEMENTACIO-2026-10-26-01**.
Implementació local; cap flag, compte, rol, migració aplicada a hosting o desplegament.
La [fitxa de nucli i reconciliació](README.md) conserva les evidències del primer tall.

## Fronteres transaccionals

`PaymentActionGateway::begin()` retorna un `PaymentActionAttempt` amb REQUESTED
ja confirmat, vinculat a aquella connexió. `runStarted()` el consumeix una sola
vegada i confirma el resultat terminal amb la mutació local d'aquella fase.
No es pot traslladar l'intent a una altra connexió, repetir-lo o afegir FAILED
per un error de neteja posterior a un terminal ja confirmat.

El gateway ordinari `run()` conserva el contracte inicial. Les dues rutes usen
el mateix `_uc086.request_event_uuid`. La pèrdua de connexió en comprovar l'estat
transaccional o en rollback preserva l'error original i no certifica rollback.
Si la connexió queda incerta, REQUESTED permet obrir incidència posteriorment.

## Worker Redsys canònic

`process-redsys-callback-queue.php` injecta writer i entorn al worker. El procés:

1. Recupera/reclama amb els controls existents de DS_ORDER i generació de lease.
2. Confirma REQUESTED abans d'invocar cap processador fiscal. Sense ledger no
   executa el processador; PROCESSING queda recuperable pel mecanisme existent.
3. Executa el processador sense una transacció exterior, conservant-ne els commits
   de factura/cobrament i els passos WEB/outbox que ja existien.
4. Confirma la transició de cua i el terminal d'auditoria en una mateixa transacció.

| Transició | Terminal d'auditoria |
| --- | --- |
| PROCESSED | SUCCEEDED o REUSED segons el resultat del processador. |
| RETRY | QUEUED; l'error tècnic només aporta la classe, sense missatge. |
| INCIDENT funcional | REJECTED; incident, journal, cua i terminal es confirmen junts. |
| INCIDENT per esgotament tècnic | FAILED amb el mateix límit transaccional. |
| Fallada d'auditoria/transició | Rollback d'aquella transició; no es publica RETRY/INCIDENT alternatiu. |

Una fallada terminal després d'un cobrament confirmat **no desfà els diners**. El
worker deixa PROCESSING i propaga l'error. La recuperació posterior reutilitza
el cobrament, i el nou intent té una parella pròpia. La pèrdua de lease no permet
escriure sobre el nou propietari. Una fallada en alliberar el lock no genera un
segon resultat ni reutilitza la connexió incerta. Una cua buida no crea events.

El changeset declara `scope=REDSYS_WORKER_QUEUE_RESULT`, job, intent, número
d'intent i estat de cua. No conté snapshots, signatures, PAN, correus o missatges
d'excepció. La resposta del worker conserva el format comercial anterior.

El constructor manté compatibilitat amb callers antics sense writer explícit;
la cobertura acreditada correspon a la construcció de runtime del CLI canònic,
no a qualsevol instanciació externa que continuï ometent-lo.

## Quarantena signada

`RedsysSignedCallbackReviewService` confirma primer REVIEW_REQUIRED al journal
signat, amb independència del ledger d'auditoria i de les incidències. Després,
l'entrada canònica auditada registra REQUESTED i executa reparació/reús de la
incidència. Incidència/journal i terminal PARTIAL o REUSED comparteixen commit.

Una fallada inicial o terminal d'auditoria **manté la barrera de quarantena** i
impedeix donar per acabada la gestió. El reintent conserva la incidència original,
el seu motiu i el tractament especial de l'autorització tardana canònica. Cap
signatura retirada passa a liquidació automàtica. Només es traça el hash d'evidència,
mai l'envelope ni la signatura. La funció HTTP injecta el writer també en aquests
camins especials, que abans quedaven fora del gateway.

## USOC i ajustos econòmics CLI

`process-usoc-entity-payment.php` aporta context autenticat pel procés CLI al
servei. La lectura bloquejada del cas, el pagament, l'assignació i el terminal
CREATE comparteixen transacció. La reconciliació del cas és una segona fase
RECONCILE amb parella pròpia: una fallada seva marca `reconciliation_pending`,
preserva el cobrament i reverteix la projecció local. El reintent no crea diners nous.

Els CLI següents reutilitzen els ActionServices transaccionals existents:

| CLI | ActionService / acció |
| --- | --- |
| process-credit-balance.php | CreditBalanceActionService / CREATE |
| process-credit-compensation.php | CreditBalanceActionService / LINK_COMPENSATION |
| process-enrollment-fund-transfer.php | EnrollmentFundTransferActionService / REALLOCATE |
| process-enrollment-fund-transfer-reversal.php | EnrollmentFundTransferActionService / UNALLOCATE |
| process-manual-refund.php | ManualRefundActionService / LINK_REFUND |

Es mantenen la procedència dels fons, els imports literals, els titulars, la
idempotència i l'obligació de REFUND_EXIT. No es promouen regles fiscals noves.
La prova CLI completa crea fons, crèdit, compensació, traspàs, reversió i devolució,
repeteix cada ordre i verifica un únic moviment econòmic de cada tipus.

## Processadors amb commits propis

`PaymentProcessPhaseAudit` registra REQUESTED abans del callback, que s'executa
sense una transacció exterior. Després registra el resultat de fase en una
transacció pròpia. El changeset declara `execution_boundary=INDEPENDENT_COMMITS`.
Un FAILED descriu la fase incompleta; **no prova impagament ni reversió**. Si falla
un pas WEB després del cobrament o l'auditoria final, els diners continuen confirmats
i el reintent manté la idempotència del servei existent.

S'ha connectat als cinc `process-redsys-{course,pack,group,gift,usoc}.php`, incloent
els seus passos de sincronització optatius. Els entorns i flags anteriors continuen
vigents. L'importador `import-uc023-independent-receipt.php` usa la mateixa frontera
amb ACTION=IMPORT després de verificar la signatura externa i l'actor configurat;
la traça no copia el comprovant autenticat ni crea CHARGE.

## Exportacions existents

`verify-uc002-payment-evidence.php` i `verify-manual-installment-evidence.php`
usen `PaymentEvidenceExportAudit`: REQUESTED abans de llegir, materialització del
report i terminal EXPORT abans d'escriure'l a stdout. Si el ledger falla no s'allibera
el report. El JSON privilegiat conserva el contracte anterior; la traça només
conté scope i UUID de pagament, sense copiar dades bancàries o el report sencer.

Les consultes que seleccionen la correlació del cobrament exclouen EXPORT,
SEARCH/VIEW i resultats de worker/sincronització. Així les exportacions successives
no substitueixen la correlació de l'evidència econòmica per la del propi exportador.
Una exportació correcta no transforma un diagnòstic econòmic incomplet en PASS.

No s'ha creat un endpoint públic d'exportació ni ampliat cap permís. Aquests
exportadors CLI conserven els límits d'entorn i l'accés privilegiat de sistema.

## Inventari i dependències

Aquest dossier identifica entrades concretes; no tracta com a runtime els arbres
immutables `original/` o de comparació `codi-drive/`. La migració històrica de
factures retorna `uuid_payment=null` i no registra cobrament; el worker de
relacions WEB només projecta enllaços de factura. No s'han convertit aquests
circuits fiscals en productors de nous diners per satisfer un diccionari d'accions.
Altres eines diagnòstiques i callers directes de domini continuen requerint revisió
individual abans de declarar-los consumidors universals d'UC-086.

El manifest `sif/config/pay-domain-deployment.json` incorpora els nous helpers,
repositori/reconciliador i exportador UC-002. El contracte de release UC-003 exigeix
les dependències d'auditoria del worker. Comprovar el manifest no és construir,
instal·lar ni autoritzar un paquet de hosting.

## Validació i límits

[Evidència de continuació amb hashes de fonts](evidencia-continuacio-2026-10-26.json).
Els runners locals són els del README del dossier, més el contracte del manifest.

| Comprovació de continuació | Resultat local |
| --- | --- |
| Unitats de gateway, context i transaccions | 43 PASS, 0 FAIL |
| Suite MySQL/HTTP i contractes de productors | 78 PASS, 0 FAIL |
| Compatibilitat Redsys existent (amb solapament de casos) | 76 PASS, 0 FAIL |
| Ingress amb PDO simulat | 8 PASS, 0 FAIL |
| Sintaxi dels PHP modificats/nous | 53 fitxers correctes |
| Contracte de release UC-003 i paritat de manifest PAY | PASS; cap paquet construït |

Les dues suites dirigides sumen **121 proves**. La regressió de compatibilitat
solapa casos amb la suite MySQL i no s'afegeix a aquest total com si fossin tots
casos diferents.

La suite MySQL/HTTP inclou proves físiques i contractes estàtics dels productors;
no es presenta cada mètode del runner com una prova E2E bancària.

S'ha detectat i alineat una expectativa estàtica antiga de REGAL: prohibia tota
presència de LegacySyncService encara que HEAD ja tenia el camí optatiu UC-047.
La nova prova exigeix l'opt-in, la connexió de writer separada i el checkpoint.
Les proves de CLI actualitzades continuen comprovant els serveis de domini i
ara comproven també l'ús del seu ActionService auditat.

**Nota de vigència:** el pendent següent queda **SUPERAT PER** la
[resolució dels controls de composició](03-resolucio-controls-composicio-2026-10-26.md).
L'evidència JSON d'aquest tall es conserva com a fotografia històrica.

Al tall d'aquesta evidència, el control addicional `run-uc002-uc023-composition-no-db.php` conservava **dues
fallades prèvies** (tipus INVOICE_PAYMENT de projecció i procedència de lots en
replay). S'han reproduït amb els mateixos fitxers recuperats de HEAD, sense cap
canvi d'aquesta UC. No s'han silenciat ni corregit regles alienes per donar una
suite global verda. El seu resultat en aquell tall era NO_GO i quedava diferenciat de les
suites dirigides d'UC-086.

Sense proves de Redsys real, AEAT, SMTP, hosting DEV/PRE ni desplegament. Aquesta
continuació acredita els productors i els límits llistats, no el tancament de
qualsevol consumidor històric o futur del repositori.
