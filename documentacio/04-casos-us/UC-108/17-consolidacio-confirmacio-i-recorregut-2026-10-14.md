# UC-108 — revalidació del recorregut i consolidació de la confirmació

**Data:** 14/10/2026. **Estat UC:** NO-GO. **Lliurament:** correcció de codi i proves en branca; no és una alta executable ni un desplegament. Auditoria nova, no reutilització automàtica dels resultats de setembre/octubre.

## 1. Tall, fonts i límits

- `main`: **`78e6878c15b86092f80fc294c69df74a97a77d6c`**, arbre `b67889ed369c932ac3bc1830112b423cca759050`. Reconsultat abans de publicar; no havia canviat.
- La història de `web/Uc108ConfirmationToken.php` identifica la promoció integrada `507aafd569d9264fb5f06d7812030ee46354600c` (11/10). No és codi exclusiu d'una PR oberta.
- PR #468: integrada, head `118485ac1c33b6d9253df77c2fe68f9cba78249f`, merge `a1a89b7ac03f26d46cd28c8ab739437a5897f81a`. PR #551: integrada, head `86ace545379107c8818e27436d798a96dde6fe06`, merge `29533c3e1e5f12b574ca45563f9f52a3ee1eff3e`. Els PASS històrics dels seus textos no es recompten com a execucions d'aquest lot.
- PR #841: **oberta/draft**, head `44a1080dcbdb0238cd1023fb88e239b68007f40c`. Els seus avisos de CURS/PACK/REGAL no demostren un productor o consumer de tastets. S'ha consultat la llista real de fitxers canviats de #841 i #839; no s'editen els seus transports, callbacks ni manifests PAY.
- S'han consultat [AGENTS](../../../AGENTS.md), [registre](../../../00-control/01-governanca/registre-decisions.md), [protocol](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md), README del repositori/canal/documentació, el dossier UC-108 i la [fitxa històrica amb decisions](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-108.md). Es conserva l'històric.

La verificació local utilitza còpies selectives reconstruïdes dels fitxers llegits amb el connector i contrastades amb el **Git blob SHA**, no un clone complet. No hi ha accés utilitzat a MySQL, hosting, SMTP ni Moodle. No s'infereix què hi ha desplegat a partir de `main`.

## 2. Regles que es preserven

DEC-108-04/07: alta comercial associada al tastet i una sola subscripció de butlletí; un retry no ha de reactivar una baixa. El cas tastet A → baixa → tastet B continua pendent. DEC-108-03a preval sobre les antigues renovacions automàtiques: caducitat implica desbloqueig persona+tastet i nova petició; una incidència d'accés té tractament diferenciat. Secretaria tramita l'accés; la sol·licitud no acredita activació de Moodle.

**DEC-108-01 continua oberta** pel que fa a caducitat/retirada general dels tokens. No s'afegeix TTL, flag de transició, emissió d'enllaços de recuperació ni autorització Moodle. **DEC-108-06 continua oberta**: operació `NON_BILLABLE/FREE_SAMPLE` o fora del SIF. En cap cas aquest lot emet factura, pagament, CHARGE, document fiscal o registre AEAT.

### Correcció de seguretat candidata i impacte de compatibilitat

`UC108-SEC-2026-10-14-01` — **PROPOSTA TÈCNICA IMPLEMENTADA EN BRANCA, pendent de validació abans del merge**. Aplica el requisit de no mostrar una petició aliena per identificador manipulable. El format legacy que autentica només el ciphertext deixa l'IV sense autenticar: amb dades sintètiques, el verificador del tall retorna 1234 i després 9234 canviant únicament l'IV, amb el mateix ciphertext i MAC.

**SUPERADA PER aquesta correcció candidata**, quan s'aprovi i integri: la compatibilitat indiscriminada amb tots dos formats legacy del comentari de `web/Uc108ConfirmationToken.php`, i l'assercció històrica `legacy compatible` del test de `codi-drive` per al MAC només del ciphertext. Es conserva el format legacy ja existent que autentica **IV + ciphertext**. No es restaura cap endpoint retirat.

Els enllaços antics no autenticats íntegrament requereixen recuperació manual amb verificació d'identitat; no s'ha d'extreure'n un ID i reemetre automàticament un token. La retirada d'aquest format insegur no resol per si sola DEC-108-01. El registre transversal és compartit amb #843; **no es crea una edició competidora del registre**. Cal coordinar-hi la referència/aprovació d'aquest canvi de compatibilitat abans d'integrar-lo. No es presenta com a decisió funcional ja aprovada.

