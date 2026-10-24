# UC-130 — Encarrec d'implementacio per a Codex (NO executar sense decisions)

**DECISIÓ POSTERIOR ACORDADA 24/10/2026 — PRIMER COBRAMENT PARCIAL BLOQUEJA UC-130.** Des del **primer cobrament real confirmat** d'una matrícula/obligació del grup, encara que sigui una fracció, el grup comercial s'ha de mostrar bloquejat i no editable; impedir al backend afegir/retirar, modificar pactes/imports comercials i confirmar esborranys. Consulta i historial continuen; **les fraccions pendents sí es poden continuar cobrant** mitjançant les UC econòmiques autoritzades sense reobrir l'editor. Intent PENDING ≠ cobrament confirmat, però resultat incert = bloqueig preventiu i conciliació. **SUPERADA PER** [DEC-UC130-BLOQUEIG-PRIMER-COBRAMENT-CONFIRMAT-2026-10-24-04](../../../00-control/01-governanca/DEC-UC130-BLOQUEIG-PRIMER-COBRAMENT-CONFIRMAT-2026-10-24-04.md) l'anterior «pagament parcial pendent / només bloqueig provisional»; les referències antigues es conserven com a històric. Correccions postcobrament via UC fiscal propietària, **PENDENT VALIDACIÓ FISCAL**. Decisió documentada en la PR #1301, encara NO a main ni implementada.


**DECISIÓ POSTERIOR APROVADA — D130-11 (24/10/2026):** La responsable ha confirmat la recomanació de **confirmar conjuntament els canvis de participants i els preus**. Tot canvi es prepara en un únic esborrany; el preview mostra membres i imports abans/després; només una confirmació expressa i autoritzada publica una nova versió comercial coherent. El commit de membres comercials i preus dins el mateix servei/BD és **tot o res**, amb validació de permisos/versions, locks, import en cèntims, cobertura SIF, idempotència i auditoria. **No es declara atomicitat distribuïda** amb l'alta acadèmica UC-107, WEB o PAY/SIF: si UC-107 havia creat una matrícula i falla l'adscripció comercial, conservar-la i reconciliar-la, sense facturar ni cobrar per la proposta. Grup pagat de només lectura; parcial/incert fail-closed. **SUPERADA PER** [DEC-UC130-CONFIRMACIO-CONJUNTA-2026-10-24-03](../../../00-control/01-governanca/DEC-UC130-CONFIRMACIO-CONJUNTA-2026-10-24-03.md) qualsevol anotació antiga D130-11 com a pendent, recomanació o no aprovada. La nova decisió és en la PR #1301, **no a main**; no hi ha implementació transaccional certificada.


