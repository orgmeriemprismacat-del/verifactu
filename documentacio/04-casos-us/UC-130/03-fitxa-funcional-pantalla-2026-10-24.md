# UC-130 — Fitxa funcional FINAL proposada i pantalles

**DECISIÓ POSTERIOR ACORDADA 24/10/2026 — PRIMER COBRAMENT PARCIAL BLOQUEJA UC-130.** Des del **primer cobrament real confirmat** d'una matrícula/obligació del grup, encara que sigui una fracció, el grup comercial s'ha de mostrar bloquejat i no editable; impedir al backend afegir/retirar, modificar pactes/imports comercials i confirmar esborranys. Consulta i historial continuen; **les fraccions pendents sí es poden continuar cobrant** mitjançant les UC econòmiques autoritzades sense reobrir l'editor. Intent PENDING ≠ cobrament confirmat, però resultat incert = bloqueig preventiu i conciliació. **SUPERADA PER** [DEC-UC130-BLOQUEIG-PRIMER-COBRAMENT-CONFIRMAT-2026-10-24-04](../../../00-control/01-governanca/DEC-UC130-BLOQUEIG-PRIMER-COBRAMENT-CONFIRMAT-2026-10-24-04.md) l'anterior «pagament parcial pendent / només bloqueig provisional»; les referències antigues es conserven com a històric. Correccions postcobrament via UC fiscal propietària, **PENDENT VALIDACIÓ FISCAL**. Decisió documentada en la PR #1301, encara NO a main ni implementada.


**DECISIÓ POSTERIOR APROVADA — D130-11 (24/10/2026):** La responsable ha confirmat la recomanació de **confirmar conjuntament els canvis de participants i els preus**. Tot canvi es prepara en un únic esborrany; el preview mostra membres i imports abans/després; només una confirmació expressa i autoritzada publica una nova versió comercial coherent. El commit de membres comercials i preus dins el mateix servei/BD és **tot o res**, amb validació de permisos/versions, locks, import en cèntims, cobertura SIF, idempotència i auditoria. **No es declara atomicitat distribuïda** amb l'alta acadèmica UC-107, WEB o PAY/SIF: si UC-107 havia creat una matrícula i falla l'adscripció comercial, conservar-la i reconciliar-la, sense facturar ni cobrar per la proposta. Grup pagat de només lectura; parcial/incert fail-closed. **SUPERADA PER** [DEC-UC130-CONFIRMACIO-CONJUNTA-2026-10-24-03](../../../00-control/01-governanca/DEC-UC130-CONFIRMACIO-CONJUNTA-2026-10-24-03.md) qualsevol anotació antiga D130-11 com a pendent, recomanació o no aprovada. La nova decisió és en la PR #1301, **no a main**; no hi ha implementació transaccional certificada.


