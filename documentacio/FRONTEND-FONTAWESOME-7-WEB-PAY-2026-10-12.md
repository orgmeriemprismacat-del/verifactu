# Decisió frontend: jQuery/Bootstrap i Font Awesome 7 a PrisMa

**Data:** 2026-10-12 · **Estat:** decisió aprovada d'arquitectura frontend, implementació parcial a PR #578 · **Desplegament:** NO-GO.

## Decisió funcional i tecnològica

1. **Conservar jQuery i Bootstrap**, imprescindibles per al JavaScript actual del formulari, AJAX, navegació, modals, collapse i botons de pagament. No eliminar-los ni migrar a Bootstrap 5 dins del tall WEB↔PAY. La versió actualmente usada és jQuery completa 3.5.1 i Bootstrap JS 4.5.0. El codi de la portada també requereix TouchSwipe 1.6.4. Les actualitzacions de seguretat/versions han de passar regressions separades.
2. **Font Awesome únic i oficial** per a totes les superfícies, en comptes del CSS intern històric `font-awesome-prisma.min.css` (que barreja @font-face 4.7/5.x). Referència objectiu: **Font Awesome 7.3.1**, última versió publicada el 7 de juliol de 2026 segons la pàgina oficial consultada el 12/10/2026. Aquest número és una decisió de versió objectiu, **no un fet verificat del Kit remot**.
3. L'únic embed proposat en aquesta etapa és el Kit que ja consta a la branca: `https://kit.fontawesome.com/4243633f4a.js`, carregat amb `defer`, una sola vegada per document. El Kit s'ha de configurar des del **panell oficial del titular del compte**: v7.3.1/7.x, compatibilitat de classes v4/v5, tecnologia **Web Fonts**, domini(s) autoritzats de WEB/PAY i selecció d'icones adequada. L'URL del Kit no determina per si sola la versió que realment serveix.
4. **Rendiment:** primer fer l'inventari de les icones reals de WEB, PAY i capçal/peu AJAX; després usar **By Icon** si el Kit/pla ho permet i s'ha confirmat que no falten icones. Alternativa: **By Style** (Solid, Regular, Brands segons ús). No carregar alhora FA4/FA5 i FA7, no carregar dos Kits i no afegir `all.css` d'una altra font.
5. Avaluar la modalitat **CSS-only** del Kit oficial quan Web Fonts v7 estigui configurat i es disposi de l'enllaç CSS **literal proporcionat pel panell**. **No inventar** una URL `.css` a partir de la `.js`: el canvi de tecnologia/URL és un segon tall amb mesura abans/després (CSS pot ser render-blocking; JS `defer` pot tenir petit retard en les icones).
6. La configuració remota, el contingut final servit pel Kit i l'existència de totes les icones han de ser **comprovats per navegador a DEV/PRE**; cap comprovació textual del repositori els acredita.

## Codi preparat i fonts úniques

- `sif/checkout-legacy/`: els 14 formularis/pàgines PAY i els quatre retorns Redsys del navegador tenen un únic Kit oficial, i han deixat d'importar explícitament el CSS FA intern. La lògica SIF/AEAT, Redsys i factures no es modifica amb aquesta decisió.
- `web/index.php`: portada WWW promocionada des de l'original legacy a la font canònica amb l'únic Kit extern i **sense** `font-awesome-prisma.min.css`; jQuery, Bootstrap i TouchSwipe **preservats**. Aquest fitxer nou **no equival a una WEB completa preparada per producció**, i no s'ha de pujar per FTP com a substitució automàtica de l'actual `index.php` fins que els recursos, BD, AJAX i E2E estiguin conciliats.
- `codi-drive/web-actual/index.php`: material històric sense alterar, amb CSS antic; només per a comparació i drenatge. Els nous canvis s'han de fer a `web/`, `sif/` o `intranet/` segons propietat.
- `web/tests/www_fontawesome_inventory.cjs --json`: inventari estàtic ampli de classes `fa-*` de WEB/PAY i selectors `::before` del CSS vell. **No equival a una prova de representació real** de totes les icones.
- `web/tests/www_fontawesome_contract_test.cjs`: contracte d'un únic Kit per portada/18 pàgines PAY i jQuery/Bootstrap preservats.
- `sif/src/Service/PayCheckoutRemoteScriptAudit.php`: política de càrregues externes revisades, que no prohibeix indiscriminadament jQuery/Bootstrap, i detecta Kit duplicat/absent.

## Llista de verificació abans del desplegament

- [ ] Confirmar al panell real de Font Awesome: versió 7.3.1, Web Fonts, compatibilitat v4/v5, Kit/pla i dominis WEB/PAY.
- [ ] Revisar a DEV/PRE el menú responsive, les icones del footer AJAX, els modals Bootstrap, els errors de formulari, els descomptes, els pagaments PACK/GRUP/REGAL/TALLER i els retorns del banc.
- [ ] Inventariar els selectors pseudo-element amb unicode/css de FA 4/5 i canviar els que no tinguin correspondència efectiva a v7.
- [ ] Comprovar a **Network**: una única càrrega del Kit, sense font CSS FA 4/5, sense icones en blanc, sense URL/token enviats a serveis de tercers i sense bloquejos CSP.
- [ ] Comparar abans/després: peticions, transferència gzip/brotli, LCP, CLS, INP, temps visible d'icones i retard AJAX capçal/peu; controlar cache i Chrome Mobile.
- [ ] Revisar protecció CORS/SRI i versions de jQuery/Bootstrap en una tasca independent. No afegir hashes no verificats ni canviar versions en el mateix tall.
- [ ] Mantenir `SIF_PAY_WEB_ROUTER_ENABLED=0` i `SIF_PAY_FONTAWESOME_V7_KIT_VERIFIED=0` mentre no hi hagi evidència browser i test complet; no tractar un flag manual com a substitut d'una prova.

**Fonts externes oficials:** https://fontawesome.com/versions · https://docs.fontawesome.com/web/setup/use-kit · https://docs.fontawesome.com/web/dig-deeper/performance · https://docs.fontawesome.com/upgrade/upgrade-from-older-versions

**No hi ha desplegament ni fusió a main d'aquesta decisió.**

## Cobertura ampliada a WWW

A mes de la portada, s'ha instal.lat el mateix Kit oficial a les set pagines d'inscripcio WEB canonica. En total el contracte estatic comprova vuit documents WWW (home + 7 inscripcions) i divuit documents PAY: un sol Kit per document, sense referencies internes al CSS font-awesome-prisma.min.css a les fonts canonique i amb jQuery i Bootstrap intactes. La portada tambe manté TouchSwipe.

El pas seguent es validar les icones que generen AJAX, els noms antics (FA4/FA5), els selectors CSS ::before, el rendiment i la configuracio real del Kit oficial a DEV/PRE. Els frontends d'intranet i els historics de codi-drive/intranet-actual necessiten auditoria separada. Aquest canvi es de codi canonic: no constitueix una autoritzacio de desplegament.
