> **Continuació vigent: [lot de recuperació i estat d'implementació 05](05-recuperacio-formularis-i-estat-implementacio-2026-10-16.md).** Lot mínim WEB/PAY implementat a #945: errors corregibles amb formulari 422, dades conservades i cap nonce fins a confirmació vàlida. **106/106 PHP + 60/60 comprovacions de render PHP PASS**, Node 4/4 i lint 28 PHP. La UC transversal continua parcial per transport INTRA propietat de #852/#944 i verificació d'entorn. Normalitzador avançat ajornat. Els recomptes i la recuperació 409 genèrica descrits a continuació queden **SUPERATS PARCIALMENT PER el dossier 05**; evidències històriques preservades.

# UC-128 · Auditoria independent i regressió delegada · 16/10/2026

**PARCIAL / NO-GO.** Main revisat: `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`. Candidata revisada: **#945@`a972af8c962757cefe7fb9c64ea16b4cda598467`**, OPEN/DRAFT, no integrada. Compare: 28 commits propis i 247 commits de main absents de la branca. No assumir que la candidata incorpora aquests 247 canvis. S'han contrastat individualment els sis fitxers executius del delta: dos validadors i quatre pantalles. El delta continua sent guard provincial, etiqueta i resum escapats; no substitueix millores noves dels serveis de main.

## Regla i governança

Llegits AGENTS, README arrel/documentació/WEB/SIF, protocol, registre de decisions actual i fitxa/UML UC-128 històrics. DEC-UC128-MINIM-2026-10-16-01 segueix documentada a #945: normalitzador postal avançat ajornat; mínims fiscals i consentiment abans de congelar, receptor i pagador separats, cap mutació posterior de factura o snapshot. No és una política fiscal universal per país. **PENDENT VALIDACIÓ FISCAL** els camps/identificadors específics i la política de discrepàncies conegudes. No es canvia aquesta regla.

**SUPERADA PARCIALMENT PER aquesta auditoria** la informació d'estat dels dossiers 01–03 i README que diu que #944 encara accepta província ES nul·la, #935 és oberta, o Node/lint de pàgines no s'han executat. Es preserven totes les evidències antigues amb els seus SHA.

## Recorregut, efectes i recuperació

1. WEB alta: POST a `web/ajax/enviarInscripcio.php`, dades acadèmiques a `inscripcions`; recollida de candidats postals no acredita validació geogràfica.
2. PAY: `pagina_confirmar_facturacio_automatic.php`, `_grup.php`, `_pack.php` i `_regal.php`; POST de sortida cap a `/efectPagAuto/`, `/efectPagGrupsAuto/` i `/regal/efectuarPagamentSif/`. Identitat/import autoritatius, host/origen, flags, sessió, CSRF i nonce precedeixen el pagament. `CourseBillingConfirmation::normalize` és compartit amb GRUP/PACK/REGAL. Les quatre pantalles mostren la província confirmada escapada abans del POST de pagament. La confirmació no crea un CHARGE.
3. Frontera signada SIF: `CourseBillingConfirmationPolicy`, delegada per Group/Pack/Gift, rebutja ES sense província; aquests tres serveis conserven abast comercial, receptor i pagador. `RedsysCourse/Group/Pack/GiftPaymentIntentService` revalida i desa `confirmed_billing`, `declared_payer` i scope; reús compara el context congelat. Les vies internes/legacy i els flags tenen regles diferents: no afirmar cobertura universal de totes les emissions.
4. `LegacyCourseInvoicePayloadBuilder::confirmedBilling` conserva les dades confirmades; el fallback legacy i `InvoicePayloadValidator` **no apliquen universalment el guard provincial**. No s'han modificat: depenen dels fronts fiscals/UC-087 i callers. `InvoiceRepository` insereix BILLING_*; no és un editor postal de factura emesa.
5. Emissió, PDF/QR, XML/cua AEAT i notificacions postpagament són dependències posteriors; no s'han generat documents ni enviat missatges en aquesta auditoria. No existeix un normalitzador postal avançat acreditat pel sol fet de tenir esquema o `poblacions_validar`.

Errors observats al codi: pàgines PAY retornen 403 per gate/origen/mètode i 409 genèric per error de confirmació; això exigeix tornar al checkout, sense acreditar recuperació HTTP automàtica. Polítiques SIF: 422 per dades incompletes, 409 per consentiment/abast congelat divergent o caducat. No mutar DS_ORDER ni snapshot per recuperar. Factura emesa: classificar UC-120/074/005, sense UPDATE fiscal antic.

## Procedència i consolidació

| Fitxers | Classificació actual | Acció |
| --- | --- | --- |
| Dos validadors compartits i quatre pantalles PAY | ADAPTATS a #945, pendents d'integració | Guard ES i resum fiscal conservats; sense nou runtime competidor |
| Group/Pack/Gift confirmadors PAY i polítiques SIF | JA CONSOLIDATS com a delegació a main; mateix blob a #945 | 24 proves executades sobre polítiques SIF reals; no substitueix HTTP/HMAC |
| WEB enviarInscripcio | ADAPTAT vs codi-drive POST i original GET | Preservar canvi de preus, matrícula i IDPAG; no copiar font antiga |
| INTRA guardarDadesFactura_Factures | SUBSTITUÏT: main retorna 410; fonts codi-drive/original mutaven via funció legacy | No restaurar ni promocionar el writer fiscal antic |
| Builder, validador general i repositori factura | JA CONSOLIDATS per les seves funcions; cobertura fiscal global parcial | No tocar fronts compartits |
| Normalitzador/discrepàncies/propagació geogràfica avançats | Funcionalitat ajornada, sense executor acreditat | No promocionar esquemes o documents com a implementació |
| Hosting, crons i variants fora del repo | PENDENT DE DETERMINAR | Inventari d'entorn posterior |

Nou codi executable del lot: `sif/tests/run-uc128-delegated-fiscal-address-pure.php` i integració al workflow focal, amb paths i lint de les tres polítiques. No hi ha promoció runtime addicional necessària demostrada dins el lot mínim. Original/codi-drive intactes. Registre de decisions reconciliat amb el text íntegre de main més l'entrada UC-128 existent; cap decisió concurrent eliminada, cap merge realitzat.

## Proves reexecutades

PHP **8.3.6** local, checkout selectiu de bytes del connector (no clon complet). Fonts i hashes a [evidència JSON](../../05-proves-i-evidencies/UC-128/2026-10-16-reauditoria-delegada.json).

- **PASS: 62/62 PHP** = UC-128 PAY 9 + SIF 11 + UC-014 PAY 9 + SIF 9 + nova delegació 24.
- Els 24 casos executen GRUP/PACK/REGAL reals: receptor/pagador/scope preservats, província buida/espais/nul·la rebutjada amb 422, CP absent amb 422, reús immutable igual admès, canvi provincial i canvi d'import/scope amb 409.
- **PASS Node natiu: 4/4 formularis**, contracte estàtic; node --check PASS. No prova CSP efectiva al navegador.
- **PASS lint: 17 PHP**, incloses quatre pàgines i tres polítiques delegades.
- **FAIL esperat de control negatiu sobre main:** el nou runner detecta que GRUP accepta província ES buida. No és una fallada nova de #945.
- **NO EXECUTAT:** PHP 8.2/8.4 en aquest lot, CI remota d'aquest nou commit, MySQL, HTTP/HMAC, navegador/CSP, Redsys/callback/worker, PDF/QR/XML/AEAT, SMTP, concurrència i E2E. Conservar l'ajornament de proves d'entorn al final del desenvolupament. No s'hereten PASS antics.

## Dependències actuals, sense duplicar fronts

| PR | HEAD revisat | Estat i límit |
| --- | --- | --- |
| #942 | `93b0c7a362c98765cf94039ba7b025e217933d10` | OPEN, merged=false |
| #944 | `a428a0ba8a3e5f80c48869791b2dfed68bb4225b` | OPEN, merged=false |
| #852 | `0ea489d3a2e9fb3e01a5a84c448eacc77bfa6506` | OPEN, merged=false |
| #935 | `82036a6b8b5e28739183ebf06cc21945c2462d30` | CLOSED, merged=false |
| #856 | `87fd02d5ba85e4db67459a2e6a4fd2c4fe4347a8` | OPEN, merged=false |
| #874 | `574c6c11839bfd9e91da0140596a3ab7dbf7833e` | OPEN, merged=false |

- **#944** ja exigeix província/CP i procedència OPERATOR_DECLARED per ES a `InvoiceBeforePaymentFiscalConfirmation` (blob `0eed8ff3bc4533cb73754b65745ce5fb054b81ca`). El defecte antic està corregit **a branca**, falta wiring signat INTRA/entorn i integració; no replicar-lo aquí.
- **#942** porta NIF/IDOtro i catàleg de països; no ha cedit el seu model fiscal a #945. Els confirmadors actuals no transmeten id_type/id_country; el preflight internacional abans de cobrar continua pendent. No s'habilita IDOtro ni es canvia cap flag.
- **#856** modifica les polítiques Group/Pack i intent PACK; aquest lot només les prova i no les edita. Reexecutar aquesta regressió quan s'integri el seu consentiment multireceptor.
- **#935 CLOSED sense merge**: no equival a caducitat resolta ni s'ha de presentar com a PR activa; seguiment UC-112 actual i propietaris dels serveis, sense tercera implementació.
- **#852** actual és F-03 escola; verificar per fitxer les atribucions històriques de client/caducitat abans de passar-li cap correcció. **#874** conserva el client CURS pendent. No donar per integrades aquestes dependències.

## Condicions posteriors

Codi: integrar guard mínim de #945 i coordinar identificació/preflight fiscal, confirmació d'operador, snapshots i recuperació dels canals responsables. Decisions: camps per país i discrepàncies conegudes, sense fer obligatori el normalitzador avançat ajornat. Configuració/dades: WEB/PAY del mateix entorn, flags existents OFF fins autorització, origen de província real, esquema/permisos i fixtures sintètiques. Proves finals: confirmació → intent immutable → callback/replay → únic efecte fiscal, documents i notificacions, incloent errors i reintents.

**UC-128 no acabada.** Sense merge, rebase, desplegament, FTP, migració, dades reals ni flags. La divergència amb main es registra; no afirmar mergeabilitat o CI verda sense reconsulta.
