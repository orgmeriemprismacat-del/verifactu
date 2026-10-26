# UC-130 — Dossier de Gestió de grups (Intranet)

**DECISIÓ POSTERIOR ACORDADA 24/10/2026 — PRIMER COBRAMENT PARCIAL BLOQUEJA UC-130.** Des del **primer cobrament real confirmat** d'una matrícula/obligació del grup, encara que sigui una fracció, el grup comercial s'ha de mostrar bloquejat i no editable; impedir al backend afegir/retirar, modificar pactes/imports comercials i confirmar esborranys. Consulta i historial continuen; **les fraccions pendents sí es poden continuar cobrant** mitjançant les UC econòmiques autoritzades sense reobrir l'editor. Intent PENDING ≠ cobrament confirmat, però resultat incert = bloqueig preventiu i conciliació. **SUPERADA PER** [DEC-UC130-BLOQUEIG-PRIMER-COBRAMENT-CONFIRMAT-2026-10-24-04](../../../00-control/01-governanca/DEC-UC130-BLOQUEIG-PRIMER-COBRAMENT-CONFIRMAT-2026-10-24-04.md) l'anterior «pagament parcial pendent / només bloqueig provisional»; les referències antigues es conserven com a històric. Correccions postcobrament via UC fiscal propietària, **PENDENT VALIDACIÓ FISCAL**. Decisió documentada en la PR #1301, encara NO a main ni implementada.


**DECISIÓ POSTERIOR APROVADA — D130-11 (24/10/2026):** La responsable ha confirmat la recomanació de **confirmar conjuntament els canvis de participants i els preus**. Tot canvi es prepara en un únic esborrany; el preview mostra membres i imports abans/després; només una confirmació expressa i autoritzada publica una nova versió comercial coherent. El commit de membres comercials i preus dins el mateix servei/BD és **tot o res**, amb validació de permisos/versions, locks, import en cèntims, cobertura SIF, idempotència i auditoria. **No es declara atomicitat distribuïda** amb l'alta acadèmica UC-107, WEB o PAY/SIF: si UC-107 havia creat una matrícula i falla l'adscripció comercial, conservar-la i reconciliar-la, sense facturar ni cobrar per la proposta. Grup pagat de només lectura; parcial/incert fail-closed. **SUPERADA PER** [DEC-UC130-CONFIRMACIO-CONJUNTA-2026-10-24-03](../../../00-control/01-governanca/DEC-UC130-CONFIRMACIO-CONJUNTA-2026-10-24-03.md) qualsevol anotació antiga D130-11 com a pendent, recomanació o no aprovada. La nova decisió és en la PR #1301, **no a main**; no hi ha implementació transaccional certificada.


