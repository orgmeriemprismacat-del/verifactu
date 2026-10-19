# UC-036 · Descàrrega documental al modal INTRANET — estats i ID

**Revalidació de codi:** 19/10/2026. **Base exacta:** `main@2e896a69ed75921cf65d157b1264f8590341eec5`. **Abast propi:** només `intranet/js/alumnes-factura.js`, una regressió JS sense servidor i una CI focalitzada. No es toca el PDF fiscal, el worker, les bases de dades, la custòdia ni el codi de les PR integrades.

## Fonts i decisions vigents

- `AGENTS.md` i `00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md`: no restaurar `original/` ni `codi-drive/` ni assumir proves d'entorn per l'existència de classes.
- `DEC-UC078-FORMATS-2026-10-16-01` i fusió #1170: per al destinatari, PDF amb QR incorporat; XML de registre AEAT separat, no Facturae/XML ni PNG QR independent.
- #1177 i #1178 **fusionades a main**: codi `InvoiceDocumentAccessService.php@b9d7641ffa1d684f978fcf8c7671eff0b80acba7` només permet `READY|ARCHIVED`, i `DocumentDownloadId.php@cf176e66eaf32766dbe02c658b9734b73e9cdc2e` exigeix identificadors decimals canònics 1…2147483647. Les PR propietàries #923/#876/#921 estan tancades **sense merge directe** perquè se n'ha promogut el codi per #1177. **SUPERADA PER aquestes integracions** qualsevol descripció històrica que encara les situï com a pendents.
- `InvoiceReadRepository::findDocumentMetadata` retorna `ID, UUID_FACTURA, TIPUS, ESTAT, CREATED_AT`; la UI només ha de reflectir disponibilitat i no conferir autorització. L'ACL FULL i la verificació SHA romanen al SIF.

## Defectes de la vista reproduïts sobre main

A `intranet/js/alumnes-factura.js@80f805aecb14823ff73788acb8626c626d9ab8ec`, el modal ofereix el botó «Descarregar» per `CREATED` tot i que l'API retornaria 503. A més, feia `parseInt(doc.ID, 10)` i acceptava valors no canònics (p. ex. `'1abc'`, `'01'`, decimals, desbordaments) a la presentació; alguns valors nuls/negatius quedaven sense indicador «No disponible». Això és un **desajust de UX i contracte d'entrada**, no una evidència de bypass HMAC/ACL.

## Correcció acotada

El nou JavaScript `intranet/js/alumnes-factura.js@daf5fe96eaaafc4fa964873181ef10512a23c21c`:

1. Només mostra el botó quan `ESTAT` és exactament `READY` o `ARCHIVED` després de normalitzar majúscules.
2. Valida l'ID **abans de renderitzar el botó** com a enter decimal canònic entre 1 i 2147483647, sense `parseInt` prematur.
3. Mostra «No disponible» quan l'estat o l'ID no és correcte.
4. Manté inalterats el flux POST, la política FULL del backend, el `SIF_UC080_DOCUMENT_ENABLED` i els controls fiscals.

No es retorna cap nou artefacte ni s'activa un tipus XML/PNG que no estigui aprovat.

## Proves i resultat reproduït

S'han executat **20 casos directament sobre la funció real `uc007RenderFacturaSif`**, extreta de cadascun dels dos blobs GitHub de JS, en V8 aïllat amb helpers de visualització simulats; sense DOM real, navegador, HTTP, sessions, MySQL ni secrets.

| Versió | PASS | FAIL |
|---|---:|---:|
| `main@80f805aecb14823ff73788acb8626c626d9ab8ec` | 9 | **11 esperats** |
| candidat `daf5fe96eaaafc4fa964873181ef10512a23c21c` | **20** | **0** |

Casos: `READY`/`ARCHIVED` vàlids; `CREATED`, `PENDING`, `RETRY`, `ERROR`, buit i desconegut; `1`, `2147483647`, `01`, `1abc`, `2147483648`, espais, decimal, fracció, zero, negatiu, null i booleà.

