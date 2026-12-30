# FAC-044 / AL-012 · Revisió del procediment natiu · 30/12/2026

## Abast i estat

Revisió incremental del codi vigent. Es mantenen DEC-FAC044-ACCIO-INTRANET-2026-12-28-03, DEC-FAC044-RECTIFICACIO-SALDO-2026-12-28-05 i DEC-FAC044-ESSENTIAL-DEMO-2026-12-29. No és una nova decisió fiscal ni un GO de desplegament.

* **DEV verificat, abans d'aquesta correcció:** sessió autenticada; quatre expedients oberts de només consulta (452,00 €), detall amb nom real de curs i edició; formulari de retorn i accions visibles però inhabilitades pels permisos de cas; la consulta contextual de la factura A2026/2947 retorna dades i línies. El canal PDF informa `READ_GATE_BOOTSTRAP_MISMATCH`. No s'ha intentat registrar cap moviment.
* **Implementat:** set causes tancades de conflicte en el productor individual natiu: snapshot canviat, lots/saldo, abast del rebut, rectificativa absent, abast fiscal, import fiscal i classificació. PAY retorna HTTP 409 i referència aleatòria només per aquestes causes de la ruta individual; INTRA tradueix a missatges fixos; el client exigeix recuperar la preparació després de resposta no confirmada. La revisió desada s'identifica com a tal i indica com actualitzar-la amb la mateixa decisió. El llistat marca els casos oberts de consulta i en mostra el recompte sense eliminar-los dels indicadors ni canviar imports.
* **Provat localment:** nou suites Node de presentació/contracte sense DOM físic, una prova estàtica PHP-PAY-INTRA (no executa PHP), `node --check` dels dos JS. PHP CLI, MySQL del hosting, DOM complet i execució física posterior: NV.
* **No verificat/desplegat:** no s'han creat els quinze expedients operatius; no s'ha emès ni duplicat una rectificativa, acreditat artificialment cap rebut, canviat ACL, activat cap flag, enviat correu ni fet cap moviment bancari. La baixa individual 125458 requereix recuperar l'esborrany original i la resolució fiscal real corresponent. No es converteixen mostres QA en casos amb permisos operatius.

## FTP DEV

Desplegar únicament els fitxers runtime revisats, respectant els directoris finals de cada aplicació (PAY, `sif/`; INTRANET, `intranet/`).

PAY:
- `sif/src/Service/EnrollmentCancellationApprovalProducer.php`
- `sif/public/api/enrollment-cancellations/manage.php`

INTRANET:
- `intranet/app/IntranetCancellationCommand.php`
- `intranet/app/pages/alumnes-mostrar-alumne.php` (versió del JS v27)
- `intranet/public/js/baixa-curs.js`
- `intranet/public/js/gestio-devolucions.js`

Per al PDF, contrastar els blobs canònics aprovats amb els fitxers físics, sense relaxar la frontera de lectura. Al main consultat:
- `intranet/app/inc/comprovarSessio.php` → `SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB=5852b3560787d877a6c6a3373c72fe26097bf46d`
- `intranet/app/SifInvoiceReadContext.php` → `SIF_UC001_APPROVED_SIF_READ_CONTEXT_BLOB=14e20c6ea27cf042eda2a7e7bf955d6a1b54e99d`

Comprovar que no són còpies antigues ni bytes modificats per l'FTP; conservar els pins existents si coincideixen. No cal crear cap bandera, migració o cron per aquesta correcció.

## Prova física posterior

1. Recarregar la cua, comprovar nom/edició, columna estat i recompte dels casos de només consulta.
2. Obrir Factures relacionades, veure A2026/2947 i comprovar PDF pel canal existent.
3. Recuperar la baixa 125458, sense repetir l'acció econòmica. Si la resolució fiscal real és pendent, tramitar-la al circuit fiscal autoritzat; quan existeixi, actualitzar la comprovació amb la mateixa preparació. Verificar import i titularitat de rebut original; cap nova acreditació externa per al recorregut natiu ordinari que compleixi els requisits.
4. Si el SIF retorna una negativa, conservar referència i causa; recuperar el mateix estat abans de qualsevol nova acció. Si es confirma decisió, comprovar la reserva real i el cas a FAC-044, i continuar la baixa acadèmica des de la mateixa preparació quan toqui.
5. Repetir amb motius reals i cobraments elegibles; no forçar casos amb grafs històrics complexos, múltiples propietaris, fons consumits o compensacions indirectes ajornades.

