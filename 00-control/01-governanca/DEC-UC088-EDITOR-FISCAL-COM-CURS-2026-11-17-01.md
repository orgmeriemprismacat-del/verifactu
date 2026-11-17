# DEC-UC088-EDITOR-FISCAL-COM-CURS-2026-11-17-01 — Editor fiscal de PACK/GRUP igual que CURS

**Data:** 2026-11-17.  
**Origen de l'aprovació:** indicació expressa de la responsable en revisar captures de la pantalla inicial de PACK i del formulari CURS.  
**Estat funcional d'IU:** ACORDADA. **Estat d'integració:** implementació en branca, pendent de PR i validació.  
**Àmbit:** UC-088, UC-015 PACK i UC-016 GRUP, primera pantalla de `/confirmarFacturacioPack/` i `/confirmarFacturacioGrup/`.

## Problema i canvi aprovat

La consulta fiscal inicial del PACK/GRUP ja tenia un resum com CURS, però «Modificar dades fiscals» desplegava blocs de selecció d'inscripcions, font fiscal i pagador declarat incompatibles amb el disseny de CURS.

La pantalla d'edició ha de mostrar només:

1. El resum superior autenticat (PACK: títol real i cursos; GRUP: context del grup; import a pagar ara).
2. Els paràgrafs «Pots corregir les dades fiscals abans de revisar-les» i «La factura pot anar a nom de l'alumne o d'una altra persona o entitat, segons qui sigui el destinatari real del servei. No cal que coincideixi amb el titular de la targeta».
3. Els camps fiscals del receptor (nom/raó social, NIF, correu, adreça, CP, població, província, país), més la identificació fiscal addicional quan correspongui.
4. El requadre «Important» **amb exactament els quatre paràgrafs vigents a CURS**, retorn i acció «Continuar amb el pagament».

**No es mostren** la secció «Inscripcions d'aquest pagament», el selector visual «Quines dades fiscals vols utilitzar?», la secció «Destinatari de la factura» abans dels camps, ni «Pagador declarat». La pantalla posterior de revisió final es conserva separada i sense canvis. L'edició no inicia Redsys.

## Contracte tècnic i seguretat

- Els identificadors seleccionats, l'import i el pagador procedents del checkout actual continuen en controls **ocults** del POST; no es reinterpreta el titular de la targeta com el destinatari fiscal.
- `billing_source_choice` es conserva per satisfer el contracte de servidor; en lloc del radiogrup visible, la confirmació expressa és la revisió del formulari i el POST. Aquest canvi **supedita la presentació visual** de DEC-UC088-PAS-FISCAL-OBLIGATORI-2026-11-16-01, **no** l'obligació de revisar dades ni el control de servidor.
- No se salten `billing_csrf`, `recipient_billing_nonce`, el token de compra, el control de `recipient_key`, el bloqueig d'intents Redsys iniciats, l'abast SIF ni les validacions de quantitats i NIF.
- Una sola proposta autenticada pot omplir el formulari (PACK: proposta deduplicada; GRUP: responsable). Amb propostes fiscals diferents, **no es tria automàticament un receptor**: cal completar les dades.
- No canvien l'emissió, les factures, AEAT, la cua ni el worker.

## Limitació / dependència NO-GO

Aquesta simplificació **retira de la primera pantalla la capacitat de canviar manualment les inscripcions i l'import d'un rebut**. El checkout conserva les seleccions ja vinculades al rebut i, en un rebut nou, les inscripcions pendents predeterminades. Per a múltiples receptors o fraccions voluntàries, **cal resoldre la selecció en un pas anterior o en un flux específic abans de considerar aquest canvi plenament verificat**. Fins llavors, els casos incompatibles continuen rebutjats pel SIF i mai poden convertir-se silenciosament en un sol pagament multireceptor.

La decisió **NO SUPERA** DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01, ni DEC-FRAC-2026-10-11-01..06. Qualificació fiscal de tercers i de `declared_payer`: **PENDENT VALIDACIÓ FISCAL**.

## Traçabilitat i estats

- Fitxer WEB: `web/public/pagina_confirmar_facturacio_receptor.php`, JS: `web/public/js1619773569/pay-recipient-fiscal-choice.js`.
- Miralls byte-idèntics a `sif/private/checkout-release/`, amb SHA-256 de `release-manifest.json`.
- Prova estructural `web/tests/uc088_fiscal_choice_required_no_db.cjs`; invariants fiscal/SIF al backend intactes.
- **DOCUMENTAT:** sí. **IMPLEMENTAT:** a la branca indicada a la PR. **PROVAT:** només inspecció estructural fins a execució nativa. **VERIFICAT:** no; cal GET/POST 200, errors 422 i 409, JS/no-JS, edició després de revisar, GRUP i PACK, pagament parcial/multireceptor i responsive. **DESPLEGAT:** no; GitHub no fa FTP.
