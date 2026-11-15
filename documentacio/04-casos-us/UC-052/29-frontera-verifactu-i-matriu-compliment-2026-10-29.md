# UC-052 — frontera fiscal indirecta, normes i matriu de compliment

**Tall de codi:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7` · **Revisió de fonts oficials:** 29/10/2026 · **Estat:** document d'enginyeria per enllaçar el SIF, **no** dictamen fiscal, declaració signada ni certificat de producció.

## 1. Classificació correcta de la UC

**UC-052 = IMPACTE FISCAL INDIRECTE.** L'UC administra la cua `redsys_callback_queue`, la identitat de l'ordre, el claim, el reaper, l'estat terminal i la diagnosi. Els **handlers** invocats pel worker poden crear o reutilitzar una factura/CHARGE de manera delegada sota els seus contractes. La cua Redsys **no és** un registre d'alta/anul·lació fiscal, ni `fiscal_queue` d'AEAT, ni el registre reglamentari d'esdeveniments d'un SIF no VERI*FACTU.

La traçabilitat completa d'una venda requereix distingir:
1. **Intenció comercial i identitat bancària:** `redsys_payment_intent` → `redsys_signed_callback_evidence` / `redsys_notifications`.
2. **Orquestració asíncrona:** `redsys_callback_queue` → handler de variant → `RESULT_JSON`, `UUID_FACTURA`, `UUID_PAYMENT` o `INCIDENT`.
3. **Efecte fiscal/econòmic quan correspongui:** `factura`, línies, seqüència/hash/registre d'alta, `payment_transaction`, assignacions i `fiscal_queue`, exclusivament sota serveis del SIF/UC propietàries.
4. **Cicle de vida posterior:** remissió AEAT, PDF/QR, documents, projecció WEB i notificacions, cadascun amb cua/estat/verificació propis.

**Regla d'integritat:** no es pot deduir `AEAT ACCEPTED`, PDF custodiar o matrícula activa només perquè el job Redsys sigui `PROCESSED`. Tampoc es crea una rectificativa, anul·lació fiscal ni una nova factura pel simple reintent del mateix job.

## 2. Font legal versus elecció del projecte

| Categoria | Regla | Aplicació a UC-052 i titular documental | Estat |
| --- | --- | --- | --- |
| **Norma** | RD 1007/2023, art. 8: integritat, conservació, accessibilitat, llegibilitat, traçabilitat i inalterabilitat dels **registres de facturació** | Exigència al **SIF global** i als serveis fiscals que reben l'operació; la cua ha d'evitar noves emissions indegudes, no genera per si mateixa un registre fiscal | Norma vigent, implementació global no certificada aquí |
| **Norma** | RD 1007/2023, arts. 9–11: contingut i cicle de vida de registres de facturació | `InvoiceRepository`, `InvoiceService`, registres i cua AEAT en UC/contracte fiscal compartit | Referenciat; no exigeix especificació repetida de F1/QR a UC-052 |
| **Norma** | RD 1007/2023, art. 13 i Ordre HAC/1177/2024: declaració responsable del **sistema/versió** | Enllaçar el dossier SIF, components instal·lats i declaració general; **no** crear declaració responsable UC-052 | Esborrany candidat 1.0.0, no signable |
| **Modalitat** | VERI*FACTU remissió de registres; no VERI*FACTU manté requisits addicionals de signatura i registre d'esdeveniments | No barrejar `redsys_callback_queue` ni el journal d'`INCIDENT` amb el registre reglamentari; la declaració del SIF candidata preveu mode VERI*FACTU | Mode previst, configuració real NO VERIFICADA |
| **Enginyeria pròpia** | `DS_ORDER` exacte, clau única, `LOCKED_BY + ATTEMPTS`, advisory lock i `FOR UPDATE` | Evitar duplicats i carreres; decisions tècniques per assegurar efectes consistents | Codi a main, falta validació de MySQL real |
| **Enginyeria pròpia** | Reaper als 15 min, retries 1/5/15/60 i màxim de 5 intents a CLI | Política d'operació Redsys, no terminis imposats específicament per AEAT | Implementació main, resultat host NO verificat |
| **Enginyeria/seguretat** | Diagnòstic privat, errors neutres, traça d'auditoria de la CLI inspect | Menor exposició de dades i responsabilitat de l'operador; `read_only=true` no evita l'audit intern | Codi a main, permisos reals NO verificats |
| **Decisió pendent** | Replay manual de `INCIDENT` | [#1139](https://github.com/orgmeriemprismacat-del/verifactu/issues/1139); cap endpoint, botó ni reenqueue fins a aprovació | **NO APROVAT** |

**Fonts oficials consultades** (revalidar-les de nou abans de signar o desplegar):
- [BOE — Reial decret 1007/2023](https://www.boe.es/eli/es/rd/2023/12/05/1007).
- [BOE — Ordre HAC/1177/2024](https://www.boe.es/buscar/act.php?id=BOE-A-2024-22138).
- [AEAT — modalitats VERI*FACTU i NO VERI*FACTU](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/cuestiones-generales/modalidades-cumplimiento-obligaciones.html).
- [AEAT — registre d'esdeveniments](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/caracteristicas-requisitos-sif-registro-eventos_.html), exigible en mode NO VERI*FACTU; el journal Redsys del projecte és una decisió d'enginyeria que no substitueix automàticament el registre regulat.
- [AEAT — declaració responsable](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/certificacion-sistemas-informaticos-declaracion-responsable.html).

### 2.1. Calendari normatiu: proposta versus norma

A **29/10/2026**, el [comunicat del Ministeri d'Hisenda del 05/10/2026](https://www.hacienda.gob.es/sgt/gabsehacienda/nota-informativa-verifactu.pdf), referenciat expressament pel [portal de l'AEAT](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu.html), parla de **previsió de modificar els terminis** de les obligacions pendents del RD 1007/2023 **fins a octubre de 2028** per a l'àmbit indicat (empresaris/professionals fins a 8 M€ de facturació), i de preservar substancialment els controls tècnics. **Una previsió no equival a una modificació publicada al BOE**.

La [nota AEAT de terminis aprovats](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/nota-informativa-ampliacion-plazo-adaptacion-facturacion.html) encara documenta 01/01/2027 per entitats que presentin Impost de Societats i 01/07/2027 per a la resta afectada després del RDL 15/2025. **El text consolidat de la disposició final quarta del RD 1007/2023 consultat el 29/10/2026 continua indicant aquestes dates:** [BOE-A-2023-24840, text consolidat](https://www.boe.es/buscar/act.php?id=BOE-A-2023-24840). La [Ordre HAC/1028/2026](https://www.boe.es/buscar/act.php?id=BOE-A-2026-20587), vigent des del 06/10/2026, activa terminis per a la **factura electrònica obligatòria B2B** (inclòs el 06/10/2028 per al grup corresponent); **això no és la modificació dels terminis de VeriFactu/SIF**. No traslladar automàticament el calendari B2B al RD 1007/2023. **Aquesta UC no decideix quin termini afecta PrisMa**, ni dona per formalitzat el 2028 sense una norma concreta i validació de l'àmbit tributari de l'entitat. La comprovació de BOE i del calendari és **dependència transversal** del SIF i del seu expedient; no retocar el calendari fiscal global en una PR exclusiva de UC-052.

## 3. Declaració responsable compartida i versions

**Ja existeixen a GitHub, però no es consideren signats:** [declaració responsable SIF PrisMa](../../../documentacio-pendent-validacio/01-compliment-aeat/declaracio-responsable-sif-prisma.md) indica `BORRADOR DE LA VERSIÓN CANDIDATA 1.0.0. NO SUSCRIBIR TODAVÍA`; [expedient tècnic i organitzatiu històric](../../../documentacio-pendent-validacio/01-compliment-aeat/documentacio-sif-aeat.md), i [índex general de compliment fiscal](../../00-governanca-documental/02-compliment-fiscal.md). La declaració global ha de contrastar els **components efectivament instal·lats**, la versió, el mode SIF, l'abast i les evidències de funcionament.

La UC-052 queda **enllaçada** a aquest paquet com a component de cua Redsys, idempotència, incidències i diagnòstic. El codi de la UC a main no confirma que aquella versió `1.0.0` estigui instal·lada, aprovada o verificada en TEST/PRE/PROD; no afegir la UC com a «validada» a la declaració per mera existència del dossier.

## 4. Matriu compliment → propietari → evidència → risc

| Requisit/control | Evidència de UC-052 | Component propietari / document compartit | Prova necessària | Risc si no es verifica |
| --- | --- | --- | --- | --- |
| Rastre d'una autorització Redsys signada | `RedsysSignedCallbackEvidenceRepository`, `redsys_signed_callback_evidence` | [UC-051](../UC-051/README.md), [UC-003](../UC-003/README.md) | Callback signat real + replay/col·lisió en TEST | Rebut perdut o mal atribuït |
| Un únic cobrament/factura pel mateix ordre | `DS_ORDER` + `UNIQUE`, fencing `ATTEMPTS` | Handlers de venda i `InvoiceService/PaymentService`, dossier UC variant | MySQL dues sessions, crash pre/post commit, comprovació CHARGE/assignacions | Doble efecte econòmic i fiscal |
| Inalterabilitat dels registres fiscals | `PROCESSED` no edita registres fiscals | Arquitectura SIF, hash, factura i cua AEAT compartits | Prova fiscal del handler i hash/chain, no només cua Redsys | Registre inadequat |
| Remissió AEAT / errors / recuperació | `INCIDENT` Redsys és separat de `fiscal_queue` | [UC-054](../UC-054/README.md), [UC-008](../UC-008/README.md) | Proves d'enviament/rebuig i reconciliació AEAT | Confondre fallada bancària amb resposta AEAT |
| PDF/QR i custòdia documental | `PROCESSED` no certifica document | [UC-055](../UC-055/README.md) i documentació PDF/QR comuna | Generació, readback, custòdia i accés, proves independents | Enviar factura inexistent/no verificable |
| Integritat de dades i vies legacy | Projecció posterior al commit | [UC-047](../UC-047/README.md), [UC-053](../UC-053/README.md) | Reintents postcommit i paritat WEB–SIF | Estat acadèmic inconsistent, reemissió accidental |
| Incidència i journal | `moveToIncident`, `IncidentRepository` | [UC-008](../UC-008/README.md) | Inserció atòmica i idempotència sota MySQL | Pèrdua de rastre d'error |
| Confidencialitat d'evidència bancària | CLI inspect retorna metadades mínimes; logs sanitzats | [sif/config/ENVIRONMENTS](../../../sif/config/ENVIRONMENTS.md), seguretat compartida | Revisió rols/DB/hosting/logs | Exposició de dades o secrets |
| Declaració SIF i versió | Fitxa de components i contractes UC-052 | [esborrany global](../../../documentacio-pendent-validacio/01-compliment-aeat/declaracio-responsable-sif-prisma.md) | Validació de versió instal·lada i signatura quan correspongui | Afirmacions de compliment no acreditades |

## 5. Decisió de tancament per a la documentació

**Documentació UC-052:** dossier, API/CLI, UML, proves i dependències poden quedar **PREPARATS EN BRANCA** sense validar entorns. **Compliment global:** segueix subjecte a una versió SIF concreta, norma vigent i evidència transversal de serveis fiscals, no a una declaració per UC. No usar aquesta matriu per aprovar automàticament desplegament ni per aixecar la prohibició de replay `INCIDENT`.
