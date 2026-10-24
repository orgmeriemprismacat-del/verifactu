# UC-130 — Contractes, persistència conceptual i fronteres

**DECISIÓ POSTERIOR ACORDADA 24/10/2026 — PRIMER COBRAMENT PARCIAL BLOQUEJA UC-130.** Des del **primer cobrament real confirmat** d'una matrícula/obligació del grup, encara que sigui una fracció, el grup comercial s'ha de mostrar bloquejat i no editable; impedir al backend afegir/retirar, modificar pactes/imports comercials i confirmar esborranys. Consulta i historial continuen; **les fraccions pendents sí es poden continuar cobrant** mitjançant les UC econòmiques autoritzades sense reobrir l'editor. Intent PENDING ≠ cobrament confirmat, però resultat incert = bloqueig preventiu i conciliació. **SUPERADA PER** [DEC-UC130-BLOQUEIG-PRIMER-COBRAMENT-CONFIRMAT-2026-10-24-04](../../../00-control/01-governanca/DEC-UC130-BLOQUEIG-PRIMER-COBRAMENT-CONFIRMAT-2026-10-24-04.md) l'anterior «pagament parcial pendent / només bloqueig provisional»; les referències antigues es conserven com a històric. Correccions postcobrament via UC fiscal propietària, **PENDENT VALIDACIÓ FISCAL**. Decisió documentada en la PR #1301, encara NO a main ni implementada.


**DECISIÓ POSTERIOR APROVADA — D130-11 (24/10/2026):** La responsable ha confirmat la recomanació de **confirmar conjuntament els canvis de participants i els preus**. Tot canvi es prepara en un únic esborrany; el preview mostra membres i imports abans/després; només una confirmació expressa i autoritzada publica una nova versió comercial coherent. El commit de membres comercials i preus dins el mateix servei/BD és **tot o res**, amb validació de permisos/versions, locks, import en cèntims, cobertura SIF, idempotència i auditoria. **No es declara atomicitat distribuïda** amb l'alta acadèmica UC-107, WEB o PAY/SIF: si UC-107 havia creat una matrícula i falla l'adscripció comercial, conservar-la i reconciliar-la, sense facturar ni cobrar per la proposta. Grup pagat de només lectura; parcial/incert fail-closed. **SUPERADA PER** [DEC-UC130-CONFIRMACIO-CONJUNTA-2026-10-24-03](../../../00-control/01-governanca/DEC-UC130-CONFIRMACIO-CONJUNTA-2026-10-24-03.md) qualsevol anotació antiga D130-11 com a pendent, recomanació o no aprovada. La nova decisió és en la PR #1301, **no a main**; no hi ha implementació transaccional certificada.


