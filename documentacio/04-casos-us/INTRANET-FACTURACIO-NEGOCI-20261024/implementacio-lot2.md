# Lot 2 — entrada des de Consulta de factures i cerca per número

**Branca:** `feat/intranet-invoice-treatment-review-20261024`; base del lot `94a839b54ccb803218f9fffd575b734978c5121f`. Continuació expressament demanada per la responsable en aquesta conversa («continua amb la implementacio»). Mateixos límits de l'auditoria: cap segon classificador, mutador fiscal, canvi de permisos, SQL de migració, flag o desplegament.

## Canvi visible

La capçalera de **Consulta de factures** ofereix l'enllaç «Revisar tractament d’una factura». La pantalla de revisió permet buscar pel **número complet** que veu l'operador, mantenint l'opció UUID. No cal obtenir/copiar un UUID per començar la revisió. Les dades de cerca van per POST i els fets de l'esborrany continuen exclusivament al navegador.

El número es tracta com a text: es conserven zeros i separadors; no es converteix en enter ni es reconstrueix la sèrie. Es normalitzen espais ASCII als extrems i majúscules ASCII com fa el contracte SIF existent, amb màxim 40 caràcters Unicode. Es rebutgen controls, tipus no string i text malformat. El client aplica la mateixa normalització (sense convertir `é`/`ß` o eliminar NBSP com faria una normalització Unicode diferent).

Canviar entre número i UUID invalida immediatament peticions i resultats anteriors, i neteja el camp. Si hi ha fets escrits es demana confirmació de descart; si es rebutja, es restaura el criteri anterior i es conserven factura i esborrany. No es transporten els fets dins una nova cerca.

## Resolució autoritativa del número

El contracte verificat de `InvoiceReadRepository::search` és `f.NUM_VISIBLE = ?`, no `LIKE`. `InvoiceQueryService::search` filtra per visibilitat i retorna `results`, `count`, `has_more`. Es reutilitzen aquests serveis, sense SQL ni cerca legacy nous:

1. El proxy accepta **exactament una** clau: `uuid_factura` o `num_visible`. No es poden combinar ni afegir criteris, rols, accions, correccions o fets.
2. `InvoiceTreatmentReviewRuntime::search` fixa `['num_visible' => numero]` i límit **2** al client signat existent. El navegador no pot ampliar el límit, la ruta o l'abast.
3. Es comproven estat HTTP/`ok`, llista de resultats, recompte enter coherent i `has_more` booleà. Resposta malformada → 502; zero coincidències → 404; múltiples coincidències o resultat truncat → 409. No es tria el primer candidat ni es fa fallback a `factures` legacy.
4. El candidat únic ha de portar UUID vàlid i número literalment igual al normalitzat. Es torna a cridar `viewInvoice` amb l'actor/rols verificats, que repeteix la política SIF d'accés a aquella factura.
5. El detall ha de coincidir **tant en UUID com en número**. Canvi de número entre search/view → 409; canvi d'UUID → 502; accés revocat → estat d'error autoritzat de SIF. No es retorna cap detall ni metadada parcial de cerca en aquests casos.

El DTO de detall manté redaccions i allowlist del lot 1. Cerca única no significa aprovació fiscal; historial no significa proposta vigent. Els botons fiscals continuen inactius, el backend no accepta aprovacions i no es deriva cap saldo retornable de l'import facturat.

## Fitxers i coordinació

| Fitxer | Adaptació |
| --- | --- |
| `InvoiceTreatmentReview.php` | Segona entrada de cerca, validació d'unicitat i comprovació search→view; via UUID compatible. |
| `InvoiceTreatmentReviewRuntime.php` i `ajax/alumnes/sifTractamentFactura.php` | Callback fix de cerca autoritzada, a més del callback de consulta. |
| `Uc001InvoicePageView.php` | Un únic enllaç de navegació; sense canviar selectors o dispatch existent. |
| `factura-tractament.php`, JS i CSS propis | Selector de criteri, validació coherent, protecció d'esborrany/respostes antigues i versió de recurs `v=2` per evitar JS antic en cache. |
| Tests PHP/Chromium/HTTP del lot 1 | Ampliats amb cerca, errors/ambigüitat, canvi de permisos i navegació real. |

**Solapaments revisats abans d'editar:** refs #1296 `77adaea33b8486e056159073189d4f3dee6d2c5c`, #1313 `7039d528ede10dc7e7fee99a364fef8d7d8ed7d2`, #880 `ce3f64160f71cb7ff30f89475e36744d76fcb600` i branca de consulta Intranet inspeccionada. No modifiquen aquests camins, inclòs `Uc001InvoicePageView.php`. L'inventari global d'OPEN continua sense poder-se verificar per la denegació API ja documentada. `main` remot roman `175bb506144a2b13223f310a83e5a79e8eb4536f` en la comprovació inicial del lot.

No es modifiquen `SifInternalApiClient`, SIF, els JS fixats per SHA, pins/gates de seguretat, monòlit, `original/`, `codi-drive/` ni els endpoints retirats. El nou enllaç no activa el canal: pàgina i proxy mantenen els gates i pins de lectura existents. Promocionar plegats vista, pàgina i recursos del lot després de revisió; aquest document no autoritza deploy.

## Proves executades

Mateixes ordres del [lot 1](implementacio-lot1.md), amb [evidència nova](implementacio-lot2-proves.log):

| Comprovació | Resultat | Límit |
| --- | --- | --- |
| PHP backend | **90 PASS / 0 FAIL** | 40 casos previs + 50 de número: tipus, Unicode, zeros, criteris injectats, comptatges, truncament, mismatches i rerelectura/ACL. Callbacks de fixture, sense BD. |
| Chromium real | **25 grups PASS / 0 FAIL** | 16 previs + cerca exacta, resposta per un altre número, errors 409, canvi de criteri amb esborrany i resposta antiga. Transport simulat. |
| HTTP real | **34 PASS / 0 FAIL** | Endpoint/gate reals, criteri/límit verificats, ni view en cerca invàlida/ambigua ni dades de resposta discordant. Identitat/SIF simulats. |
| Composició Chromium→PHP | **PASS** | Render real de `Uc001InvoicePageView`, clic al nou enllaç, número per defecte, cerca i canvi a UUID a través del JS/proxy reals. Sessió i SIF de fixture. |
| Lint PHP | **6/6 PASS** | Fitxers PHP afectats, inclòs `Uc001InvoicePageView`. |

**NO EXECUTAT / AJORNAT:** BD i identitat real de PrisMa, HMAC real contra PAY, revocació real entre dos servidors, integració de proposta/aprovació UC-074, execució UC-005, Moodle/SMTP/Redsys/AEAT/hosting. Les proves de fixtures no s'extrapolen a aquests entorns. Cap test MySQL o migració s'ha executat en aquest lot.

**DOCUMENTAT/IMPLEMENTAT EN BRANCA/PROVAT LOCALMENT:** sí, amb els límits anteriors. **ACTIVAT/DESPLEGAT:** no. **Circuit fiscal complet:** continua pendent del contracte UC-074 i de permisos/proves reals. La branca s'actualitza per Git; la creació de PR draft continua pendent de l'accés API documentat al lot 1, sense donar per creada cap PR.