## 3. Recorregut real al tall

| Pas | Entrada → consumidor real | Persistència / límit comprovat |
| --- | --- | --- |
| Llistat | `.htaccess`: `/tastets` → `pagina_tastets.php` → `PublicTastetsReadOnlyPage::render(false)` | Només lectura de `reptes` + `amigable`; requereix DEV, host `web-dev.prisma.cat` i `WEB_TASTETS_READ_ONLY_ENABLED=1`. No s'ha activat en aquest lot. |
| Detall | `/tastets/{slug}` → `pagina_tastet.php` → `render(true)` | Mostra títol i retorn al llistat. No botó d'alta, presentació completa ni vídeo. És una substitució parcial de lectura, no el circuit antic complet. |
| Formulari per accés directe | `/inscripcions/tastets/{slug}` → `pagina_inscripcions_tastets.php` → `mostrarInscripcionsTastets.min.js` → `ajax/mostrar_inscripcio_tastets.php` → `InscripcioTastet` | Resolució de ruta amb `buscarPagina`/`Url`; plantilla i JS canònics sí que existeixen. El frontend envia POST amb `email_conf` i `tipus_doc`. Renderització amb dades reals no executada. |
| Enviament | JS → `ajax/enviarInscripcioTastet.php` | **503 `UC108_BACKEND_NOT_RELEASED`**, sense connexió, INSERT, mailing, SMTP ni token nou. Un formulari visible no acredita alta funcional. |
| Helpers d'alta | `Uc108SubmissionBoundary`, read model, coordinator, frontera transaccional i sessió estricta | No són cridats pel stub. `Uc108EnrollmentReadCoordinator::response` retorna sempre `writeAllowed=false`. No es confon el lock/TX de lectura amb un writer acabat. |
| Navegació de confirmació | JS prepara `PrismaPay.url('/tastets/confirmacio/') + slug + '#' + token`; WEB redirigeix GET/HEAD al PAY del mateix entorn | Branca d'èxit del JS no assolible des de l'alta 503 actual. Compatible amb peticions històriques ja persistides, no prova de nova alta. |
| PAY | `sif/config/pay-web-routes.php` permet la pàgina, l'AJAX i el JS UC-108 | Fonts canòniques a `web/`, servides pel mecanisme PAY existent; no es recrea `sif/checkout-legacy/`. La configuració real `PAY_WEB_ROOT` queda per verificar. |
| Consulta de confirmació | Plantilla → JS same-origin → POST `ajax/mostrar_confirmacio_inscripcio_tastet_automatic.php` → token → `PaginaConfirmacioTastet` | `params` proporciona clau activa; lectura d'`inscripcions_reptes` per ID i estats 0/1, i títol a `reptes` sense exigir activitat actual. L'email ja s'escapa en el codi integrat. No s'hi escriu. |
| Comunicació / campus | Pantalla de petició registrada, no acreditació d'email entregat; secretaria/Moodle són fets posteriors | No hi ha productor/consumer de notificacions connectat a l'alta canònica 503. La PR #841 no n'és una implementació implícita. |

```text
main: catàleg/detall READ-ONLY --X--> alta completa
accés directe al formulari -> POST alta -> 503 (cap efecte)
petició històrica -> PAY -> POST consulta -> params -> token -> lectura -> HTML
branca: token insegur -> 400 sense renderitzar; fallada de lectura/configuració -> 503
        UI mostra recuperació; recarregar repeteix consulta, mai el formulari d'alta
```

La consulta antiga amb GET queda refusada amb 405. Un POST amb camps absents o malformats queda refusat abans de consultar BD; la validació criptogràfica necessita la clau llegida de `params`. La consulta vàlida continua sent reutilitzable per recàrrega; no s'inventa ús únic d'un comprovant de lectura. La falta de registre és 400; BD, clau no configurada o error de renderització són 503 en la branca, sense detalls interns. L'AJAX de la plantilla gestiona únicament errors d'aquesta consulta i no reflecteix `responseText`, tokens o URLs.

## 4. Consolidació i procedència per fitxer del lot