**ACTUALITZACIÓ APROVADA 24/10/2026 · DEC-UC130-GRUPS-PERMISOS-PREUS-PAGAMENT-2026-10-24-02 (només PR #1301, NO main):** Secretaria i Gestió poden fer totes les operacions de la UC-130. Es poden seleccionar inscripcions existents i fer altes noves via UC-107. El grup ordinari pertany a una empresa/entitat, pot començar amb 1 participant i una matrícula no pot estar en dos grups comercials actius. Tarifa per trams/descomptes de **cada curs per separat**, sense comptador multiservici; excepció de preu negociat **per matrícula**, amb motiu, autor, import i vigència. «Modificar imports» inclou **preu comercial** (proposta/confirmació) i **pendent de cobrament** (via UC econòmica, sense escriptura fiscal directa). Des d'Intranet s'han de consultar/generar enllaços i gestionar transferències/cobraments manuals via UC existents. **Grup PAGAT: només lectura, botons d'edició deshabilitats i POST de mutació rebutjat al servidor**. Amb pagament parcial/incert, bloqueig preventiu fins a criteri aprovat. **D130-11 CONFIRMADA després: decisió -03 de confirmació conjunta de membres i preus (SUPERADA PER).** Qualsevol nota inferior que indiqui el contrari està **SUPERADA PARCIALMENT PER** la decisió nova. Canvis postcobrament: **PENDENT VALIDACIÓ FISCAL**.

**Invariants per a Codex:** unicitat d'adscripció activa de `ID_INSC` sota concurrència, clau de grup comercial diferent d'IDPAG; editor de grup PAGAT immutable al servidor, no solament a JS; consulta d'estat SIF autoritativa, parcial/incert fail-closed; trams de curs independents i pacte per matrícula; mutació comercial i pendent de cobrament orquestrats per serveis diferents. No crear taules ni fer DDL sense autorització.


**Proposta arquitectònica NO APROVADA NI DESPLEGADA.** Només defineix responsabilitats i criteris per orientar Codex; cap endpoint, classe o taula d'aquest apartat s'ha comprovat com a implementada en main. Main baseline: 175bb506144a2b13223f310a83e5a79e8eb4536f.

## 1. Fluxos d'entrada candidats

| Nom funcional (NO ruta existent) | Mètode recomanat | Resposta de contracte | Seguretat |
|---|---|---|---|
| searchGroups | GET lectura (o POST de consulta protegida) | pàgina, cursors i metadades mínimes | sessió, permisos lectura, límits |
| getGroupDetail / getGroupHistory | GET lectura | grup, versió, composició i històric | lectura per àmbit empresa, minimització |
| createGroupDraft | POST | draftId/version, sense pagament | sessió, rol, CSRF, requestId |
| stageGroupChange | POST | draftId/version actualitzats | rol edició, validació UC107 i concurrència |
| previewGroupPrices | POST lectura de proposta, cap efecte de preu | llista before/after, avisos | dades server-side, versió/hashes |
| proposeManualPrice | POST | proposta motivada, sense nou preu efectiu | permís específic i motiu; pacte vigent intacte |
| confirmGroupProposal | POST | versió confirmada / conflicte / REVIEW | rol confirmació, CSRF, locks, idempotència |
| discardGroupProposal | POST | esborrany descartat | propietat/autorització i traça |
| preparePaymentContext | POST/GET segons l'adaptador existent | relectura SIF i transferència a UC112/016 | un receptor per pagament, snapshot confirmat |

Les URL concretes, verbs definitius, ubicació dels scripts i estat de migració són **pendents d'auditar per Codex**. No obrir routes de confirmació fins a disposar de permisos i model persistent aprovats.

## 2. Serveis i ports conceptuals, sense DDL

- GroupReadRepository: cerca filtrada, detall, membres i preus WEB; grup comercial amb identificador **diferent** d'IDPAG/Grup acadèmic.
- GroupDraftRepository i GroupChangeJournal: historial append-only, versió esperada, idempotency-key, payload digest, estats i actor.
- GroupMembershipValidator: matrícula única, curs/edició, elegibilitat i places via UC-107; no duplica alumnes acadèmicament.
- GroupPriceSource: tarifes aplicables de UC091 **per curs/edició** i pactes comercials per línia/contracte, descompte i vigència; no confiar en un preu enviat pel browser.
- GroupPricePreview: política pura aïllada ja proposada a PR #1310 (no a main); suma cèntims, mostra proposta i manté effective=current fins a aprovació.
- FiscalCoverageReader: lectura SIF per matrícula, factures ja emeses, cobraments/allocations, crèdit i intents; la caiguda del lector bloqueja mutacions econòmiques.
- GroupConfirmationCoordinator: autorització, relectura i lock, versió+hash, idempotència, commit només comercial si lícit; consulta journal si incert.
- PaymentHandoff: delegació a UC112/016/021/088, sense escriure CHARGE/factures/DS_ORDER en preview.

### Conceptes de dades candidats (no taules aprovades)

CommercialGroup: UUID comercial, empresa/responsable, versió, estat. Membership: grup, ID_INSC, curs/edició i vigència, referència IDPAG històrica **sense substituir-la**. CommercialAgreement: import pactat, fonts/vigència/autor i motiu, sense usar A_PAGAR com a pacte. PriceProposal: versió, hash, estat, actor, files candidates, situació fiscal. ProposalLine: inscripció, base, descompte, pactat vigent, suggerit, delta i origen. GroupAuditEvent: intents i decisions. PaymentReference: relació read-only amb operació/UUID, receptor i evidència SIF.

**No fer DDL en aquest lot.** Codex ha d'inventariar estructures existents i plantejar migracions additives separades i revisables abans d'usar aquests conceptes. Cap referència aquí no autoritza escriure a BD fiscal.

## 3. Retencions i claus d'integritat

- El mateix grup comercial pot tenir IDPAG previs diferents; IDs i factures existents no canvien per agrupar administrativament.
- Versió de composició, versió comercial, versió de tarifa i estat SIF són dimensions diferents. Confirmar implica reconstruir el preview server-side i revalidar tots els recursos afectats.
- Proposta parcial (una fila sense tarifa o deute incert) **no confirmable**, encara que altres línies tinguin un total conegut.
- Import pactat pot ser substituït només després de confirmació autoritzada i sense mutar fets ja fiscalment consolidats.
- Un receptor fiscal per pagament; una persona pagadora i un responsable del grup poden no coincidir amb el destinatari fiscal.
- Sense transacció distribuïda WEB–INTRANET–SIF inventada: les operacions entre serveis requereixen resultats tipificats, idempotència i conciliació; no simular atomicitat global.
- L'edició d'un grup no implica cancel·lar una matrícula de curs, i retirar-la del grup no origina devolució automàtica.
- Avisos/notifications futures: només després de commit i via outbox existent quan correspongui; **cap email per previsualitzar o descartar**.

## 4. Interfícies amb altres UC

UC091 tarificació unitària i trams d'un curs; UC107 inscriure/places; UC118 agrupació WEB únic curs; UC112 confirmació dades fiscals/prepagament; UC016/016a/016b cobrament i variants del grup; UC021 pagador; UC088 receptor únic; UC006 correccions, devolucions, assumpció escolar; UC023 conciliació manual. Tractament de canvis després de factura o cobrament: **PENDENT VALIDACIÓ FISCAL**, no crear via competidora.

PRs de fronteres: #1287 (UC118 WEB) i #976/#1099 (GRUP/PAY/SIF) DRAFT; #1310 preview pur DRAFT; #1301 decisions DRAFT.

## 5. Respostes i monitoratge de falles (contracte pendent)

401 sessió, 403 rol/CSRF, 405 verb, 409 versions/duplicats, 422 dades/conjunt invalid, 503 tarifa/SIF indisponible; REVIEW si una decisió requereix comprovació econòmica o es desconeix resultat. Error genèric extern, traça d'operació per a suport; no mostrar SQL, documents identificatius, tokens o dades bancàries. Reintents amb mateixa clau i payload retornen resultat anterior; payload diferent, conflicte. Locks i journal persisteixen a BD transaccional, no només sessió PHP.

## 6. Permisos i visibilitat de la UI

No reutilitzar IDs numèrics de rol inventats. Codex haurà d'usar usuaris.ROLS/rols i l'autoritzador real per pantalla, separar accés a consulta i confirmació, aplicar CSRF a cada mutació, i verificar la pertinença/visibilitat de l'empresa abans de carregar matriculacions. No exposar DNI/NIF ni correus de tots els participants a un actor que només pot veure resum comercial.

## 7. Release / configuració futura

Inventari WEB/INTRANET/SIF, mapping de grup, rols per entorn, prova de dades sintètiques, cèntims, concurrència, replays, SIF degradat i pagaments; apartar DDL, FTP, flags, correus i E2E hosting fins a autorització. No confondre integració de fitxers amb activació del circuit.