**ACTUALITZACIÓ APROVADA 24/10/2026 · DEC-UC130-GRUPS-PERMISOS-PREUS-PAGAMENT-2026-10-24-02 (només PR #1301, NO main):** Secretaria i Gestió poden fer totes les operacions de la UC-130. Es poden seleccionar inscripcions existents i fer altes noves via UC-107. El grup ordinari pertany a una empresa/entitat, pot començar amb 1 participant i una matrícula no pot estar en dos grups comercials actius. Tarifa per trams/descomptes de **cada curs per separat**, sense comptador multiservici; excepció de preu negociat **per matrícula**, amb motiu, autor, import i vigència. «Modificar imports» inclou **preu comercial** (proposta/confirmació) i **pendent de cobrament** (via UC econòmica, sense escriptura fiscal directa). Des d'Intranet s'han de consultar/generar enllaços i gestionar transferències/cobraments manuals via UC existents. **Grup PAGAT: només lectura, botons d'edició deshabilitats i POST de mutació rebutjat al servidor**. Amb pagament parcial/incert, bloqueig preventiu fins a criteri aprovat. **D130-11 CONFIRMADA després: decisió -03 de confirmació conjunta de membres i preus (SUPERADA PER).** Qualsevol nota inferior que indiqui el contrari està **SUPERADA PARCIALMENT PER** la decisió nova. Canvis postcobrament: **PENDENT VALIDACIÓ FISCAL**.

Les preguntes antigues de 01/03/07 que figuraven com a pendents es llegeixen ara amb la resolució específica de la decisió 02. L'índex i els UML continuen a aquesta mateixa carpeta.


**Estat a 24/10/2026:** UC numerada provisionalment; funcionalitat aprovada **parcialment**; model/pantalla encara **en disseny**, no implementats. Cap document d'aquest lot no implica un merge o desplegament.

## Fonts i abast

- [01-proposta-gestio-administrativa-grups-2026-10-24.md](01-proposta-gestio-administrativa-grups-2026-10-24.md): document funcional originari a PR #1301.
- [03-fitxa-funcional-pantalla-2026-10-24.md](03-fitxa-funcional-pantalla-2026-10-24.md): especificació de pantalles, funcions i itineraris completa per a Codex.
- [04-contractes-fronteres-dades-2026-10-24.md](04-contractes-fronteres-dades-2026-10-24.md): ports, dades conceptuals, coherència comercial i fiscal, errors i recuperació.
- [05-matriu-proves-acceptacio-2026-10-24.md](05-matriu-proves-acceptacio-2026-10-24.md): cobertura i proves necessàries, encara no executades per aquesta documentació.
- [06-encarrec-implementacio-codex-2026-10-24.md](06-encarrec-implementacio-codex-2026-10-24.md): instrucció reutilitzable per a una nova sessió Codex.
- [07-decisions-pendents-2026-10-24.md](07-decisions-pendents-2026-10-24.md): qüestionari **històric** amb les resolucions vigents D130-01..11; no confondre preguntes anteriors amb decisions encara pendents.
- [08-index-uml-2026-10-24.md](08-index-uml-2026-10-24.md): 18 diagrames PlantUML font sota [uml/](uml/), renderitzat pendent.
- [09-inventari-fronteres-i-procedencia-2026-10-24.md](09-inventari-fronteres-i-procedencia-2026-10-24.md): dependències reals i propietaris per a Codex.
- [10-reconciliacio-cataleg-2026-10-24.md](10-reconciliacio-cataleg-2026-10-24.md): UC-130 candidata, sense reescriure la fotografia de les 142 UC.
- [11-auditoria-consistencia-i-gaps-2026-10-24.md](11-auditoria-consistencia-i-gaps-2026-10-24.md): revalidació d'estats, punts de risc en concurrència SIF i matriu concreta de feina pendent; **no representa prova E2E ni implementació nova**.
- [Evidència de validació documental/UML](../../05-proves-i-evidencies/UC-130/2026-10-24-revisio-documental-uml.md): comprovacions estructurals PASS, renderitzat NO EXECUTAT.

## Traçabilitat

- Decisió **aprovada però encara en branca**, DEC-UC118-UC130-PREVISUALITZACIO-GRUP-2026-10-24-01; PR [#1301](https://github.com/orgmeriemprismacat-del/verifactu/pull/1301).
- Implementació tècnica aïllada de preview, **no integrada a main**: PR [#1310](https://github.com/orgmeriemprismacat-del/verifactu/pull/1310); dossier 02 propi d'aquella PR, no duplicat en aquest lot.
- Seguiment [issue #1299](https://github.com/orgmeriemprismacat-del/verifactu/issues/1299). Repositori main auditat en aquesta sessió: 175bb506144a2b13223f310a83e5a79e8eb4536f.
- Prerequisits: UC-091, UC-107, UC-118 (#1287), UC-112, UC-016/016a/016b (#1099/#976), UC-021, UC-088, UC-006. No duplicar codi PAY/SIF d'aquestes branques.

## Captura proposada

La captura aportada el 24/10/2026 mostra «Gestió de grups», «Grup - Escola Exemple», 3 participants de Curs 1 i Curs 2 amb 80 + 80 + 120 = 280 EUR i quatre accions: «Afegir participant», «Recalcular preus», «Modificar imports», «Preparar pagament». **És un esquema amb imports ficticis; no és una pantalla ja implementada**. La creació d'una agrupació, retirada de participants, historial, confirmació de proposta i separació de saldo fiscal s'han d'especificar encara que no apareguin al mockup.

**Nota d'històric:** l'antecedent UC-118 no autoritza implementar multi-curs a WEB, aplicar preus automàticament ni crear una factura única per grup. Aquestes interpretacions queden SUPERADES PARCIALMENT per la decisió #1301 i els contractes fiscals vigents.