La validació de totes les accions econòmiques i les quinze incorporacions exigeix casos operatius reals i evidència física, no aquest document ni una prova amb fixtures.

## Revisió rectificativa AL-012 (30/12) — codi i proves locals

- Contrasta Baixa de curs V4 (emissió prevista en confirmar) amb el recorregut actual: AL-012 natiu ordinari amb cobrament comprova una rectificativa real ja emesa abans de reservar/retornar; no l'emet. El propietari fiscal existent UC074/UC005 verifica classificació, original, rectificativa i diferència. L'automatització de `Fac044MassCancellationRectification` a `manage.php` es manté limitada a l'acció d'anul·lació de curs CUR010 i no estesa a l'ordinària. No s'ha definit un nou criteri fiscal ni reutilitzat la rectificació íntegra massiva indiscriminadament.
- Correcció: en el pla natiu, estat d'original emès/rectificat, rectificativa emesa i cobertura monetària del document real. Per a una diferència negativa d'una factura exclusiva, la part encara protegida no pot passar a reserva/devolució. Conservació sense document nou requereix classificació acreditada sense efecte fiscal. La pantalla ja no ofereix aplicar l'aprovació davant diferència insuficient, no negativa, fora d'abast o múltiple en aquest recorregut; el SIF manté l'autoritat. Cap bandera, ACL, emissió, enviament, pagament ni moviment real nou.
- Regressions 12 casos nous PHP 8.3 WASM, 4 suites Node i 1 DOM jsdom, contracte PHP de baixa, UC074 snapshot (26), UC027 wiring (10), CUR010 sense diners i massiva (18): PASS locals després d'integrar els canvis concurrents. Són proves de contracte, no emissió amb MySQL/HTTP ni conciliació de DEV. Altres proves prèvies no verdes: productor 2008 (execució externa `proc_open` no disponible en WASM); reserva 2008 (fixture sense acreditació de rebuts/atribució de lots); executor UC074 (35 PASS/5 FAIL, dobles sense consulta d'històric especialista). No s'han alterat aquestes fixtures ni acreditat l'executor sencer.
- DEV: la sessió del navegador ha caducat i no s'ha pogut recuperar la preparació. No hi ha nova evidència d'emissió, PDF, registre fiscal, reserva PAY ni confirmació WEB/Moodle. Cal contrastar la rectificativa real amb l'original i el tractament triat (total/parcial/conservació/revisió), sense repetir l'acció ni crear documents duplicats; cal resoldre el desacord entre el V4 i el criteri fiscal vigent per a la baixa individual.


## Increment AL-012 · emissió individual confirmada (30/12)

Supera la manca d'automatització del tall anterior només per a cobrament íntegre ordinari: Meriem confirma el criteri −60 € sobre 180 € i protecció dels 120 € conservats, [decisió](../../../00-control/01-governanca/DEC-FAC044-INDIVIDUAL-RECTIFICACIO-2026-12-30-01.md). El diari econòmic no implica retorn efectiu. En aplicar la decisió, el servidor torna a comprovar WEB, PAY/ledger, permisos i factura exclusiva exempta; si UC074 admet l'import, el propietari UC005 emet. Vinculació idempotent a la mateixa baixa i digests; recuperació del cas fiscal existent, bloqueig de canvis d'intent i comprovació de la cobertura real abans de la reserva. Cap canvi del flux CUR010 ni flags.

Proves locals PHP WASM 8.5: 28 casos nous d'import i vinculació, 12 de cobertura/estat, contracte de baixa (inclòs diagnòstic de projecció), UC074 snapshot 26, UC027 wiring 10, CUR010 no pagat i massiva 18 PASS. Suites Node de contracte i diagnòstic i DOM jsdom PASS (confirmació i recuperació de l'intent congelat); lint dels fitxers PHP i JS correcte. Són proves locals, no evidència d'emissió MySQL/HTTP ni validació fiscal. Es conserven els pendents del tall anterior. Dev no acreditat: cap emissió, enviament, pagament o baixa real nou. Promocionar els canvis INTRA i PAY conjuntament i comprovar els permisos/gates existents abans de provar en un cas dedicat.

