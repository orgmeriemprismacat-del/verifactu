## 30/12/2026 · CURS WEB_WRITER_CONFIG i compte existent WEB DEV

[DEC-WEB-ENROLLMENT-EXISTING-ACCOUNT-2026-12-30-01](../../../00-control/01-governanca/DEC-WEB-ENROLLMENT-EXISTING-ACCOUNT-2026-12-30-01.md): adaptació expressament autoritzada de cinc perfils lògics DEV a les credencials WEB existents, sense flags. SQL/locks/IDPAG i fiscalitat preservats; preflight dels companions abans de claims. Proves locals PASS, verificació MySQL/HTTP i conciliació pendents.

## Seguiment 30/12/2026 · CURS release efectiva / PACK referència

[DEC-UC107-PACK-CURS-DEPLOY-TRACE-2026-12-30-01](../../../00-control/01-governanca/DEC-UC107-PACK-CURS-DEPLOY-TRACE-2026-12-30-01.md): log real CURS encara antic; marcador segur GET 405 per verificar versions. PACK error genèric real i fallback HTTP 200 corregit amb referència, sense duplicar petició. Proves locals PASS; DEV post-FTP, pagament i conciliació pendents.

## Seguiment DEV 30/12/2026 · Resum GRUP i desplegament CURS

[DEC-UC118-READONLY-SUMMARY-DEV-2026-12-30-01](../../../00-control/01-governanca/DEC-UC118-READONLY-SUMMARY-DEV-2026-12-30-01.md): tres participants de prova, HTTP 503 abans de POST; compatibilitat read-only i recuperació del resum sense perdre grup. CURS logs encara antics, cal verificar FTP/OPcache; no es confirma matrícula o pagament. Cap flag.

## Seguiment 2026-12-30 · Reproves reals DEV i regressió REGAL

Vegeu [DEC-UC017-BUYER-FORM-2026-12-30-01](../../../00-control/01-governanca/DEC-UC017-BUYER-FORM-2026-12-30-01.md): CURS normal i fraccionat 503, PACK resultat no confirmat; REGAL fals error en HTML comprador corregit al codi. No s'acredita matrícula/pagament ni resolució dels intents històrics; no es modifiquen flags.

> **30/12/2026 · CURS_PREPARATION_FAILURE before UC107:** [Diagnòstic previ i FTP](../../../00-control/01-governanca/DEC-UC107-CURS-PREFLIGHT-DIAGNOSTIC-2026-12-30-05.md). 106 comprovacions locals PASS; causa exacta de l'incident real encara NV. No modificar flags o deduplicació.

> **30/12/2026 · REGAL i intents nous preefecte:** [Decisió i desplegament WEB/PAY](../../../00-control/01-governanca/DEC-UC107-REGAL-RECONCILIACIO-DEV-2026-12-30-04.md). Compatibilitat DEV limitada; no retirar intents històrics sense evidència privada. Prova local PASS; acceptació HTTP/MySQL/SMTP pendent. Cap flag.

> **30/12/2026 · Tancament de regressions de confirmació:** [Atomicitat i paritat WEB/PAY](../../../00-control/01-governanca/DEC-UC107-CONFIRMACIO-ATOMICITAT-2026-12-30-03.md). Clau acadèmica única abans de replay, PACK comprovant abans de COMMIT, neteja SMTP, GRUP gc2; proves locals PASS. Retest DEV pendent, sense flags.

