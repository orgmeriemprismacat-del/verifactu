# UC-014 / UC-020 — Preu autoritatiu i contracte d'intenció de saldo (14/10/2026)

**Tall postintegració (14/10/2026):** PR #888 fusionada a `main` en `2b1c8efc726f9d67ffa4dad222bb6dcef2ec238d`. Aquest és un **merge de codi protegit amb flags OFF**, no un GO d'inscripcions reals ni de saldo. Resultat de proves sobre fonts GitHub: 36/36 comprovacions d'integració estructural, 36/36 del formulari i parse JavaScript V8 correctes. Revisió de delimitadors PHP satisfactòria, però **no equivalent a php -l**. Actions no executava passos sobre cap runner observat. Pendents MySQL, SMTP, Redsys, PHP natiu, navegadors i DEV/PRE. L'assignador IDPAG de #886 té la seva pròpia migració i gate #887.

**DEC-UC014-PREU-WEB-SALDO-2026-10-14-01, acceptació funcional:** la responsable confirma que WEB ha de recalcular el preu segons curs, edició i opcions de descompte seleccionades, i que el formulari ha d'enviar també la voluntat d'aplicar saldo. L'autoritat fiscal/econòmica continua sent SIF; **acceptar la proposta no és aprovar un consum de crèdit públic abans de la implementació i qualificació de la frontera atòmica**.

## Integrat a `main` — funcionalitat nova desactivada per defecte

- `web/inc/CourseRegistrationPriceGuard.php`: valida tarifa base activa i tarifa exacta de tipus de descompte des de `preu` i `descomptes`. Per AP/jornada consulta historial, per Carnet Jove exigeix resposta SOAP positiva, per 4–8 exigeix selecció explícita però deixa la validació documental `VALID_DESC=0`. Les promocions es validen al servidor en el Lot 2, amb dades congelades de WEB; els imports del navegador no són autoritatius. Comparació de cèntims exactes, sense `float` ni `round`.
- `web/ajax/enviarInscripcio.php`: consulta i compara import *abans* de reservar `IDPAG`, abans del primer SMTP intern de rescat i abans de l'`INSERT`. `A_PAGAR` pren l'import aprovat pel servidor i es vincula com a DECIMAL text.
- `web/js1619773569/mostrarInscripcions.min.js`: envia flags de descompte explícits i paràmetres `aplicarSaldo`, `saldoSeleccionat` i `importSaldoSollicitat` (tots no autoritatius). Els imports del navegador són únicament detector de canvi de preu.
- `web/InscripcioCurs.php`: **SUPERADA PER Lot 3** la maqueta inicial deshabilitada: ara hi ha simulació interactiva amb import fictici a DEV i `WEB_SIF_CREDIT_CHECKOUT_UI_PREVIEW_ENABLED=1`. El saldo real continua inaccesible i cap checkout amb saldo està autoritzat a PRE/PROD.

## Gates segurs

- Qualsevol saldo real sol·licitat o identificador/import de saldo falsificat es rebutja amb HTTP 409 **abans** d'`IDPAG` i SMTP; les promocions passen pel validador de servidor del Lot 2 i estan condicionades a l'esquema transaccional. S'ha d'implementar la lectura/confirmació signada del saldo i el seu consum econòmic en la mateixa operació canònica SIF que defineixi document i cobertura. No reutilitzar `/api/credits/apply.php` des del navegador: és una compensació administrativa d'una factura existent.
- `A_PAGAR` és el preu contractual després de descomptes, no el pendent de targeta. Un saldo compensable sobre factura de 90 € de la qual es volen cobrir 30 € no equival a rebaixar el preu del curs a 60 €.
- No assimilar concessions JASOM amb saldo econòmic; els drets promocionals poden tenir tractament comercial/fiscal diferent.
- Cap canvi de regles de fraccions aprovades, AEAT, idempotència de Redsys o emissions de SIF.

## Defectes i desenvolupament necessari per a una candidata executable