**ACTUALITZACIÓ APROVADA 24/10/2026 · DEC-UC130-GRUPS-PERMISOS-PREUS-PAGAMENT-2026-10-24-02 (només PR #1301, NO main):** Secretaria i Gestió poden fer totes les operacions de la UC-130. Es poden seleccionar inscripcions existents i fer altes noves via UC-107. El grup ordinari pertany a una empresa/entitat, pot començar amb 1 participant i una matrícula no pot estar en dos grups comercials actius. Tarifa per trams/descomptes de **cada curs per separat**, sense comptador multiservici; excepció de preu negociat **per matrícula**, amb motiu, autor, import i vigència. «Modificar imports» inclou **preu comercial** (proposta/confirmació) i **pendent de cobrament** (via UC econòmica, sense escriptura fiscal directa). Des d'Intranet s'han de consultar/generar enllaços i gestionar transferències/cobraments manuals via UC existents. **Grup PAGAT: només lectura, botons d'edició deshabilitats i POST de mutació rebutjat al servidor**. Amb pagament parcial/incert, bloqueig preventiu fins a criteri aprovat. **D130-11 CONFIRMADA després: decisió -03 de confirmació conjunta de membres i preus (SUPERADA PER).** Qualsevol nota inferior que indiqui el contrari està **SUPERADA PARCIALMENT PER** la decisió nova. Canvis postcobrament: **PENDENT VALIDACIÓ FISCAL**.

**Pantalla final després de les respostes:** consultar i crear grups, afegir/treure matrícules, previsualitzar trams per curs, editar pactes per matrícula, preparar pagaments i consultar històrics. Per grup PAGAT, mantenir consulta/estat i deshabilitar Afegir, Retirar, Recalcular per aplicar, Modificar imports i Confirmar; denegar igualment la ruta backend. No reobrir el grup a través de la UI per rectificacions fiscals. Secretaria i Gestió poden fer-ho tot **dins dels límits de la UC-130**, sense saltar permisos dels serveis econòmics delegats.


**Estat:** ESPECIFICACIÓ DE DISSENY, no implementació. El número UC-130 és proposat. Les decisions encara pendents no es converteixen en regles aprovades. Baseline revisada: main@175bb506144a2b13223f310a83e5a79e8eb4536f i PR documental #1301@37d8f3be7ce9d577603eec0a3b87cf6798f8b19c.

## 1. Objectiu i actors

La pantalla permetria **consultar grups existents, crear agrupacions administratives, incorporar i retirar inscripcions, revisar preus i gestionar la preparació del pagament**. Un grup comercial administratiu pot reunir matrícules d'una empresa de **cursos/edicions diferents**, incloent-hi preus negociats. El model acadèmic WEB «Grup» i el camp IDPAG no defineixen automàticament aquesta agrupació.

**Actors UC-130 aprovats (DEC -02):** Secretaria i Gestió poden cercar, crear, editar esborranys, proposar/confirmar canvis comercials i accedir a les accions de cobrament delegades segons autorització real. Facturació no adquireix automàticament facultats dins UC-130; les pantalles i serveis econòmics conserven les ACL pròpies. **SIF/PAY** és font autoritativa de cobrament/facturació, **UC-107** valida matrícules, **UC-091** tarifes de cada curs, i **UC-112/016/021/023/088** orquestren pagaments. No inventar IDs de rol.

## 2. Vistes, accions i informació requerida

| Pantalla | Informació i accions | Comportament segur |
|---|---|---|
| P0 - Cerca i llistat | Cercar per grup, empresa, responsable, matrícula, curs/edició i estat; paginació | Filtratge server-side per permisos; sense dades excessives |
| P1 - Crear agrupació | Seleccionar empresa/responsable, etiqueta i inscripcions existents, o tramitar nova matrícula mitjançant UC-107 | Proposta d'identitat comercial nova, sense reassignar IDPAG ni inventar contracte |
| P2 - Fitxa de grup | Empresa, responsable, grup/versió, membres ID_INSC, curs/edició, procedència, preu vigent, descompte, quantitat facturada/cobrada, saldo SIF i avisos | Lectura diferenciada WEB vs SIF; historial i dates; no confondre preu amb deute |
| P3 - Participants | Afegir, proposar baixa, substituir edició quan permesa, validar duplicats/places; desar o descartar esborrany | Modificar composició dispara **previsualització automàtica** segons decisió B; mai mutació fiscal automàtica |
| P4 - Preus | Abans/després per matrícula, base, descompte, pacte vigent, import alternatiu, delta i totals; «Recalcular preus», «Modificar imports», «Confirmar proposta», «Descartar» | Recalcular és a més una acció manual per refrescar; qualsevol canvi vigent requereix confirmació autoritzada; els pactes es preserven (opció A) |
| P5 - Preparar pagament | Receptors fiscals confirmables per pagament, operacions existents, factures prèvies, imports pendents verificats; enllaços/canals de pagament segons UC pròpies | No obrir TPV ni facturar en prémer recalcular. Comprovar/renovar intents amb UC-112/016, no mutar DS_ORDER antic |
| P6 - Històric | Accions, motius, versions, intents, canvis de grup i preu, traça d'autoritzacions i errors | Registre no destructiu, privadesa i recuperació després d'incertesa |

**Mockup de referència, NO executat:** «Escola Exemple» amb Alumne A 80 EUR, B 80 EUR, C 120 EUR i total visual 280 EUR. Les quatre accions visibles són Afegir participant / Recalcular preus / Modificar imports / Preparar pagament. La captura etiqueta els imports «A_PAGAR», però el disseny FINAL ha de mostrar **preu comercial, A_PAGAR de WEB i saldo SIF com a magnituds diferents**; 280 EUR de l'exemple només suma els imports mostrats, no acredita deute fiscal de 280 EUR.

## 3. Recorrreguts funcionals

**F01 Consultar:** sessió → autoritzar P0 → cercador → pàgina de resultats → fitxa P2 → llegir relacions d'inscripcions, permisos, fonts de preu i cobertura fiscal → mostrar estats parcials explícits si manca font. **No** s'utilitza el grup acadèmic com a grup comercial sense mapping validat.

**F02 Crear:** des de P0/P1 l'actor proposa un grup amb empresa/responsable i matrícules seleccionades. Verificar duplicats, identitat, edició i capacitat (UC-107); registre de grup comercial amb ID propi **proposat**, mai usar IDPAG com a clau de grup. Previsualitzar condicions comercials, guardant la composició proposada sense sobreescriure les matrícules i els pactes existents; les decisions D130-01 i D130-05 ja permeten matrícula existent o nova via UC-107, grup d'empresa de mínim 1 i unicitat d'adscripció activa; només una confirmació conjunta de membres i imports publica l'estat comercial.

**F03 Afegir/retirar:** des de P2/P3 afegir inscripció existent o iniciar alta separada amb UC-107, o retirar-la del grup comercial sense donar de baixa la matrícula acadèmica automàticament. Versionar esborrany i cridar el càlcul automàtic; mostrar els canvis sense aplicar preus. Si hi ha operacions o factures prèvies, marcar REVISIÓ ECONÒMICA sense mutació.

**F04 Recalcular:** l'actor canvia composició o clica explícitament «Recalcular preus». Motor server-side llegeix les condicions **per curs i per pacte**, no un tram universal. Genera abans/després exactes en cèntims i indicadors d'elegibilitat. **La proposta no és un preu aplicat**. Import pactat: mostrar pactat vigent i alternativa, mai substituir-lo sense confirmació.

**F05 Modificar imports:** l'actor sol·licita import especial motivat **per matrícula**, sense tocar immediatament preu ni A_PAGAR. La proposta passa per validació de motiu, límits, rol i cobertura; confirmar canvis només amb permisos reals de Secretaria o Gestió, amb motiu, autor, import i vigència del pacte segons D130-02/03/04. Les accions de rectificació econòmica o fiscal es deriven a la UC propietària.

**F06 Confirmar/descartar:** verificar autorització, versió/hash de proposta, clau idempotent, possibles canvis de tarifa, places, pactes, cobertura SIF i intents de pagament. Si la situació és comercialment admissible, confirmar **una nova versió comercial** i auditar el motiu; si no, bloquejar o derivar a revisió. Descartar conserva els valors efectius antics. **D130-11 aprovada:** una sola confirmació comercial de membres i preus en una transacció local tot-o-res; no implica atomicitat distribuïda amb UC-107 ni PAY/SIF. El primer cobrament confirmat, encara parcial, impedeix aquesta confirmació.

**F07 Preparar/gestionar pagament:** mostrar saldo verificat i existència de factures, cobraments, enllaços i intents. Segmentar per receptor fiscal: **un receptor per pagament**, encara que un grup tingui moltes matrícules i IDPAG d'origen diferents. Després de confirmar una versió comercial lícita, delegar la preparació en UC-112/016/021/088; consulta/renovació/bloqueig via serveis existents. No reemetre factures ni reassignar fons des d'UC130.

## 4. Regles vigents i invariants

- **APROVAT**: preview automàtic quan canvia el grup; aplicar només després de confirmació expressa.
- **APROVAT**: preus pactats conserven vigència, encara que es mostri una alternativa; substitució únicament amb confirmació de Gestió autoritzada.
- **APROVAT**: Intranet pot agrupar cursos diferents; la compra pública UC118 segueix sent d'un curs.
- **APROVAT transversal UC088**: un receptor fiscal per pagament. IDPAG, grup administratiu, factura i cobrament no són el mateix.
- **SEGURETAT**: càlcul monetari en cèntims, sessió i rols reals, anti-CSRF, validació server-side, versions i locks transaccionals abans d'aplicar, no refiar-se de valors del client, journaling idempotent i fail-closed.
- **FISCAL**: SIF autoritatiu per factura/cobertura/saldo real. No modificar factures, allocations, CHARGE, DS_ORDER, saldo o deute històrics en una operació comercial de grup.
- **APROVAT (DEC -02/-03/-04):** grup ordinari d'empresa/entitat amb mínim 1, una matrícula en un únic grup actiu, Secretaria i Gestió amb operacions comercials UC-130, pacte per matrícula, confirmació conjunta i bloqueig total de l'editor des del primer cobrament confirmat (encara parcial).
- **ENCARA NO ACREDITAT/OBERT:** model persistent real, autorització tècnica per identificador de rol, precedència fina amb promocions segons decisions transversals, revocació d'intents en tràmit, política fiscal de correccions postcobrament i execució de GI-01..GI-54. No deduir-ne aprovació de DDL, merge ni desplegament.

## 5. Errors, alternatives i recuperació

| Situació | Expectativa de disseny, NO ruta activa |
|---|---|
| Sense sessió/rol o CSRF | 401/403, no filtrar dades ni efectuar cap canvi |
| Alta duplicada, membre d'una altra empresa, edició o places invàlides | 409/422; cap matrícula modificada |
| Versió obsoleta després d'un canvi concurrent | 409; recarregar grup i generar preview nou |
| Tarifa o pacte indeterminat | proposta incompleta i no confirmable |
| Falta estat econòmic SIF | bloquejar confirmació amb impacte econòmic; 503/REVIEW |
| DS_ORDER PENDING, cobrament, factura prèvia | no modificar snapshot antic; remetre a circuit pagaments/rectificació |
| Reintent amb mateixa requestId | mateix resultat si ja confirmat; comparar payload i no duplicar |
| Inconnexió després del COMMIT | reconciliar journal abans de donar èxit o tornar a aplicar |
| Diferents receptors | separar operacions de pagament, no agrupar-los en un únic CHARGE |

## 6. Fora d'abast i verificacions

No desenvolupar el motor WEB UC118, emissor fiscal, banc, reenviament automàtic de correus ni canvis a la carpeta original/codi-drive. Disseny d'entitat comercial, DDL i claus es determinarà després de revisar dades realment disponibles i obtenir decisions. **No és un GO per crear taules o alterar hosting**.

Diagrames d'ACTUAL/FINAL, classes, seqüències, estats, activitats per pantalla, components, desplegament i dades a l'índex UML. Matriu GI i encàrrec Codex als documents enllaçats des del README.
