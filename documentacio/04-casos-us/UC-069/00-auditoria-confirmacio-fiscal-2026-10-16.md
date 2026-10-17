# UC-069 — Auditoria de la confirmació fiscal prèvia (tall 2026-10-16)

**Estat:** auditoria parcial, **NO-GO UC completa**. Aquesta peça NO acredita execució E2E, ni substitueix les fitxes històriques, ni autoritza el desplegament.
**Baseline main:** `e786a4ce04e3d2664dbea5f1f80b87071cc5fcd7`.
**Àmbit estricte:** confirmació i congelació de receptor fiscal, línies, imports i règim fiscal *abans d'emetre*; dependències UC-001/004, UC-112/121, UC-070/074/120, UC-128 i frontera PACK/GRUP quan intervenen. Cap modificació de base de dades, flags, original o codi-drive.

## Fonts consultades

- `AGENTS.md`, `README.md`, `documentacio/README.md`, `00-control/01-governanca/registre-decisions.md` (lectura parcial; registre molt extens), `00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md`.
- `documentacio-pendent-validacio/06-fitxes-funcionals/uc-069.md` i `documentacio-pendent-validacio/07-uml-integrat/uc-069-confirmar-congelar-dades-fiscals.md` (històric; no promocionat sense revalidació).
- `sif/src/Service/InvoicePayloadValidator.php` i `sif/src/Service/InvoiceService.php` a main.
- PR #856 DRAFT: control de receptors congelats PACK multireceptor i limitació de productor; no confondre amb implementació integrada. PR #501 és antecedent fiscal E1, amb consolidació posterior descrita a #824; el seu text no prova per si sol l'estat exacte de tots els deltes.

## Contracte UC-069 i fronteres

UC-069 comprova receptor legítim i, quan escau, representació, abans d'acceptar una proposta fiscal versionada. S'han de separar beneficiari, titular dels diners, receptor fiscal i contacte de lliurament: un correu no atorga identitat fiscal ni accés a factures. La previsualització ha de procedir del servidor i comprendre receptor (identitat/adreça), curs/edició, línies, preu, descomptes, règim i causa d'exempció si escau. L'acceptació ha de conservar actor/rol, origen, versió/hash del snapshot, request/correlation ID i moment. Tot canvi material exigeix revalidació; una DS_ORDER preexistent no es reescriu silenciosament.

`InvoiceService::issueInvoice()` és UC-001: valida i crea/reutilitza emissió fiscal. El hash d'idempotència de la petició i el hash encadenat fiscal **no són** prova d'acceptació del receptor legítim. La factura emesa no s'edita per fer-hi una nova confirmació: les correccions postemissió són casos separats. UC-069 no registra CHARGE per si mateixa; la liquidació és responsabilitat del circuit de cobrament.

## Recorregut exigit / parts comprovades

1. **Origen i consulta:** operador/receptor habilitat presenta una operació i identifica receptor, no només un text visible o `BILLING_EMAIL`. L'adaptador i el contracte d'autorització específics no estan acreditats en aquesta revisió.
2. **Preview del servidor:** reconstrueix inscripcions/curs, receptor des d'ID intern, titularitat, imports i classificació fiscal. `InvoicePayloadValidator` existeix i comprova estructura i imports, però no equival a comprovació d'autoritat/representació.
3. **Confirmació:** es registra una versió immutable de proposta comercial i l'acceptació per actor autoritzat, amb recuperació idempotent i comparació de versions. No s'ha verificat un writer/confirmador integral `billing_profile_history` vinculat a l'emissió.
4. **Emissió UC-001/004:** `InvoiceService::issueInvoice` existeix a main; la confirmació UC-069 no s'ha demostrat com a prerequisit obligatori en tots els seus callers. No declarar que tot caller és insegur sense inspecció individual.
5. **Documents i notificacions:** són posteriors al commit/emissió; no s'ha comprovat el recorregut concret d'outbox, PDF, QR o email des de la confirmació UC-069.
6. **Errors:** receptor o permisos invàlids, versió caducada, canvis després de DS_ORDER, duplicació de factura, dependències de BD o fiscalitat no classificable han de fallar tancats o obrir incidència sense escriptura fiscal alternativa al legacy. No hi ha evidència d'execució E2E d'aquestes branques.

