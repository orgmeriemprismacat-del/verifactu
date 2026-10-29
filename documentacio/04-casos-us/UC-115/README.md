# UC-115 — reservar i alliberar places: auditoria i consolidació parcial

**Base auditada:** main@6f72def5b5b638e0582733a174190da7717bd9c6 · 15/10/2026.
**Resultat:** DISSENY HISTÒRIC / INVARIANT PUR IMPLEMENTAT EN BRANCA / SERVEI D'AFORAMENT I CIRCUIT COMPLET NO ACREDITATS · **NO-GO**. No s'han executat DDL, migracions, flags, desplegaments ni cap merge.

## Fonts i decisions

- AGENTS.md; 00-control/01-governanca/registre-decisions.md; 00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md.
- Documentació històrica preservada: documentacio-pendent-validacio/06-fitxes-funcionals/uc-115.md (blob 1a976d1952486b079fa7ae56def472ca77ff98db) i documentacio-pendent-validacio/07-uml-integrat/uc-115-reservar-alliberar-places.md (blob 8b3635c098a20c1ed6d0b1209b412307f8b7ae79).
- Dependències de negoci: UC-106 (reserva abans del pagament), UC-107 (duplicats), UC-112 (snapshot pre-TPV), UC-063 (intenció/callback); UC-014/015/016 (matrícula CURS/PACK/GRUP), i els circuits de canvi/baixa i diners (UC-006/013 segons origen). No deduir cobertura de reserves d'una classe d'un altre domini.
- **PENDENT DECISIÓ ACADÈMICA, no aprovada aquí:** capacitat per curs/edició/sessió/aula i font d'aforament, estats ocupants, TTL/tolerància, llista d'espera, sobreaforament, promoció, moment de confirmació i permisos d'alliberament.

## Recorregut real i recuperació

1. **Entrada WEB**: web/ajax/enviarInscripcio.php (POST-only) tramita l'alta i escriu a inscripcions en transacció. reserveIdPag() reserva un identificador de pagament, **no una plaça**. web/ajax/enviarInscripcioPack.php afegeix REQUEST_ID/fingerprint i un named lock per petició d'alta; això no és el mutex de capacitat per recurs. També hi ha enviarInscripcioTaller.php i enviarInscripcioTastet.php. No consta en aquests productors una transacció comuna que compti places d'una edició i n'impedeixi la sobrevenda.
2. **UI/consulta**: web/InscripcioCurs.php mostra edicions; el paràmetre limit-editions i el text sobre alliberament de plaça no constitueixen el ledger d'aforament ni donen disponibilitat garantida.
3. **Intenció TPV**: sif/src/Service/RedsysPaymentIntentService.php crea/reutilitza DS_ORDER i verifica dades/snapshot i idempotència d'intenció; no s'ha acreditat cap inserció a capacity_reservation.
4. **Callback**: sif/src/Service/RedsysCallbackService.php valida ordre, import, divisa i terminal; per una primera autorització tardana o intenció no PENDING registra REVIEW/incidència en lloc d'autoritzar-la cegament. **SUPERADA PER aquest codi de main**: l'observació històrica «no comprova EXPIRES_AT» ja no és correcta respecte al venciment **de la intenció**. El callback encara no comprova el venciment d'una reserva acadèmica. PR #875 porta canvis d'aquest fitxer; no es crea implementació competidora.
5. **Worker**: sif/scripts/process-redsys-callback-queue.php deriva a handlers CURS/PACK/GRUP/REGAL/USOC i gestiona incidències; no s'ha acreditat sincronització amb un control atòmic de places.
6. **Persistència SIF definida**: sif/database/migrations/2026_09_16_000005_add_operation_lifecycle_tables.sql conté capacity_reservation, UUID_OPERATION/LINE, RESOURCE_TYPE/KEY, QUANTITY, STATUS, WAITLIST_POSITION, EXPIRES_AT, CONFIRMED_AT, RELEASED_AT/REASON, LOCK_VERSION i IDEMPOTENCY_KEY. És **DDL present a main**, no prova d'aplicació física ni de writer, política d'estats, lock o worker de caducitat. No se n'ha executat cap migració.
7. **Notificacions**: les altes WEB poden produir correus postalta i altres serveis tenen outbox, però no s'ha identificat un productor UC-115 que comuniqui una plaça només després del commit de capacity_reservation; un correu d'inscripció no certifica plaça confirmada.