**ACTUALITZACIÓ APROVADA 24/10/2026 · DEC-UC130-GRUPS-PERMISOS-PREUS-PAGAMENT-2026-10-24-02 (només PR #1301, NO main):** Secretaria i Gestió poden fer totes les operacions de la UC-130. Es poden seleccionar inscripcions existents i fer altes noves via UC-107. El grup ordinari pertany a una empresa/entitat, pot començar amb 1 participant i una matrícula no pot estar en dos grups comercials actius. Tarifa per trams/descomptes de **cada curs per separat**, sense comptador multiservici; excepció de preu negociat **per matrícula**, amb motiu, autor, import i vigència. «Modificar imports» inclou **preu comercial** (proposta/confirmació) i **pendent de cobrament** (via UC econòmica, sense escriptura fiscal directa). Des d'Intranet s'han de consultar/generar enllaços i gestionar transferències/cobraments manuals via UC existents. **Grup PAGAT: només lectura, botons d'edició deshabilitats i POST de mutació rebutjat al servidor**. Amb pagament parcial/incert, bloqueig preventiu fins a criteri aprovat. **D130-11 CONFIRMADA després: decisió -03 de confirmació conjunta de membres i preus (SUPERADA PER).** Qualsevol nota inferior que indiqui el contrari està **SUPERADA PARCIALMENT PER** la decisió nova. Canvis postcobrament: **PENDENT VALIDACIÓ FISCAL**.

**INSTRUCCIÓ VIGENT per Codex:** consultar la decisió 02 a la mateixa PR abans d'implementar. Ja no són dubtes rols de Secretaria/Gestió, inscripcions existents+noves, mínim de grup 1, exclusivitat activa, pactes individuals o trams per curs. Implementar, després de validar rutes i esquema, lectura de grup PAGAT amb UI en només consulta **i guard al backend**, política fail-closed per parcial/incert, i dues rutes diferenciades per import comercial i pendent de cobrament. Pagaments delegats als propietaris #976/#1099. **D130-11 resolta funcionalment: implementar confirmació conjunta sota les garanties comercials i els límits d'atomicitat de decisió -03**. Tampoc interpretar la modificació de pendent com UPDATE d'A_PAGAR. Cap merge, FTP ni DDL autoritzats.


**Repo:** orgmeriemprismacat-del/verifactu. **Canal propietari:** intranet/; SIF/PAY i WEB en PRs propietaries. **Prioritat:** construir funcionalitat real de Gestio administrativa de grups multi-curs, a partir del dossier 01/03/04/05/07/08 i el material grafic descrit a README, sense reinterpretar regles fiscals. **No declarar implementacio completa si manca connexio de la pantalla al recorregut autenticat.**

## Fase 0 — Lectura i reconciliacio obligatoria

1. Consultar HEAD real de main, AGENTS.md, README, protocol i registre de decisions, dossier UC130, decisions UC118/UC088 i fitxes UC091/UC107/UC112/UC016/UC021/UC006. Fixar SHA de main i de totes les PR.
2. Consultar **PR #1301**, font documental DRAFT de decisions B i A; **PR #1310**, primera politica de preview PHP amb 28 assercions en branca; **PR #1287** WEB UC118; **PR #1099 i #976** propietaries de GRUP PAY/SIF. No presumir que cap PR es main, ni sobreescriure branques d'altres fronts. Usar diff/compare i manifest de procedencia. No fer merge sense autoritzacio.
3. Comparar codi canonic intranet/ amb codi-drive/intranet-actual/ i original/intranet/: Intranet.php, rutes de grup, consulta de matricules, facturacio, JS, templates, rutes, rol/sessio, ConnexioWeb i helpers; catalogar consolidat/adaptar/pendent/substituit/indeterminat. **No copiar Intranet.php sencer**, ni secrets ni escriptures fiscals antigues.
4. Revisar cataleg: UC-130 encara es numero proposat, validar sense substituir una UC existent.

## Fase 1 — Implementacio que es pot abordar sense decisions pendents

- Presentar disseny de pantalla dins navegacio Intranet autenticada: P0 cercador paginat, P2 fitxa del grup amb membres/cursos/edicions/empresa/versions, P6 historial, UI de proposta abans/despres. No inventar rols: reutilitzar els reals i, si l'autoritzacio per crear/confirmar no existeix, **deixar accions de mutacio bloquejades**.
- Desenvolupar lectura server-side minima de grups/matricules i render segur, sense exposicio de DNI/NIF o de dades d'altres empreses. Si encara no hi ha agregat grup comercial autoritzat, no reconstruir-lo silenciosament per IDPAG o camp academic Grup: presentar l'absencia de mapping o limitar-se a prototip de dades sintetiques **clarament no operatiu**.
- Implementar/adaptar **politica pura** de previsualitzacio de #1310 despres de comparar el diff; mai crear classe competidora. Fer calculs en **centims enters**, exigir fonts reals per curs/edicio i pacte; mostrar import comercial vigent, pactat vigent, alternativa, diferencies i total; A_PAGAR WEB separat de saldo real SIF.
- Proves unitaries i de contracte de consulta/ACL; cap afirmacio d'E2E per simples proves PHP.

## Fase 2 — D130-01..11 funcionalment resoltes; persistència comercial només després de revisar esquema i autorització de migracions

- Proposar esquema **additiu** de grup comercial, membres, pactes, versions, draft/journal/idempotencia, sense fer cap migracio real. Mantenir ID_INSC, IDPAG, factures i pagaments originals. No crear join entre BD de servidors diferents.
- Implementar alta/afegir/retirar via UC107 (places, elegibilitat i duplicats), esborrany de canvis, preview automatic en canviar composicio (decisio B), recalc manual, modificacio d'import proposat, confirmacio explicita autoritzada (decisio A per pactes) i traça.
- Construir coordinador transaccional nomes **comercial**: rol/CSRF, motiu, version/hash, relectura de tarifes, verificacio cobertura SIF, locks, idempotencia amb payload, commit, replays, 409/422/503/REVIEW. Sense UPDATE de factura, CHARGE, payment_allocation, DS_ORDER o A_PAGAR com a via de fallback.
- Preparar pagament nomes via integracio a UC112/016/021/088, a traves de PRs propietaries i un receptor fiscal per pagament. Mantenir els intents anteriors. Si existeix factura/cobrament previ, bloquejar canvis directes, obrir revisio UC006/016b i marcar **PENDENT VALIDACIO FISCAL**.

## Pantalles/funcions obligatories de la captura

La maqueta mostra Escola Exemple (Alumne A Curs 1 80 EUR, Alumne B Curs 1 80 EUR, Alumne C Curs 2 120 EUR; total de valors visibles 280 EUR), botons: **Afegir participant**, **Recalcular preus**, **Modificar imports** i **Preparar pagament**. També calen cerca/llistat, **Crear agrupacio**, retirada/edicio de membres, confirmacio/descart de proposta, historial i avisos. El 280 no es un saldo SIF i «A_PAGAR» no es una etiqueta suficient per al preu contractual.

## UML, contractes i verificacions

- **Llegir els 18 .puml** a documentacio/04-casos-us/UC-130/uml i l'index 08. Son models de disseny **no prova del codi existent**. Si canvia arquitectura aprovada, revisar els diagrames dins de la mateixa PR; conservar diagrama ACTUAL i font historica.
- Executar lints PHP i JS i tests purament disponibles; quan autoritzat, GI-01..GI-30, regressions UC091/107/118/112/016, 2 connexions MySQL 8, HTTP real, permisos i CSRF, DEV WEB↔PAY/SIF, operacions/factures/returns. Informar PASS/FAIL/NO EXECUTAT per suite i SHA; Actions fallides no son PASS.
- Publicar PR acotades o commits en branca **sense merge ni desplegament**. Cada PR ha d'incloure codi, documentacio, provinenca, proves/pendents i relacio amb D130-xx. Si un fitxer esta en PR propietaria, obrir defecte i dependència, no sobreescriure'l.

## Limitacions que no es poden ignorar

- Les decisions aprovades són preview automàtic (B), pacte preservat fins a confirmació (A), rols/preus/composició/pagaments de DEC-UC130-...-02 i **una confirmació conjunta de membres+preus** de DEC-UC130-CONFIRMACIO-CONJUNTA-2026-10-24-03. WEB segueix d'un curs i cada pagament té un sol receptor fiscal.
- **SUPERADA PER decisions -02/-03** la llista històrica de rols, pactes, trams, mínim i confirmació. NO inventar regles sobre cobrament parcial, excepció multiempresa, PENDING o fiscalitat postcobrament. D130-01..D130-11 ja tenen aprovació funcional en el perímetre expressament documentat; resten pendents dades, casos parcials i validació fiscal.
- Sense merge, FTP, instal·lacio, dades reals, secrets, activacio flags, execucio DDL/migracions, banc o AEAT. Si falta decisio, completar l'inventari/lectures/proves segures i reportar bloqueig concret.

## Format del lliurament de Codex

Per funcionalitat/P0-P6: SHA main/branch/PR, fitxers, recorregut real, origen i desti, decisio, implementacio main/en PR/absent, proves PASS/FAIL/NO EXECUTAT, riscos, dades i validacions d'entorn, compatibilitat amb PR propietaries i seguent pas. **No donar UC-130 per acabada fins a prova real de tot el recorregut.**

## Regla final de bloqueig (Codex)

Implementar **verificació de cobrament autoritatiu al SIF** per tots els ID_INSC del grup, amb cobertura i allocations, no solament `A_PAGAR` o un IDPAG. Amb qualsevol cobrament confirmat, rebutjar totes les mutacions comercials al servidor i mantenir fitxa en mode consulta. Diferenciar un intent PENDING/estat desconegut (bloqueig preventiu, no PAGAT). **No deshabilitar el pagament legítim de les fraccions restants** via UC econòmica ni crear un emissor competidor. Afegir GI-47..54, revisar UML d'estats, activitats i seqüències. Cap merge/DDL/FTP/deploy.
