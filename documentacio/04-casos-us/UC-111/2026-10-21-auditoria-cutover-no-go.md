# UC-111 — auditoria del tall actual i gate temporal de cutover (21/10/2026)

**Base immutable auditada:** main `829ac867d93b27bafeba83ed4f626545774589dc`. **Abast:** A111-01…12 i dependències immediates, no tota la plataforma. **Estat:** PARCIAL / NO-GO. Aquesta PR no fa merge, desplegament, FTP, SQL/DDL, migració, SMTP ni activació de flags.

> **Actualització de baseline — 21/10/2026.** Després del tall inicial, main ha avançat de `829ac867d93b27bafeba83ed4f626545774589dc` a `0b8688a0d2676ec9e7c5da1d824bb23f574ffb1d` (109 commits, 108 fitxers segons compare). Cap ruta UC-111, AGENTS.md ni registre de decisions no apareix al diff d'aquest interval. El paquet s'ha reconstruït selectivament sobre aquest darrer SHA, sense transportar commits antics. **SUPERADA PARCIALMENT** únicament la referència a main com a base de la PR; es conserva el SHA anterior com a tall de lectura i els blobs revalidats. La branca inicial queda sense PR com a rastre de treball.

## Governança

Llegits AGENTS.md, README.md, documentacio/README.md, sif/README.md, registre i protocol de decisions del 11/10, decisió DEC-USOC-JASOM-SALDOS-2026-10-15-01, fitxa/README UC-111 i PR propietàries. No s'aprova cap regla nova: l'aprovació de Secretaria no dona saldo; només el JASOM íntegrament facturat, cobrat i conciliat habilita un dret nominatiu únic, aplicable parcialment a compres futures, amb caducitat preservada i codi opcional. No és un cobrament bancari. Qualificació fiscal i recuperacions econòmiques: validació independent quan correspongui.

## Recorregut, dependències, fallades i recuperació

1. **A111-01 alta JASOM:** WEB `web/ajax/enviarInscripcio.php` capta docent novell, però el contracte atòmic matrícula + `recent_titulat` + outbox de staging PAY és en PR #1109. El `NovicePromotionEnrollmentStager` de main existeix, però no prova que WEB l'invoqui. Davant fallada, replay per matrícula/IDPAG/intent sense alta duplicada; #1018 prepara staging/recovery.
2. **A111-02 evidència privada:** `web/ajax/enviarImatgeSocRecentTitulat.php` encara escriu `resguards/` amb extensió del nom aportat pel client i composa URL pública `carnets/`. Sense prova d'autenticació, MIME ni vinculació al titular, és P0/NO-GO. #878 porta quarantena 503; #965, custòdia immutabilitzada i verificació MIME; #1044, pont WEB→PAY HMAC i entrada de portal. No publicar document ni enviar correu si la custòdia/identitat falla.
3. **A111-03 Secretaria:** `intranet/ajax/alumnes/sendMsgValidatProfessorNovell.php` a main respon 503 incondicional abans de qualsevol include i abans del codi històric retingut. `sif/public/api/novice-promotion/manage.php` existeix com a endpoint HMAC intern, però #915 porta preclaim, journal, outbox i worker; #1018 porta estats crus VALIDAT 0/1/2 i reparació de staging. La decisió WEB confirmada amb projecció PAY fallida ha de quedar PENDING/REVIEW i reconciliar-se, mai retornar èxit complet ni SMTP prematur. `sif/scripts/reconcile-novice-decisions.php` és TEST-only.
4. **A111-04 concessió:** `NovicePromotionGrantService` controla identitat del participant, aprovació, factures F1/F2 ISSUED, net CHARGE−REFUND confirmat, import total i unicitat. No es dedueix cap grant automàtic de l'existència de la classe; el worker postpagament protegit està en #1046. Pagament parcial, refunds, discrepància, duplicat d'origen o origen incorrecte: fail closed, reintent idempotent o revisió segons el cas.
5. **A111-05 codi opcional:** `NovicePromotionCodePreparationService` prepara token xifrat/outbox per a consumidor privat, però no envia correu ni equival a concessió. #915 és propietària del transport/notificació.
6. **A111-06…12 ús i recuperació:** reserva i ús parcial, canvi de destinació, baixa, saldo derivat, consum derivat, lineage, revisió de refund JASOM i resolució de recuperació tenen models/serveis SIF, però cap E2E complet acreditat a aquest SHA. #970 i #1061 porten consulta protegida d'intranet/portal; UC comercials/fiscals de canvis, baixa i refund s'han de contrastar abans de GO.

