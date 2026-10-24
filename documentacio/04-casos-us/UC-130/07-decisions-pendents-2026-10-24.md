# UC-130 — Preguntes per a aprovació funcional (sense decisions implícites)

**ACTUALITZACIÓ APROVADA 24/10/2026 · DEC-UC130-GRUPS-PERMISOS-PREUS-PAGAMENT-2026-10-24-02 (només PR #1301, NO main):** Secretaria i Gestió poden fer totes les operacions de la UC-130. Es poden seleccionar inscripcions existents i fer altes noves via UC-107. El grup ordinari pertany a una empresa/entitat, pot començar amb 1 participant i una matrícula no pot estar en dos grups comercials actius. Tarifa per trams/descomptes de **cada curs per separat**, sense comptador multiservici; excepció de preu negociat **per matrícula**, amb motiu, autor, import i vigència. «Modificar imports» inclou **preu comercial** (proposta/confirmació) i **pendent de cobrament** (via UC econòmica, sense escriptura fiscal directa). Des d'Intranet s'han de consultar/generar enllaços i gestionar transferències/cobraments manuals via UC existents. **Grup PAGAT: només lectura, botons d'edició deshabilitats i POST de mutació rebutjat al servidor**. Amb pagament parcial/incert, bloqueig preventiu fins a criteri aprovat. **D130-11 (confirmar membres i preus junts) continua PENDENT; proposta recomanada, NO aprovada.** Qualsevol nota inferior que indiqui el contrari està **SUPERADA PARCIALMENT PER** la decisió nova. Canvis postcobrament: **PENDENT VALIDACIÓ FISCAL**.

**Matriu de resposta:** D130-01 aprovat (inscripcions existents+noves UC107); D130-02 aprovat (Secretaria i Gestió tot); D130-03 aprovat (tarifa per trams, pacte individual amb traça); D130-04 aprovat (trams/descomptes per curs); D130-05 aprovat (empresa, mínim 1, un únic grup actiu); D130-06 aprovat només grup PAGAT bloquejat, fraccions pendents; D130-07 aprovat (dues vies diferenciades d'import); D130-08 aprovat (enllaços/transferències/manuals via UC); D130-09 aprovat grup pagat de lectura, tractament fiscal pendent; D130-10 aprovat exclusivitat activa. **D130-11 / antiga pregunta 8 PENDENT:** recomanació confirmar conjuntament membres i preus en una versió comercial coherent.

**La taula de preguntes que segueix és HISTÒRICA, no la llista actual de decisions pendents.**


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