## Matriu de consolidació (sense promoure codi antic)

| Peça | Estat al tall | Justificació / límit |
| --- | --- | --- |
| `sif/src/Service/InvoicePayloadValidator.php` | Ja consolidat per a validació estructural; **no** substitueix UC-069 | Verificat fitxer main, no tot el recorregut |
| `sif/src/Service/InvoiceService.php` | Ja consolidat per emissió UC-001; confirmació prèvia no acreditada | La creació fiscal i l'acceptació són actes diferents |
| Writer versionat + autorització de confirmació del snapshot | **Pendent de determinar** en tot el repo/callers; no acreditat en peces revisades | No declarar absència global a partir de cerques sense resultats |
| `documentacio-pendent-validacio/06-fitxes-funcionals/uc-069.md` | Històric conservat; pendent de promoció selectiva | Estat original STRUCTURED_DRAFT_NEEDS_CASE_REVIEW |
| `documentacio-pendent-validacio/07-uml-integrat/uc-069-confirmar-congelar-dades-fiscals.md` | Històric conservat, parcialment contrastat | Distingir disseny de PHP existent |
| `codi-drive/` i `original/` | **Pendent de determinar per fitxer** | No s'ha fet dif per path; no afirmar identitat/diferència |
| PR #856 | **Implementació en branca, solapament** | No replicar `PackMultiRecipientFrozenRecipientGuard`, policies ni canvis al servei d'intenció |
| Aquest dossier | **Nou, parcial** | No substitueix execució del codi ni contractes aprovats |

## Proves exigides i execució

**Revisió estàtica:** PASS limitat a la lectura directa de `InvoicePayloadValidator`, `InvoiceService`, fitxes històriques i governança indicada. No és un PASS funcional.
**PHP lint, unitàries i MySQL:** **NO EXECUTAT**. No s'ha materialitzat un checkout complet amb dependències de runtime.
**HTTP, permís/CSRF, callback/DS_ORDER, dues sessions, E2E, PDFs/QR, SMTP/AEAT i hosting:** **NO EXECUTAT**.

Mínims regressió: CF-69-01 receptor en text no autoritatiu; 02 DOM manipulat; 03 contacte diferent; 04 cobertura ja facturada; 05 canvi post DS_ORDER; 06 identitat/rol fiscal empresa; 07 reacceptació després de canvi; 08 mateixa clau amb receptor incompatible; també reintent idempotent, lock concurrència, adreces estrangeres i error de dependència.

## Dependències i continuació necessària

1. Inventariar rutes reals de confirmació en intranet/WEB i seus adaptadors SIF, i traçar tots els callers de l'emissió rellevants per UC-069.
2. Comparar per hash i contracte els paths concrets amb `codi-drive` i, si cal, `original`; no reintroduir escriptura fiscal legacy.
3. Comprovar esquema i writer de `billing_profile_history` i `commercial_operation`, control de versió, autorització i enllaç traçable amb `UUID_FACTURA`; documentar defecte i propietari de qualsevol fitxer ocupat per una altra PR.
4. Afegir proves focalitzades abans de proposar qualsevol guard runtime nou. Cap canvi fiscal/comercial no aprovat.
5. Separar i deixar expressament ajornades les proves de dades, credencials, host i activacions. **Cap merge, FTP, migració, flag ni deploy.**

**Criteri de tancament:** NO-GO fins que existisca confirmador real o una traça equivalent demostrada per tots els canals afectats, proves reals, dependències resoltes i verificació d'entorn separada. Aquesta auditoria és una fotografia parcial del tall citat i no certifica que UC-069 estigui acabada.

## Addenda aprovada 16/10/2026 — comanda i confirmació fiscal en un sol pas quan siguin equivalents

