# #2023 — correcció acadèmica amb IDPAG i autoritat PAY (candidata DEV)

Continuació de #2206 a main de referència. **No és GO ni tancament de
#2023.** Amplia la candidata anterior
[INTRA-DEV-2023-IDENTITAT-CANDIDATA-2026-12-19.md](INTRA-DEV-2023-IDENTITAT-CANDIDATA-2026-12-19.md):
la prohibició absoluta d'IDPAG positiu queda substituïda per una admissió
individual amb precondicions del servidor. Cap activació, migració,
merge, desplegament o operació sobre dades reals.

## Abast i responsabilitat

- DNI i/o correu corregits exclusivament a la matrícula WEB identificada,
  mitjançant POST + WRITE + CSRF, proposta HMAC amb revisió, IDPAG, actor,
  abast i motiu, CAS exacte, readback de tota la fila i registre d'auditoria.
- IDPAG positiu **únic, ordinari, impagat**, sense intents, transaccions,
  assignacions, moviments de fons, factures, caixa, baixes, expedients V5,
  canvi de curs, UC130, promocions o altres referències impeditives.
  No es recalcula A_PAGAR: es conserva exactament tal com consta al servidor.
  El justificant de matrícula ja enviat i el contacte/reptes OTP del mateix
  CURS/IDPAG poden existir. No es canvien ni el pagador autoritzat,
  el contacte fiscal, l'IDPAG, els diners o les seves relacions.
- CORREU únicament: altres matrícules del mateix document poden continuar
  existint quan no hi ha una col·lisió de correu o un vincle impeditu; només
  la fila revisada es modifica. La fitxa general comprova la darrera
  matrícula amb lectura actual bloquejant; no hi ha propagació automàtica.
- DNI: bloqueig dels documents actual/destí compartits o relacionats.
  Canvi de tipus/país, fusió d'identitats i reassignació de titularitat
  continuen fora d'abast. Matrícules amb diners ja associats, intents
  previs, V2/assumpció de pendent, PACK, GRUP, REGAL, USOC, compte Moodle o
  UC130 necessiten conciliació específica. No s'autoritzen per defecte.
- Bloqueigs: admisió UC130 → OTP CURS → curs → transacció RR. El writer
  no modifica altres taules excepte la pròpia auditoria WEB. Comprova
  referències de pagament, devolució i identitat amb InnoDB i lectures
  bloquejants. Tots els índexs, altres writers i autoritats físiques encara
  requereixen inventari/QA; una taula absent no es tracta com a buida.

## Frontera PAY (no motor econòmic)

1. `PaymentAccessOtpService::verifiedPayer`: prova server-side de matrícula,
   IDPAG i revisió, obtinguda del mateix contacte verificat, no del navegador.
   El MAC/reptes/grants OTP previs ja estan vinculats a la revisió.
2. `FreshConfirmationSession`: només la revisió inicial pot fer servir el
   fast-path d'alta recent. Després de qualsevol correcció, inclòs ABA,
   l'accés recent passa a requerir OTP; també es comprova el seu estat de UI.
3. `CourseBillingConfirmation`: la clau de la revisió fiscal incorpora la
   revisió acadèmica de la prova verificada que posa el front controller PAY.
   No es consumeixen confirmacions anteriors d'una altra revisió.
   Es transporta la prova dins el payload HMAC ja signat del client
   `SifRedsysCourseIntentClient`. No es modifica el model de factura.
4. `api/redsys/course-intent.php`: després d'autenticar HMAC + PAYMENT_CHANNEL,
   abans de l'owner natiu, `AcademicIdentityCheckoutFence` reté admissió i
   OTP al mateix PDO SIF, torna a llegir WEB i compara exactament ID, IDPAG
   i revisió. No es crida l'owner si no coincideixen. Mateix MySQL autoritatiu
   web_dev/sif_dev (UUID de servidor); la part UC130 pot reentrar el lock
   amb el mateix PDO. El wrapper natiu `create()` també adquireix admissió
   abans de llegir el seu context. Cap canvi al càlcul/liquidació, V5,
   motors de baixes o canvi de curs.
5. Mirall privat `sif/private/checkout-release/inc/CourseBillingConfirmation.php`
   i còpia canònica `web/app/inc/CourseBillingConfirmation.php` idèntics;
   SHA-256 del manifest actualitzat. El client signat no necessita canviar.

## Configuració i NO-GO

No activar cap flag. Els flags previs de revisió i desament són requisits
i, per al cas positiu, també OTP CURS, cutover SIF i drain legacy confirmat.
El runtime autoritatiu ha de compartir exactament el mateix MySQL
web_dev/sif_dev/intra_dev, amb el compte dedicat i permisos acotats,
sense rèpliques. Cal comunicar el mateix conjunt de gates a INTRA/PAY i
verificar que el mirall privat desplegat coincideixi amb el manifest.
DDL manual anterior pendent i prerequisits de monotonicitat/restore.
No permetre un writer alternatiu que eludeixi la revisió o l'admissió.
No retirar el guard després del primer canvi sense drenatge de reptes i
sessions antics. No canviar els motors econòmics per forçar un GO.

## Proves i acceptació

- Node: contracte de seguretat, regles de visibilitat/async i idempotència
  UI, referències bloquejants, mirall i digest, contracte signat de revisió
  a OTP/fresh/facturació/API. Les 21 regressions SQLite del filtre es mantenen.
- PHP pur preparat: scope positiu, gate apagat, IDPAG/camps no vàlids,
  exclusió de pagat/descompte/compte, ticket, revisió/ABA i claus de
  confirmació fiscal. No s'ha pogut executar PHP CLI.
- QA MySQL/HTTP obligatòria en esquema sintètic: adquisició de locks
  concorrents i timeout, fila WEB aïllada i positiva amb pendent, OTP antic,
  cap intent antic admès, prova de consentiment fiscal (no és consentiment
  econòmic addicional), fresh i ABA, re-OTP al correu nou sense alterar
  pagador, canvi només de correu amb històric, DNI duplicat i CAS stale,
  idempotència, error/rollback, IDPAG compartit, factura/lot/retorn/baixa,
  pagador V2, UC130, Moodle. Comprovar tasques de notificació en vol,
  capturadors natius i manual que no usin l'API signada, i totes les
  dependències reals. Validar PDF i visual en navegador per separat.

No afirmar paritat o desplegament a partir de proves estàtiques.
