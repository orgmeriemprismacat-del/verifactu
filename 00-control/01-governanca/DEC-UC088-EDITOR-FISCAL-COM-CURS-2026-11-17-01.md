# DEC-UC088-EDITOR-FISCAL-COM-CURS-2026-11-17-01 — Editor fiscal de PACK/GRUP igual que CURS

**Data:** 2026-11-17.  
**Origen de l'aprovació:** indicació expressa de la responsable en revisar captures de la pantalla inicial de PACK i del formulari CURS.  
**Estat funcional d'IU:** ACORDADA. **Estat d'integració:** integrada a `main` per la PR #1912, squash `b14837123d853ae60250da7846500f46e424cd43`; verificació HTTP i desplegament independents pendents.  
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

- El pagador declarat es conserva en controls ocults i es recupera del POST anterior (document `dni` de PACK, `nif` de GRUP, nom explícit); quan manca una dada, només s'utilitza com a proposta la identitat d'una única inscripció/responsable autenticada pel SIF. No es presumeix qui és el titular real de la targeta.
- La selecció de les inscripcions i l'import es conserven **editables únicament sota un desplegable opcional**, «Necessites fraccionar o separar el pagament?», inicialment plegat, fora del formulari fiscal principal. Les dades seleccionades continuen al POST i el SIF en comprova import, receptor i saldo. Els casos parcials i multireceptor no queden bloquejats per la simplificació visual.
- `billing_source_choice` es conserva per satisfer el contracte de servidor; en lloc del radiogrup visible, la confirmació expressa és la revisió del formulari i el POST. Aquest canvi **supedita la presentació visual** de DEC-UC088-PAS-FISCAL-OBLIGATORI-2026-11-16-01, **no** l'obligació de revisar dades ni el control de servidor.
- No se salten `billing_csrf`, `recipient_billing_nonce`, el token de compra, el control de `recipient_key`, el bloqueig d'intents Redsys iniciats, l'abast SIF ni les validacions de quantitats i NIF.
- Una sola proposta autenticada pot omplir el formulari (PACK: proposta deduplicada; GRUP: responsable). Amb propostes fiscals diferents, **no es tria automàticament un receptor**: cal completar les dades.
- No canvien l'emissió, les factures, AEAT, la cua ni el worker.

## Continuïtat funcional i límits de validació

La selecció parcial, l'import i la segregació per receptor **no desapareixen**: es mostren en un desplegable opcional que només s'obre quan l'usuari ho necessita. No es canvia la regla d'un receptor per rebut ni es genera un segon cobrament. Per a un PACK amb dos cursos de destinataris diferents, l'usuari selecciona al desplegable només les inscripcions corresponents a un receptor i en prepara el pagament independent. L'import del resum s'actualitza quan canvia la selecció amb JavaScript; el SIF revalida el POST exactament com abans.

**VERIFICACIÓ PENDENT:** comprovació en navegador i PAY-DEV de les opcions plegades, del camp import, dels 422 quan no hi ha cap línia seleccionada, del pagament fraccionat i dels accessos inicials del pagador. En cas d'entrada contradictòria, el servidor manté el rebuig segur.

La decisió **NO SUPERA** DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01, ni DEC-FRAC-2026-10-11-01..06. Qualificació fiscal de tercers i de `declared_payer`: **PENDENT VALIDACIÓ FISCAL**.

## Traçabilitat i estats

- Fitxer WEB: `web/public/pagina_confirmar_facturacio_receptor.php`, JS: `web/public/js1619773569/pay-recipient-fiscal-choice.js`.
- Miralls byte-idèntics a `sif/private/checkout-release/`, amb SHA-256 de `release-manifest.json`.
- Prova estructural `web/tests/uc088_fiscal_choice_required_no_db.cjs`; invariants fiscal/SIF al backend intactes.
- **DOCUMENTAT:** sí. **IMPLEMENTAT:** integrat a `main` amb la PR #1912 (la PR #1906 ha quedat tancada com a superada). **PROVAT:** només inspecció estructural fins a execució nativa. **VERIFICAT:** no; cal GET/POST 200, errors 422 i 409, JS/no-JS, edició després de revisar, GRUP i PACK, pagament parcial/multireceptor i responsive. **DESPLEGAT:** no; GitHub no fa FTP.
