# UC-116 — Custòdia i revisió de justificants sensibles de descompte

**26/10/2026 · [Integració revisada i autoritzada explícitament](../UC-020b/66-integracio-main-autoritzada-2026-10-26.md)**, PR #1317. Main entrant `46da43261…`, codi combinat provat `e4bc667a6…`; 46 documentals, 16 integració, 12 UC116, 7 addicionals, 27 Node, 5 UC013/074, auditoria43/entrypoints66 i 187 lints PASS. La nova instrucció explícita «revisa si es pot integrar la pr amb el main i si es pot integra-la» supera el bloqueig anterior per manca de confirmació. L’execució efectiva i el SHA de fusió es verifiquen a la PR; les notes datades de branca inferiors són històriques. Proves d’entorn, DDL, flags i desplegament continuen separats.

**26/10/2026 · estat vigent de consolidació, [dossier 65](../UC-020b/65-provider-canonical-lliurament-i-barrera-cobrament-2026-10-26.md):** provider canònic de sis hooks i lliurament UC020b pel worker existent completats al codi `9c128ec3cab8a7b4bb7e5b8487b8b73f0b58c4f2`, sobre `main@33f16191…`, PR #1317. Barrera central a banc/factura/pagament/fons; línia pública neutra del descompte. **46/46 runners documentals (provider 117), 16/16 integració (preview66), 12/12 UC116 (359), 7/7 regressions addicionals, 27/27 Node i 110/110 lints PASS.** Manifest PAY 1121 paths presents; totes les entrades de main preservades. Dels 49 paths protegits, 36 idèntics i 13 adaptats amb traça. **Desenvolupament complet en branca dins l’abast aprovat; integració a main, dades antigues i verificació d’entorn separades i pendents.** Cap DDL, flag operativa, grant real, SMTP, purga real, FTP o desplegament. Les afirmacions datades inferiors que deixaven provider/lliurament sense codi queden SUPERADES PARCIALMENT PER aquest dossier; les altres notes conserven exclusivament el seu SHA.

**26/10/2026 · SUPERADA PER [decisió -03](../../../00-control/01-governanca/DEC-UC020B-VALIDACIO-SENSE-REACCEPTACIO-2026-10-26-03.md)** l’exigència d’acceptar una nova oferta després de denegació i la retenció indefinida per holds/final de mes. Correcció a #1317, encara fora de main: projecció administrativa AP/ordinària sense reacceptació; checkout amb la tarifa de la revisió, permisos concedits/revocats per la responsable, eliminació obligatòria als tres mesos i últim dia del tercer mes quan no hi ha dia homòleg. [Dossier de codi, proves i pendents reals](../UC-020b/64-validacio-sense-reacceptacio-idpag-retencio-2026-10-26.md): 12 runners UC116 / 355 comprovacions PASS, inclosa recuperació de preu després d’eliminació verificada. Cap purga d’entorn, grant, flag, DDL o desplegament.

> **REVALIDACIÓ DE VIGÈNCIA · 20/10/2026:** [dossier 23, main i gates Intranet](23-revalidacio-documental-main-gates-2026-10-20.md). La consulta limitada #1122 i la promoció documental #1132 estan fusionades; el modal general #1130 i el guard antic de save/save-send #1167 continuen **només en PR draft**. No E2E ni desplegament acreditats. Els dossiers antics retenen la seva baseline.

> **ÍNDEX FUNCIONAL I UML RECONCILIAT · 17/10/2026:** [fitxa funcional v3.0](../../06-fitxes-funcionals/uc-116.md) · [UML integrat actual](../../07-uml-integrat/uc-116-custodiar-evidencies-descompte.md) · [activitats P01–P04 ACTUAL main/FINAL](../../07-uml-integrat/uc-116-activitats-pagines-justificants-actual-final.md) · [registre de promoció de fonts pendents](22-promocio-documental-fitxa-uml-2026-10-17.md). Aquest índex és vigent per sobre de les notes d'implementació en branca que apareixen més avall. El codi #1117/#1118/#1119 és a main; **cap E2E/PROD ni desplegament certificats**.

