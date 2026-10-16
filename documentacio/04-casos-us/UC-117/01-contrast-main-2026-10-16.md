> **Revalidació posterior (16/10/2026):** els estats d'integració i proves d'aquest primer tall queden **SUPERADA PER** [la reauditoria executable](04-reauditoria-executable-2026-10-16.md), sobre main ac7ca979e6e9019bf425f60054038c9f60a8b6d4. Històric preservat; UC-117 continua PARCIAL / NO-GO.

# UC-117 — Contrast de `main` i consolidació de traçabilitat (16/10/2026)

**Estat:** AUDITORIA ESTÀTICA PARCIAL; IMPLEMENTACIÓ TRANSVERSAL PARCIAL; NO VERIFICADA END-TO-END; NO GO. Aquest document **no** aprova polítiques noves ni substitueix la fitxa original. 

## Tall i fonts

- `main`: `e786a4ce04e3d2664dbea5f1f80b87071cc5fcd7` (15/10/2026 21:38 UTC).
- `AGENTS.md`: blob `c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3`.
- Protocol de decisions: blob `cbaed7b42c4f4134b3d9ecce75b8af2ecc1c63da`. Registre canònic consultat, amb DEC-UC014-PREU-WEB-SALDO-2026-10-14-01 i DEC-UC014-ACTIVACIO-DEV-2026-10-15-01.
- Antecedents **històrics pendents de revalidació**, que no es promocionen cegament: `documentacio-pendent-validacio/06-fitxes-funcionals/uc-117.md`; `documentacio-pendent-validacio/07-uml-integrat/uc-117-cicle-vida-codi-dret-futur.md`, `uc-117-activitats-codis-actual-final.md` i `00-auditoria-casos-pendents-lot-06-uc-117-2026-09-25.md`. L'últim treballava amb el tall `e71958b...`; la seva afirmació de falta de validació al backend **queda SUPERADA PARCIALMENT PER** la implementació de preu WEB actual, però no queda acreditat el cicle universal.
- PR històrica #67: recuperació de documentació UC-117–125. La F-117 de les PR #231/#246 és el staging de PACK d'UC-015: **no és UC-117**.
- PR obertes relacionades amb l'alta ordinària: #874 i #885; no duplicar canvis del circuit UC-014. El perímetre UC-111 disposa d'implementacions particulars i #878 és un altre front; no absorbir-lo en un gestor genèric sense decisió.

## Traça comprovada i límits

1. La superfície de curs normal conserva les consultes `web/ajax/obtenirDadesPromo.php` i `web/ajax/obtenirCodisPromo.php`. La primera rep GET amb codi/curs, consulta `promocions` i retorna dades que inclouen el **DNI del titular** i valors comercials. **Risc de minimització de dades, no prova d'explotació.** La segona consulta `trobades`. Són previsualitzacions llegades, **no** una reserva SIF.
2. En l'alta WEB canònica, `web/ajax/enviarInscripcio.php` usa `CourseRegistrationDevActivation::pricingFromEnvironment()` per triar el nou camí. Amb aquest camí, `CourseRegistrationPriceGuard` recomputa oferta i promoció a servidor, i `CourseRegistrationPromotionGuard` valida titular, vigència, curs/hores/edició, tipus de càlcul i combinacions. El valor del navegador no és autoritat en el nou camí. La manca de `WEB_COURSE_PROMO_FISCAL_BRIDGE_CONFIRMED=1` retorna HTTP 409 abans de confirmar una promoció. Aquesta condició no està aprovada per activar-la en aquesta auditoria.
3. L'alta promocional validada inicia una transacció WEB, fa `claimUnique()` amb `UPDATE promocions ... USED=0` i comprovació d'una fila afectada, crea `inscripcions` i escriu `course_enrollment_pricing_snapshot`, seguit de commit o rollback. Això protegeix la concurrència **del consum associat a l'alta WEB** en la via activada, però no és prova de reserva fins a confirmació TPV, de desconsum després de denegació, ni de sincronització WEB→SIF.
4. `sif/src/Repository/CommercialEntitlementRepository.php` té operacions sobre drets de tipus GIFT (claim/reserve/consume i events). La seva existència no acredita una API universal per a codis personals, públics multiús i drets futurs.
5. `sif/src/Service/NovicePromotionRedemptionService.php` explicita la frontera UC-111/UC-020d i requereix adaptador autenticat, oferta prèvia i comprovants postfactura; no emet factures, no fa Redsys, no cobra i no envia correus. La disponibilitat d'aquest servei particular **no** demostra que el circuit complet d'UC-117 funcioni per tots els tipus.
6. No s'ha traçat en aquest tall un consumidor complet que connecti una reserva universal, expiració, retorn TPV, confirmació econòmica, consum, recuperació, anul·lació i reversió amb notificació outbox i evidència fiscal. No atribuir-ne inexistència absoluta sense inspecció posterior específica de totes les rutes; tractar-ho com a **no acreditat**.

### Errors i recuperació diferenciats

