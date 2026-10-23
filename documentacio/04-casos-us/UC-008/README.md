# UC-008 · Gestionar incidències SIF


## Claim de dispatch d'un sol ús — candidat de codi 21/10/2026

La integradora #1176 incorpora ara un claim compare-and-set server-side del primer dispatch quan el mode durable DEV estaria habilitat. El controlador utilitza claimDispatch abans de les cinc mutacions del lifecycle; un segon intent amb la mateixa reserva respon 409 sense cridar de nou UC-081. No substitueix el journal ni la verificació del hash original.

**Estat exacte:** codi publicat en branca DRAFT, flag OFF per defecte; la columna DISPATCH_CLAIMED_AT només existeix dins la proposta de DEC NO APROVADA, no hi ha schema/migració aplicada. L'autocommit, els locks i el claim de dues connexions MySQL no s'han verificat en entorn. No activar.

**Proves offline:** tres lint PHP 8.4 PASS, 30 FakePDO PASS / 0 FAIL sobre blobs Git idèntics; el servei anterior fa 24 PASS / 6 FAIL amb la mateixa suite actual. Gate estructural actual: 41/41 PASS. Proves JS de panell existents no alterades en aquest lot: 152/152 PASS V8 simulat de la passada prèvia. La prova FakePDO no és una garantia de concurrència real.

[Document detallat de claim, SHA i NO-GO](24-claim-dispatch-unic-dev-proposta-2026-10-21.md) · [Decisió arquitectònica pendent](../../../00-control/01-governanca/DEC-UC008-DURABLE-PREPSUBMIT-PENDENT-2026-10-21.md). Es preserva la resta de l'històric i les referències SUPERADA PARCIALMENT. Continua pendent un vincle immutable entre payload HTTP i journal #920, el procediment de recuperació manual, projector #819, MySQL8 i E2E PRE.


## Consultes de recuperació concorrents — 21/10/2026

A la integradora s'ha endurit també la UI per ignorar una consulta prepared_status obsoleta que respon després d'una comprovació més recent. Una resposta antiga READY no pot cancel·lar el REVIEW_REQUIRED recent ni un error antic substituir un estat nou. Es conserva el bloqueig mentre s'espera l'últim servidor. **SUPERADA PARCIALMENT** la cobertura anterior de només 150 proves simulades: el runner actual inclou dues regressions de respostes deliberadament fora d'ordre, provades contra els dos blobs.

**Evidència del tall:** sis suites JS en V8 amb dependències simulades **152/152 PASS**, contracte durable browser **20/20 PASS**, control negatiu amb l'app anterior **18 PASS / 2 FAIL**; controls estructurals de fonts **38/38 PASS**. Sense navegador/HTTP/MySQL reals ni credencials. Contracte atòmic i prova de payload encara no aprovats, #1176 OPEN/DRAFT, NO-GO; flag OFF, cap merge ni deploy.

## Continuació de control de dispatch — 21/10/2026

La integradora #1176 també rebutja al navegador qualsevol rebut pre-submit en què reused no sigui literalment false, encara que prepared=true i retry_authorized=false. **SUPERADA PARCIALMENT** la interpretació anterior segons la qual un rebut idempotent duplicat habilitava una nova mutació: una preparació que ja existeix pot correspondre a un POST encara en curs, confirmat o amb resposta perduda. No es reenvia la mutació i es conserva la revisió pendent.

**Proves del tall:** 6 runners JS originals/actualitzats en V8 amb dobles de DOM/HTTP/Storage **150 PASS / 0 FAIL**; runner browser nou **18/18 PASS** i negatiu de l'app.js anterior amb els mateixos tests **15 PASS / 3 FAIL**. Gate de fonts actual **37/37 PASS**. PHP del ledger no s'ha modificat en aquesta subpassada: sobre blobs Git exactes reexecutats en PHP 8.4.24, **2 lint PASS i 24/24 FakePDO PASS**. Aquestes proves no acrediten la garantia at-most-once del servidor ni MySQL/HTTP real.

L'aprovació del contracte de dispatch/retenció i del vincle immutable de payload amb UC-081/#920 continua **PENDENT DE DECISIÓ**. La #1176 resta DRAFT/NO-GO, sense DDL ni activació. Consulteu [dossier 23](23-bloqueig-servidor-i-preflight-esquema-2026-10-21.md) i el document de DEC.
 
