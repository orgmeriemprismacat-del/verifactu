# UC-076 — Tancament de la implementació i integració autoritzada

> **Addenda de reauditoria, 28/10/2026 — SUPERADA PARCIALMENT la conclusió general de «cap pendent de codi»:** l'[auditoria nova UC-031](../UC-031/README.md), sobre main ebc252d5fbe687741405b14262c1feddb821b272, conserva la integració i els PASS històrics documentats a continuació, però reprodueix el bloqueig REJECTED/DEAD_LETTER abans de preview i una discrepància de marques d'alta inicial rebutjada. La continuació de cua també requereix el front UC-077/054. Vegeu [proves, fitxers i dependències F-01/F-02/F-03](../UC-031/02-auditoria-proves-i-dependencies-2026-10-28.md). El recorregut complet de rebuig/recuperació no queda certificat per aquest tancament anterior. Cap canvi de política, flags o desplegament s'autoritza amb aquesta addenda.



**IMPLEMENTACIÓ TANCADA I INTEGRADA A MAIN.** PR [#1332](https://github.com/orgmeriemprismacat-del/verifactu/pull/1332) fusionada el26/10/2026,22:06:28UTC; commit `c9c055b642502ceab7777dc7256348061e807a30`. Arbre integrat `13b0b58ffa69faf0ecac1d08bfea6a02fc518a3e`, idèntic al publicat i verificat a main. [Rebut de verificació](../../05-proves-i-evidencies/UC-076/2026-10-26-main-closure/main-integration-verified.json). Cap pendent de codi per al recorregut auditat; configuració efectiva, entorn, validació fiscal i desplegament continuen pendents. Les fotografies anteriors es conserven com a històric.

L'abast implementat és la subsanació del registre quan la factura expedida immutable és correcta. La modificació de la factura correspon al classificador i UC-005/altres resolucions; aquesta UC no autoritza alterar imports, titular, pagaments ni efectes comptables de la factura.

## SHA, fonts i integració

Revisió inicial de `main@46da43261aa29de0360ac4d99bf7830c6a7c5e6a`; candidata compartida #1332 `2ad35a6dd94f307cb67fa7060c026b0f552cf28d`, arbre `ba8aeae980536f3b4458de874683600ce50157a4`, reconstruït i verificat exactament. S'han consultat AGENTS, registre/protocol, decisions UC-074/075/076 i els dossiers i PR relacionats.

#1316 `8e888c791caeab0a881b5202a217b3f07411905b` conté el backend aprovat i el consumidor especialitzat. #1333 `3eb803f4afe9c1358d36ea2b6d21f5762ed3db10` conserva l'origen de l'entrada comuna. El circuit UC-074 actual és ja integrat al main revisat. La candidata compartida UC-075 ha reconciliat aquest circuit amb el writer aprovat de totes dues UC: s'utilitza exactament aquesta implementació, sense publicar l'adaptador concurrent provisional de l'auditoria UC-076.

Autorització expressa de fusió: [DEC-UC076-FUSIO-2026-10-26-02](../../../00-control/01-governanca/DEC-UC076-FUSIO-2026-10-26-02.md). La prova definitiva d'integració és #1332 fusionada i aquest arbre present a `main`; una versió d'aquest document en branca no acredita la fusió. La PR publica el SHA de merge verificat.

## Reconciliació final amb main nou

Abans de publicar s’ha reconsultat `main@bf529eff422da73372b4441a9e2944f9456cd4b8` (UC-020 #1317 i UC-047), reconstruït amb arbre exacte `256b3ec4e98399d991585df10d1b115035e3aa47`. Fusió local de les dues ascendències sobre main46 sense conflictes. Registre i manifest PAY combinats, sense perdre els canvis integrats. Procedència revalidada després d’aquesta composició; política i activacions intactes.

## Recorregut real

1. Intranet `factura-tractament.php`, `invoice-treatment-review.js`, `invoice-fiscal-case.js` i `ajax/alumnes/sifCasFiscal.php` comuniquen amb el circuit de cas fiscal UC-074. El classificador preserva la distinció entre correcció de factura, registre i cap efecte fiscal.
2. PAY `public/api/factures/classify-correction.php` executa `FiscalCorrectionCaseRuntime`, `FiscalCorrectionCaseService`, `FiscalCorrectionCaseSource`, repositori i executor. El cas congela proposta/font/fingerprint; la confirmació i l'inici d'execució es persisteixen a `sif_audit_event` abans del writer independent. Confirmació caducada, actor incorrecte, canvi de font/política o rols no permesos impedeixen executar.
3. Per SUBSANACIO, `FiscalSubsanationFrozenInvoiceSource` reconstrueix el registre des de `factura.PAYLOAD_JSON` i el snapshot/hash d'emissió, comprova identitat i consistència. No copia l'error de l'ALTA anterior ni accepta camps fiscals arbitraris del navegador.
4. L'executor compartit aprova amb `FiscalRecordUc074ApprovalService`, genera una classificació canònica persistent i invoca `FiscalRecordService::createApprovedSubsanationByUuid`. Gates d'aprovació/execució, rols independents, tipus i causes permeses són obligatoris; el writer legacy continua denegat per defecte. Només el capability TEST explícit continua disponible als models de prova aïllats.
5. El writer revalida font i evidència sota la transacció existent i crea `factura_registres`, `factura_registre_control`, cadena/ordre, `fiscal_queue` i auditoria `FISCAL_SUBSANATION_EXECUTED`. Conserva l'ALTA/origen AEAT i la procedència del snapshot. No substitueix ni reescriu la factura expedida.
6. El cas diferencia COMPLETED, REVIEW_REQUIRED i EXECUTION_UNCERTAIN. La reconciliació llegeix classificació, clau funcional i resultat immutable abans de repetir; una resposta de commit perduda no genera una segona subsanació. Consultar no aprova ni reenvia. La cua i resposta AEAT continuen tenint estats propis; COMPLETED significa efecte local consolidat, no acceptació AEAT.
7. El consumidor especialitzat `uc076-registre-subsanacio.php`, `ajax/alumnes/uc076-registre-subsanacio.php`, workflow/config/accés/sessió i client UC-075 reutilitzat manté preview → aprovació → execució → consulta recuperable. La identitat PRE/PROD és preparada i OFF; no s'activa amb la fusió.

Els errors d'autenticació, autorització, HMAC/CSRF, font absent/divergent, justificació o política insuficient fallen de manera tancada. Els tests inclouen sessions perdudes, reintents, commit incert i recuperació immutable. Les rutes exactes i dependències anteriors es completen als dossiers 03–11 i al [lliurament compartit UC-075](../UC-075/2026-10-26-finalitzacio-implementacio.md).

## Consolidació i procedència

Es conserven els inventaris UC-076 i els 169 fitxers revalidats de [la composició compartida](../UC-075/2026-10-26-fonts-finalitzacio.json), amb comparacions codi-drive/original, blobs, dependències i acció. Diferent de legacy no implica incorrecte. `original/` i `codi-drive/` resten intactes. El manifest PAY és additiu, i el ledger existent prova 190 vinculacions històriques; no es modifiquen comprovadors ni se substitueix el manifest històric.

| Família necessària | Classificació final en aquest arbre |
| --- | --- |
| Circuit comú UC-074 ja a main46 | Ja consolidat; adaptat pel front compartit per invocar productor/writer aprovats |
| Backend UC-074/075/076 de #1316 | Adaptat i promogut a la candidata compartida, amb dependències |
| Font immutable, control, cadena/cua, auditoria i recuperació | Adaptat; preserva la implementació compartida publicada |
| Consumidor UC-076, accés/sessió i identitat preparada | Adaptat i consolidat; configuració efectiva no activada |
| Circuit i dependències documentals de main UC-009/044/054/055/077 | Ja consolidat; es preserven les millores actuals |
| Adaptador local provisional `FiscalRecordCaseApproval` | Substituït abans de publicació pel productor/writer aprovat de #1332; cap implementació competidora publicada |
| Dossiers/talls antics | Històric, SUPERATS PARCIALMENT per aquest tall quant a l'estat d'implementació/integració; no s'aproven en bloc |

Cap fitxer d'implementació d'aquest recorregut queda pendent de promoció després de la fusió verificada. Les PR font no fusionades són procedència, no requisits per executar codi que ja conté la candidata compartida. Els productors externs o altres recorreguts conserven el seu seguiment propi.

## Proves i límits

[Evidència final i instruccions reproduïbles](../../05-proves-i-evidencies/UC-076/2026-10-26-main-closure/README.md). S'ha reexecutat la bateria compartida sobre l'arbre exacte actual i afegit una regressió UC-076 específica: recuperació de commit durador sense ACK en ACCEPTED/REJECTED/PENDING, un registre/cua/audit, replay sense duplicat, sis gates independents i font canviada sense nova aprovació.

PASS local i revisió estàtica no equivalen a prova de MySQL o hosting. CI GitHub es registra separadament, sense atribuir els errors sense steps a un defecte funcional ni declarar PASS remot.

**NO EXECUTAT / AJORNAT:** gate global #1309; MySQL real, locks/concurrència/durabilitat i migracions; login/RBAC/hosting i HMAC/TLS entre servidors; AEAT TEST/certificat, PDF/QR/SMTP i E2E d'entorn. UC-076 no genera una factura o notificació nova per inferència; la documentació i notificació associades al canal fiscal continuen els workers ja existents.

Després de la integració: configurar i aprovar política, causes/justificacions, rols, credencials i orígens reals; comprovar l'esquema preexistent de manera autoritzada; executar les verificacions d'entorn abans d'activar. **PENDENT VALIDACIÓ FISCAL** de política/causes operatives. No desplegat, cap FTP, migració, dada real, flag ni enviament AEAT activat. Tancament de la implementació en main i posada en servei són estats diferents.


Reconciliació reproduïda amb mainbf: el guard de persistència d’UC-020 converteix l’error PDO d’alerta operacional en `SifException` 503. S’adapta només l’expectativa tipada del test UC-077; es conserven les comprovacions de rollback conjunt de cua, registre, incidència i journal, i recuperació posterior. No es reverteix el guard integrat.


## Reconciliació posterior amb main7bfe070 (UC015)

GitHub ha rebutjat el primer merge per conflictes: UC015 s’havia integrat després del tall bf529. S’ha incorporat íntegrament `main@7bfe070da5398c5a26d5d9252ccafdb451820923`, arbre verificat `311370b65c5077149049d088aa1b9fd83cab608d`. El manifest en conflicte es resol per unió additiva, preservant els dos fronts. Cap writer UC076 ha canviat.

El checker canònic reproduïa FAIL perquè UC015 havia afegit dues dependències privades i el recompte antic continuava81. **SUPERADA PARCIALMENT** l’afirmació anterior de comprovador executable intacte: s’actualitza el recompte exacte a83 i es comprova explícitament la presència de `PackIntentResponseGuard.php` i `PackPaymentConfirmationPost.php`, tots dos exactes de main7bf. No s’elimina cap validació ni s’altera el manifest històric/loader/gates.

Procedència final **190 binds/2.012 fonts**, manifest1.194 SIF/128 WEB/690 WEB-runtime. Es repeteixen el checker, inspector, builder,19 comprovacions comuns UC076,22 casos d’implementació UC076 i15 casos de cua UC077, tots PASS. També passen tres runners UC015 de decimals, forma d’entrada i clausura PAY. Els97 runners del tall bf529 continuen evidència d’aquell arbre; aquestes repeticions acrediten el delta posterior, sense atribuir97 execucions noves a main7bf. Vegeu els fitxers `uc076-postmerge-*`. No s’executen proves d’entorn.