**Persistència rellevant:** WEB `inscripcions`, `recent_titulat`; PAY `commercial_operation`, `commercial_operation_party`, `discount_validation`, `discount_evidence`, `commercial_entitlement`, `commercial_entitlement_event`, `novice_promotion_grant`, `novice_promotion_code_outbox`, `novice_promotion_application`, `factura`, `fact_rels`, `payment_transaction`, `payment_allocation`, journal de Secretaria i outbox. DDL versionat ≠ taules migrades a l'host.

## Matriu de fonts: main / codi-drive / original

| Fitxer o conjunt | Blob main (prefix) | Contrast i classificació |
| --- | --- | --- |
| WEB upload `web/ajax/enviarImatgeSocRecentTitulat.php` | `5719ff2b` | Idèntic a codi-drive; original `7be648bf`. **Substituir / quarantena pendent (#878)**, mai promocionar legacy. |
| INTRA decisió `intranet/ajax/alumnes/sendMsgValidatProfessorNovell.php` | `b65a832d` | codi-drive `98c90c8f`, original `6a1697ea`. **Adaptat i contingut (503)**; completar exclusivament a #915. Diferència intencionada. |
| WEB matrícula `web/ajax/enviarInscripcio.php` | `1268f890` | **Consolidat parcial**; atòmic JASOM en #1109. |
| SIF `NovicePromotionEnrollmentStager.php` | `e922a0f4` | **Ja present**; #1018 staging i recovery. |
| SIF `NovicePromotionEvidenceService.php` | `47544cff` | **Ja present**, #965 hardening privat. |
| SIF `api/novice-promotion/manage.php` | `f85e1af0` | **Ja present**, #915 activa candidates encara inert. |
| SIF `NovicePromotionGrantService.php` | `370dc6fc` | **Ja present**, consumidor #1046 encara en branca. |
| SIF `NovicePromotionCodePreparationService.php` | `80158d8d` | **Ja present**, lliurament desacoblat. |
| SIF `NovicePromotionStudentSummaryService.php` | `51cbb473` | **Ja present**, consumidors #970/#1061 en branca. |
| SIF `scripts/preflight-novice-promotion.php` | `458019bc` | **Pendent de promoció #1140**: no duplicar redacció d'errors. |
| Gate + fixtures d'aquest lot | nous | **Implementació independent**; no modifica fitxers propietaris de les PR. |

El README UC-111 i els dossiers amb fotografia de 09/10 es conserven com a històric i queden **SUPERATS PARCIALMENT només en SHAs i estats temporals** per aquest tall. No promocionar fitxes/UML originals sense revalidació.

## Coordinació i estat d'integració

A GitHub, #900 figura **MERGED**. S'han comprovat **OPEN/DRAFT, no fusionades** #878, #915, #965, #970, #1018, #1044, #1046, #1061, #1109 i #1140. No copiar-hi, rebasar-hi ni competir amb els seus fitxers. Els antecedents #311/#755/SMTP resten dependències identificades per dossiers previs, sense donar per confirmat aquí el seu HEAD actual.

## Nou control executable i QA

`php scripts/uc111-cutover-no-go-gate.php` llegeix només els dos handlers legacy del checkout, n'emet la ruta, el Git blob SHA i un diagnòstic JSON. Exigeix HTTP 503 literal i primer return top-level incondicional abans d'includes, condicionals o crides arbitràries. **Resultat 0:** rutes quarantinades estàticament, mai funcionalitat validada; **2:** exposició/no acreditat/absència; **1:** invocació incorrecta. `safe_to_activate=false` sempre.

`php sif/tests/run-uc111-cutover-no-go-gate-offline.php`: **14/14 fixtures PASS**, incloent ruta segura, legacy sense guard, condicional, include, comentari/string falsos, crida arbitrària, escriptura variable, backtick de shell, print anterior al 503, manca de return i handler absent. **PHP 8.4.24:** 2/2 lints PASS; SHA de blobs executats coincideix amb els fitxers publicats a la branca. **Main per inspecció de font:** WEB upload continua insegur; INTRA Secretaria 503. **No s'ha executat el gate contra un checkout íntegre de main**, ni CI/HTTP/MySQL.

Aquest sentinel és **TEMPORAL**: quan un cutover segur i expressament autoritzat substitueixi un 503, retirar/substituir el gate al mateix canvi amb tests HTTP/ACL/HMAC/CSRF/identitat/MIME/retenció + E2E. No convertir el 503 en una regla funcional permanent.

## Pendents separats

- **Codi i dependències:** integrar selectivament les PR propietàries, amb proves de compatibilitat entre bases i amb el checkout vigent, sense activació implícita.
- **Entorn:** estructura i migracions efectives WEB/PAY/INTRA; sessions simultànies; rols; HMAC i URL per entorn; ownership documental; filesystem privat fora DocumentRoot, MIME, antivirus i retenció; sortida SMTP incerta/reconciliació; callbacks Redsys i refunds; dades reals/fixtures segures; E2E DEV/PRE; revisió fiscal de l'ús i la devolució.
- **Estats:** DOCUMENTAT en aquest nou tall; IMPLEMENTAT només el gate offline additiu; PROVAT 14 fixtures i 2 lints locals; NO EXECUTAT E2E/DB/hosting; VERIFICAT tan sols la lectura estàtica de les fronteres; DESPLEGAT NO.

**Conclusió:** UC-111 incompleta; NO-GO de l'ús real fins a integrar i verificar el recorregut. Aquest commit no és una autorització de merge, DDL, FTP ni flags.


## Addenda de consolidació del gate — 21/10/2026 (mateixa PR #1196)

**Defecte concret del primer gate, resolt a la seva pròpia branca:** el patró anterior considerava qualsevol aparició anterior de \`http_response_code(503)\` un senyal persistent, de manera que acceptava \`http_response_code(503); http_response_code(200); return;\` i una capçalera \`Location:\` després del 503. Una funció tolerada o un altre estat abans del \`return\` invaliden la prova d'una quarantena incondicional. La detecció per llista negra també era insuficient davant crides arbitràries que tinguessin efectes secundaris.

**Solució:** \`scripts/uc111-cutover-no-go-gate.php\` substitueix la detecció de patró per un lector de tokens PHP d'acceptació estricta: etiqueta PHP inicial, \`declare(strict_types=1)\` opcional, una sola crida literal \`http_response_code(503)\`, només capçaleres JSON/no-cache/nosniff aprovades amb literales, cos \`json_encode()\` amb dades constants i \`ok => false\` booleà i \`return;\` top-level immediat. Qualsevol altra instrucció, segona modificació d'estat, redirecció, funció desconeguda, còpia HTML o valor dinàmic falla tancat. La revisió és estàtica, no executa ni publica documents ni desactiva rutes.

**Regressions:** \`sif/tests/run-uc111-cutover-no-go-gate-offline.php\` amplia de **14 a 29 casos definits**, amb override a 200, status header, Location/Refresh, MIME de resposta, crides amb efectes, \`ok\` falsificat, arguments JSON no literals i prova positiva dels flags JSON. S'ha executat **PHP 8.4.24** sobre una còpia funcional local de l'analitzador i un harness equivalent de **28 casos purs: 28 PASS / 0 FAIL**, a més dels 19 casos preliminars (19 PASS); lints dels dos fitxers de prova locals PASS. **NO EXECUTAT:** runner publicat de 29 casos contra un checkout íntegre i hashes exactes de la PR, execució PHP dels handlers del hosting, MySQL/HTTP/HMAC/SMTP, CI fiable ni E2E. No presentar els 28 casos locals com 29 PASS de la PR.

**SUPERADA PARCIALMENT** la fotografia anterior de \`14/14\` quant a la versió del gate: continua sent evidència històrica del HEAD anterior. Ni aquest canvi ni la quarantena constitueixen el flux funcional. No tocar \`#878\` ni \`#915\`; una futura autorització de cutover exigeix substituir aquesta regla temporal per proves del recorregut real.

## Tancament de la implementació pròpia de la PR #1196 — 21/10/2026

**Contracte executable acotat (branca completada, UC global NO-GO).** La PR #1196 és únicament el sentinel estàtic de quarantena pre-cutover, no les vies funcionals de la UC. No altera les dues rutes inspeccionades ni els serveis, dades, documents o enviaments d'altres PR. L'estat d'implementació del control es pot considerar **complet dins el seu abast**; l'estat global UC-111 continua **PARCIAL/NO-GO**.

**Defecte addicional reproduït sobre el blob anterior `ca2900f0...`:** una ruta amb un `return;` correcte seguit de PHP sintàcticament invàlid (`if (`) obtenia `ok=true` i exit 0 en la inspecció, tot i que `php -l` falla; PHP analitza tot el fitxer abans d'executar-lo. Ara `token_get_all($source, TOKEN_PARSE)` rebutja `ParseError` abans de verificar el prefix 503.

**Altres fallades tancades:** els camins amb enllaços simbòlics o contingut superior a 2 MiB, font inaccessible i root absent fallen tancats; no se segueixen symlinks cap a fora del checkout. El JSON anterior acceptava `mutation_performed=true`, `document_stored=true` o `notification_queued=true` encara que `ok=false`; ara aquests indicadors, quan hi són, només poden ser booleans `false`. `error_code` i `message` han de ser cadenes literals no buides; claus desconegudes o valors dinàmics fallen tancats. La política es basa en una gramàtica explícita, no en l'execució del handler.

**Proves executades aquesta continuació (còpia local byte a byte dels blobs remots de la branca):**
- PHP 8.4.24: `php -l` de **2/2 PHP PASS**.
- `php sif/tests/run-uc111-cutover-no-go-gate-offline.php`: **39 PASS, 0 FAIL**. Inclou les 29 proves anteriors i deu regressions de sintaxi, JSON i límits de filesystem; el cas symlink s'ha executat (no saltat).
- Blobs exactes testats/publicats: gate `5446271ddc03f4ec5f07ca132cc4366da036f7c2`; runner `25661ee30210a4cfa78b7b6fb209b94bd064b535`.
- La prova manual del defecte antic també ha donat `ok=true / exit 0` amb PHP invàlid; el gate corregit retorna `ok=false` amb el mateix fixture. Els resultats 14/14, 28/28 i 29/29 de fotografies prèvies queden **SUPERATS PARCIALMENT** pel tall actual, sense reescriure l'històric.

**No executat/pendent d'entorn:** el runner sobre checkout íntegre amb els handlers exactes de main, CI GitHub verificable, HTTP, sessions/CSRF/HMAC, MySQL, filesystem privat real, SMTP, Redsys, recuperació, PRE/PROD ni E2E. És esperable que el sentinel informi **NO-GO** sobre main mentre `web/ajax/enviarImatgeSocRecentTitulat.php` continuï legacy; no transformar aquest diagnòstic en un fals FAIL dels tests de la branca. Per activar una ruta segura cal una substitució autoritzada de la regla temporal i proves reals específiques.

**Coordinació:** les PR #878 (quarantena WEB), #965 (custòdia), #1044 (pont), #915 (Secretaria), #1018 (staging/estats), #1046 (grant), #970/#1061 (consultes), #1109 (alta) i #1140 (preflight) mantenen els seus fitxers com a únics propietaris. Cap implementació competitiva ni promoció acrítica de codi-drive/original. Sense merge, migració, flags, FTP ni desplegament.

## Reconciliació final amb main sense merge (21/10/2026)

Després de la implementació i dels 39 PASS offline, main havia avançat 19 commits/19 paths des de `0b8688a0d2676ec9e7c5da1d824bb23f574ffb1d` fins a `c9b69d6da6f746131402725da030fc81cc83a681`, sense tocar paths de la UC-111 auditats ni els tres paths de la nostra candidata. Reconstrucció selectiva sobre aquest `main`: commit `47ade78deddb9189abecf673e7f49bf0d5ef715f` (pare directe main), arbre `2ebc8c95fce41020f4e3152517d40f09d57020fd`. HEAD antic `e960c5910e5493c43b43cce6eb6141133aed763c` conservat a `archive/uc111-pr1196-before-main-reconcile-e960c591-20261021`. Aquesta actualització del mateix dossier produeix un HEAD de documentació posterior, però **no modifica els dos blobs executables provats**. La PR es manté DRAFT; no s'ha fusionat res a main.

**Criteri de tancament del lot:** codi i tests de l'analitzador finalitzats i publicats; 39/39 fixtures offline PASS al PHP local amb blobs exactes; inspecció estàtica només. Mantindre **NO-GO funcional de la UC-111** fins al cutover separat, integració de les PR propietàries i proves d'entorn autoritzades.
