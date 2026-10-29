# UC-019 — preu de conveni USOC a descomptes

Base revisada: `f3fb5bfca3583fc6964a29643a91b7830b34b5c3` (inclou #900/#938).
Decisió: [DEC-USOC-TARIFA-DESCOMPTES-2026-10-16-01](../../../00-control/01-governanca/DEC-USOC-TARIFA-DESCOMPTES-2026-10-16-01.md).

## Configuració

1. Aplicar, durant un desplegament autoritzat, les migracions de classificació USOC del 15/10, quote immutable del 16/10 i `2026_10_16_usoc_financing_discount_tariff.sql`. Aquesta tasca no les executa.
2. Confirmar que inscripcions i usoc_enrollment_contract_quote són InnoDB; el bootstrap legacy MyISAM no ofereix atomicitat. El runtime ho verifica abans de reservar IDPAG, enviar correus o inserir. No es converteix cap taula automàticament.
3. Introduir la tarifa real amb `web/scripts/configure-usoc-financing-tariff.php`, CLI administrativa sense accés HTTP. JSON per stdin, credencials WEB via WebDatabaseConfig. Sense --apply només consulta/valida i mostra els imports; amb --apply insereix una fila de descomptes, mai modifica històric. Aquesta branca no crea una pantalla nova de gestió de preus.

Camps JSON: `price_id` (ID de preu), `year`, `month` (MES exacte), `course` (codi), `net_price` (preu contractual final), `valid_from` i `valid_until` (UTC, YYYY-MM-DD HH:MM:SS; final pot ser null), `contract_ref`, `approval_ref`, `approved_by`. Referències del conveni/configuració existent, no nova aprovació individual de l'alumne. Cap preu, percentatge o import real es pot omplir a partir de l'exemple 100/80.

La CLI comprova que curs/edició/ID_PREU existeixen i que base > net > 10. Rebutja tarifes solapades; el lector també rebutja absència/ambigüitat. Inserció administrativa concurrent o editors externs encara requereixen disciplina de configuració: el lector falla tancat si creen dues tarifes actives. Files d'afiliació TIPUS=4 i promocions no es modifiquen. El tipus intern 0 no és seleccionable al càlcul públic (`calcularPreu.php`, TIPUS!=0) ni es converteix en descompte públic per tenir un codi >10.

## Recorregut

- enviarInscripcioAfiliat llegeix la tarifa activa exacta amb ID_PREU/ANY/MES/CURS. L'aportació de params ha de ser 10 €, d'acord amb la regla vigent. No es llegeixen preu final ni descompte des del navegador.
- Guarda inscripció i quote immutable en la mateixa transacció. Un error de quote reverteix l'alta; els correus existents es mouen després del commit. La reserva independent d'IDPAG pot deixar un buit, mai es reutilitza.
- A_PAGAR=10 es vincula com a decimal string. Quote: preu original, descompte, net, alumne, USOC, identitat exacta, referències i vigència. L'ID de descomptes queda a APPROVAL_REF.
- USOC confirma afiliació i secretaria continua al circuit de Validar descomptes existent. No s'han modificat els writers concurrents #906/#907/#902 ni el servei d'entitat de #867.
- PAY llegeix la classificació i la quote existents amb UsocApprovedContractQuoteReader. Les dues operacions USOC_ALUMNE/USOC_ENTITAT conserven approved_contract via UsocCommercialStager. No es torna a aplicar el descompte a cadascuna de les dues factures.
- El venciment/revocació de quote després de factura continua subjecte a la reconciliació ja pendent de #938; aquesta tarifa no elimina un deute existent. El transport SMTP continua sent el legacy postcommit, sense promesa nova d'outbox/reintent idempotent.

## Verificació

PHP 8.3.6: lint dels tres PHP de runtime i del test PASS. `php -n web/tests/usoc_financing_tariff_test.php`: 31 comprovacions PASS (càlcul exacte, lineage, scope, absència/ambigüitat, manca d'evidència, engines i error de persistència; BD simulada). Node: boundary USOC preexistent PASS i wiring del nou writer PASS. Runner SIF preexistent `run-uc019-approved-quote-readonly-pure.php`: 31 PASS / 0 FAIL amb PDO simulat (extensions PDO/ctype carregades). Vuit comprovacions del SELECT real extret del helper executades a SQLite PASS: curs/edició/any/preu, exclusió de tarifa privada al selector públic, coexistència amb afiliació i detecció de duplicats. SQLite no valida el DDL ni el comportament MySQL. Fonts locals parcials recuperades de GitHub; els primers intents del runner Node requerien situar-se a repo i recuperar la migració de dependència abans de l’execució completa.

Pendent al final del desenvolupament: DDL i configuració de tarifa real; MySQL/InnoDB i rollback real entre alta/quote; prova d'edicions amb mateix preu; tarifes solapades/concurrència; UTC; comprovació després de canviar tarifa; confirmació/denegació de secretaria i correus/enllaç; PAY/Redsys; factures alumne/entitat, PDF/AEAT i absència de doble cobertura. No executar aquestes proves amb dades reals ni presentar els dobles de BD com a prova MySQL. CI/hosting no acreditats.

Estat: documentat i implementat en branca, proves locals parcials; sense main, migracions aplicades, dades de conveni, desplegament ni GO operatiu.


## Integració autoritzada de #985 · 16/10/2026

Meriem demana expressament «integra la branca amb el main», mantenint les migracions preparades per comparar-les després amb la BD. HEAD de codi provat: `1f11622b70f136fae8b7e82530a20dd76a752692`. Main revalidat: `cec2c5dc7fb4032f6d5562b7e4c84a52380e773c`; conserva la integració concurrent UC112/063 i DS_ORDER, sense canvis nous als seus serveis. El writer WEB, registre i lector SIF de quotes mantenen els blobs de la base revisada; els nou fitxers publicats s'han rellegit i comparat exactament amb el candidat local. GitHub confirma fusió sense conflictes.

CI del HEAD de codi: quatre workflows failure (PAY domain, Developed channels, Staged routes, UC111), jobs sense steps ni logs disponibles; no són proves executades ni CI verd. Es conserven els resultats locals i els pendents d'entorn anteriors, sense reintentar jobs inoperatius.

La fusió autoritzada de [#985](https://github.com/orgmeriemprismacat-del/verifactu/pull/985) substitueix les mencions anteriors «només en branca/no main» quan la PR consti merged. L'estat terminal i el SHA de merge són els que publica GitHub; la integració és de codi i documentació. **Migracions no executades, tarifes reals no carregades, cap desplegament ni activació.** Meriem compararà totes les migracions amb la BD abans d'aplicar-les. La verificació MySQL/E2E continua diferida al final del desenvolupament.
