# DEC-UC017-PAGAMENT-RECUPERAT-2026-11-27-01 — Pagament recuperat REGAL

**ACORDADA expressament el 27/11/2026:** petició de la responsable «Adaptar la pantalla de pagament recuperat i verificar el codi temporal». Abast: UC-017 WEB/PAY, no UC-018 bescanvi. Reutilitzar l'estètica de CURS i OTP de #1961/#1963, no introduir una segona autenticació. Mantenir compra immediata fresh, restriccions d'entorn, cutover, transferència desactivada i verificació servidor; no canviar política fiscal ni aprovar desplegament.

## Primera fase en branca
- Shell, capçalera/peu de fallback i privacitat com CURS; CSS OTP versionat; conservar JS REGAL i component compartit TALLER/REGAL.
- Classes i etiquetes OTP de CURS amb textos de regal. Evitar inicialitzar controls legacy de document si hi ha accés fresh/OTP, tractar error AJAX amb missatge textual.
- Miralls PAY i manifest SHA-256. Contracte estàtic previst en `sif/tests/uc017-recovered-payment-no-db.cjs`.

## Pendent, NO-GO
Issue #2015 i #1916: validar enviament SMTP i verificació real, expiració, replay, revocació, sessió i intents; revisar estat pagat SIF vs FACT_REL i preproducció, coordinar #2011/#1962. No s'ha modificat backend OTP ni s'ha acreditat prova E2E. No merge, FTP, DDL, activació o GO.

## Continuació 28/11/2026 — reconciliació i control de compra

La responsable demana executar els pendents. Reconciliació amb main 7e574e5c, conserva canvis del registre i manifest. Reforç de seguretat: `RedsysGiftPaymentIntentService::assertNoCoveredPurchase()` consulta relacions fiscals, operació comercial i notificacions Redsys a SIF abans de l'OTP, POST fiscal protegit i creació d'intent sota el lock existent. Qualsevol evidència fiscal o estat ambigu bloqueja un nou càrrec per conciliació; una ordre pendent ordinària conserva el mecanisme de represa original. FACT_REL continua com a barrera legacy, mai com a prova suficient de disponibilitat. Sense canviar la política de devolucions, reintents o facturació.

PRE: habilitació opt-in del codi recuperat, amb BD PRE comprovada pel servei existent i correu natural; flag nou en exemple OFF, sense autoritzar migració 1851 ni activar cutover/legacy drain. Si el flag s'activa fora d'entorn permès o sense prerequisits, denegació en comptes de fallback. Fresh immediat conserva els seus gates DEV. No s'atribueix al codi una prova de simultaneïtat amb altres escriptors o un desplegament.

Proves i evidència: contracte de fonts/miralls, test PDO doble per la barrera (pendent execució nativa si no disponible), MySQL8/HTTP/SMTP/Redsys i conciliació de #2016/#2020 abans de GO. Manté issue #2015 oberta.

## Evidència de revisió i integració de codi (28/11/2026)

La responsable ha autoritzat executar la seqüència de reconciliació, proves i integració («fes»). La restricció anterior de NO-GO de merge queda superada només en l'abast d'aquesta PR #2019; NO-GO de desplegament i activació es manté.

- HEAD de codi/proves `3abbbaa89c53cf738f7059274daf3bb6a932ee8a`; `main@7e574e5c`, comparació 13 ahead / 0 behind, mergeable.
- PHP 8.4.24: 33/33 assercions de `uc017-gift-recovered-policy-no-db.php` sobre els mètodes exactes extrets del guard i claims, amb dobles PDO; SHA-256 dels fragments respectivament `b70b6e4860decc4a53abf760f9e8967ed5a97c2b129ff552655fd14d281808e1`, `0e7b842b16b526a83fd8eba61c7073a08dc0e0458dda8bc514bb5ad387a29a91`; test exactament igual al repositori `9986577faa177e49ae58a96f28bd0bc31eea30d21292a99e02fd976a83b952df`. Lint dels dos fitxers aïllats i runner PASS, no lint PHP de tot el checkout.
- Contracte Node de fonts/miralls: 28/28 comprovacions executades en V8 amb adaptadors de lectura/hash sobre fitxers exactes; parseig JS PASS. Tres parells WEB/PAY i SHA-256 coincidents. 16/16 comprovacions SQL sobre esquema sintètic SQLite (no MySQL).
- No PDO drivers a l'entorn local, ni proves reals PHP/MySQL/HTTP/SMTP/Redsys. No es declara paritat funcional PRE ni es modifica la migració 1851 existent; revisar-la i autoritzar-la separadament abans d'activar. No es declara resolta la concurrència amb escriptors manuals o la conciliació d'ordres incertes.
- #2016 comparteix PagamentRegalAutomatic.php: conservar el seu delta del resum de confirmació, però no revertir gates PRE, màscara ni panell OTP d'aquesta PR. #2020 comparteix manifest/registre; conservar la seva revisió fiscal i la verificació canònica de PAY. No fusionar aquestes altres PR per extensió.

Issue #2015 continua oberta per validació efectiva DEV/PRE; no activar flags, DDL, secrets, FTP, ni operacions reals.

## Continuació 28/11/2026 — transferència i factura manual (reconciliació 07/12/2026)

**Decisió expressa de la responsable:** «per ara com que encara no fem el passar pagaments es gestionaria a partir de la factura manual si es fes transferencia pero hem de deixar fer-ho». Ratificada el 07/12/2026: recuperar l'oferta comercial de transferència; verificar el cobrament mitjançant factura manual al seu apartat corresponent. Se supera únicament la restricció anterior de no oferir transferència. Mantenir targeta i transferència a la comanda i checkout, concepte no secret REGAL-ID i comptes existents de les plantilles compartides; no revelar CODI ni DNI al concepte del nou circuit. Si hi ha pagament o operació incerta, contactar abans de repetir. No alterar legacy.

#2101 conserva comanda i checkout; el KO més complet (plantilla CURS i còpia interna protegida) es treballa a #2132, sense duplicar el canvi de compositor. Cal preservar la paritat WEB/PAY i recalcular el manifest en reconciliar qualsevol PR concurrent. Ocultar instruccions en presència de projecció fiscal o marcador legacy ambigu; aquesta lectura no és conciliació bancària ni garantia contra intents Redsys pendents.

#2086 conserva el treball de verificació de l'ingrés, identitat, import, referència bancària, barrera intercanal, factura manual vinculada (#1954), dret GIFT únic, recuperació postcommit i lliurament. No afirmar que aquests recorreguts estan validats. No activar flags, desplegar, SMTP, DDL, secrets ni operar amb diners reals. Proves DEV/PRE pendents abans d'habilitar l'oferta al públic.
