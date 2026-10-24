# UC-130 — Preguntes per a aprovació funcional (sense decisions implícites)

**Estat:** 24/10/2026. Les dues decisions aprovades són (B) previsualització automàtica quan canvia el grup, mai aplicació automàtica, i (A) conservar el preu pactat com a vigent fins a confirmació expressa d'actor autoritzat. També vigent: un receptor fiscal per pagament. No tornar a preguntar aquests punts.

| ID | Pregunta a la responsable | Alternatives de disseny que NO estan aprovades | Impacte |
|---|---|---|---|
| D130-01 | La creació agrupa només inscripcions existents o permet també crear matrícules des de la mateixa pantalla mitjançant UC107? | seleccionar existents / crear via flux UC107 i tornar / totes dues | UI, auditoria i idempotència |
| D130-02 | Qui pot veure, crear, editar i **confirmar** preus especials: Secretaria, Gestió, Facturació? Cal segona aprovació per pactes manuals? | matriu de permisos amb un o dos passos | ACL, workflow |
| D130-03 | On i a quin nivell es pacta un preu: empresa+curs/edició, grup complet o matrícula concreta? És obligatori un motiu i una vigència? | contracte companyia / pacte línia / mixt | taules, versions, UI |
| D130-04 | Quan coincideixen pactes, descomptes ordinàris, promocions i tarifes per curs, quin ordre/precedència regeix? Es poden proposar imports inferiors a zero o gratuïts? | regles per curs/contracte i excepcions | precissió de motor i permisos |
| D130-05 | Hi ha mínim de participants per grup administratiu? Es permet grup de 1 persona, buit o compartit entre empreses? | zero/1/3 mínim, una empresa vs multiempresa | validacions, identitat comercial |
| D130-06 | Un grup comercial pot seguir obert després d'un pagament? A partir de quin instant cal congelar cada versió i crear una altra oferta/enllaç? | grup mutable amb snapshots immutables / tancament administratiu | intents, UX, SIF |
| D130-07 | Què fa exactament «Modificar imports»: editar manualment la proposta per persona, concedir descompte o modificar pacte comercial? | import negociat per línia / regla d'oferta / tots dos | permisos, històric |
| D130-08 | Des de «Preparar pagament», només enllaç PAY i consulta estat o també registre de transferència/rebut manual via UC propietària? Qui confirma receptor fiscal? | PAY exclusiu / serveis de cobrament manual existents | integració UC016/021/023/112/088 |
| D130-09 | Com gestionar afegir/retirar membre amb factura o cobrament previs o traspassar el deute a escola? | bloqueig+remissió a UC econòmica / flux separat autoritzat | **PENDENT VALIDACIÓ FISCAL**, UC006/016a/016b |
| D130-10 | Cada inscripció només pot pertànyer a un grup comercial actiu? Cal historial de canvis entre grups? | exclusivitat activa / membres a diversos grups, sense duplicar càrrec | esquema, deduplicació |

No existeix aprovació per inferència d'aquestes alternatives. Codex pot implementar **lectures sense mutació i components visuals no sensibles** amb les regles existents, però qualsevol escriptura de preus, assignació econòmica o configuració operativa pendent necessita decisió/documentació explícita.

**No proposar com a decisió nova** restaurar l'escriptor antic de factures, fer 1 CHARGE amb dos receptors fiscals, usar IDPAG com clau única de grup administratiu, alterar factures o aplicar automàticament preus pactats.
