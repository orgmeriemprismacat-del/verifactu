# UC-116 · Revalidació documental de `main` i gates d'Intranet (20/10/2026)

**Tall Git inspeccionat:** `main@2e896a69ed75921cf65d157b1264f8590341eec5`. **Tipus:** addenda de traçabilitat/documentació (no modificació de codi ni nova decisió funcional). **Estat:** fitxa, UML i activitats ja consolidats en `documentacio/` per [#1132](https://github.com/orgmeriemprismacat-del/verifactu/pull/1132), merge `4373d23079c819a4cda4d4c48468ed105eaf46a3`; **nucli UC-116 integrat**, però **NO-GO operatiu**. Aquesta addenda és posterior als dossiers 20–22 del 17/10 i no reescriu els seus SHA històrics.

## 1. Fonts de governança i decisions

- [AGENTS.md](../../../AGENTS.md) i [protocol de decisions](../../../00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md): separar `DOCUMENTAT / IMPLEMENTAT / PROVAT / VERIFICAT / DESPLEGAT`. Una PR draft no equival a `main`.
- [Registre canònic de decisions](../../../00-control/01-governanca/registre-decisions.md) i [DEC-UC116-CONSULTA-HISTORIC-DESCOMPTES-2026-10-17](../../../00-control/01-governanca/DEC-UC116-CONSULTA-HISTORIC-DESCOMPTES-2026-10-17.md): Gestió, Facturació i Secretaria poden consultar les metadades comercials i històrics sota ACL; això **no** dona dret a llegir bytes ni a decidir, cobrar o generar `UC116_DOC` per als historials.
- Les decisions històriques `DEC116-01…05` i la política pendent de document mínim, excepcions de retenció i dia sense homòleg al tercer mes no es converteixen aquí en noves aprovacions. Conservem la política de bloqueig de purga quan `DELETE_AFTER=NULL`.

## 2. Reconciliació de codi, PR i procedència

| Element | Evidència inspeccionada a `main` | Classificació |
| --- | --- | --- |
| Captura WEB privada | `web/ajax/uc116-submeter-justificant.php` blob `a3b772475bb7fa6b3c97ce73097ed960439a5fce` | **INTEGRAT**. Precondicions del rebut UC-107 V2, categoria 5–8, no pagament, límit de 2 MiB i `finfo` segons fitxa; no és prova HTTP real |
| Frontera PAY/SIF | `sif/public/api/discount-evidence/enrollment.php` blob `342986cd66ba15a5d667773dac44e440c33b6feb` | **INTEGRAT**. API interna, no prova de configuració HMAC/SSL d'entorn |
| Secretaria | `intranet/uc116-justificants.php` blob `4d181a3b126dbe32dc79504ea4e64fc0b11901cc` | **INTEGRAT**. Pantalla protegida, no consta flag/grant real activat |
| Consulta directa i cerca acotada | `intranet/alumnes-mostrar-alumne.php` blob `7c047b7323a5b29e09ae98c31d4a3b7f4974324b`; `intranet/ajax/alumnes/uc116ResumDescompte.php` blob `8e96d1cab7ffdddf08c38cdb4496d64b9a1af69d`; `intranet/js/uc116-descompte-consulta.js` blob `5bddcbebbdfb77a6c4e67f93351677a55a53fdec` | **INTEGRAT a main per #1122**: `detail`, `history`, `search_document` (document exacte) via POST + CSRF/rol. Diàleg read-only `#uc116-discount-readonly-dialog` separat de `#modalConsultaInformacio` |
| Consulta general i modal/editor legacy | `intranet/js/general_v5.js`, `intranet/js/alumnes-mostrar-alumne.js` i `intranet/ajax/alumnes/mostraModalConsultaInformacio.php` **absents a main** en el tall | **NO INTEGRAT**. Fonts promocionades només a [#1130](https://github.com/orgmeriemprismacat-del/verifactu/pull/1130) (`DRAFT`, HEAD `79c195e73bb5dd852f5c3429751bba34c4b0efcf`, reconciliat contra aquest mateix `main`). Els fitxers de la branca no són deployables pel sol fet d'existir |
| Intercepció de `save` / `save-send` del modal antic | Guard i contractes propietaris d'[UC-002 #1167](https://github.com/orgmeriemprismacat-del/verifactu/pull/1167), HEAD `8c9d796902847a46f5f500d3494e7b62d26f8416` | **NOMÉS BRANCA / DRAFT**. No reactivar GET legacy ni assumir que les notes, l'outbox o el cobrament estan resolts |

**Estat històric superat en un aspecte concret:** el [dossier 21](21-consulta-alumne-modal-segur-2026-10-17.md) i la descripció d'origen de [#1122](https://github.com/orgmeriemprismacat-del/verifactu/pull/1122) parlaven de «candidata/no merge» en el seu tall de treball. **#1122 consta fusionada a `main`** en aquesta revalidació; la consulta acotada segura és part del codi integrat. La mancança del cercador/modal/editor **general** continua en el front #1130, i la seva barrera de mutadors antics continua a #1167. No confondre els dos diàlegs ni passar permisos UC-116 als fluxos UC-002/UC-106.

La [fitxa v3](../../06-fitxes-funcionals/uc-116.md), l'[UML integrat](../../07-uml-integrat/uc-116-custodiar-evidencies-descompte.md), les [activitats ACTUAL/FINAL](../../07-uml-integrat/uc-116-activitats-pagines-justificants-actual-final.md) i el [registre de promoció d'originals](22-promocio-documental-fitxa-uml-2026-10-17.md) mantenen intacta la seva baseline del 17/10. Aquesta addenda n'actualitza l'estat de dependències; no atribueix a `main` el JS/endpoint de #1130 ni el guard #1167.

## 3. Recorreguts que la documentació ha de distingir

1. **P01–P02 WEB:** tipus documentals 5–8; matrícula COMMITTED amb IDs/credencial UC-107 V2; upload privat separat amb verificació servidor. Fallada després de COMMITTED = **matrícula existent**, prova pendent; no duplicar inscripció, no cobrar ni fer SMTP amb el justificant.
2. **P03 Secretaria:** llegir evidència privada i decidir són capacitats diferents, amb autorització per expedient/actor/acció; hash/bytes vinculats i revisió manual. Decisió pendent o error de projecció = checkout bloquejat; denegació = oferta AP/ordinària amb acceptació expressa i cap càrrec automàtic.
3. **P04 Intranet – consulta limitada integrada:** `detail` d'ID, `history` i `search_document` amb document exacte (6–20 caràcters admesos, fins a 20 selectors, doble ACL per la cerca). Respostes només amb dades comercials de lectura; els històrics 5–8 **no són prova custodiada**. El diàleg UC-116 no és el modal de gestió econòmica.
4. **Consulta / Modifica alumne general:** sidebar, JS històric, modal antic, editor i mutadors pertanyen a la reconciliació Intranet/UC-002 i altres UC. **No operatiu com a recorregut general complet** mentre #1130/#1167 i dependències no estiguin integrades i verificades.
5. **Retenció i recuperació:** inspecció de bytes/hash, holds, `DELETE_AFTER`, journal i purga verificable; cap neteja destructiva sense política aprovada, prova d'entorn i autorització.

## 4. Matriu de verificació per a la campanya final (PENDENT, no executada en aquesta addenda)

| ID | Escenari | Oracle/criteri d'acceptació |
| --- | --- | --- |
| U116-V01 | Tipus 5/6/7/8 i credencial V2 coherent | Document privat associat a `ID_INSC/IDPAG` i expedient únic; cap URL pública, factura o correu amb bytes |
| U116-V02 | Fitxer buit, MIME fals, mida superior a 2 MiB o sol·licitud d'altri | Rebuig server-side, sense dret validat, efecte econòmic ni custòdia fictícia |
| U116-V03 | Pujada falla després de matrícula COMMITTED / replay | Matrícula preservada, reintent idempotent amb mateix vincle i sense grants indeguts |
| U116-V04 | Secretaria aprova, denega o decideix sense READ/DECIDE | ACL independent per acció, traça i projecció recuperable; cap cobrament mentre pendent |
| U116-V05 | Denegació amb/sense dret Alumne PrisMa | Oferta corresponent i acceptació explícita; no CHARGE, factura o recàlcul client unilateral |
| U116-V06 | Gestió/Facturació/Secretaria i usuari sense rol | Històric visible només amb rol; cap byte/URL/hash/DNI/acció de decisió/cobrament |
| U116-V07 | Cerca exacta per document i consulta d'ID | Permís de pàgina addicional, màxim 20 selectors, diàleg read-only independent; CSRF i sessions deneguen accés indegut |
| U116-V08 | Modal general amb script/endpoint antic | Fins a integrar #1130 + #1167, no marcar GO ni habilitar `save`/`save-send` GET o cobrament |
| U116-V09 | Hash divergent, orfe, hold, data de purga no calculable | Inspecció/recuperació auditables, fail-closed, sense destrucció irregular de bytes |
| U116-V10 | DEV/PRE amb BD i fronts coordinats | HMAC HTTPS, esquema/engines/ACL, worker, notificacions i checkout verificats amb evidència per entorn abans de GO |

**Tests versionats que poden servir de punt de partida, però no s'han executat ara:** `web/tests/uc116_legacy_upload_closed_test.php`, `web/tests/uc116_legacy_upload_v2_wiring.test.cjs`, `intranet/tests/uc1120-safe-readonly-modal.test.cjs`, `intranet/tests/uc116-discount-summary-pure.php`, `sif/tests/run-uc116-checkout-provenance-pure.php`, `sif/tests/run-uc116-review-retention-pure.php`. Existència del fitxer de prova ≠ PASS; fake PDO ≠ MySQL real.

## 5. Gate de tancament i límits

**Documentat:** fitxa/UML/activitats consolidats per #1132 i aquesta revalidació. **Implementat a main:** nucli i consulta acotada UC-116 (#1117/#1118/#1119/#1122). **Només en branca:** consulta general legacy #1130 i barrera de mutadors #1167. **Provat en aquesta continuació:** cap suite executada. **Verificat:** lectura estàtica de GitHub, estats de PR, blobs i existència/absència de paths al SHA fixat. **Desplegat:** no acreditat.

Abans de qualsevol declaració de GO, requereix, separadament, validació de la política de prova mínima per tipus 5–8, retenció/excepcions/final de mes, `inscripcions` InnoDB i migracions aplicades i comprovades, permisos/grants personals reals, claus/flags i roots privats, HTTP/HMAC, navegador/CSRF, reintents i projecció, guards de Redsys, notificacions SMTP, purga/restauració i E2E DEV/PRE. Sense evidència d'operació no s'autoritza PROD.

**Abast real d'aquesta continuació:** exclusivament `documentacio/`; no modificar `original/`, `codi-drive/`, SQL, scripts PHP/JS, PR funcionals, flags, grants, cron, FTP ni desplegaments.