**Decisió ACORDADA:** [DEC-UC069-CONFIRM-2026-10-16-01](../../../00-control/01-governanca/DEC-UC069-CONFIRM-2026-10-16-01.md), indexada al [registre canònic](../../../00-control/01-governanca/registre-decisions.md). La responsable confirma que, quan les dades fiscals es mostren i poden corregir-se al checkout, la **confirmació explícita de la mateixa comanda** pot ser la confirmació fiscal. A la intranet, la confirmació correspon a operador amb permís i previsualització del receptor i del detall fiscal.

No és una aprovació de saltar la validació o acceptar dades desactualitzades. Exigeix server-side: instantània fiscal i comercial exacta, hash/versió, actor/rol, data, IDs i referència traçable amb intenció i factura; reacceptació en canvis materials. No obliga a eliminar la pàgina específica PAY integrada ni a canviar les rutes, i **SUPERADA PARCIALMENT** la necessitat d'una pantalla addicional universal de DEC-PAY-BILLING-CONFIRM-2026-10-12-01. Els controls específics de descompte/identitat/abast de cada canal romanen vigents.

**Revalidació acotada de main a ec5b776ce2a7c9146a2577744c2adc0c705aa092:** existeix el handler de CURS web/pagina_confirmar_facturacio_automatic.php, amb frontera POST/host PAY, token, selecció de dades i pas posterior; la PR #743 consta fusionada. No s'ha executat el recorregut complet i **no s'ha acreditat que la confirmació integrada de comanda estigui implementada**. Les afirmacions antigues de la fitxa sobre absència del pas s'han de llegir per variant i baseline, no com a descripció de tots els checkouts actuals.

**Matriu de verificació addicional pendent (NO EXECUTAT):** confirmar comanda amb dades visibles/editorables; bloqueig quan són absents; discrepància de receptor, import o curs; intent Redsys antic; replay idempotent i dades divergents; rol inadequat a intranet; diferència receptor i contacte; preservació immutable posterior a l'emissió. No modificar handlers WEB/PAY, policies SIF ni stagers ocupats per fronts actius sense revisió de PR i proves.

**Dependències:** PR #856 DRAFT per multireceptor; UC-128 per límit de dades postals obligatòries; UC-112/121 per canvis sobre DS_ORDER en curs. La PR #944 continua documentació parcial/NO-GO: cap canvi de runtime, merge, FTP, migració BD, flag o desplegament.

## Estat de consolidació de codi — lot UC-069 16/10/2026

**SUPERADA PARCIALMENT** la troballa original «writer de confirmació no acreditat» **només** per al recorregut `INTRANET → SIF UC-004` en la branca d'aquesta PR: `InvoiceBeforePaymentFiscalConfirmation::fromPreview()` valida fingerprint, rol autoritzat i camps fiscals mínims; `InvoiceBeforePaymentFiscalConfirmationRepository::record()` escriu una versió `billing_profile_history` + un `sif_audit_event` en callback de **la mateixa transacció d'emissió**. Reintent equivalent verifica la versió sense duplicar-la; reintent d'antic UUID sense acceptació registrada retorna conflicte, no retrodata la signatura.

**No és una promoció indiscriminada** de la fitxa històrica: els controls fiscals generals, la normalització postal avançada, altres variants i la integració d'una sola pantalla WEB/PAY continuen sota les seves UC/PR. Les rutes INTRANET originals `intranet/alumnes-genera-factura-abans-pagar.php` i `intranet/ajax/alumnes/sifFacturaAbansPagar.php` **mantenen el 503** i no són operatives. El funcionament que ja existeix a PAY per CURS queda intacte i protegir-lo és una precondició de qualsevol futura unificació visual.

**Implementació, fitxers, procedència codi-drive i estat de proves:** [01-implementacio-confirmacio-uc004-2026-10-16.md](01-implementacio-confirmacio-uc004-2026-10-16.md). Runner local sense DB **7 PASS / 0 FAIL**, lint dels fitxers purs nous PASS i JS parse PASS; MySQL, HTTP, E2E, PRE/PROD **NO EXECUTAT**. Sense merge, desplegament, FTP, DDL ni canvi de flags. **UC-069 global: PARCIAL / NO-GO.**