Nou runner versionat: `intranet/tests/uc036-document-download-ui.test.cjs`, que localitza i executa el **renderer canònic del fitxer de l'arbre** amb `node:vm`; workflow nou `.github/workflows/uc036-document-ui.yml` amb lint JavaScript i runner. **No s'afirma execució del workflow remot ni del runner sobre checkout complet fins obtenir-ne els passos/exit code**. Les 20 comprovacions V8 sobre bytes de GitHub sí s'han executat.

## Accions posteriors i límits

- Revisar que el JS desplegat a la INTRANET correspongui al manifest de release i no es serveixi una còpia o asset antic. **No FTP/desplegament en aquesta tasca**.
- Validar amb sessió real el botó només per documents READY/ARCHIVED, la denegació de rols MINIMAL, els errors 403/409/503 i la descàrrega de bytes hash-verificats; **proves d'entorn encara NO EXECUTADES**.
- El PDF/QR òptic final, MySQL/concurrència, SMTP, AEAT i crash #696 es mantenen en els fronts i runbooks que els pertoquen. No reiniciar `document_job` ni reemetre factures per un error de presentació.
- Aquesta correcció de modal no acredita per si sola l'acceptació global UC-036 ni l'operació en producció.

## Revalidació de la regressió versionada i CI de GitHub

La prova versionada `intranet/tests/uc036-document-download-ui.test.cjs@21a51ba0be46524ed9fba4ca65831a50fd2fc169` també s'ha **executat amb les dues fonts JS GitHub exactes en V8**, amb adaptadors aïllats per `node:fs`, `node:path` i `node:vm` (no és una invocació nativa de Node sobre un checkout complet). Ha acabat amb **exit 1 esperat: 9 PASS/11 FAIL** contra main i **exit 0: 20 PASS/0 FAIL** contra el blob corregit. Això valida el contingut publicat del runner i el comportament de la funció real, no un navegador.

**PR propietària d'aquesta continuació:** [#1183](https://github.com/orgmeriemprismacat-del/verifactu/pull/1183), oberta en estat DRAFT. CI GitHub del commit inicial: [run 39316590722](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/39316590722), job `uc036-document-ui` (118279547306), conclusió `failure` però `steps=[]`. **No hi ha cap PASS/FAIL funcional de Node acreditat per GitHub Actions**; les comprovacions V8 locals es registren separadament.

El codi propi es limita a la presentació del modal; les PR propietàries de SIF #1170/#1177/#1178 ja estan incorporades a main i no s'han modificat.

## Validació de l'asset real de la pàgina INTRANET

El fitxer `intranet/alumnes-factura.php` de main carregava `/js/alumnes-factura.js?v=80f805aecb14823ff73788acb8626c626d9ab8ec`. Això hauria pogut mantenir el JavaScript antic a la memòria cau, fins i tot després de publicar la correcció.

El nou fitxer `intranet/alumnes-factura.php@ce4886742b087eae8c02351a18b9d8542081e42b` fixa l'asset al blob **exacte** `daf5fe96eaaafc4fa964873181ef10512a23c21c`, que coincideix amb `intranet/js/alumnes-factura.js` a la candidata. **PASS estàtic**, una sola referència i hash igual al blob GitHub.

S'ha afegit `intranet/tests/uc036-document-asset-pin.test.cjs@a0b2429095e73b91be97068bfc8c7c34fe8d37a5`, que calcula el hash de blob Git sobre els bytes del JS i exigeix que la pàgina declari el mateix valor; el workflow UC036 executarà també aquest test i `node --check`. **La prova Node nativa del nou test i la CI continuen NO EXECUTADES/NO ACREDITADES**: el resultat PASS actual és la comprovació directa del par de blobs remots.

Aquest canvi tampoc no habilita el gate `SIF_UC080_DOCUMENT_ENABLED`, no modifica cap ruta fiscal ni pressuposa una pujada al hosting.