> **30/12/2026 · Segona revisió DEV CURS, USOC, PACK i GRUP:** [Prevalidació d'enllaços, SMTP i continuació](../../../00-control/01-governanca/DEC-UC107-REVISIO-ALTES-DEV-2026-12-30-02.md). Proves PHP WASM i Node locals. Desplegament, MySQL, SMTP i TPV reals pendents.

> **30/12/2026 · CURS i USOC DEV** [Enllaços de pagament i conciliació individual](../../../00-control/01-governanca/DEC-UC107-ENLLAC-DEV-2026-12-30-01.md). Proves locals, sense acreditació al hosting.

> **29/12/2026 · Missatge de duplicat CURS:** [DEC-UC107-MISSATGE-DUPLICAT-2026-12-29-01](../../../00-control/01-governanca/DEC-UC107-MISSATGE-DUPLICAT-2026-12-29-01.md) complementa l'avís original. El POST ordinari 409 confirmat presenta el text explícit sense codi/referència visibles, amb fallback literal segur i diagnòstic privat. Predicat i UC020b intactes. Node de contracte PASS; PHP i DEV pendents; cap flag activat ni desplegament.

> **UX de duplicats acordada 15/11/2026 (candidata):** [DEC-UC107-ALERTA-DUPLICAT-2026-11-15-01](../../../00-control/01-governanca/DEC-UC107-ALERTA-DUPLICAT-2026-11-15-01.md) recupera el modal original de PrisMa quan el POST detecta exactament la mateixa matrícula (DNI/CURS/ANY/MES, `INSC CURS` 0/1), tant al CURS ordinari com al UC020b. No restaura el GET anònim, no toca les dades ni habilita el pagament; codi i canvi de versió del JS a `pagina_inscripcions.php` en branca, contracte sintètic de 25 assercions PASS; validació HTTP/BD de WEB-DEV i desplegament pendents.

> **ACTUALITZACIÓ D'IDENTITAT UC-107 (17/10/2026):** [DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02](../../../00-control/01-governanca/DEC-UC106-IDENTITAT-AUTOMATICA-2026-10-17-02.md) **SUPERADA PER** la proposta de vincle Moodle–WEB `VERIFIED`: per al comprovant V2 del portal, WEB revalida dins d'InnoDB l'ID de matrícula original contra el **username Moodle autenticat = inscripcions.USUARI**, sense taula o verificació de correspondències de Secretaria. La ID Moodle estable continua a l'actor HMAC/auditoria, no es compara amb `USUARI`. La recuperació V2 conserva signatura, clau mestra només a WEB, emissió/auditoria i flag OFF sense desplegament. [Evidència i abast UC106/34](../UC-106/34-identificacio-automatica-original-2026-10-17.md). **La resta de dependències UC107, MySQL/SMTP/PAY/Redsys/E2E segueixen NO VERIFICADES/NO-GO**, però una taula `uc106_campus_enrollment_binding` ja no és un gate.

# UC-107 · Inscripcions duplicades i absència d'efectes econòmics dobles

> **UC087/UC107 · continuació 26/10 EN BRANCA #1307:** [dossier UC087/36](../UC-087/36-recuperacio-v2-i-lectures-completes-2026-10-26.md) vincula els dos lectors de confirmació V2 a l'ID original també al segon renderer, reforça el lookup tipat i conserva el predicat, tokens, scopes i gates existents. Codi70a398cbbade12cc1be94374d6421bb6be5a6e3f; no main ni desplegament. Fonts/models/V8 només; proves natives i les 17 FIN ajornades. Cap nou compte Moodle ni identitat composta.


> **ESTAT VIGENT DEL CODI, revalidat el 17/10/2026 a `main@351da1106a574a1b342a66ea3291dc6c49d17500`:** els cinc escriptors de matrícula, el mutex, rebuts/replays, confirmació AEAD V2 i recuperació Moodle/Secretaria són a **main**. També estan **MERGED** els cinc enduriments independents: [#1088](https://github.com/orgmeriemprismacat-del/verifactu/pull/1088) (HMAC), [#1095](https://github.com/orgmeriemprismacat-del/verifactu/pull/1095) (consulta SQL exacta), [#1100](https://github.com/orgmeriemprismacat-del/verifactu/pull/1100) (fetch InnoDB), [#1103](https://github.com/orgmeriemprismacat-del/verifactu/pull/1103) (clau mestra V2) i [#1107](https://github.com/orgmeriemprismacat-del/verifactu/pull/1107) (cURL). **SUPERADES PER aquest estat** totes les frases històriques «en branca», «candidata no integrada» o «no merge» referides a aquests cinc lots. [UC-107/26 · merge commits exactes, cobertura, proves i NO-GO](26-consolidacio-cinc-integracions-main-2026-10-17.md). Les notes històriques de sota resten intactes per traçabilitat.

> **NO-GO OPERATIU:** migracions WEB/UC106-107, motors/grants reals, vinculacions Moodle verificades, claus i flags d'entorn, HTTP/SMTP/PAY/SIF, les **17 proves FIN expressament ajornades**, UC-006 (canvi de curs) i UC-017/018 (REGAL/BESCANVIA aparcats) **NO queden resolts ni autoritzats per aquests merges**. No s'ha fet deploy, DDL, FTP ni cap operació econòmica. Les comprovacions PHP sintètiques delimitades **no equivalen a CI verda ni a E2E**.


> **Estat canònic revalidat el 17/10/2026 (no és GO operatiu):** els guards i els cinc escriptors CURS/USOC/TALLER/PACK/GRUP, la confirmació V2 i la recuperació per Secretaria/portal estan **integrats a main**. Fusions posteriors verificades: [#1055](https://github.com/orgmeriemprismacat-del/verifactu/pull/1055) `ddb0ec986ef6454883b0a17df6dc211b146ba8b5`, [#1054](https://github.com/orgmeriemprismacat-del/verifactu/pull/1054) `144ca013190ee80222461b051d64a0a5ffa791b0`, [#1056](https://github.com/orgmeriemprismacat-del/verifactu/pull/1056) `703b89f3e9ff881301d9ca200a4fca9b5d018b78` i [#1080](https://github.com/orgmeriemprismacat-del/verifactu/pull/1080) `8e66340da13426a296a35e1fc04d853c82222223`. **SUPERADES PER aquest estat** les frases històriques d'aquest README que presenten el mutex sense connectar, #1055 en branca o #1054 pendent. La recuperació PORTAL ara exigeix la vinculació Moodle VERIFIED per ID estable, no `WEB.USUARI = username`. Les migracions, claus, identitats reals i les proves d'entorn/FIN-01..17 continuen pendents; UC-017/018 i el canvi de curs UC-006 tenen propietaris separats.

> **Continuació tècnica candidata (sense merge):** [21 · rebuig HMAC en blanc al broker WEB](21-broker-hmac-secret-no-blanc-2026-10-17.md). El preflight de campus ja rebutjava secrets `trim()===''`, però la signatura i el verificador WEB els acceptaven si tenien 32 bytes. Enduriment additiu del protocol UC107 sense tocar UCs d'altres fronts, pagaments ni fiscalitat; aquest increment roman **EN BRANCA** fins que s'integri expressament.


> **Enduriment additiu post-#1053 (candidat, NO integrat):** la comprovació InnoDB de WEB ha d'incloure `uc106_campus_enrollment_binding` només per a emissió PORTAL, perquè la selecció `FOR UPDATE` de la vinculació no protegeix una taula MyISAM. [Dossier 18, nota postmerge](18-vinculacio-moodle-verificada-emissor-v2-2026-10-17.md); branca `fix/uc107-binding-engine-preflight-post1053-20261017`. No modifica el binding UC106, l'emissió de Secretaria ni UC107-FIN ajornades.


> **Continuació del 17/10/2026 sobre main `40a7c5cfae8b277d2aa4dbe923025b81388d72bb`:** [18 · vincular el comprovant V2 a un compte Moodle verificat](18-vinculacio-moodle-verificada-emissor-v2-2026-10-17.md). El portal ja podia comprovar `uc106_campus_enrollment_binding`, però el missatge HMAC posterior encara enviava només el username i WEB el comparava amb `inscripcions.USUARI` (dígits del document). Adaptació executable selectiva: signar origen+ID estable Moodle, exigir **binding VERIFIED sota lock** al mateix emissor WEB i no deduir titularitat del username. La via de secretaria continua independent. **Integrat a main per [#1053](https://github.com/orgmeriemprismacat-del/verifactu/pull/1053), merge `04f2d65dadc08b91f0449bb32157fe5e251b5dd2`**; no desplegat. UC106/UC107 DDL sense aplicar, identitats reals sense acreditar i proves finals ajornades.


> **Revisió independent del 17/10/2026:** [17 · frontera de connexió física PACK/GRUP i ACK no buit](17-frontera-connexio-i-ack-batch-2026-10-17.md). Candidata selectiva sobre main `8f3fcab39b89dcd67d9331b82b5fee90eb886b8e`. Els STARTED, IDPAG i COMMIT de lots s'han de protegir amb **la mateixa connexió mysqli** que posseeix els locks; cap confirmació sense rebuts/IDPAG. No altera decisions UC107, canal V2, preus, fiscalitat o fronts REGAL/AMICS aparcats. Proves d'entorn expressament ajornades.


> **Nova regla ACORDADA per a confirmacions històriques V1:** la responsable disposa que el titular obtingui un **enllaç de confirmació V2 nou des del portal Moodle autenticat o per secretaria després de verificar-ne la identitat**. [DEC-UC107-RECUPERACIO-V2-PORTAL-SECRETARIA-2026-10-16-03](../../../00-control/01-governanca/DEC-UC107-RECUPERACIO-V2-PORTAL-SECRETARIA-2026-10-16-03.md) · [16 · codi candidat i gates revalidats](16-recuperacio-confirmacio-portal-secretaria-2026-10-16.md). La funcionalitat està **integrada a `main` per #1034, però NO ACTIVA**,  amb WEB emissor exclusiu del V2, peticions HMAC separades per canal, Moodle sesskey/secretaria CSRF, auditoria anti-replay i configuració d'entorn pendents; no reobre V1, no genera una nova matrícula ni modifica pagaments. No confondre l'enllaç de confirmació amb l'enllaç de cobrament UC-106.


> **Consolidació de codi ja incorporada a main:** [#1008](https://github.com/orgmeriemprismacat-del/verifactu/pull/1008), merge `1253b53091fbee6b62f107f80cffe83199d0d39b`: escriptors CURS/USOC/TALLER i lots PACK/GRUP, clients, journal/rebut, dependències de runtime i decisions reconciliades. Les notes històriques «només en branca» de sota estan **SUPERADES PARCIALMENT PER #1008**.
> **Confirmació privada V2 també integrada a main:** [#1011](https://github.com/orgmeriemprismacat-del/verifactu/pull/1011), merge `d86dbe48e24dc3156296b071f99cc0354ad4f418`. [14 · AEAD V2 i retorn PAY privat](14-comprovant-v2-confirmacio-segura-2026-10-16.md) **SUPERADA PARCIALMENT PER aquest merge** la nota històrica de "candidata"; #1007 no es fusiona aïlladament. Els enllaços V1 històrics continuen **PENDENTS DE VALIDACIÓ OPERATIVA**, no s'han restaurat als lectors.
> **Enduriment posterior JA INTEGRAT:** [#1024](https://github.com/orgmeriemprismacat-del/verifactu/pull/1024), merge `d457be972dbef5c3a3f210e652a7c494d8e2f3ca`: [15 · preflight UC106, claims atòmics PACK/GRUP i schema WEB](15-preflight-journal-i-batch-atomic-2026-10-16.md). **SUPERADA PARCIALMENT PER aquest merge** la frase històrica «en branca». No altera la regla de duplicats, preus o fiscalitat. Les 17 proves finals continuen ajornades. Cap desplegament, DDL ni flags.

> **Tall d'integració del 16/10/2026:** la regla funcional i els helpers #937 ja
> són a main; els canvis WEB/USOC/TALLER de #990, PACK/GRUP de #954,
> client CURS de #957 i dependències UC107 del manifest #967 s'han reconciliat
> a `integration/uc107-writers-consolidated-20261016`, sense presumir
> encara el merge d'aquesta branca. Vegeu [13 · consolidació coordinada](13-integracio-coordinada-2026-10-16.md).
> Les seccions de «només en branca» de sota són **FOTOGRAFIES HISTÒRIQUES,
> SUPERADES PARCIALMENT PER aquest tall**. No equival a GO, desplegament ni
> proves finals executades.

**CRITERI FUNCIONAL RATIFICAT · IMPLEMENTACIÓ PARCIAL / NO-GO.** La duplicitat no és una decisió pendent: **mateix DNI + CURS + ANY + MES amb `INSC CURS='0'` o `'1'` = matrícula duplicada**, encara que el pagament estigui pendent. La regla existeix a `original/web/ajax/inscripcioDuplicada.php` i a `main`. Les files amb altres estats no activen aquest predicat històric, sense dispensar de les altres validacions acadèmiques.

**Registre canònic de la ratificació:** [DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01](../../../00-control/01-governanca/DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01.md) — **aprovada/ratificada i integrada a `main` via PR #937**, merge `3f0a7c7daca4612bd8aa94e808e7a4540bd28287`. Les fitxes antigues que diuen «pendent decidir clau/estats» queden **SUPERADES PER** aquesta decisió pel que fa al **predicat acadèmic**, no pel que fa al runtime o als permisos.

**Bloqueig tècnic real:** la consulta AJAX és prèvia a l'alta, no és una operació atòmica amb l'INSERT. El mutex, el classificador i el precheck revisat de #937 **ja són a `main`**, però el mutex no està connectat als escriptors d'alta; els canvis USOC de #900 també s'han fusionat. Una coincidència `0/1` retorna `DUPLICATE` en aquests components preparatoris i mai autoritza una altra alta; no es deduplica per correu, `IDPAG` o `DS_ORDER`.

**Proves d'entorn/E2E:** [PROVES DIFERIDES — FER EN ACABAR TOT EL DESENVOLUPAMENT](../../05-proves-i-evidencies/UC-107/PROVES-DIFERIDES-FINAL-DESENVOLUPAMENT.md). **Totes 17 marcades PENDENT · FINAL, NO EXECUTADES ARA**. No són una nova decisió pendent ni s'han de repetir abans de completar els escriptors. Els PASS offline anteriors descriuen blobs anteriors; les regressions modificades en aquest lot estan preparades però no s'han reexecutat, segons la petició d'ajornament.

- [05 · Aïllament del mutex per BD WEB](05-mutex-scope-web-2026-10-16.md) — **fotografia vigent**: `SELECT DATABASE()` del mateix writer, hash opac per schema i comprovació després del callback; 115/115 PHP PASS i 9 lints, sense MySQL real.
- [04 · Doble fallada del mutex i recuperació](04-error-doble-mutex-2026-10-16.md) — antecedent amb 95/95 assercions PHP i 9 lints, **SUPERAT PARCIALMENT PER 05**; conserva l'excepció composta.
- [03 · Validació del precheck i BES CANVIA](03-precheck-bescanvi-revalidacio-2026-10-16.md) — tall històric de 84/84 PHP PASS i 65 V8 PASS, **SUPERAT PARCIALMENT PER 04**; mutex no connectat als escriptors.
- [02 · Precheck WEB corregit i privacitat parcial](02-precheck-web-privadesa-2026-10-16.md) — antecedent amb 66 PASS, **SUPERAT PARCIALMENT PER 03**; no s'elimina.
- [01 · Mutex preparat, codi, tests exactes i dependències](01-implementacio-mutex-2026-10-16.md) — antecedent de 43 PASS i 6 lints **SUPERAT PER** la revalidació ampliada de 02; bloquejos d'integració #900.
- [00 · Auditoria inicial, fonts i traça de l'alta](00-auditoria-frontera-2026-10-16.md) — antecedent conservat; l'advertiment sobre SHA de proves locals **SUPERADA PER** la revalidació de 01.
- [Fitxa funcional històrica](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-107.md) i [UML històric](../../../documentacio-pendent-validacio/07-uml-integrat/uc-107-detectar-inscripcio-duplicada.md) — referència de disseny, **no** certificat de runtime.
- [Diagnòstic SQL de només lectura](../../../web/database/diagnostics/UC107_POSSIBLE_DUPLICATE_ENROLLMENTS_READ_ONLY.sql) — no executat a MySQL.

**Les PR #937 i #900 ja s'han fusionat; NO s'ha acreditat desplegament, FTP, migració ni activació d'UC-107.** La regla de clau i estats **ja està ratificada**; resten el wiring, la recuperació, l'autorització i les **proves finals diferides**. UC-115 està pausada.


### Continuació executable UC107 — 16/10/2026, candidats no integrats

El lot #990 (`fa5d8405af804b47b7f77efa827666231a6a28ce`) afegeix rebut privat vinculat a una capacitat de navegador, POST dels writers, replay sense repetir alta/IDPAG/SMTP i retirada del precheck anònim amb 410. Conserva el journal UC106 i totes les comprovacions SMTP del commit concurrent e71f09b574ba5ba11803bb2d1c9baf7eed9e3707; són responsabilitats diferents: traça operativa i rebut idempotent recuperable.

Els deltes compartits s'han aplicat als fronts propietaris: #954 (`340a7b4b4a167e2fa7e24ac84ed89085c4eff81d`) per PACK/GRUP, #957 (`720256a4b805d1f6c1547b44838570e31968a998`) per al client CURS i #967 (`997f310279eb5b8d46a1d7b17ff583def5ab70c1`) per al manifest. Cap còpia competidora d'aquests fitxers a #990. Dossier vigent de la candidata: [08 · replay privat i escriptors compartits](https://github.com/orgmeriemprismacat-del/verifactu/blob/fa5d8405af804b47b7f77efa827666231a6a28ce/documentacio/04-casos-us/UC-107/08-replay-privat-i-escriptors-compartits-2026-10-16.md).

Regla de negoci **ja acordada**, sense nova decisió pendent de clau/estats. Implementació només EN BRANQUES; main continua sent el seu propi estat. Les dues migracions de traça/rebut són **preparades, no aplicades**. 22 PHP i quatre JavaScript amb sintaxi comprovada; models i proves funcionals UC107 **NO EXECUTATS**, ajornats al final. REGAL/AMICS continuen aparcats. Ni aquesta documentació ni els commits acrediten tancament global, integració, hosting, proves físiques, merge o desplegament.


### Tall final de la continuació UC107 — SUPERADA PARCIALMENT PER aquest estat

Main reconsultat `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`, sense canvis des del tall anterior.
Codi #990 `948475e2c53193938b207dc54d0fa2a4dfeb2087`; PACK/GRUP a #954 `eaa257cded13e621769ad017926ae97ce19ad886`; client CURS a #957 `720256a4b805d1f6c1547b44838570e31968a998`; manifest #967 `ae173a27d48cfe1950259f101a020a89033cb85a` (conservat també el seu test de staged dependencies concurrent).

Els cinc writers vigents disposen de locks acadèmics comuns. Els tres individuals tenen replay privat de comprovant; PACK/GRUP conserven el seu replay i afegeixen rebuts durables per component abans d'SMTP, sense tokens alternatius de producte. La consulta anònima queda 410; POST, versions de caché i mòdul WebCrypto/sessionStorage connectats. El journal UC106, els seus errors SMTP, migració i recuperació CLI es conserven; el rebut de capacitat és una responsabilitat separada.

**PASS executat: sintaxi 26 PHP + 4 JS**, parseig/paths JSON i invariants estàtiques. Els models individuals/de lot i el paquet funcional UC107 **NO s'han executat**, ajornats al final. Cinc workflows del head 948475e2c531 fallen amb cinc jobs steps=[]; cap execució de proves acreditada. Dues migracions preparades, NO aplicades. REGAL/AMICS aparcats, criteri fiscal/preu TALLER i validació física no certificats. No merge, deploy, FTP, DDL o flags.

[Implementació, procedència i límits revalidats](https://github.com/orgmeriemprismacat-del/verifactu/blob/948475e2c53193938b207dc54d0fa2a4dfeb2087/documentacio/04-casos-us/UC-107/08-replay-privat-i-escriptors-compartits-2026-10-16.md). No presentar l'UC global com acabada per haver completat aquest lot candidat.
