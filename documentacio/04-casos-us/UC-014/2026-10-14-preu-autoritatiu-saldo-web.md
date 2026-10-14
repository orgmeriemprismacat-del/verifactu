# UC-014 / UC-020 — Preu autoritatiu i contracte d'intenció de saldo (14/10/2026)

**DEC-UC014-PREU-WEB-SALDO-2026-10-14-01, acceptació funcional:** la responsable confirma que WEB ha de recalcular el preu segons curs, edició i opcions de descompte seleccionades, i que el formulari ha d'enviar també la voluntat d'aplicar saldo. L'autoritat fiscal/econòmica continua sent SIF; **acceptar la proposta no és aprovar un consum de crèdit públic abans de la implementació i qualificació de la frontera atòmica**.

## Codificat en aquesta branca, no a main

- `web/inc/CourseRegistrationPriceGuard.php`: valida tarifa base activa i tarifa exacta de tipus de descompte des de `preu` i `descomptes`. Per AP/jornada consulta historial, per Carnet Jove exigeix resposta SOAP positiva, per 4–8 exigeix selecció explícita però deixa la validació documental `VALID_DESC=0`. Les promocions de catàleg heretat no són considerades import autoritatiu. Comparació de cèntims exactes, sense `float` ni `round`.
- `web/ajax/enviarInscripcio.php`: consulta i compara import *abans* de reservar `IDPAG`, abans del primer SMTP intern de rescat i abans de l'`INSERT`. `A_PAGAR` pren l'import aprovat pel servidor i es vincula com a DECIMAL text.
- `web/js1619773569/mostrarInscripcions.min.js`: envia flags de descompte explícits i paràmetres `aplicarSaldo`, `saldoSeleccionat` i `importSaldoSollicitat` (tots no autoritatius). Els imports del navegador són únicament detector de canvi de preu.
- `web/InscripcioCurs.php`: maqueta deshabilitada per a saldo només a DEV i amb `WEB_SIF_CREDIT_CHECKOUT_UI_PREVIEW_ENABLED=1`. Cap promesa d'aplicar crèdit ni checkbox actiu a PRE/PROD.

## Gates segurs

- Qualsevol saldo sol·licitat, identificador/import de saldo no buit o promoció que depengui del `POST` legacy es rebutja amb HTTP 409 **abans** d'`IDPAG` i SMTP. S'ha d'implementar la lectura/confirmació signada del saldo i el seu consum econòmic en la mateixa operació canònica SIF que defineixi document i cobertura. No reutilitzar `/api/credits/apply.php` des del navegador: és una compensació administrativa d'una factura existent.
- `A_PAGAR` és el preu contractual després de descomptes, no el pendent de targeta. Un saldo compensable sobre factura de 90 € de la qual es volen cobrir 30 € no equival a rebaixar el preu del curs a 60 €.
- No assimilar concessions JASOM amb saldo econòmic; els drets promocionals poden tenir tractament comercial/fiscal diferent.
- Cap canvi de regles de fraccions aprovades, AEAT, idempotència de Redsys o emissions de SIF.

## Defectes i desenvolupament necessari per a una candidata executable

1. **Paritat preview/servidor:** el selector del navegador actual (`ajax/calcularPreu.php`) encara calcula/selecciona descomptes separadament. Cal centralitzar-hi també la selecció de la millor oferta, casos TIPUS 2 amb SOAP negatiu, 11–99 i precàrrega, amb tests MySQL.
2. **Promocions:** actualment NO estan suportades per aquest guard i fallaran tancades. Cal implementar comprovació de `promocions` i `trobades`, abast CURS/MES, vigència, DNI, percentatge/fix, ús únic i combinabilitat; aplicar ús dins una transacció i no duplicar promocions per retry.
3. **Saldo:** API autenticada de consulta d'elegibilitat per titular/destinatari fiscal, visualització d'import, selector (total/parcial), reserva atòmica dels fons amb lock, efecte fiscal, vinculació a factura/rebut i conciliació; no activar UI sense tot això.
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
