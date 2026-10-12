# UC-001 · Continuació local: pantalla, sessió i canal

**UC-001 NO TANCADA.** Lot local a `local/uc001-pantalla-autenticacio`, sense commit, push, PR nova, activació ni desplegament. Xat `01a12f16-ceef-7302-b851-fd62e1e4164c`, 12/10/2026. Base inicial `a6a4c993795cb7982d479092e357bd1bc27542f6`; contrast final i fast-forward local a `main@b70bad733553e75cd5426c71c8853b09d164412d`. Els set fitxers sobrevinguts de main (inclòs client AEAT #771 i registre de decisions) no se solapen amb el lot; no s'ha reemplaçat `InvoiceService`.

La [PR #770](https://github.com/orgmeriemprismacat-del/verifactu/pull/770) consta fusionada el 12/10/2026 a les 18:01:08Z, merge `a6a4c9937`. Supera l'estat històric «sense fusió» dels dossiers 20–23; no acredita deploy ni valida aquest nou diferencial. La responsable ha indicat «no vull que penjis directament fitxers»: publicació manual, segons [decisió registrada](../../../00-control/01-governanca/registre-decisions.md). Reserva local presa abans de canviar codi i comprovació dels xats/refs accessibles sense una altra auditoria funcional UC-001 identificada.

## Quatre perspectives

| Perímetre | ORIGINAL | ACTUAL PRODUCCIÓ | DESENVOLUPAT local | FINAL acordat / pendent |
|---|---|---|---|---|
| Sessió | Bootstrap i login històrics; credencial AES/HMAC serialitzada | PENDENT: no sessió ni versió observades en servidor real | Bootstrap selectiu #645 amb `mysqli_stmt::num_rows`, vigència TIMESTAMP, contenidor exacte, HMAC abans de desxifrar i refresc de rols | Revalidació efectiva, separació d'entorns i aprovació expressa dels pins; revisió del xifrat i del login complet pendent |
| Consulta/descàrrega | Fonts de referència, objecte `Intranet` serialitzat | PENDENT | Proxies POST → sessió actualitzada → HMAC → API SIF real, sense deserialitzar `Intranet` | Permís per acció, projecció FULL/MINIMAL i custòdia; navegador/hosting i família de factures #645 pendents |
| Pantalla | JS/CSS i handlers legacy preservats | PENDENT | Set CSS i imatge incorporats per fitxer; pàgina staged continua 503 | Completar 10 dependències, permisos, render, navegació i comprovacions de tot el perímetre |
| Fiscalitat | Tractament legacy no equival al core actual | PENDENT | Causa EXEMPT explícita; cap E1 inventat pel builder manual | DEC-FRAC-06; qualificació per operació i excepcions legals pendents de validació fiscal |

Les proves de sessió són reals sobre fixtures locals i dues instàncies PHP HTTP; no són un login productiu ni un navegador complet. Els pins de fixtures mai són una aprovació operativa.

## Traçabilitat i justificació per fitxer

El [manifest de blobs i evidències](27-manifest-canal-local-2026-10-12.json) identifica separadament cada fitxer, font, base i SHA-256. `original/` i `codi-drive/` no han canviat.

| Fitxer(s) | Justificació selectiva i dependències | Verificació / límit |
|---|---|---|
| `InvoiceReadDatabaseConnection.php`, `ConnexioWeb.php`, `ConnexioIntranet.php` | Adaptadors nous mínims per SELECT preparat; només DEV `web_dev`/`intra_dev` o les dues BDs de fixtures localhost exactes; no importen configuracions llegades | MySQL/mysqli reals i bloqueig de DELETE; no són classes de persistència generals ni substitució integral dels connectors legacy |
| `Text.php` | Blob exacte de referència per als getters de `Usuari`; sense hooks de deserialització | Sintaxi i sessió reals; altres mètodes de render no qualificats |
| `inc/comprovarSessio.php` | Delta #645 reconciliat: propietat `num_rows` correcta, CURRENT_TIMESTAMP, credencial vinculada a la BD i rols refrescats | Revocació, rotació, IV alterat, HMAC erroni, clau expirada/ambigua i sessió malformada rebutjats; format criptogràfic legacy encara pendent de revisió |
| `SifInvoiceReadContext.php` | Allowlist i límit de serialització del context ja existent | 8 tests de context i canal; conserva revalidació a cada petició |
| `LegacyInvoiceReadContext.php` | Dependències explícites, allowlist Usuari/Text/Intranet, límits i buffers netejats en excepcions | 10 fixtures de seguretat; compatibilitat amb objectes legacy complets o IntranetProva PENDENT |
| `Uc001ReadChannelGate.php` | Flags exactes, dos pins expressos i destí SIF autoritzat per entorn; bloqueja PRE/PROD | Pins absents/divergents, secret feble i destí productiu rebutjats; cap pin aprovat operativament |
| `ajax/alumnes/sifFactures.php` | Adaptador de consulta revisat, context modern, POST/same-origin, JSON limitat i identificadors tipats; lookup de participants SELECT | Cerca, detall, inscripció, NO_SIF, deduplicació, rols i errors HTTP; navegació completa, múltiples coincidències/paginació extensa pendents |
| `SifInternalDocumentClient.php`, `ajax/alumnes/sifDocument.php` | Descàrrega privada signada, ID canònic, límits i MIME/filename; sense persistir Intranet | Bytes sintètics, hash corrupte, 403/404/409, attachment i redirecció; no renderer PDF/QR real |
| `SifInternalApiClient.php` | Només impedir redirects en fallback HTTP, com ja feia cURL | Trap HTTP no rep la petició HMAC; branca cURL no executada en aquest runtime |
| `css/general.min.css` | Còpia selectiva; URL fixa de fons productiu substituïda per `/img/sidebar.jpg` | Import de variables i asset local verificats; render visual pendent |
| `css/forms.min.css`, `css/table.css`, `css/alerts.min.css`, `css/modals.min.css`, `css/alumnes-factura.css`, `css/variables.css`, `img/sidebar.jpg` | Cada recurs contrastat i incorporat amb blob exacte de referència | Imatge inspeccionada sense dades personals; font Google externa identificada, disponibilitat visual pendent |
| `Uc001InvoicePageCutoverGate.php` | Inventari ampliat als nous components i imports CSS: 38 prerequisits, 40 amb UC-005; tres pins de sessió/context | Falta qualsevol prerequisit → 503; `safe_to_deploy=false` sempre |
| Tests cutover/assets/pins, nous tests canal i context | Cobrir el diferencial i errors amb fixtures o MySQL/HTTP segons test | Evidències guardades per suite; fixtures no són configuració desplegada |
| Tres fitxers core fiscals i tests SIF | Delta petit #501, sense copiar serveis antics; veure [25](25-fiscalitat-i-traça-produccio-2026-10-12.md) | Classificació explícita i rebuig abans de writes; altres builders/callers continuen pendents |
| `sif/scripts/export-uc001-runtime-trace.php` i test | Descoberta limitada de metadades amb transacció READ ONLY i identificadors resumits | Sense executar sobre servidor real; quatre casos sintètics, sense dades personals ni secrets |

`js/general.js` no es promociona: hi ha redirecció fixa a `intranet.prisma.cat` i dependències de menú/main absents. No s'ha fet cap còpia de carpetes ni cap canvi a WEB/tutor/alumne sense un diferencial revisat.

## Cobertura per acció: actualització de la matriu A01–A19

La [matriu completa anterior](20-represa-cobertura-i-fitxa-2026-10-12.md) continua com a fotografia de partida. Aquesta taula supera exclusivament els estats indicats:

| Accions | Estat vigent i evidència | Manca concreta |
|---|---|---|
| A01 pantalla | 38 dependències; 28 presents / 10 absents; 503 abans d'HTML | Intranet.php, general.js, mostrarMain, missatgesError i sis handlers legacy |
| A02 sessió/menú | Sessió mysqli/HTTP provada, refresc i revocació; context legacy restringit | Login complet, menú i graph legacy; pins operatius |
| A03/A05/A06/A07 | Cercadors, llista/modal/preview legacy encara absents | Adaptació per acció a contractes SIF/legacy autoritzats, sense carregar tots els writers d'Intranet |
| A04 consulta | POST SIF provat per cerca, detall, inscripció i participant FULL/MINIMAL | Família/paginació #645 i navegador complet |
| A08 descàrrega SIF/legacy | SIF: POST autoritzat, bytes/hash, MIME/attachment, refusos i integritat provats | Legacy absent; PDF/QR renderitzat i custòdia/hosting #696 |
| A09–A11 mutacions/rectificació | Tombstones/CSRF/gates anteriors revalidats | Flux UC-005 complet i prova d'edició real, no activat |
| A12 recursos/errors UI | CSS i dependències importades contrastats per fitxer | Navegador, CDN i render visual |
| A13 emissió API / A14 validació | HTTP signat anterior revalidat; classificació fiscal nova rebutjada abans de writes | Elegibilitat, tots els callers i entorn candidat |
| A15/A16 graf/cobertura | MySQL/replay/concurrència/curs i serveis manual/prepagament revalidats | Cobertura universal i variants comercials d'altres UC |
| A17/A18 PDF/verificador | Recuperació i verificador revalidats; extractor readonly afegit | Render durable, AEAT remot, manifest de release i traça real |
| A19 altres canals | Cap promoció en aquest lot | WEB/tutor/alumne i altres UC requereixen la seva auditoria |

## Proves i estats separats

[Evidències locals](evidencies/2026-10-12-canal-local/) amb data UTC, entorn i integritat al manifest. Base de tests inicial `a6a4c9937`, base final `b70bad733`; codi UC-001 idèntic entre aquestes bases. Diferencial no comès identificat per hashes, no atribuït a un commit publicat.

- SIF unit/contracte: **61/61 PASS**; inclou explícitament el builder manual.
- SIF MySQL/HTTP: **60/60 PASS**; afegides regressions manual/curs/prepagament i quatre casos de l'extractor. Una expectativa antiga de `InvoiceBeforePaymentServiceTest` s'ajusta al guard de main que detecta la factura existent abans de l'INSERT de cobertura; el codi de negoci no es modifica.
- Canal real local: **48/48 PASS**, MySQL 8.4.10, PHP 8.4.26, sessió+proxies+HMAC+API privada. Les bytes PDF són una fixture, no una factura fiscal renderitzada.
- Intranet: **349 assertions PASS**, 26 lints del runner i **9 camins CLI PASS**; context UC-007 **8/8**, revocació **12/12** i context legacy **10/10**. Sintaxi de tots els PHP canviats revisada separadament.

| Element | DOCUMENTAT | IMPLEMENTAT | PROVAT | VERIFICAT | DESPLEGAT | PENDENT |
|---|---|---|---|---|---|---|
| Sessió/canal | Dossier i blobs locals | Worktree local | MySQL/HTTP sintètic | Contractes seleccionats locals | No | Pins, login/hosting/navegador |
| Pantalla/assets | Inventari i 19 accions | Parcial local | Gate/CLI | Dependències estàtiques contrastades | No | 10 dependències + render |
| Classificació fiscal | Fonts oficials i deltes | 3 fitxers core locals | Validador + absència de writes | Invariant tècnica local | No | Qualificació fiscal/callers |
| ACTUAL PRODUCCIÓ | Fonts buscades i procediment | Extractor local | Fixtures únicament | Cap circuit de PROD verificat | No acreditat | Evidència datada del runtime real |

La sessió completa, els permisos de tots els endpoints legacy, els entorns candidats i la traça de producció impedeixen el tancament. La reserva s'allibera com a **PARCIAL_LOCAL_CANAL_NO_TANCADA**; abans de reprendre, tornar a comprovar concurrència i main.
