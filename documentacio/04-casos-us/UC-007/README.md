# UC-007 · DESENVOLUPAMENT COMPLET A MAIN · 28/10/2026

**Recorregut intern F01–F07 i entrada AL16–AL18 DEV/TEST integrats i verificats a main `94a80d08f6ea42491c2eeb2452df22e2c1f03a6f`**, per [PR #1395](https://github.com/orgmeriemprismacat-del/verifactu/pull/1395). [Certificació vigent, SHA, recorregut i límits](2026-10-28-integracio-main.md) · [evidència postmerge](../../05-proves-i-evidencies/UC-007/2026-10-28-integracio-main/README.md).

19/19 blobs de compleció, 119/119 entrades del manifest i 8/8 auxiliars verificats estàticament; cap manca essencial de codi o integració identificada dins del perímetre. 69 paths exactes del lot i la resta de main preservada, inclosos UC128/UC031/UC053. **SUPERADES PARCIALMENT PER aquest tancament** les qualificacions de candidata/main pendent conservades a continuació. La matriu i els rebuts anteriors continuen fixant les seves fotografies de publicació.

Els **208 PASS/0 FAIL** de compleció i **81 PASS** del primer lot són evidència local prèvia vinculada als seus blobs, **no reexecutada** en aquesta integració. #444/#1376/#696 i els lints/regressions documentals ajornats es conserven. HISTORY PRE/PROD, Consulta alumne general i permisos externs mantenen el seu abast separat. Validació d'entorn pendent; sense desplegament, FTP, DDL, dades, flags ni serveis reals.

## Antecedent conservat · candidata anterior a l'autorització

# UC-007 · implementació completada en candidata · 28/10/2026

**Codi consolidat a #1395 per F01–F07 i AL16–AL18 en DEV/TEST; main PENDENT D'INTEGRACIÓ.** [Dossier vigent de compleció, criteris i límits](2026-10-28-desenvolupament-complet.md), [matriu de fitxers](2026-10-28-complecio-manifest.json), [commits i procedència publicada](2026-10-28-complecio-publicacio.json) i [208 casos nous PASS / 0 FAIL](../../05-proves-i-evidencies/UC-007/2026-10-28-complecio/results.json).

Resolts els defectes de proxy/UI, l'entrada de factura per matrícula i la disponibilitat històrica; afegits diagnòstic i exemple de configuració vigents. Canvis als fronts propietaris #945/#1363 i port selectiu preservant main. **SUPERADA PARCIALMENT PER aquest increment** la qualificació de manca de codi dels punts identificats al tall següent. Es preserven el criteri de certificació a main de DEC-GOV-UC-DEV i els ajornaments #444/#1376/#696. No s'ha fet merge, desplegament, FTP, DDL ni activació.

## Antecedent conservat · auditoria inicial del 28/10/2026

**UC OBERTA; consolidació acotada en branca.** [Recorregut actual, codi corregit, procedència i pendents](2026-10-28-auditoria-consolidacio.md), [manifest de fitxers](2026-10-28-manifest.json), [PR/dependències amb SHA](2026-10-28-dependencies.json) i [evidència de les proves noves](../../05-proves-i-evidencies/UC-007/2026-10-28/results.json).

Base reconsultada: main **ebc252d5fbe687741405b14262c1feddb821b272**. El lot corregeix els criteris de cerca, consolida la redacció d'errors de consulta i adapta el preflight de #219. Les peces ja integrades per #822/#939/#1177/#1362/#1369/#1373/#1377 es preserven. Els defectes de proxy/UI i dependències de Consulta alumne queden identificats als seus fronts, sense implementació competidora.

**SUPERADA PARCIALMENT PER aquest tall** la fotografia d'integració/recorregut dels antecedents següents. Històric conservat íntegrament; no es requalifiquen els seus PASS. Proves #444/#1376 i crash #696 expressament ajornades. Cap merge, deploy, FTP, DDL ni activació.

## Antecedents conservats

> **POSTMERGE VIGENT (18/10/2026):** `PrivateDocumentStore::readVerified` reforçat contra symlinks del fitxer i ancestres **integrat a main per [#1177](https://github.com/orgmeriemprismacat-del/verifactu/pull/1177)**, merge `1a584036647f73aec9477973264df85e5ef63125`. La fotografia inferior «candidat/no main» queda **SUPERADA PER #1177** quant a codi. Proxy INTRANET idèntic a main; 17/17 PASS històrics del propietari #876, no reexecució de suite completa. E2E, MySQL, HMAC/ACL/hosting, permisos i crash #696 **NO EXECUTATS/AJORNATS**. Sense FTP, DDL, flags, desplegament ni GO.

> **ESTAT DE LECTURA PRIVADA 18/10/2026:** el `PrivateDocumentStore::readVerified` reforçat contra symlinks interns i en directoris ancestres ha estat **PROMOGUT EN LA CANDIDATA** `integration/uc087-uc078-secure-download-20261018`, font propietària [#876](https://github.com/orgmeriemprismacat-del/verifactu/pull/876), blob `b07c8d0b7fc45966d037a384d6ce37fbcb5f462d`. El proxy `intranet/ajax/alumnes/sifFactures.php@fa0a317449b1de00a159991e89f029825be6790e` **ja era idèntic a main** i no s'ha copiat. [Recorregut i dependències UC078/13](../UC-078/13-integracio-descarrega-segura-2026-10-18.md) i [evidència](../../05-proves-i-evidencies/UC-078/2026-10-18-integracio-descarrega-segura-main.json). Els 17/17 PASS locals del runner propietari són sobre el mateix blob, **no reexecutats** en el conjunt. MySQL, HMAC/ACL HTTP, host, permisos/TOCTOU físic i crash #696 encara NO EXECUTATS / AJORNATS. **Codi no fusionat en aquest lot; no desplegat ni activat.** Aquesta nota SUPERA PARCIALMENT la fotografia de #876 sense deixar obsolet l'històric de UC007.

# UC-007 · Auditoria i consolidació del 14/10/2026

**Nou tall revisat:** `main@78e6878c15b86092f80fc294c69df74a97a77d6c`, comprovat de nou abans de publicar. **UC OBERTA / NO-GO d'activació i desplegament.**

- [Auditoria del recorregut, tres correccions, procedència, dependències i límits](2026-10-14-auditoria-consolidacio-consulta-documents.md).
- [Manifest de fitxers i SHA revisats](2026-10-14-auditoria-manifest.json).
- [Resultats executats i reproduccions negatives](../../05-proves-i-evidencies/uc007-read-boundary-20261014/results.json).

**Estat revalidat:** #822 està fusionada; les millores de família fiscal i lectura documental ja són a main. #219 està tancada sense fusió global; continua sent font de ports selectius. En aquest lot es recupera només el rebuig de documents buits i es corregeixen dues fronteres de cerca a l'adaptador canònic. Els canvis nous són de branca, no integrats ni desplegats per aquest lliurament.

**Proves d'aquest tall:** 52/52 casos nous sense BD i 5/5 tests existents del resolver sobre blobs Git exactes. No equivalen a MySQL, HTTP autenticat, navegador, SMTP, AEAT ni crash PDF. El crash de #696 continua ajornat expressament.

**SUPERADA PER l'auditoria del 14/10/2026:** només la fotografia d'integració i disponibilitat de consulta, paginació, família fiscal i proxies que figura als antecedents de 09–13/10. Es conserven els seus textos, SHAs i resultats datats; no s'hereten com a PASS d'aquest tall ni es revalida tot l'UML. Les restriccions operatives i els gates d'entorn no queden superats.

## Antecedent conservat íntegrament (fotografia anterior)

# UC-007 · Consultar factura, estat i document

> **Port selectiu 11/10/2026:** aquest dossier prové de l'auditoria #301. Els resultats i SHAs que conté són històrics. La incorporació del guard de rols al `main` no equival a E2E, preproducció ni autorització de cutover. Cal verificar sempre el HEAD actual.


**Tall de contrast:** 09/10/2026, `main@eda2f15fb6dc3bef8a3d78313e5f86b4d905e660` (codi versionat, no servidor).
**Estat:** PARCIALMENT VALIDADA; **NO-GO** de cutover/desplegament; **producció NO VERIFICADA**.

- [00 — Fitxa funcional, inventari i quatre estats](00-fitxa-quatre-estats-i-inventari.md)
- [01 — UML ACTUAL DESENVOLUPAT / FINAL i traçabilitat per acció](01-uml-i-tracabilitat.md)
- [02 — Proves, evidències, decisions de reorganització i gates](02-proves-evidencies-i-gates.md)

## Continuïtat, sense reiniciar l'auditoria

- [PR #135](https://github.com/orgmeriemprismacat-del/verifactu/pull/135): **fusionada**, auditories i primeres correccions UC-007.
- [PR #191](https://github.com/orgmeriemprismacat-del/verifactu/pull/191): **fusionada**, consulta i relacions de rectificatives.
- [PR #219](https://github.com/orgmeriemprismacat-del/verifactu/pull/219): **oberta / draft / divergent**, amb 59 fitxers de 5 àrees, incloent rutes documentals anteriors a la reorganització. **No fusionar sencera**; portar només peces revisades, amb proves.
- Les fitxes i UML previs són **històrics de consulta, no documentació automàticament vigent**: `documentacio-pendent-validacio/06-fitxes-funcionals/uc-007.md`, `documentacio-pendent-validacio/07-uml-integrat/uc-007-*.md`.
- Components intranet comuns de `intranet/` incorporats per UC-001 **es reutilitzen**: no duplicar-los. `original/` immutable, `codi-drive/` còpies contrast, `sif/` nucli existent.
- Aquesta branca de continuació només modifica un guard SIF compartit, el seu test i aquest dossier; no substitueix els adaptadors navegador i no promou els canvis de #219 en bloc.

Les vies externes alumne/empresa **UC-102/126** i l'acceptació E2E d'**AL-16/17/18** no es donen per implementades ni desplegades per la sola existència dels seus dissenys.

## Lot 2 independent — consulta/paginació i rectificatives

- [PR #321](https://github.com/orgmeriemprismacat-del/verifactu/pull/321): port selectiu des de #219 de cerca per lots **amb projecció abans de `has_more`**, `offset` intern i resolució transitiva de família A → R1 → R2. **Quatre fitxers; DRAFT; cap merge ni desplegament.**
- Evidència de codi i riscos: [control del lot 2](../../../00-control/04-auditories/uc-007-paginacio-i-rectificatives-2026-10-09.md) (el document només apareixerà a main quan s'integri el lot 2; vegeu la branca de la PR #321 mentre sigui draft).
- Els tests nous són **presents**, no **executats** en MySQL/CI. Falta auditar el cost d'escaneig, estabilitat d'`OFFSET` sota concurrència i visibilitat de branques laterals de rectificatives. No donar la UC per validada ni canviar les dates de desplegament.