**Alternatives/falles no resoltes**: dues peticions simultànies per l'última plaça; timeout entre la BD WEB i SIF; alta reconfirmada amb clau diferent; expiració simultània amb pagament/confirmació; grup amb N participants i un únic IDPAG; callback bancari amb ingrés real però plaça ja alliberada; anul·lació després de pagar. Conservar el cobrament real, registrar incidència i sotmetre el dret acadèmic a validació; no crear REFUND/factura fictícia ni restaurar SQL fiscal legacy com a fallback. Les transicions han de ser auditables i idempotents.

## Contrast de fitxers (SHA Git blob abreujat)

| Canònic | main / codi-drive / original | Estat UC-115 |
| --- | --- | --- |
| web/ajax/enviarInscripcio.php | e07c92e / 8bbb14c / 2c730d9 | Adaptacions WEB a main que cal conservar; sense aforament acreditat; PR #900 en curs |
| web/ajax/enviarInscripcioPack.php | c01bf78 / 2984d11 / 817cf52 | Idempotència d'alta ja adaptada, capacitat real de participants pendent |
| web/ajax/enviarInscripcioTaller.php | d0ed15a / 3aed806 / efea58e | Adaptat a main; reserva d'aforament pendent |
| web/ajax/enviarInscripcioTastet.php | d463f9b / bb36968 / 8590d43 | Diferent de l'origen, no implica error; aforament pendent |
| web/InscripcioCurs.php | 934c1a2 / 3dcdbc1 / 3dcdbc1 | Adaptat; no confondre límit d'edicions amb places |
| intranet/Intranet.php | 5fbd833 / 1c264f6 / 80ad7ad | Entrada de gestió exacta pendent de determinar |
| sif/database/migrations/2026_09_16_000005_add_operation_lifecycle_tables.sql | 4a7c29a / — / — | DDL ja consolidat al repositori; estat físic desconegut |
| sif/src/Service/RedsysPaymentIntentService.php | a6cb0f4 / — / — | Servei TPV ja integrat; no és reserva acadèmica |
| sif/src/Service/RedsysCallbackService.php | 16705b4 / — / — | Servei TPV integrat; #875 hi treballa |
| sif/src/Service/CapacityQuantityGuard.php | nou / — / — | Adaptació aïllada d'invariant, no connectada |
| sif/tests/run-uc115-capacity-guard.php | nou / — / — | 12 comprovacions sense BD |

La diferència de blobs amb codi-drive/original no és per si sola un defecte. No s'han editat aquests directoris, no s'han restaurat vies retirades ni s'han reproduït secrets.

## Implementació segura d'aquest lot

CapacityQuantityGuard::assertFits(authorizedLimit, lockedOccupied, requested) aplica només la desigualtat occupied + requested <= limit amb resta que evita overflow, detecta ocupació inconsistent i rebutja quantitats negatives/sol·licituds no positives. **No llegeix BD, no coneix l'aforament aprovat, no reserva ni allibera, no prova el bloqueig, no intervé en pagaments/factures i no està integrat a cap consumer**. lockedOccupied haurà de provenir d'una lectura sobre **el mateix recurs** amb bloqueig real dins d'una única transacció quan hi hagi un contracte acadèmic aprovat.

**PASS local (PHP 8.4.24):** php -l dels dos PHP; php sif/tests/run-uc115-capacity-guard.php: **12/12 PASS** (última plaça, grup, aforament zero, inconsistencia, valors invàlids, rang enter). **NO EXECUTAT:** MySQL/dues sessions concurrents, flux E2E WEB→PAY→inscripció, callback tardà, proves de permisos, worker cron, SMTP, PRE/PROD. Aquest PASS no cobreix CP-115-01..05 del dossier històric.

## Dependències, pendents i criteris de tancament

No modificar els fitxers compartits que porten #900 (WEB inscription/USOC), #885 (pantalles/retorn CURS), #875 (callback Redsys), #899 (shared settlement) ni #835 (curs/snapshot) en una PR competidora. Un defecte de capacitat en aquests fitxers resta documentat aquí i s'haurà d'integrar amb els fronts originals.

Pendent de codi: límit i política aprovada per recurs, repositori transaccional amb mutex per RESOURCE_TYPE/RESOURCE_KEY, servei de reserva/confirmació/alliberament amb versionat CAS, idempotència per operació i participant, expiració fiable, permisos backend, connexió segura d'alta WEB i SIF, outbox acadèmic i recuperació de cobrament confirmat sense plaça; proves simultànies amb dues connexions. Pendent de dades i entorn: confirmar esquemes reals, migracions/versions aplicades, càrrega acadèmica, permisos, dades sintètiques de càrrega, conciliació entre bases i sandbox Redsys. No executar DDL/flags/deploy sense autorització.

**NO-GO fins que** l'última plaça no es pugui concedir dues vegades amb competència real, la confirmació/expiració siguin monotòniques, replay i cobrament tardà preservin resultats correctes i tots els canals reals utilitzin el mateix servei. Un main amb proves unitàries verdes tampoc autoritza producció sense evidència de preproducció i aprovació.

