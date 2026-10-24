# DEC-UC130-BLOQUEIG-PRIMER-COBRAMENT-CONFIRMAT-2026-10-24-04

**Data:** 24/10/2026. **Aprovació expressa:** a la proposta «Quan un grup hagi rebut el primer pagament, encara que sigui una fracció, vols que quedi bloquejat per modificar-ne participants i preus, i que les correccions posteriors es gestionin exclusivament mitjançant les UC econòmiques?», la responsable respon **«sí»**. **Estat:** ACORDADA FUNCIONALMENT, DOCUMENTADA A BRANCA (PR #1301 DRAFT), no integrada a main, no implementada, no provada ni desplegada. **Àmbit:** UC-130 Intranet / grup comercial; mantenir fronteres de UC-006/016/016a/016b/021/023/088/112.

## Regla funcional vigent

1. **Primer cobrament real confirmat, encara que sigui parcial:** si **qualsevol** matrícula/obligació vinculada al grup comercial té un cobrament confirmat segons font autoritativa SIF (i conciliació bancària quan correspongui), **tot el grup comercial entra en estat BLOQUEJAT_PER_COBRAMENT**. No esperar el cobrament complet ni usar un import mínim. Comprovar tot l'abast real del grup i les relacions de cobrament, no sols un únic IDPAG o A_PAGAR.
2. **Consulta disponible:** Secretaria i Gestió poden consultar fitxa, participants, tarifes/preus vigents, pactes, factures, pagaments, fraccions restants, enllaços existents i historial, segons autorització i privadesa. Estat visual clar, motiu de bloqueig i accions no disponibles.
3. **Mutacions comercials deshabilitades:** no permetre afegir/retirar inscripcions, canviar assignacions, editar pactes, modificar imports comercials, aplicar recàlcul ni confirmar un esborrany. La pantalla desactiva botons, però **el backend revalida l'estat de cobrament** en cada petició de mutació, abans i dins del límit de confirmació/locks. Rebutjar peticions forçades, versions antigues i carreres amb un pagament confirmat; no confiar només en la sessió, JS ni un flag local.
4. **Fraccions futures:** bloquejar l'edició comercial **no bloqueja el cobrament del deute restant** sobre obligacions correctament confirmades. Consultar/generar/reutilitzar enllaços i gestionar transferències i pagaments manuals només segons les polítiques dels serveis UC propietaris; per cada pagament, **un únic receptor fiscal**. No generar un CHARGE, una factura ni una nova obligació pel simple fet de consultar el grup.
5. **Correccions postcobrament:** qualsevol canvi de persones, preu o obligació ja cobrada/facturada es tracta **fora de l'editor UC-130**, mitjançant UC-006 i variants UC-016a/016b o les UC econòmiques/fiscals propietàries, amb **PENDENT VALIDACIÓ FISCAL** del tipus de correcció aplicable. No reobrir silenciosament la versió comercial ni reescriure factura, payment_transaction, payment_allocation, DS_ORDER o IDPAG històrics.
6. **Pagament en tràmit o resultat incert:** un intent PENDING no és per si sol un cobrament confirmat. Però si el resultat és indeterminat, el lector SIF falla, hi ha callback tardà o una conciliació pendent, el grup **queda provisionalment no editable (REVIEW/BLOQUEIG_PREVENTIU)** fins a obtenir certesa; no declarar-lo pagat sense evidència. La política de revocació/renovació d'intents correspon a UC-112/016, no al preview.
7. **No desbloqueig automàtic:** una devolució/rectificació posterior no reobre per si mateixa el grup comercial; qualsevol eventual política de desbloqueig és un nou supòsit a aprovar i auditar.

## Dades, errors i concurrència

L'adaptador real haurà de resoldre grupId comercial → membres ID_INSC → operacions/factures/allocation SIF i seus identificadors històrics. El motiu de bloqueig i la procedència del cobrament s'exposaran sense mostrar dades fiscals o personals inadequades. Amb cobraments confirmats: resposta de conflicte/bloqueig tipificada (candidat 409), sense mutacions; amb estat desconegut: 503/REVIEW segons el contracte existent. Revalidació transaccional i control de versió/idempotència de la confirmació conjunta D130-11, per evitar cursa entre preview i cobrament.

## Alternatives i relació amb decisions

- **Descartat:** permetre editar participants o preus entre una primera fracció i el cobrament final.
- **Descartat:** deduir PAGAT de A_PAGAR, IDPAG, un clic a PAY o un intent PENDING; no confondre factura emesa i pagament rebut.
- **Descartat:** inutilitzar els canals legítims de cobrament de la resta de fraccions perquè l'editor comercial està bloquejat.
- **COMPLEMENTA** DEC-UC130-GRUPS-PERMISOS-PREUS-PAGAMENT-2026-10-24-02 i DEC-UC130-CONFIRMACIO-CONJUNTA-2026-10-24-03. **SUPERADA PER aquesta decisió** la qualificació «pagament parcial = pendent de decisió / bloqueig provisional» dels dossiers UC-130 anteriors. Es manté la precaució sobre intents de resultat incert i qualsevol correcció fiscal postcobrament.

## Traçabilitat i proves

[Issue #1299](https://github.com/orgmeriemprismacat-del/verifactu/issues/1299) · [PR documental #1301](https://github.com/orgmeriemprismacat-del/verifactu/pull/1301) · [PR preview pur #1310](https://github.com/orgmeriemprismacat-del/verifactu/pull/1310) · #1287/#976/#1099 (fronts propietaris; no interferir).

Tests exigits: primera fracció mínima amb altres imports pendents; un membre de grup mixt cobrat; dos IDPAG antics; pantalla UI bloquejada i POST forçat denegat; pagament restant permès via UC; callback tardà, lectura SIF caiguda i competència entre confirmació i cobrament; replay; factura emesa no equivale automàticament a cobrament. **NO EXECUTATS en aquest canvi documental.** Cap merge, FTP, DDL/migració, flags, Redsys, AEAT ni desplegament.
