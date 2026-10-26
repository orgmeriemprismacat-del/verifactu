# UC-020b — Adaptador intern autoritzat per projecció documental (17/10/2026)

**Propietat:** PR #973, DRAFT; `main` revisat al SHA 2257d198e81bf408697a80a2d7fa8530ca269153. La implementació UC-116 i els blobs del payment fence ja són presents a `main` segons el dossier 42; **no** cal importar una segona UC-116. Les PR històriques encara poden constar com a obertes, cosa diferent de la presència dels seus blobs a main.

## Què faltava

El coordinador UC-020b ja agrupava journal, reconfirmació, CAS WEB, finalització SIF i outbox, però no disposava d'una frontera comuna que acotés les accions internes i exigís autorització explícita abans d'entrar a cada fase. Reutilitzar el worker UC-116 seria incorrecte: el seu contracte `UC116_DOC/NON_BILLABLE` amb IDPAG no coincideix amb la matrícula provisional `INSCRIPCIO` sense pagament del UC-020b.

## Codi implementat

- `sif/src/Service/SensitiveDiscountAuthorizedProjectionAdapter.php`, blob Git **06b28c91b5aecf35a1113f3fb822c8227f3aa1b5**. Nou adaptador **intern**, no endpoint, que només invoca `SensitiveDiscountProjectionCoordinator`; no duplica les classes de persistència ni crea cap política comercial.
- `dispatch` valida sessions sense transaccions externes, actor i identificador de petició de negoci. Requereix un callback servidor **strict true** `authorizeAction(actor,requestId,action)` per autorització vigent per expedient. Cap rol, expedient ni confiança s'infereix del POST.
- Només admet `prepare`, `acknowledge`, `complete`, `reconcile` i `reconcile-notification`, amb claus de payload explícites. Els dos reintents no accepten dades de preu.
- `reconcile` recupera commit/preu incert amb la verificació de rebut i payment fence del finalitzador. `reconcile-notification` només encola de nou la notificació idempotent si SIF ja és DONE, sense repetir CAS WEB ni finalitzador.
- Les dades sensibles i les respostes al navegador continuen subjectes al coordinador existent. L'adaptador no autoritza factures, pagaments, correus ni AEAT.

## Proves versionades, NO executades

- `sif/tests/run-uc020b-authorized-projection-adapter-pure.php`, blob Git **abe15bfb59a1f795ee9e4acec4948f2d547b94e5**, prova amb PDO sintètic: manca de grant, acció desconeguda, transacció aliena, contractes del payload, ordre dels cinc passos i recuperació sense WEB.
- La suite `sif/tests/run-uc020b-offline-suite.php`, blob **c5b0d87ff49a310c194054f4d547de98d2a67720**, registra **35 runners**.
- La porta `.github/workflows/uc020b-offline-no-db.yml`, blob **0551130a15e616b6715af015e6dc4b886e7351c3**, comprova el nou fitxer i els 35 runners. **No es dona un PASS d'Actions ni de PHP**, perquè no s'ha executat el banc complet en aquest tall.

## Encara pendent per ser un circuit operatiu

El futur adaptador HTTP autenticat haurà de connectar l'HMAC, actor/cas/acció/revocable grant i el resolver de preu autoritatiu. No hi ha paràmetres d'entorn, claus, rols ni autoritzacions inventades en aquest canvi. Cal comprovar política documental/retenció/fiscalitat, esquema WEB real amb InnoDB i després executar les proves offline i E2E autoritzades. L'endpoint no s'exposa ni s'activa.

**Estat:** implementació del dispatcher intern en branca; circuit complet UC-020b **PARCIAL / NO-GO d'activació**, sense merge, DDL, flags, FTP, SMTP, Redsys o AEAT.