> **ACTUALITZACIÓ CANÒNICA 17/10/2026 (SUPERADA PARCIALMENT L'ESTAT D'OBERTURA DEL 16/10).** La PR [#1117](https://github.com/orgmeriemprismacat-del/verifactu/pull/1117) **SÍ que s'ha fusionat** a `main@5e201bf307a53944bf8139250bd1d4f06792aa26`. El nucli de pujada privada WEB→SIF, grants, revisió manual de Secretaria, projecció comercial, barreres de cobrament i consulta directa/històrica de descomptes és **CODI INTEGRAT**, però **NO VERIFICAT NI DESPLEGAT**. La PR [#1118](https://github.com/orgmeriemprismacat-del/verifactu/pull/1118) ja és **FUSIONADA A MAIN** (merge `5995d68476e151098c13d90f8e215aa3d5812d1d`): incorpora la comprovació MIME pre-alta sense alterar la revalidació de bytes al backend. El modal/cercador/editor complet de Consulta alumne continua incomplet al canal Intranet per assets i endpoint absents, sense perjudici de la consulta directa UC116 existent. No hi ha autorització de DDL, FTP, flags, grants reals, SMTP, purga física ni GO PROD.
>
> **Estat actual:** **NUCLI A MAIN / CONSULTA GENERAL PARCIAL / VALIDACIÓ GLOBAL PENDENT**. [Dossier 17, consulta i històrics](17-consulta-intranet-i-historic-descomptes-2026-10-17.md) · [Dossier 18, merge selectiu (aquest registre descrivia una branca abans de fusionar-la)](18-integracio-selectiva-main-2026-10-17.md) · [Dossier 20, reauditoria postmerge i regressions ajornades](20-revisio-postmerge-dependencies-2026-10-17.md). Les decisions de consulta històrica **ja són a main**, i cap `UC116_DOC` es reconstrueix a partir dels descomptes antics.

---

**HISTÒRIC CONSERVAT A CONTINUACIÓ (fotografia del 16/10/2026):** les afirmacions que «no hi ha codi integrat a main», «la pàgina canònica de validació és absent» o que la matriu de consulta Gestió/Facturació està sense decidir han estat **SUPERADES PER** el merge #1117 i la decisió del 17/10/2026. Les comparacions de blobs i evidències antigues segueixen sent vàlides només per al seu SHA de partida, no per al `main` actual.


**Reauditoria i consolidació EXECUTABLE PARCIAL (16/10/2026).** Tall immutable: `main@c4ffb482c3baba643a6feefdf2d1e86829249e4e` (arbre `99c28bd2f479822cf7900de99cdf446b4e2bfa4b`). Aquest dossier descriu un **candidat en branca**, no pas codi integrat a main, configuració de hosting o versió desplegada. **UC-116 NO ACABADA · NO-GO funcional/activació**.

- **Històric preservat**: [fitxa 2.2](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-116.md), [UML històric](../../../documentacio-pendent-validacio/07-uml-integrat/uc-116-custodiar-evidencies-descompte.md) i activitats per pàgina. Els diagrames antics no passen automàticament a «vigents».
- **Auditoria paral·lela precedent**: [PR #941](https://github.com/orgmeriemprismacat-del/verifactu/pull/941), només `2026-10-16-revalidacio-main-custodia.md`, basada en `main@e786a4ce`, **oberta i no integrada**. Aquesta branca **no modifica** aquell fitxer, ni la PR, ni `original/` ni `codi-drive/`.
- **Governança**: `AGENTS.md@c30d3d58`, [registre](../../../00-control/01-governanca/registre-decisions.md) i [protocol](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md) contrastats. La fitxa històrica diu DEC116-01…05 acordades el setembre, però en el registre canònic de main **no s'han localitzat entrades amb `UC-116`/`DEC116`**. Cal recuperar/verificar la font d'aprovació i versionar la seva traça al registre abans del canvi funcional integral. No es crea una decisió nova per deducció.

## Límit funcional i dependències

**P01 — informació WEB**: `web/pagina_descomptes.php` / `web/PaginaDescomptes.php` (consultar nomenclatura real), `ajax/mostrar_pagina_descomptes.php`; informació, no verificació de dret.

**P02 — inscripció curs normal**: `web/pagina_inscripcions.php`, `web/ajax/mostrar_inscripcio.php`, `web/InscripcioCurs.php`, `web/js1619773569/mostrarInscripcions.min.js`, `web/ajax/calcularPreu.php`, `web/ajax/enviarInscripcio.php`. Històricament TIPUS_DESC 5/6/7/8 exigien `#carnet`, l'alta anava abans de l'upload i el JS acceptava el callback HTTP fins i tot si l'upload retornava `0`. TIPUS 0/1/2/3 no exigeixen el fitxer per aquesta ruta; 4/USOC és validació externa i altra dependència. El justificant de titulació recent (`enviarImatgeSocRecentTitulat.php`) és **UC-111**, no barrejar-lo amb UC-116.

**P03 — revisió INTRANET**: `intranet/ajax/mostrarMain.php`, `intranet/js/alumnes-validar-descomptes.js`, `intranet/ajax/alumnes/sendMsgValidatCurosDescomptes.php`; la pàgina específica `intranet/alumnes-validar-descomptes.php` no s'ha trobat en el canal canònic, sí a `codi-drive/intranet-actual/`. El handler de decisió existent retorna **503/UNAVAILABLE abans d'includes, sessió, SQL o SMTP**. El codi inassolible posterior no és funcionalitat operativa. Diferenciar poder veure cua, poder llegir bytes i poder decidir. La distribució de permisos Secretaria/Gestió/Facturació roman pendent de contracte verificat. No restituir mutadors GET legacy.

**Persistència SIF**: `sif/database/migrations/2026_09_16_000004_add_commercial_operation_and_fiscal_fields.sql` defineix `discount_validation`; `...000005_add_operation_lifecycle_tables.sql` defineix `discount_evidence` (storage ref, SHA-256, MIME, mida, `DELETE_AFTER`, `DELETED_AT`, prova de supressió). La presència de DDL **no** demostra migració aplicada, servei consumidor, aïllament privat, ni baixes efectives. `sif/src/Aeat/EvidenceStore.php` és per evidències AEAT, **no** és storage autoritzat per a dades sensibles de descomptes.

## Procedència i classificació contrastada

Els SHA següents són **blob Git** de `main@c4ffb482` i de les còpies històriques a aquest mateix tall, no versions productives comprovades.

| Fitxer / família | main (blob) | codi-drive / original | Classificació i acció |
|---|---|---|---|
| `web/ajax/enviarImatgeCarnetInscripcio.php` | `b1c2be26` | codi-drive **idèntic** `b1c2be26`; original `48c6962d` (diferència d'adreça de correu) | **Adaptat en aquesta branca**: retorn 503 sense tocar bytes/BD/SMTP; cap còpia legacy a promocionar |
| `web/js1619773569/mostrarInscripcions.min.js` | `62beec20` | codi-drive `b425a4bf`; original `73368bf3` | **Adaptat selectivament**: conserva l'evolució de preus/inscripció de main, però no crea alta per justificants 5–8 ni envia fitxer inexistent |
| `web/ajax/enviarInscripcio.php` | `e07c92e3` | codi-drive `8bbb14c7`; original `2c730d91` | **Parcialment consolidat a main; NO EDITAT** per solapaments #900/#890. Requereix gate servidor abans d'INSERT independent de JS |
| `intranet/ajax/alumnes/sendMsgValidatCurosDescomptes.php` | `453bae55` | codi-drive `a8ff0df3`; original `69258e60` | **Substituït/bloquejat** a main; el codi sota 503 no és accessible |
| `intranet/js/alumnes-validar-descomptes.js` | `42e4823e` | codi-drive `dce06c04` | **Pendent de determinar/integrar**, fronts #906/#915: no modificar en paral·lel |
| `intranet/alumnes-validar-descomptes.php` | absent al canal canònic consultat | codi-drive `7921d955` | **Pendent de promoció revisada** amb dependències, permisos i servei segur; NO copiar en bloc |
| `discount_validation` / `discount_evidence` | DDL en main: `00519e69` / `4a7c29a2` | no és substitut del servei | **Ja definits** al model; consumidors i instal·lació física pendents |
| `sif/src/Aeat/EvidenceStore.php` | `7bf6e3f7` | domini AEAT | **Ja consolidat per una altra finalitat**; no reutilitzar sense contracte diferent |

**Diferència d'origen ≠ error.** Les adaptacions de `enviarInscripcio.php`, del JS i del wrapper intranet preserven controls posteriors. No copiar versions antigues ni secrets. La comparació completa de tot `Intranet.php` i la cadena d'includes de lectura P03 encara requereix una passada específica; no afirmar E2E.

## Correcció executable d'aquest lot (fail-closed sense canviar política de preus)

1. `web/ajax/enviarImatgeCarnetInscripcio.php`: substitució mínima per un **503 JSON estable**, amb `no-store` i sense llegir POST, nom de fitxer, auth de DB, bytes, SMTP ni construir URL pública. Retira aquesta via vulnerable del codi candidat; **no crea el nou servei**.
2. `web/js1619773569/mostrarInscripcions.min.js`: per tipus de descompte 5–8 o controls socials seleccionats mostra indisponibilitat **abans de l'alta**, sense generar una inscripció fictíciament «amb prova». Per les variants que no requereixen justificants, **no invoca** l'upload antic amb un `file=undefined`; conserva la branca diferenciada de titulació recent sense declarar-la validada.
3. `web/ajax/carnets/.htaccess`: regla de denegació de lectura HTTP directa per a Apache 2.4 i compatibilitat anterior, **subjecta a AllowOverride/configuració real**. No resol el contingut antic ja distribuït, backups, publicació de codi-drive ni l'històric Git.

**Recuperació**: peticions directes a l'upload → 503 sense efectes; intent de compra amb tipus 5–8 a la UI → avís abans d'alta, derivació manual a Secretaria; descomptes sense evidència → no fan upload buit. No reintentar automàticament cap càrrega sensible per HTTP fins tenir registre vinculant `ID_INSC/UUID_VALIDATION`, custòdia privada i autorització al servidor. La decisió INTRANET roman 503. No afirmar que un POST forjat a `enviarInscripcio.php` queda bloquejat per aquest canvi: aquest gate s'ha de coordinar amb el front propietari.

## Tractament pendent per tancar la UC

- Confirmar i registrar canònicament les decisions històriques: Secretaria revisa **manualment**; descompte pendent **sense cobrament**; denegació **conserva inscripció**; oferta de tarifa Alumne PrisMa o ordinària segons elegibilitat revalidada; tres mesos de retenció **a partir de resolució manual**, no de pujada. Registrar `SUPERADA PER` si una política antiga queda substituïda.
- Definir contracte d'identitat/permís de pujada, descàrrega, decisió i supressió; categories i document mínim necessari; aprovar matriu efectiva de rols; l'ID rebut al navegador no autoritza una lectura.
- Implementar al SIF servei WEB→PAY autenticat, `UUID_VALIDATION`, persistència de bytes privats fora del DocumentRoot, hash de contingut real, metadades i versió, reintent idempotent sense creuar identitats, lectura efímera autenticada, revisió manual, outbox de missatgeria sense adjunts sensibles, i worker de supressió amb prova física.
- Revalidar frontera fiscal: validació de dret ≠ pagament ni factura; cap canvi directe de factura emesa, ni recàlcul des del client. Conciliar errors de xarxa/DB, documents orfes, bytes absents/hash diferent, decisions divergents i pagament preexistent.
- La fitxa històrica advertia de possibles **documents personals** al directori `codi-drive/web-actual/ajax/carnets/`: s'ha confirmat l'existència de fitxers, **sense obrir-los ni reproduir-ne noms/continguts**. Requereix revisió restringida d'accessos i distribucions, fora d'aquest canvi. Mai fer reescriptura destructiva de Git o esborrat sense ordre específica.

## Solapaments i blocs amb propietari

- [#941](https://github.com/orgmeriemprismacat-del/verifactu/pull/941): documentació preexistent, no duplicar ni donar-la per fusionada.
- [#900](https://github.com/orgmeriemprismacat-del/verifactu/pull/900) i [#890](https://github.com/orgmeriemprismacat-del/verifactu/pull/890): `web/ajax/enviarInscripcio.php`, no crear una correcció competidora. **Defecte restant:** un POST directe pot proposar tipus documental sense prova vinculada. **Prova pendent a la PR propietària:** assert que TIPUS 5–8 sense validació custodiada reben 409/422 **abans** d'INSERT, IDPAG, correu, intenció de cobrament o efecte fiscal.
- [#906](https://github.com/orgmeriemprismacat-del/verifactu/pull/906) i [#915](https://github.com/orgmeriemprismacat-del/verifactu/pull/915): JS intranet de revisió, **no editar** en aquesta branca; la lectura de bytes i la decisió segueixen sense GO.

## Proves i evidències (no confondre nivells)

| Control | Estat del lot i límits |
|---|---|
| Relectura estàtica main/codi-drive/original dels fitxers indicats | **PASS** per paths i SHA enumerats, no per tot el repositori |
| PHP lint del nou handler i la prova | **PASS** en còpia exacta del codi preparada localment, PHP 8.4.24 |
| `php web/tests/uc116_legacy_upload_closed_test.php` | **16/16 PASS** en còpia local PHP 8.4.24; comprovats els SHA Git dels 3 arxius de prova contra HEAD publicat: handler `4adbff4445cc6aef66feeb59d02d67e2916835a1`, regla `161c09049ba4f478fe51151130ecf432ec780015`, test `a78c4adc2fbcb906aeaa7174d7f0c553a0447b33`. GET i POST 503, no reflex de PII, sense escriptura ni SMTP; **no és una prova HTTP** |
| Comprovacions de reemplaçament JS | **PASS de revisió estàtica del text modificat** (guard i absència de crida antiga); **Node/browser NO EXECUTAT** |
| Apache/HTTP GET de fitxers antics, permisos i `AllowOverride` | **NO EXECUTAT**; no afirmar protecció en hosting |
| MYSQL, session/roles, WEB–PAY–INTRANET, reintents, SMTP, retenció | **NO EXECUTAT**; cap BD ni entorn real manipulat |
| E2E de descompte acceptat, denegat i pagament bloquejat | **NO EXECUTAT**, UC-116 encara no funcional |

**Configuració i dades posteriors, NO executades:** verificar en DEV/PRE que `ajax/carnets/*` retorna 403, que la ruta d'upload respon 503, que les inscripcions sense prova continuen funcionant, que no s'insereixen noves sol·licituds 5–8 per rutes alternatives, i inventariar privadament fitxers que podrien continuar accessibles en còpies/desplegaments. Migracions, flags, FTP i deploy requereixen autorització separada.

### Reconciliació posterior del main (sense rebase ni merge)

Després dels 5 commits d'aquest lot, `main` avançà a `ec5b776ce2a7c9146a2577744c2adc0c705aa092` (5 commits nous vs el tall de partida). La comparació GitHub `c4ffb482...ec5b776c` no inclou **cap dels cinc fitxers modificats per aquesta candidata**. Els canvis intermedis afecten fonamentalment SIF/UC-014/UC-058/UC-063 i treballs transversals, fora de l'abast UC-116. **No s'ha fet rebase, fusió, execució dels checks CI ni una reauditoria E2E de les noves dependències**; repetir comparació i estat de PR abans de qualsevol integració.

### CI de la candidata (post-publicació)

En obrir la [PR #950](https://github.com/orgmeriemprismacat-del/verifactu/pull/950) amb HEAD inicial `f6fea4b059c3b9c2cfe939cb7b7bf3abb2d19fa0`, GitHub Actions ha comunicat **FAIL** en 5 workflows (`Staged web and intranet route checks`, `Developed channels checks`, `PAY domain boundary`, `UC-014 SIF course checks`, `UC-111 integration verification`). La lectura dels cinc jobs retorna conclusió `failure` però **sense passos accessibles**; el log de dos jobs consultats respon `BlobNotFound`/404. **No hi ha evidència per atribuir aquestes fallades al codi UC-116 ni per considerar els checks PASS.** Una execució posterior haurà de distingir indisponibilitat d'execució i regressions reproduïbles; no s'ha forçat re-run ni modificat cap workflow. La prova PHP 16/16 i els dos lints continuen com a evidència CLI local separada.

**Tall operatiu:** quan es desplegui amb autorització en el futur, el JS i el bloqueig HTTP s'han d'actualitzar de forma coordinada i verificar control de caché: un JS vell pot intentar una pujada bloquejada amb 503 després d'una alta ordinària, sense redirecció. El servei documental segur i el gate server-side són prerequisits per donar GO als descomptes 5–8.

---

## Addenda 17/10/2026 · Reconciliació UC-107 V2 i adaptador privat (sense merge)

**Main actual revisat:** `eedccad53b4b5a67bbdd7dc786590c71ec746fcd`; JS de procedència `web/js1619773569/mostrarInscripcions.min.js` blob `feb655868026c16d1d29bd3666fc05ff3e924fd9`. **JS reconciliat en aquesta PR:** blob `6895b1af6e0e65a076fa3ba72aa553de1d42a31d`. **Sense merge, DDL, flags, FTP ni desplegament.**

**SUPERADA PARCIALMENT PER aquesta addenda** l'afirmació antiga que tots els descomptes documentals 5–8 s'han de tallar incondicionalment abans de l'alta a la UI. Ara la branca proposa continuar **només si** el mòdul privat WEB de #1049/#1075 està disponible, el fitxer té mida admissible i la comprovació UC-107 V2 es pot preparar. Quan falta el mòdul o el fitxer, s'atura **abans** de `ajax/enviarInscripcio.php`. Això no aprova el dret ni habilita el cobrament.

### Contracte revisat

1. `uc107-request.js` de **main** prepara la capacitat de petició de l'alta; `uc107Payload.requestToken` s'ha de conservar en memòria de la mateixa pestanya. La branca antiga de #950, per si sola, **no inclou** aquest fitxer canònic: no és executable independentment de main; cal compondre-la selectivament abans de prova runtime.
2. El POST d'inscripció continua a `ajax/enviarInscripcio.php`; resposta vàlida `uc107v2.*` → URL privada `/confirmacio/#<bearer>`. **No es torna** al GET històric ni es reintrodueix cap URL amb ID en path.
3. Si `TIPUS_DESC` seleccionat és 5, 6, 7 o 8, importa el mòdul `uc116-upload.js` de #1049/#1075 **abans** de crear l'alta i, després de resposta V2 `COMMITTED`, invoca `submitDocumentaryEvidence(receiptToken, requestToken, fitxer)`. El servei SIF és autoritat de vinculació, custòdia i ACK: un `success` jQuery buit no és prova.
4. Si l'upload privat falla després de la matrícula `COMMITTED`, **no redirigeix** ni declara prova rebuda; conserva la pestanya i recomana reintentar sense canviar dades o consultar Secretaria. La reiteració del mateix `requestToken` només és segura sota el replay/journal UC107 ja integrat; cap nova matrícula intencionada.
5. Sense document UC116, **no s'envia** un upload buit a `enviarImatgeCarnetInscripcio.php`. El resguard de titulació recent UC111 segueix una ruta diferenciada, sense elevar-ne les garanties per analogia. El legacy upload PHP continua responent 503 amb denegació HTTP de `carnets/`.

### Proves i límits

- Revisió de blobs publicats i **20 comprovacions estàtiques de contracte executades en un aïllament JavaScript**, inclosa compilació sintàctica del JS i del test, recuperació de V2, import privat anterior a l'alta, `requestToken`, bloqueig d'upload públic, controls de 503 i `.htaccess`: **20 PASS / 0 FAIL**. Fitxer versionat `web/tests/uc116_legacy_upload_v2_wiring.test.cjs`, que cal executar amb Node en un checkout complet abans de donar PASS a l'execució pròpia del runner.
- **NO EXECUTAT:** runner Node complet contra checkout, prova de navegador, MIME real, HTTP/HMAC, MySQL, concurrència, SMTP, Redsys, SQL/DDL, retenció i E2E. Tests d'entorn ajornats. L'existència dels mòduls #1049/#1075 encara no és `main`.
- **NO-GO:** #950 continua apilada sobre main històric; requereix reconciliació global sense perdre UC107/UC020 i promoció del backend privat (inclòs manifest PAY #1060). #1035 i #1049 tenen productors alternatius i no es poden activar simultàniament. Els tres acords encara pendents: evidència mínima 5–8, matriu de permisos Gestió/Facturació i retenció final de mes.

**No interpretar aquesta addenda com a documentació integrada a main ni com a garantia de release desplegable.**