1. **Paritat preview/servidor:** el selector del navegador actual (`ajax/calcularPreu.php`) encara calcula/selecciona descomptes separadament. Cal centralitzar-hi també la selecció de la millor oferta, casos TIPUS 2 amb SOAP negatiu, 11–99 i precàrrega, amb tests MySQL.
2. **Promocions (SUPERADA PARCIALMENT PEL LOT 2):** el codi de `promocions` i `trobades` ja està implementat en branca, amb control d'ús únic i instantània InnoDB. Resten proves natives, confirmació de motors/migració, paritat de preview, combinacions ACUM=1 i reintents.
3. **Saldo:** el Lot 3 implementa una maqueta funcional de selecció total/parcial però **no** la consulta real. Resten API autenticada de titular/destinatari, saldo disponible, reserva atòmica, efecte fiscal, vinculació a factura/rebut i conciliació; no activar la selecció econòmica real fins resoldre-ho.
4. **Alta idempotent:** el `requestKey` no està implementat en aquest lot; la consulta AJAX prèvia de duplicat no és transaccional. Cal journal/recuperació davant doble POST, caiguda després del SMTP intern o de l'`INSERT`, i errors recuperables sense duplicar.
5. **Integració:** reconciliar les PR #835 (cèntims i fraccions), #838 (writer WEB), #885 (retorn/intent), #841 (notificacions), #839 (callback legacy). El lot no les integra ni n'aprova el merge.
6. **Entorns:** migració `idpag_sequence` d'#886 sense executar/validar; no donar GO PRE/PROD.

## Proves