## Decisió funcional de la responsable — 16/10/2026 (ajornament d'abast)

**Confirmació expressa (16/10/2026):** «una plaça es reserva quan l'alumne inicia la compra però nosaltres no solem tenir plaçes limitades a menys que es tracti d'una jornada o taller que no em fem gaire i no és un tema que abarqui ara, serà per més endavant».

**Regla i abast aprovats:**
- Per a les activitats que en el futur tinguin aforament limitat, el moment conceptual de la reserva és **l'inici de la compra**. Cal definir tècnicament què constitueix aquest inici abans de codificar-lo (selecció, alta, POST durable o intenció TPV), per tal que la reserva no depengui d'una navegació efímera.
- Els cursos ordinaris generalment **no tenen places limitades**. No imposar un màxim fictici ni activar un bloqueig de capacitat universal sobre els checkout actuals.
- Les jornades o tallers amb places limitades constitueixen el cas excepcional d'aplicació futura.
- **UC-115 queda ajornada de l'abast actual.** No implementar ni activar ara el servei de reserves, caducitat o llista d'espera. Això no ajorna UC-014/015/016 ni la inscripció, IDPAG o pagament ordinaris.

**Pendent de decisió quan es reprengui:** aforament i font per recurs, determinació tècnica de l'inici de compra, durada/expiració, estats que consumeixen places, concurrència, alliberament, permisos i eventual llista d'espera. El moment conceptual aprovat no equival a una política completa de TTL ni autoritza captar diners sense gestió de conflictes.

**Conseqüència sobre aquest lot:** preservar el guard pur i la prova de la PR #931 com a preparació desconnectada; no integrar el guard als productors WEB ni a PAY/Redsys. No retirar la migració existent ni executar-la arran d'aquesta decisió. La UC continua **PARCIAL / AJORNADA / NO-GO PER A RESERVES REALS**, no pas «acabada». Qualsevol formulació històrica que pressuposi reserva d'aforament obligatòria a totes les compres queda **SUPERADA PER aquesta delimitació d'abast**, sense esborrar-la.

**Traçabilitat:** decisió expressa de la responsable en conversa del 16/10/2026; documentada a la branca de la PR #931. No és norma integrada a `main` fins que la documentació es fusioni expressament.

## Aclariment d'abast — no bloquejant per als circuits ordinaris (16/10/2026)

La responsable confirma que **no cal retirar implementació ja existent** de UC-115, però aquesta UC **no ha de ser impediment per avançar** amb els casos d'ús prioritaris. Es preserven sense activar ni eliminar els components ja implementats, sempre que no alterin el comportament vigent.

**Criteri de dependència:** UC-014/015/016 i altres altes, IDPAG, pagaments, facturació i integracions ordinàries **no queden bloquejats per la manca del servei UC-115 complet**, mentre no es venguin places amb aforament limitat ni s'afirmi que hi ha una reserva de capacitat garantida. Les altres validacions pròpies d'aquests circuits (seguretat, idempotència, preus, fiscalitat, Redsys, dades i entorn) continuen essent obligatòries.

**Quan sí és bloquejant:** abans d'activar un recorregut comercial d'una jornada/taller realment limitat que prometi una plaça des de l'inici de compra, cal validar capacitat autoritativa, concurrència atòmica, expiració, recuperació i pagament tardà. No habilitar un fail-open d'aforament en aquest cas.

**Estat de classificació:** UC-115 = PARCIAL / AJORNADA / **NO BLOQUEJANT PER AL P1 ORDINARI**; NO-GO exclusivament per a la garantia de places limitades encara no implementada i verificada. Aquesta delimitació **SUPERa** qualsevol lectura del dossier anterior que propagui un NO-GO global a totes les altes per manca d'UC-115, sense donar per resolts els altres gates específics.


## Continuació autoritzada — formularis orfes desactivats temporalment (25/10/2026)

La resposta «continua» a la proposta concreta de desactivar els formularis de llista d’espera es registra a [DEC-UC115-UC130-FORMULARIS-AJORNATS-2026-10-25-08](../../../00-control/01-governanca/DEC-UC115-UC130-FORMULARIS-AJORNATS-2026-10-25-08.md). La representació activa dels formularis sense backend queda SUPERADA PARCIALMENT PER aquesta decisió: es prepara un avís temporal i s’aturen els enviaments de pàgines antigues. Es conserven el contacte existent independent, els circuits ordinaris i tota la delimitació d’ajornament de la UC115. La decisió i el codi són en PR, no main ni desplegament.