## Estat més recent revalidat — 21/10/2026

**PR #1176 OPEN/DRAFT, NO-GO de UC-008.** A la branca integradora s'han consolidat els tests i documentació de #1204 i s'ha implementat el prototip de pre-submit durable limitat a DEV i desactivat per defecte. **No hi ha una migració autoritzada ni aplicada**: manca aprovar la decisió de custòdia/retenció, i el projector #819 encara no té cutover. No s'ha fet merge a main ni desplegament.

El protocol actual, després de la revisió del payload, és **fail-closed**: un journal amb actor, clau, UUID_ACTION, acció i correlació coincidents **no prova el contingut original**, perquè PAYLOAD_SHA256 del pre-submit i PAYLOAD_HASH d'UC-081 no representen el mateix missatge. Una reserva activa queda REVIEW_REQUIRED sense modificar COMPLETED_AT ni autoritzar noves ordres. **SUPERADA PARCIALMENT** la descripció antiga que deia que una identitat coincident retornava READY. La recuperació automàtica completa depèn d'un vincle de contingut atòmic acordat amb #920, no s'ha inventat una decisió ni un hash equivalent.

**Evidència del tall de codi actual:** PHP 8.4.24 sobre els blobs Git exactes del servei i del FakePDO: **24/24 PASS**, dos lint PASS; el control negatiu amb el servei antic fa **20 PASS / 2 FAIL** als nous casos que prohibeixen fals READY. Sis suites JS amb DOM/HTTP/Storage simulats: **146/146 PASS**. Auditor estructural: **36/36 PASS**. No s'han executat MySQL/InnoDB real, concurrència amb dues connexions, HTTP/sessió/ACL, PRE E2E, cap migració ni els tests ajornats per altres fronts. CI de GitHub no acreditada quan els jobs es mostren amb steps=null.

Documentació específica vigent: [auditoria 20](20-auditoria-main-candidatures-i-gates-2026-10-21.md), [integració i regressions 21](21-evidencia-integracio-proves-offline-2026-10-21.md), [preparació durable provisional 22](22-preparacio-durable-prototip-dev-2026-10-21.md), [recuperació fail-closed i errors/locks 23](23-bloqueig-servidor-i-preflight-esquema-2026-10-21.md), i [DEC pendent (NO APROVADA)](../../../00-control/01-governanca/DEC-UC008-DURABLE-PREPSUBMIT-PENDENT-2026-10-21.md). Els apartats i documents històrics següents es mantenen com a fonts datades, no com a confirmació de l'estat actual.


> **Candidata d'integració de codi — 18/10/2026.** La branca `integration/uc008-uc081-selective-20261018` combina selectivament les PR #1159, #864, #920 i #1023 sobre main, **sense merge a main ni desplegament**. Aquest estat supera parcialment només la fotografia antiga de «PR separades», no la manca de proves conjuntes. [Integració, SHAs, dependències i proves pendents](16-integracio-selectiva-uc008-uc081-2026-10-18.md). [Recuperació de comandes pendents i limitació multisesió](17-recuperacio-pendent-sessio-2026-10-18.md). [Consulta autoritativa per clau exacta](18-recuperacio-autoritativa-clau-exacta-2026-10-18.md). [Enduriment contra col·lacions SQL insensibles](19-idempotencia-claus-exactes-collacio-2026-10-19.md). UC-008 continua oberta / NO-GO.



## Estat contrastat el 14/10/2026

**Implementació parcial integrada; correcció d'errors del panell en aquesta branca; UC oberta. NO-GO d'activació/desplegament.**

Tall de `main`: `78e6878c15b86092f80fc294c69df74a97a77d6c`.

La [revisió del 14/10](14-auditoria-consolidacio-errors-panell-2026-10-14.md) fixa els SHA, el recorregut llegit, la procedència, les proves executades i els límits. No acredita un E2E, un desplegament ni el tancament d'UC-008.

Al tall revisat ja existeixen la intranet canònica de #758, desactivada per defecte, i l'obertura amb journal dels productors consolidada per #663. El bootstrap de sessió `intranet/inc/comprovarSessio.php` també existeix. No s'han de presentar aquests components com a absents basant-se en notes del 9 d'octubre. La seva presència no acredita la cadena de sessió, menú i configuració real.