| Fitxer / dependència | Classificació i resultat |
| --- | --- |
| `web/Uc108ConfirmationToken.php` | **ADAPTAT**. Ja integrat; contrast amb `codi-drive/web-actual/Uc108ConfirmationToken.php` i el verificador d'`original/web/ajax/mostrar_confirmacio_inscripcio_tastet_automatic.php`. Preserva v2, claus derivades, `ctype_digit` i legacy amb IV autenticat; rebutja ruta v2 absent/buida i fallback insegur. |
| `web/ajax/mostrar_confirmacio_inscripcio_tastet_automatic.php` | **ADAPTAT** sobre el POST canònic, no restauració del GET original. Diferencia credencial incorrecta/registre absent de fallada recuperable i conserva capçaleres privades. |
| `web/pagina_confirmacio_tastets_automatic.php` | **ADAPTAT**. Preserva recursos/entorns i política PAY; afegeix noindex, fallback visible i error handler abans del consumidor async. No cal cap nou asset ni canvi de manifest compartit. |
| `web/PaginaConfirmacioTastet.php` | **JA CONSOLIDAT per la lectura revisada**. Es preserven correu escapant HTML, missatge prudent sobre SMTP i consulta històrica; no s'edita. No s'ha executat contra BD real. |
| `web/js1619773569/mostrarConfirmacioInscripcioTastetAutomatic.min.js` | **JA CONSOLIDAT per transport POST/same-origin**. No s'edita el bundle; la recuperació es connecta a la plantilla consumidora. Resta codi antic de pagament no demostrat com a circuit executable del tastet. |
| `web/tests/uc108_confirmation_token_test.php` | **PENDENT DE PROMOCIÓ → ADAPTAT en aquesta branca**, des del test de vuit assercions de `codi-drive` (`0f3598fbd60a9d6af144946c2b2f6f8ef9e7fbbd`). Revalida la semàntica, no copia l'acceptació insegura ni el canvi ambigu de l'últim caràcter Base64. |
| Tests d'endpoint, recuperació i runner de confirmació | **NOUS**, perquè mancava aquesta prova canònica del consumidor real i els errors. Aïllats de serveis externs. |
| `web/tests/run_uc108_backend_boundary_checks.sh` | **ADAPTAT**: conserva totes les proves anteriors i afegeix el subconjunt de confirmació. No es duplica ni s'edita el workflow de #551. |
| `web/ajax/enviarInscripcioTastet.php` | **SUBSTITUÏT** respecte del handler de `codi-drive`: stub intencionat 503, preservat byte a byte. El referent té `$input`, `$esPost` i ús de connexió incoherents; no es promociona per activar una via trencada. |
| `pagina_tastets.php`, `pagina_tastet.php`, `inc/PublicTastetsReadOnlyPage.php` | **SUBSTITUÏTS PARCIALMENT**, no equivalència funcional amb `Tastets`/`Tastet` antics. Recuperar presentació i accés al formulari requereix un lot específic; no activar el flag per simular completesa. |
| Formulari, `InscripcioTastet`, AJAX de render, helpers de ruta i BD, JS d'inscripció | **PENDENT DE DETERMINAR l'equivalència funcional completa**. Entrades i dependències observades, però sense afirmar comparació byte/funció ni prova completa de totes les dependències transitives. No es promocionen a cegues. |
| Classes de lectura/TX existents | **JA CONSOLIDADES com a helpers**, no com a alta. Es preserven les millores d'índexs i outcomes; no s'inventa un writer competidor. |
| Dossier README + fitxa 17 + resultats 18 | **ADAPTAT / NOU REVALIDAT**. Els documents 00–16 es conserven. La nova traça supera només els diagnòstics d'estat/rutes explícitament contrastats, no revalida tot l'UML antic. |

Blobs del tall especialment rellevants: token `51c2bc51f7d68cc36dabf311388d7035a53caaad`; origen token `588dd6c8ded4247dfde4dc1a32f2feae20877a4f`; original verificador `1dcae17974dae399f747c86aa61ca205bc429bbb`; endpoint canònic `661f91b59bd00ddfc9d4a2bc66bd8501b1543ec8`; plantilla `c2d40a41ec2c4af8cbb88f6b60dee1208d953396`; alta 503 `d463f9b25d51f3de9c6d2b6c706d74f7edd833ac`; handler de contrast `bb3696857375a521a01105c155f3c4a6e1e55d0f`; coordinator `541fcddf7c0d675daad3b67f2676efbdcdd38890`.

## 5. Proves executades i evidència

[Resultats, límits i blobs de codi provats](18-resultats-consolidacio-2026-10-14.json).