Regressió visual local: `cancellation-v4-layout.cjs` executat amb el Chromium headless disponible i PHP CLI WASM, utilitzant l'HTML PHP i els CSS/JS del repositori. PASS a 1280, 740, 390 i 320 px: cap desbordament horitzontal, capçalera i controls primaris #486aa9, secundaris #f0f8ff, distribució responsive i accés a Gestió de devolucions. Captures locals de dades de prova inspeccionades a 1280 i 320 px; no són evidència DEV.

## 30/12 · Fraccionament ordinari i factura anticipada

Contrast de `Baixa-de-curs-v4.html` (`wdState`, `wdRefresh`, import de factura igual al pagat quan fraccionat; deute pendent explícit) amb `original/intranet/Intranet.php` (`confirmaBaixa_modalDonarBaixa`, `updInscBaixaCurs`, conserva imports) i DEC-FRAC-2026-10-11-01/05. [Aclariment i límit fiscal](../../../00-control/01-governanca/DEC-FAC044-INDIVIDUAL-RECTIFICACIO-2026-12-30-01.md#3012--aclariment-tècnic-primera-fracció-facturada-versus-factura-anticipada). Ara són elegibles total/parcial sobre l'única factura de primera fracció real completament cobrada, amb totes les guàrdies prèvies, mateix UC074/UC005 i comprovació addicional de fons atribuïts. UI mostra el pendent comercial WEB, diferencia el pendent facturat quan és inequívoc i dóna accés al propietari fiscal en cas de factura anticipada; no suposa extinció de deute ni autoritza imports no facturats. Reutilitza el circuit de rectificativa real i aprovació original, sense modificar els imports WEB ni estats de les altres funcionalitats.

PROVAT local PHP WASM 8.5.14: 41 contractes d'import/idempotència/cobertura AL012, 12 de balanç natiu, suite cancellation-command (inclou primera fracció, preemissió, document real compatible/incompatible i absència de fons); Node contracte, diagnòstic, navegació contextual, transport i reserva; DOM jsdom 11 PASS sobre HTML PHP autèntic, lint PHP/JS PASS. Proves de contracte amb dades de test, no autoria de documents o cobrament reals. DEV/PRE/PROD NV; no nova emissió, retorn ni enviament. Decisió sobre deute facturat anticipadament i validació fiscal pendents.


## 30/12 · Recuperació d'UC074 abans de l'efecte fiscal

Auditoria de main: la proposta UC074 conserva la clau idempotent d'AL012, però el reintent recuperava indefinidament la proposta caducada o no disponible. Es corregeix només la recuperació pre-execució de la baixa individual; la mateixa decisió queda congelada, el propietari revalida el pla i l'empremta sota el mateix cas, el modal informa de la nova comprovació i UC006 segueix exigint document i balanç reals abans de reservar. No es renoven casos potencialment executats ni es modifica la política del pendent facturat. [Contracte](../../../00-control/01-governanca/DEC-FAC044-INDIVIDUAL-RECTIFICACIO-2026-12-30-01.md).

PROVAT local PHP WASM 8.5.14: UC074 workflow 52 PASS (incloses 4 regressions AL012 de caducitat, disponibilitat/política, propietari/identitat i estats incerts), 41 contractes AL012 d'import/intent, 12 de balanç, 28 d'abast fiscal ordinari i abast vinculat PASS, suite cancellation-command PASS, lint PHP/JS PASS. Node transport, navegació contextual, modal, preparació i diagnòstic PASS; 11 contractes DOM jsdom PASS. Chromium real headless amb HTML PHP i CSS/JS del repositori: 1280/740/390/320 px PASS, zero desbordaments, colors #486aa9 / #f0f8ff, peu 67–99 px i accés a Gestió de devolucions. Les fixtures només són proves locals, no s'utilitzen al runtime. DEV/PRE/PROD NV pel canvi, cap operació física, enviament ni modificació de flags. Falta desplegar INTRA/PAY i verificar un cas dedicat amb permisos, MySQL, documents, devolució, WEB/Moodle i comunicacions reals; pendent la decisió/validació fiscal del deute facturat anticipadament.

## 30/12 · Reprova física DEV després de la integració #2862

Sessió DEV recuperada, consulta de la matrícula 125458 (sense desar). La pàgina carrega `baixa-curs.js?v=2008-9-v32-fac044-linked-fiscal-partial-payment`, mentre que main #2862 ja conté v33. Modal real: capçalera i botó primari rgb(72,106,169), botons Recupera/Cancel·lar rgb(240,248,255); quatre tractaments econòmics, motiu, observacions, opció de no enviar correu, previsualització, bloc de Gestió de devolucions i enllaç de consulta. Selecció local de devolució parcial: dels 180 € pagats, proposta de retorn 60 € i conservació 120 €, indicació que el pagat no es redueix fins al retorn efectiu. El bloc d'expedients mostra cap expedient visible i no acredita disponibilitat. Cap desament, proposta, confirmació, emissió, enviament, retorn o canvi acadèmic; no s'han activat flags. La comprovació de disseny i controls correspon únicament a la v32 desplegada; v33, execució efectiva UC074/UC005/UC006 i WEB/Moodle/PAY segueixen NV. Cal publicar conjuntament el canvi PAY/INTRA abans de fer la prova operativa dedicada.


## 30/12 · Precomprovació d'autoritat fiscal de Baixa V4 (main a96c15dd / #2877)

L'evidència física de [retest FAC044](2026-12-30-fac044-retest-sessio-diagnostic.md) acredita recuperació 125458, F1 A2026/2956 de 180 €, però HTTP 503 FISCAL_ROLES_CONFIG a la terminal fiscal i READ_GATE_BOOTSTRAP_MISMATCH al PDF contextual. No deduir rols, desactivar gates, substituir pins o simular una rectificativa. La correctiva AL012 transporta un resultat delimitat de la precomprovació dels mateixos resolutors UC074/UC005 en preview/status individual, només presenta el bloqueig per al candidat AUTO, manté l'esborrany sense efectes i torna a comprovar-lo en recuperar. Si canvia la configuració després de la consulta, la confirmació rep HTTP 403/503 amb causa tancada i referència PAY, no una confirmació. Gate UC005 abans d'una proposta nova o no executada; no amplia els requisits de conciliació de casos potencialment emesos. No canvia cap import ni política. V4/shell conservats. Codi INTRA/PAY a publicar conjuntament. [Contracte](../../../00-control/01-governanca/DEC-FAC044-INDIVIDUAL-RECTIFICACIO-2026-12-30-01.md).

PROVAT local PHP WASM 8.5.14: 52 UC074 workflow PASS, 41 contractes AL012 d'import i vinculació + 16 comprovacions d'autoritat i transport, 12 balanç, 28 abast fiscal ordinari, abast vinculat, suite cancellation-command (DTO actual i bloqueig estricte), lint PHP/JS PASS. Node transport, navegació, preparació, modal, sessió i fiscal PASS; 12 contractes DOM jsdom PASS (precomprovació, control ocult, esborrany editable i recuperació del mateix ticket). Chromium headless, HTML PHP i CSS/JS del repositori: 1280/740/390/320 px PASS, zero desbordaments, colors #486aa9 / #f0f8ff, peu 67–99 px. Proves de contracte locals, cap efecte físic.

**DEV:** la configuració privada efectiva de PAY i el pin INTRA del PDF continuen requerint verificació/rectificació per l'administrador autoritzat segons el retest. No s'han alterat credencials, flags ni permisos, ni s'han emès documents/retornat diners. No extrapolar la prova v32/v33 a v34. Publicar els cinc fitxers runtime del candidat i reprovar la mateixa baixa; execució integral WEB/Moodle/PAY/SIF i comunicacions NV.


## 30/12 · Precomprovació del document i correcció de diagnòstic UC005 (main f1103bf3 / #2892)

La precomprovació d'autoritat anterior identificava incorrectament un gate UC074 deshabilitat com a permís UC074, i amb el rol compartit DEV podia retornar també un diagnòstic UC074 en lloc d'UC005 o excepcionalment un error genèric. En AL012 s'han corregit les sis causes tancades existents per mantenir els mateixos resolutors, incloent la reutilització acordada. El resum de cobrament no era una prova d'abast F1/línia/IVA: el propietari PAY ara llegeix factura i línies originals (sense recodificar l'instantània ni autoritzar cap efecte), i el modal diferencia document fora de l'abast i document no verificable. Quan pertoqui és possible anar al propietari fiscal amb el número de l'original i tornar a comprovar la mateixa baixa; sense confirmació directa si es desconeix l'abast. Les rectificatives existents i els intents bloquejats continuen en recuperació canònica. [Contracte](../../../00-control/01-governanca/DEC-FAC044-INDIVIDUAL-RECTIFICACIO-2026-12-30-01.md).

**PROVAT local, 30/12:** PHP WASM 8.3.38: 83 contractes AL012 d'import, vinculació, autoritat i forma documental; 41 autorització compartida; 52 flux UC074; 12 balanç; 28 abast fiscal ordinari; abast vinculat i suite cancellation-command PASS. Node transport, navegació, diagnòstic, 24 contractes JS i modal de càrrega autenticada PASS. DOM jsdom amb HTML PHP real: 13 contractes del circuit de comandament (inclosa revisió contextual i no verificació, recuperació i absència de nova ordre), modal i recuperació de baixa registrada/Moodle/comunicacions PASS. Chromium real headless en 1280/740/390/320 px: zero desbordaments, colors de capçalera/elecció/primari #486aa9, secundari #f0f8ff, peu 67–99 px; shell i V4 sense canvis de CSS. Les dades de prova no entren al runtime.

**DEV:** nova versió JS v35 i PAY correlatiu pendents de verificació física. L'evidència #2863 v32 continua sent lectura de disseny i controls, no emissió ni baixa integral. Cal comprovar la configuració efectiva de rol compartit i gates segons el DEC aprovat, el pin del PDF, i després una prova integral dedicada amb retorn, reserva, WEB, Moodle i avisos. Sense flags, cap emissió o moviment de diners ni correus reals en aquesta correctiva. Pendent criteri sobre deute facturat anticipadament no cobrat.

## 30/12 · Retest físic DEV v34 i paritat d'accions de revisió

Sessió autoritzada recuperada. La pantalla Consulta alumne a hosting carrega **v34**, no v35 fusionada a #2894. Matrícula de prova 125458: modal autenticada TEA, 180 € pagats, pendent 0, quatre tractaments, motiu, observacions, opció de no enviar correu, previsualització i Gestió de devolucions. Recuperació de la preparació existent CANCEL-eb542ebd3394a7ebeb601dff6bbdf356: decisió REVIEW (180 € pendents de decidir), factura A2026/2956 de 180 €, notificació alumne desactivada, import no reservat, consulta PAY sense bloqueig CURS i enllaç contextual a l'original. No s'ha modificat la decisió, ni desat una nova preparació, emès, confirmat o enviat. Capçalera rgb(72,106,169) i accés a Gestió de devolucions rgb(240,248,255) correctes. El botó dinàmic «Consulta les factures» de la revisió mostrava rgb(255,255,255), discrepància real amb V4.

Correctiva estrictament CSS encapsulat de Baixa: botons secundaris dinàmics i de confirmació amb #f0f8ff, primaris #486aa9, focus/hover visibles, text amb salt de línia i marges que no sobrepassen el modal. Cache bust de baixa-curs.css. **PROVAT** Chromium amb el mateix HTML PHP, CSS i JS: 1280/740/390/320 px, estat de preparació i REVIEW amb accés contextual, colors i zero desbordaments; recuperació de l'estat registrat també PASS. **DEV NV de la correctiva CSS/v35**: publicar els fitxers runtime de #2894 i el CSS/pàgina d'aquesta correctiva conjuntament. L'expedient de DEV és REVIEW, de manera que no acredita el nou camí AUTO ni la nova emissió. El retest d'autoritat fiscal contextual i PDF és el document [FAC044 rols reutilitzats](2026-12-30-fac044-permis-rectificacio-reutilitzat.md), que documenta també una prova de concurrència FAC044 absent; no forçar decisions de tractament ni activar flags.