Aquesta branca adapta només la recuperació d'errors del JS del panell SIF: assignació, evidència, resolució, descart i reobertura. Les 41 regressions Node s'han executat amb DOM/HTTP simulats. Els serveis fiscals, la persistència i els writers de notificacions no es modifiquen.

## Regla i frontera

UC-008 gestiona l'expedient i la seva traça. Tancar una incidència no repara per si sol una factura, un cobrament, un document o una tramesa AEAT. El cas corrector corresponent i la seva evidència són dependències separades.

La intranet ofereix lectura i launch autenticat; les mutacions del panell passen per `sif/public/sif/incidencies/actions.php`, sessió/actor i CSRF. El panell intranet canònic continua subjecte a `SifIncidentPanelRuntimeGate`, desactivat per defecte i restringit a DEV. No s'ha activat cap flag.

## Documents i historial

- [Auditoria i consolidació acotada, 14/10/2026](14-auditoria-consolidacio-errors-panell-2026-10-14.md): estat vigent per als punts revalidats en aquest lot.
- [Evidència local estructurada](14-evidencia-local-2026-10-14.json): fonts exactes, versions i resultats; no és evidència PRE.
- [Traçabilitat anterior](01-tracabilitat.md), [UML anterior](02-uml-actual-final.md) i [proves previstes](03-proves-evidencies.md): es conserven; les afirmacions d'integració s'han de contrastar amb el tall nou.
- [README històric](README-historic-2026-10-09.md): còpia exacta del blob `9f80f915b3278de62318ff56a2b6ae06d603f45d`, amb l'índex i els antecedents dels lots 04–13. **Les afirmacions antigues sobre absència/integració i els resultats d'aquest lot queden SUPERADES PER la revisió del 14/10, només en els punts revalidats.** La resta no es dona per validada de nou.

La font #236 no està integrada íntegrament. Els deltes restants continuen a #733; la projecció alternativa de notificacions continua bloquejada i vinculada a #819. Aquest canvi no tanca cap de les dues incidències.

## Tall complementari de seguretat — 21/10/2026

En la candidata #1176 el camí opt-in durable ara identifica l'acció i rebutja entorns prohibits **abans** d'obrir la connexió, i normalitza qualsevol error inesperat 5xx de connexió, PDO, autoload o servei a una resposta genèrica sense revelar SQL/DSN. La classe PHP IncidentDurableRequestGuard s'ha verificat byte-idèntica al Git blob ce3a5b1643c03ae7f499bbb7cc739342b49bae47 i s'han executat 21 comprovacions locals dirigides amb PHP 8.4.24; hi ha un runner PHP versionat pendent d'executar íntegrament en checkout. El controlador HTTP real **no s'ha provat** en un servidor.

Per al claim previ al lifecycle, la mateixa candidata exigeix SELECT @@SESSION.autocommit = 1; tres regressions FakePDO noves resten publicades però **no acreditades en execució nativa d'aquest HEAD**. El guard estructural de fonts comprovat sobre els blobs publicats suma **45 PASS / 0 FAIL**. El sistema segueix OFF per defecte i restringit a DEV, amb DEC PENDENT, DDL no aplicat, i sense GO de UC-008. [Detall de procedència i abast](24-claim-dispatch-unic-dev-proposta-2026-10-21.md).

## 22/10 — Preparació i consulta PDO que fallen silenciosament

A la #1176 s'ha corregit la possibilitat de publicar prepared=true quan un INSERT retornava execute=false o zero files, i READY després d'un SELECT de reserves que retornava false. Els mètodes de preparació i consulta rebutgen aquests resultats (503) sense desbloquejar el panell. Prepare exigeix també autocommit=1 i absència de transacció externa. Les lectures d'identitat i journal no interpreten fallades de SELECT com registres absents.

**Evidència disponible del nou HEAD:** 49/49 controls de fonts V8 PASS i 152/152 regressions JS amb simulació PASS. Els vuit nous escenaris FakePDO PHP estan publicats però **no executats nativament en aquesta passada**; no es marca PROVAT un requisit sense aquesta execució. El [dossier 24](24-claim-dispatch-unic-dev-proposta-2026-10-21.md) en conserva el detall. La DEC del ledger continua PENDENT, la flag OFF i MySQL/HTTP/PRE no validats. Sense merge ni activació.