Afegides les fonts:
- `php web/tests/course_registration_price_guard_test.php` (moneda exacta i rejects previs a DB).
- `node web/tests/course_registration_price_guard_wiring_test.cjs` (ordre d'efectes i paràmetres).

**No s'han executat MySQL, SMTP, Redsys, AEAT ni navegadors en el hosting**. Aquestes proves de codi i tests offline no acrediten cap E2E. El runner de GitHub Actions a main no retornava passos en els errors anteriors.

**Estat:** DOCUMENTAT: en branca. IMPLEMENTAT: parcial en branca. PROVAT: només inspecció estructural de fitxers sobre GitHub; execució directa dels tests pendent. VERIFICAT: no. FUSIONAT: no. DESPLEGAT: no. **NO-GO** per merge i activació fins tancar les variants promocionals i el contracte de saldo.

Alternatives descartades: preu rebut del POST com a font de veritat; tractar el saldo com a descompte silenciós; fer servir l'API administrativa de compensació des de WEB; presentar una casella de saldo operativa abans de la persistència econòmica.

## Lot 2 — codis promocionals + instantània fiscal WEB→SIF (14/10)

La continuació del treball implementa, **només en aquesta branca**:

- `web/inc/CourseRegistrationPromotionGuard.php` — comprova el codi real a `promocions` o `trobades`, la vigència, DNI si està vinculat, curs/hores, edició, estat `USED`, tipologia de càlcul (percentatge, import, preu fix), `ACUM=0`, i calcula el net en cèntims. No utilitza ni el percentatge ni l'import que afirma el navegador. El cas `ACUM=1` continua prohibit perquè el legacy declara explícitament no programada l'acumulació.
- El codi `promocions` d'ús únic només es pot consumir si `inscripcions`, `promocions` i `course_enrollment_pricing_snapshot` existeixen com a **InnoDB**. El marcador `USED=1`, l'`INSERT` i la instantània fiscal es confirmen/recuperen dins la **mateixa transacció**. La marca tardana no transaccional s'ha retirat. Una segona petició amb codi gastat és rebutjada.
- Els codis `trobades` no consumeixen cap crèdit ni `USED` però també exigeixen `inscripcions` i instantània InnoDB per preservar preu i línies fiscals. Corregits a `obtenirCodisPromo.php` el filtre `CURRENT_TIMESTAMP` i el delimitador de múltiples codis.
- El preu promocional queda congelat a `web.course_enrollment_pricing_snapshot` (migració additiva `2026_10_14_course_enrollment_pricing_snapshot.sql`). Només hi ha registre si es confirma una inscripció promocional; no hi ha backfill de l'històric.
- `sif/src/Repository/LegacyCourseSnapshotRepository.php` comprova que `IDPAG`, `NET_AMOUNT` i `A_PAGAR` coincideixin; passa `discount` desglossat al snapshot signat de la intenció, que el constructor fiscal utilitza per representar preu inicial i descompte de forma diferenciada. Si hi ha discrepància, falla abans d'emetre.
- `mostrarInscripcions.min.js` fa l'arrodoniment de percentatge promocional al mateix cèntim que el servidor i envia únicament la selecció. El saldo continua deshabilitat; cap crèdit `credit_balance` es consumeix en aquest lot.

### Preflight i proves incorporats

- `web/database/preflight/2026_10_14_course_promotion_atomicity.sql`: **només SELECT**, mostra motors d'emmagatzematge, codis duplicats i situacions no suportades sense exposar el DNI ni els codis.
- `web/tests/course_registration_promotion_mysql_test.php`: runner destructiu **només** amb `SIF_ENV=test`, `WEB_DB_NAME=sif_legacy_test_priceguard*`, `COURSE_PRICEGUARD_DESTRUCTIVE_TEST=1` i esquema inicial buit. Prova preu normal, descompte, promoció única, trobada, alteració del POST, rollback, consum únic, MyISAM rebutjat i lectura fiscal SIF de l'instantània.
- `.github/workflows/uc014-sif-checks.yml`: sintaxi PHP, JavaScript, contractes i MySQL 8 aïllat, amb schema temporal de test.

### Evidència real d'aquesta revisió

**29/29 comprovacions estructurals PASS** del contracte CJS versionat, executat sobre blobs GitHub exactes amb `fs` emulat dins V8; **parse de JS PASS** al mateix intèrpret. Això no és execució directa nativa de Node, PHP ni MySQL. **No s'han executat** els tests PHP, `php -l`, MySQL, Redsys ni HTTP complet per manca d'un checkout d'arxius local i de runner GitHub Actions operatiu. El codi de proves està versionat però no té `PASS` d'entorn.

**Criteri abans de merge:** verificar les proves natives i MySQL; contrastar l'engine real del dump 13/10; convertir les taules legacy amb backup/cutover validat, no fent DDL automatitzat; comprovar que les factures de promo i fraccions produeixen línies fiscals exactes, inclòs rebut mixt. **El saldo i la idempotència de doble POST normal continuen NO-GO**, i la PR completa continua DRAFT. Cap canvi fiscal JASOM o promocional acumulativa queda aprovat.


## Lot 3 — disseny de selecció de saldo al formulari (acceptat per la responsable)

La responsable aprova la presentació **sense identificadors tècnics visibles**: saldo disponible, casella «Vull utilitzar el meu saldo», import total/parcial, preu original, preu després de descomptes, saldo utilitzat i pendent amb targeta.

**Implementació en aquesta PR:**
- `web/InscripcioCurs.php` substitueix els inputs tècnics per una secció Bootstrap accessible que mostra el desglossament; només es renderitza en `SIF_ENV=development` i `WEB_SIF_CREDIT_CHECKOUT_UI_PREVIEW_ENABLED=1`.
- **35,00 € són ficticis i únicament de simulació local a DEV**. No provenen de `credit_balance`, del document de l'alumne ni de cap servei públic. La UI indica explícitament «Simulació DEV» i «saldo fictici». Mai inferir aquest valor com un saldo real.
- `web/js1619773569/mostrarInscripcions.min.js` deixa seleccionar de manera interactiva 0–35 € (si se'n marca l'ús, import positiu), valida que l'import no superi el preu net i recalcula el pendent en cèntims enters després de canvis de descompte, codi promocional o edició. L'exemple acordat, net 90 €, saldo fictici 35 €, import 20 €, mostra 70 € pendents a targeta.
- **La simulació no autoritza l'alta amb saldo**: el clic per inscriure's i la funció AJAX directa impedeixen l'enviament si la casella està marcada. Sense casella, no s'envia l'import fictici (el paràmetre queda buit). A més, `CourseRegistrationPriceGuard` continua rebutjant qualsevol POST maliciós que sol·liciti saldo.
- La casella de saldo no passa per la branca genèrica del controlador legacy de checkboxes que desmarcava els descomptes ordinaris.
- Les proves `web/tests/course_credit_preview_test.cjs` cobreixen import parcial, saldo íntegre, invalidesa, cèntims, submissió bloquejada i distinció DEV/PROD. S'han executat **36 comprovacions pures/estructurals** sobre el codi GitHub amb V8 i fs substituït, i compilació sintàctica JS V8 PASS. El contracte complet de PR i les proves natives de Node, MySQL, PHP i HTTP encara requereixen qualificació d'entorn.

**NO implementat ni aprovat com a operació econòmica:** autenticació del titular de saldo, consulta real, caducitat, disponibilitat durant concurrència, aplicació contra factura, idempotència, recuperació de fallada i pagament mixt saldo/Redsys. Aquests són gates previs a habilitar la casella real a WEB pública. La dada de DNI/NIE, tota sola, no autoritza a mostrar ni gastar crèdits. No s'utilitza cap API administrativa de compensació a WEB.

**Estat:** UI implementada i interactiva en simulació DEV (branca); saldo real no implementat, no integrat amb SIF, no desplegat, no autoritzat per producció.

## Lot 4 — integració del codi sense activar el cobrament nou

Després de revisar la compatibilitat s'ha afegit el flag WEB `WEB_COURSE_AUTHORITATIVE_PRICING_ENABLED=1`, **desactivat per defecte**, i el flag PAY/SIF `SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED=1`, també desactivat per defecte. El primer habilita la revalidació del servidor i el segon la lectura fiscal del snapshot. Les promocions, a més, requereixen `WEB_COURSE_PROMO_FISCAL_BRIDGE_CONFIRMED=1` després de verificar expressament que el SIF reconeix i factura el descompte: sense aquesta confirmació fallaran tancades. Els hosts WEB i SIF han de coordinar-los. Sense aquests flags, continua el checkout legacy i la seva validació AP; el saldo real segueix bloquejat amb HTTP 409 en tots els casos.

La integració a `main` no significa verificació funcional. Abans d'activar els flags s'han d'executar les proves nadiues PHP/Node/MySQL, verificar la migració de la taula nova i els motors InnoDB, provar Redsys amb callbacks, comprovació fiscal i notificacions, i resoldre la idempotència de l'alta. Les proves realitzades de moment són JS/V8 i comprovacions estructurals: GitHub Actions no ha assignat runner ni executat passos. Falten `php -l` i un E2E real. Cap desplegament queda autoritzat.

**Risc conegut:** amb el flag desactivat, la inscripció ordinària utilitza la ruta anterior i no rep encara la nova defensa de preu, excepte la validació AP que ja existia. L'activació és un canvi operatiu separat.


## Lot 5 — via de desplegament segura per provar en hosting (14/10)

La responsable distingeix un **GO de pujada del codi a DEV** d'un **GO de cobraments i factures reals**. La qualificació separada s'explica a [Runbook GO pujada DEV](../../05-proves-i-evidencies/UC-014/RUNBOOK-GO-PUJADA-DEV-2026-10-14.md) i a DEC-UC014-GO-CODI-DEV-2026-10-14-02. Es publiquen preflights WEB/PAY sense escriptures, tests PHP natius i aïllament de correu de DEV. El codi de Redsys admet l'endpoint **oficial de prova amb port 25443** únicament fora de producció. Cap prova sobre hosting s'ha validat encara en aquesta revisió; els passos a DEV acreditaran o rebutjaran cada gate independentment. `main` no és sinònim de desplegament, ni es tornen certes les proves E2E per haver fet merge.
