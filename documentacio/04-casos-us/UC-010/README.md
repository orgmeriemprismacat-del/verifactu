> **Topologia actualitzada 05/11/2026:** DEV `https://intranet-dev.prisma.cat/`, PRE `https://intranet-pre.prisma.cat/`. Les notes històriques inferiors de prefixos en un host compartit són **SUPERADES** per [DEC-ENV-INTRANET-SEPARATE-ROOTS-2026-10-30-02](../../../00-control/01-governanca/DEC-ENV-INTRANET-SEPARATE-ROOTS-2026-10-30-02.md). L'override `SIF_INTRANET_BASE_URL` amb prefix antic es rebutja; no hi ha fallback. Cap login, cookie o HMAC real acreditat sense proves d'entorn.

# UC-010 — governança de configuració i versió del SIF

> **Continuació 04/11/2026 — PAY-DEV sense SSH:** [diagnosi HTTP temporal de només lectura i procediment](2026-11-03-paydev-readonly-check.md). **17/17 proves PHP 8.4.24 natives sintètiques superades** amb els dos blobs Git exactes ([rebut](../../05-proves-i-evidencies/UC-010/2026-11-04-paydev-readiness-php84-17-native.json)); **Codi i proves integrats a `main` el 04/11/2026** per la [PR #1516](https://github.com/orgmeriemprismacat-del/verifactu/pull/1516), commit `6d0d9ea9635f2610aea0e1273fd08eec6cd2b7b9`. **No desplegats a PAY-DEV** i sense autorització per activar versions ni executar migracions. Es prova el gate d'host, token, entorn, esquema i UUID del servidor; les migracions i activacions continuen explícitament no autoritzades. L'estat de la PR #873 és ara **fusionada a `main` el 30/10/2026**; les notes que la descriuen com a draft són fotos anteriors. Validació MySQL/FTP/hosting pendent.


> **Topologia real intranet DEV/PRE confirmada 30/10/2026:** `intranet-pre.prisma.cat/intranet-dev/` i `intranet-pre.prisma.cat/intranet-pre/` són dues instal·lacions separades sota el mateix host. El SIF valida host i path exactes i els recursos de la pantalla intranet són relatius al prefix; cap domini DEV inventat. [Decisió](../../../00-control/01-governanca/DEC-ENV-INTRANET-SHARED-HOST-2026-10-30-01.md). Els tests i la verificació del hosting/sessions romanen separats del deploy.

> **Auditoria premerge 30/10/2026:** [dictamen de revisió del codi i condicions de fusió](2026-10-30-auditoria-premerge.md). Cinc problemes de codi/proves/CI detectats i corregits a la PR #873; 60/60 regressions PHP natives sobre fonts Git exactes i 68/68 casos V8 simulats. **GO tècnic condicionat només per integrar codi**, pendent d'autorització de merge i tractament de la CI sense runners; NO-GO independent per a migració, activació i hosting. [Evidència](../../05-proves-i-evidencies/UC-010/2026-10-30-auditoria-premerge-60php-68v8.json).

> **Revisió de tancament del desenvolupament 30/10/2026:** [matriu de recorregut executable, proves reals i dependències](2026-10-30-revisio-completitud-candidata.md). El codi de governança és completat en candidata #873 a l'abast revisat, però encara no certificat com a `DESENVOLUPAMENT ACABAT` a `main` segons la decisió DEC-GOV-UC-DEV-2026-10-16-01. No confondre els 51 PASS previs amb els nous casos encara pendents d'execució nativa, ni els assajos de #1410 amb una migració al hosting.

> **Dependència actualitzada 30/10/2026:** la PR [#1410](https://github.com/orgmeriemprismacat-del/verifactu/pull/1410), head `76061595d66387fed6041427ac7b5bb67ebd7620`, qualifica **únicament en laboratori** el prefix canònic SIF **1–37**. Resten **51 migracions** per qualificar; el pas **38** exigeix substituir un `CHECK` i **no** queda autoritzat per la decisió anterior limitada a triggers. Aquest text **supera parcialment** els recompte antics 14/20/26 i 74/68/62 pendents; no hi ha migració aplicada a DEV/PROD per aquesta PR UC-010.

> **Consolidació d'escriptures UC-010 (30/10/2026):** la candidata [#873](https://github.com/orgmeriemprismacat-del/verifactu/pull/873) inclou comprovacions d'ACK i readback complet per als tres repositoris canònics (alta de candidata, declaració i activació), recuperació davant errors SQL silenciosos i comparació completa de manifest/schema-checks durant la transacció. [51 proves PHP 8.4 natives (38+13), 0 FAIL, 15 blobs Git verificats](../../05-proves-i-evidencies/UC-010/2026-10-30-pdo-guard-51-casos-natius.json). **No és validació d'un MySQL real, del servei complet o d'un hosting.** El nucli integrat a main és el tall anterior de #814; el nou hardening continua EN BRANCA, pendent de verificació i integració.

> **Hardening del journal i el punter ACTIVE (30/10/2026):** la PR #873 comprova explícitament ACK SQL, cardinalitat del `UPDATE sif_version_state` i lectura posterior coherent del journal d'activació. [20/20 regressions PHP 8.4 natives sobre 11 blobs Git exactes](../../05-proves-i-evidencies/UC-010/2026-10-30-pdo-activation-ack-php84-native.json). Les mateixes proves contra els repositoris originals són 4 PASS / 16 FAIL. És un test amb PDO simulat i `TransactionRunner` real; **sense MySQL8 real ni prova de rollback físic**. PR DRAFT, sense desplegament.

> **Dependència de migració actualitzada (30/10/2026):** la PR #1410, HEAD c21cf98d8fbe05d3713538514cc7fce15eb71151, documenta la qualificació **exclusivament en laboratori aïllat** del prefix SIF **1–26**. Resten **62 passos**; els passos 27–37 continuen en desenvolupament/qualificació i el pas38 planteja una substitució de CHECK no coberta per l'autorització limitada de DROP TRIGGER (EXEC17). Aquesta nota **SUPERA PARCIALMENT** els recomptes històrics 1–14/1–20 i 74/68 pendents, sense atribuir migracions reals a DEV/PROD. [PR #1410](https://github.com/orgmeriemprismacat-del/verifactu/pull/1410).

> **Actualització del 30/10/2026 — integritat final UC-010:** la candidata #873 torna a inspeccionar el release després de registrar candidata i auditoria, i en activar comprova la concordança del document aprovat amb els bytes físics abans de canviar l'estat. Després d'escriure la cadena d'activació/auditoria, revalida tant release com document abans del COMMIT. [10/10 proves pures PHP natives amb blobs Git verificats](../../05-proves-i-evidencies/UC-010/2026-10-30-evidence-snapshot-final-php84-native.json); la transacció completa/rollback MySQL **encara no s'ha provat**. [Dossier detallat](2026-10-29-implementacio-panell-i-frontera-migracio.md). Cap SQL, flags, merge o desplegament.


> **Backend UC-010 (29/10/2026):** el servei torna a validar el runtime dins la transacció abans de registrar una candidata i el PDF responsable (ruta, hash i mida) abans i després de la persistència de la declaració. La clau idempotent d'una versió ja registrada manté el replay. [Evidència PHP nativa: 8/8 amb blobs exactes](../../05-proves-i-evidencies/UC-010/2026-10-29-evidence-snapshot-php84-native.json). El servei complet i la transacció MySQL no s'han executat en aquest muntatge; PR #873 encara DRAFT i sense desplegament.

> **Actualització de desenvolupament 29/10/2026:** [implementació i regressions del canal](2026-10-29-implementacio-panell-i-frontera-migracio.md). La PR #873 reutilitza el gestor de #814 i inclou 62 regressions DOM/fetch V8 [evidenciades sobre els blobs exactes](../../05-proves-i-evidencies/UC-010/2026-10-29-panel-v8-62-casos.json); no equivalen a `node --test` o PHP natius. **Dependència actualitzada:** la PR #1410 ha qualificat en laboratori el prefix SIF 1–20, inclòs el pas15, sota [l'aprovació estricta EXEC17](../../../00-control/01-governanca/EXEC-MIGRACIO-TRANSICIONS-TRIGGERS-LAB-2026-10-29-17.md). Resten68 passos; el límit és ara21, no15. Sense autorització per executar SQL a DEV/PROD ni activació, deploy o merge. Aquesta nota **SUPERA PARCIALMENT** només el bloqueig del pas15 expressat al tall anterior.

**Tall revalidat: 14/10/2026. UC PARCIAL; NO-GO operatiu.**

El [dossier d'auditoria i consolidació del canal](2026-10-14-auditoria-canal-recuperacio.md) fixa l'abast, els SHA, el recorregut real, el contrast de procedència, les correccions i les proves d'aquest lot. No acredita la UC completa ni producció.

## Estat vigent d'aquest tall

`main` revisat: `78e6878c15b86092f80fc294c69df74a97a77d6c`. La PR #814 consta **fusionada** el 13/10/2026, merge `7008736953a67f96e3ed4699f65ad21dc483f954`, head `ffd2332efa8e74f5f5f0a3882fcbed6568e40c63`. El codi reconciliat UC-010/UC-011 ja és a main; no se'n dedueix l'aplicació física de migracions.

El llançador canònic ja existeix a `intranet/`, amb millores respecte de `codi-drive/intranet-actual/`. El gate compartit UC-008 continua desactivat per defecte i només admet DEV. La seva presència no demostra un canal autònom ni TEST/PRE/PROD disponibles.

El lot `audit/uc010-canal-recuperacio-20261014` corregeix la resposta i recuperació de `sif/public/sif/versions/app.js`, adreça el test al canal canònic i incorpora proves pures. És **implementació en branca**, no integrada pel fet d'existir aquest document. Resultat local: **25 proves Node + 12 PHP PASS**, més reproducció/correcció del literal PHP i sintaxi acotada. MySQL, HTTP real, navegador real i hosting: **NO EXECUTAT**.

## Històric i vigència

**SUPERADA PER aquesta revisió**, exclusivament quant a l'estat d'integració de #814, les rutes canòniques del llançador i el lot de recuperació: la presentació anterior que situava el hardening només a #212/#320 i afirmava que el llançador no s'havia consolidat. No se superen les condicions pendents de BD, backup, autorització, fiscalitat o entorn.

El [README històric fins al 13/10](README-historic-fins-2026-10-13.md) conserva **íntegrament el blob anterior** `948a6cc62c0c01f8ec0ac79c3561775eec998a10`, sense reescriptura ni canvi dels enllaços relatius. Els seus estats PR són els dels talls històrics, no l'estat actual.

Es mantenen, sense promoció ni acceptació en bloc:

- [Fitxa funcional i regles UC010-R](uc-010-fitxa-funcional.md), [casos/UML](uc-010-gestionar-configuracio-versio.md), [classes](uc-010-classes-actual-final.md), [seqüències](uc-010-sequencies-actual-final.md) i [activitats](uc-010-activitats-pagines-actual-final.md).
- [Consolidació #320/#474](2026-10-13-consolidacio-migrations-320-474.md) i el seu [manifest de procedència](2026-10-13-consolidacio-migrations-320-474-manifest.json). Les 88 proves que hi consten són antecedent, no reexecució d'aquest lot.
- [Gate i recuperació de migracions](02-gate-migracions-i-recuperacio-2026-10-09.md), [prova PDO històrica](03-evidencia-guard-pdo-aillat-2026-10-10.md) i [preflight de migracions](04-preflight-migracions-readonly-2026-10-10.md).

No s'ha fet merge, desplegament, FTP, migració, enviament de correu ni activació de flags en aquesta auditoria. El tancament funcional exigeix encara evidència d'entorn i validació de les dependències descrites al dossier nou.