- Codi invàlid, caducat, titular o abast incompatibles: el nou guard llança excepció; l'alta del camí activat rebutja el preu abans de reservar IDPAG. La previsualització GET antiga continua sent una frontera distinta.
- Codi únic concurrent: `claimUnique()` exigeix `USED=0` i una sola fila modificada; en fallada de persistència, el bloc transaccional intenta rollback. Exigeix InnoDB a les taules participants. **Pendent** prova real MySQL de dues altes i reintents.
- Bridge fiscal no confirmat: 409 explícit; no eliminar-lo ni forçar flags per fer passar una prova.
- TPV denegat/callback perdut o repetit després de l'alta: no s'ha acreditat aquí recuperació del codi des d'un ledger genèric; definir el moment de consum i retorn **abans** d'implementar una reversió.
- Canvi o anul·lació posterior amb factura: esdeveniment nou i circuit fiscal tipificat, mai UPDATE de factura anterior; decisió comercial de restitució pendent.
- Correus/avisos: no s'ha acreditat un outbox general UC-117 amb idempotència per tipus de dret; no inferir notificació per la mera presència de correus d'altres UC.

## Classificació selectiva de fitxers

| Fitxer | Contrast / classificació |
| --- | --- |
| `web/ajax/obtenirDadesPromo.php` | **Ja consolidat com a còpia, NO resolt funcionalment**: mateix blob `be54e211f7f05af64d3de3232140925b7af00d61` que a `codi-drive/web-actual/ajax/obtenirDadesPromo.php`; GET exposa DNI. Cal redissenyar contracte JS+endpoint, no patch aïllat. |
| `web/ajax/obtenirCodisPromo.php` | **Ja consolidat com a còpia**: blob WEB `ef1bca7bc4c567a5c64de909a6338e138545d83d`; el d'origen és `89a7788773248f5b717df682ee159339ef5ad26a`. **Adaptat/diferent de l'origen**, no inferir error per la diferència; revisar format de múltiples promocions a proves de navegació. |
| `web/ajax/enviarInscripcio.php` | **Adaptat**: blob WEB `e07c92e348e414e16296e76194e1a8450722facd` vs codi-drive `8bbb14c764ca4e576ef5da61812e7a3775a5c970`; conserva via de compatibilitat i incorpora validació/rollback en el camí activat. **No restaurar** codi-drive. Fitxer compartit amb UC-014. |
| `web/InscripcioCurs.php` | **Adaptat**, blob `934c1a2519255e454e3fc452279817e98f2f4ac1` vs origen `3dcdbc1e2ea6b00dd36d82d3134b350e6237a56d`; revisió de totes les crides client pendent. |
| `web/inc/CourseRegistrationPromotionGuard.php` | **Ja canònic**, blob `1fde33b90f89461e355f54431c254404bd96ab40`; implementació parcial d'UC-014 que cobreix validació i claim de promoció a l'alta. |
| `sif/src/Repository/CommercialEntitlementRepository.php` | **Ja canònic**, blob `89741eb98c3ac42772ae2b216327f2d874304e96`; funcions GIFT concretes, no substituir per un gestor universal especulatiu. |
| `sif/src/Service/NovicePromotionRedemptionService.php` | **Ja canònic**, blob `c467b30a6029a933f265914ec730a2ad9ef41d0e`; component específic UC-111. |
| Fitxa / UML de UC-117 a `documentacio-pendent-validacio/` | **Pendent de promoció i revalidació**. Preservats intactes. Aquest dossier registra deltes comprovats, no els dona automàticament rang canònic. |
| Gestor universal de titular/reserva/consum/expiració/reversió multi-tipus | **Pendent de determinar/decisió**. No programar sense regles de titular, transferència, acumulació, temps, multiús i reobertura acordades. |

## Dependències i encàrrecs sense duplicació

- **UC-014 / PR #874, #885:** abans d'editar `enviarInscripcio.php`, `CourseRegistrationPromotionGuard.php` o la UI, inspeccionar els diffs i reconciliar els seus propietaris. Defecte concret UC-117: previsualització `obtenirDadesPromo.php` retorna DNI a qui coneix el codi. Prova exigida: una consulta pública amb codi d'una altra persona mai revela DNI, identificadors ni dades de la fila; el JS ja no depèn de rebre DNI, i el servidor decideix elegibilitat. No s'ha aplicat patch competidor en aquesta PR.
- **UC-111 / PR #878:** no modificar serveis de promo novell ni estats particulars. Revisar la connexió de reserves amb el checkout en el seu lot propi.
- **UC-018/UC-119:** regal prepagat implica valor cobrat i compensació, no reducció comercial de preu. No equiparar-lo a cupó.
- **UC-020d:** aplicar un codi en una oferta no demostra emissió, cancel·lació i restitució generals.
- **Decisions de negoci PENDENTS:** taxonomia de drets, ús únic o múltiple, elegibilitat, transferibilitat, acumulació, caducitat i TTL de reserva, moment de consum, fracàs de pagament i reversió postfactura. També validació fiscal del snapshot i contracte WEB→SIF.

## Proves i entorn

- **Revisió estàtica:** PASS com a contrast de fitxers, decisions i fragments executables indicats; no és un PASS funcional.
- **Proves PHP/JS/MySQL/concurrència/HTTP/TPV/SMTP:** NO EXECUTAT en aquesta PR; no inventar CI.
- **Proves d'entorn i migracions:** NO EXECUTAT per instrucció. Comprovar flags reals, engines InnoDB, migració de `course_enrollment_pricing_snapshot`, integritat del lector SIF, snapshot fiscal, doble checkout amb codi únic, denegació Redsys, recuperació, logs/cache i navegació amb diverses promos. Dades llegades USED=1 no han de reemetre dret.
- **Sense merge, flags, desplegament, FTP ni DDL aplicat.**

**Resultat:** dossier de contrast publicable; UC-117 continua PARCIAL / NO ACABADA. Tota promoció de codi o document restant exigeix revalidació sobre SHA actual i proves corresponents.