| Verificació d'aquest lot | Estat i abast |
| --- | --- |
| Reproducció sobre token del tall, blob verificat | **FAIL de seguretat confirmat**: IV modificat canvia ID; v2 sense ruta accepta una altra ruta. Només dades sintètiques. |
| `php web/tests/uc108_confirmation_token_test.php` | **PASS 204/204**, incloent mutació de cada byte autenticat, v2, clau/ruta incorrectes, format insegur refusat i legacy autenticat preservat. |
| `php web/tests/uc108_confirmation_endpoint_test.php` | **PASS 102/102**, 17 escenaris CLI, endpoint i token reals; BD i render són dobles. Verifica no invocar el render amb ID manipulat, errors recuperables, tancament, recàrrega i alta 503 intacta. No és una prova HTTP/Apache ni MySQL. |
| `node web/tests/uc108_confirmation_recovery_test.cjs` | **PASS 82/82**, JS real extret de la plantilla amb doble DOM/jQuery, DEV/PRE/PROD; ignora errors d'altres endpoints/orígens, cap reintent d'alta i cap reflexió de resposta sensible. |
| `php -l` sobre 3 fonts PHP i 2 tests; `bash -n` sobre 2 runners | **PASS** local. PHP 8.4.24, Node 22.16.0. |
| Runner backend complet anterior / regressions globals / CI de la nova PR | **NO EXECUTAT en aquesta evidència local**. Només el nou subconjunt de confirmació s'ha executat íntegrament. No es converteix l'èxit parcial en CI verda. |
| HTTP real, navegador complet, MySQL, dos clients, SMTP i Moodle | **NO EXECUTAT**. Cap connexió, enviament, migració o activació efectuat. |

Ordre reproduïble del subconjunt: `bash web/tests/run_uc108_confirmation_checks.sh`. El runner backend canònic el crida després de les seves suites existents.

## 6. Pendents separats

### A. Codi, decisions i dependències

1. Alta canònica real: parser/validació → ruta/curs actiu → estat/identitat normalitzada → escriptura i resultat recuperable. L'existència d'una frontera de lectura amb lock no cobreix commit d'alta, replay concurrent, resultat incert ni altres writers.
2. Productor de notificació, persistència d'intenció d'enviament, consumer i reintent sense repetir l'alta/mailing. Reutilitzar transport governat quan correspongui; no atribuir a #841 suport de tastets que no implementa. Falta provar baixes UC-125 i separar avisos operatius/comercials segons les decisions vigents.
3. Recuperació del catàleg/detall complet i coherència del formulari accessible amb backend 503; comparació transitiva restant d'includes/JS/AJAX. No s'ha aprovat suprimir funcionalitat comercial perquè la vista read-only existeixi.
4. Ratificar i registrar la correcció de compatibilitat d'aquest lot abans del merge, coordinant el registre amb #843. Resoldre per separat DEC-108-01, DEC-108-06 i A→baixa→B. El format legacy autenticat que es conserva no incorpora la vinculació de ruta de v2.
5. Secretaria, historial de desbloqueig i activació/venciment efectius: dependències concretes UC-107/125/126/129, no tota la intranet com a bloqueig genèric. La nova auditoria no promociona tots els dossiers ni duplica altres fronts.

### B. Configuració, dades i proves d'entorn posteriors

- Contrastar el DDL versionat i l'esquema efectiu d'UC-108 abans del futur writer: normalització, índexs, nul·labilitat, estats i transaccions. **No s'afirma que els dumps estiguin buits ni que la migració històrica del 13/10 estigui pendent**; verificació d'esquema i sincronització nova són qüestions diferents.
- Configuració autoritzada WEB/PAY del mateix entorn, `PAY_WEB_ROOT`, claus sense exposar-les, permisos de lectura i headers/CSP reals. No activar `WEB_TASTETS_READ_ONLY_ENABLED` en aquest lot.
- Prova HTTP/navegador de recursos, fragments antics/malformats, recàrrega, cookies/caché i gestió de fallades. Aquest lot deixa fallback visible si falla l'arrencada JS, no certifica la sanitització completa de fragments del bundle.
- Després de completar codi d'alta: concurrència MySQL real, timeout/commit ambigu, correu amb transport de captura, recuperació i reconciliació d'accés Moodle. No s'executen ara els probes ajornats.

**Tancament del lot no és tancament de la UC.** Cap merge, FTP, desplegament, migració de BD ni flag activat. Els hashes de producció continuen sense comprovar.
