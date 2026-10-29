# UC-116 / #1120 — Consulta alumne segura, tall incremental del canal (17/10/2026)

**Base revisada:** `main@2257d198e81bf408697a80a2d7fa8530ca269153`. **Estat:** implementació selectiva en branca; proves globals ajornades, NO-GO d'editor/modals legacy, sense merge/desplegament. Regles: `AGENTS.md`, [DEC-UC116-CONSULTA-HISTORIC-DESCOMPTES-2026-10-17](../../../00-control/01-governanca/DEC-UC116-CONSULTA-HISTORIC-DESCOMPTES-2026-10-17.md), [dossier 20](20-revisio-postmerge-dependencies-2026-10-17.md), [issue #1120](https://github.com/orgmeriemprismacat-del/verifactu/issues/1120).

## Fonts i límits revalidats

- **Canònic** `intranet/alumnes-mostrar-alumne.php@f6d71bef...` ja inclou consulta directa UC116, amb sessió revalidada i `UC116DiscountSummaryAccess`, formulari per ID WEB i CSRF. El JS `intranet/js/uc116-descompte-consulta.js@75b76533...` consulta el POST `ajax/alumnes/uc116ResumDescompte.php`, read-only i amb mínims permisos.
- **Codi de contrast** `codi-drive/intranet-actual/js/alumnes-mostrar-alumne.js@e2c11a4db8b19b3783ac859a46fabe1ea91dec95`, `original/intranet/js/alumnes-mostrar-alumne.js@4f1a8d...`: el cercador/editor completa una xarxa de callbacks, i l'antic modal carrega `ajax/alumnes/mostraModalConsultaInformacio.php` per GET. El controlador original `f2c9e213689aba99902645f8913919efde038d28` deserialitza un objecte Intranet i invoca un renderer del monòlit. **No és un servei canònic segur a copiar.**
- **Canal actual:** `intranet/Intranet.php@5fbd833c...` és buit, com també són inexistents al destí `intranet/js/general_v5.js`, `intranet/js/alumnes-mostrar-alumne.js` i `intranet/ajax/alumnes/mostraModalConsultaInformacio.php`. Les dependències opcionals d'UC042, canvi/baixa de curs, USOC i UC111 són fronts de propietari independent. No existeix una declaració de completitud de l'editor.
- **UC-002:** dos endpoints `guardarDadesPagament_ConsultaInformacio.php` i `guardarEnviarDadesPagament_ConsultaInformacio.php` tenen tombstones HTTP 410 en codi. El JS llegat els invoca per GET i distingia `save` de `save-send`; no es pot deduir que equivalen a `registerPayment`. [Issue propietària #751](https://github.com/orgmeriemprismacat-del/verifactu/issues/751).
- **UC-106:** `intranet/js/uc106-course-payment-navigation.js` observa el literal `#modalConsultaInformacio` / `#id-insc`. No s'ha d'enganxar a un modal de lectura de descomptes ni proporcionar un enllaç com si una consulta UC116 autoritzés pagament: el backend UC106 té un ACL independent.

## Canvi real implementat en aquesta candidata

La pantalla canònica rep **només per al rol UC116 autoritzat** el diàleg HTML natiu `#uc116-discount-readonly-dialog` amb una zona de detalls neta i tancament sense acció de servidor. El client existent `uc116-descompte-consulta.js`, després d'obtenir `detail` amb l'ID de la matrícula, construeix la resposta amb `textContent` i ofereix el botó «Obrir fitxa de consulta». El detall reutilitza l'objecte `result.entry` retornat pel mateix POST, **sense una segona consulta, credencial, endpoint ni concessió de permís**. La consulta de nous IDs neteja i tanca el diàleg anterior; les peticions antigues no poden obrir-lo.

### Cerca de matrícula exacta, sense obrir una segona API

El formulari de Cerca alumne a la mateixa pàgina accepta un **document identificatiu exacte** (6–20 caràcters ASCII alfanumèrics o guió), mai una cerca prefixada, un `LIKE` o un filtre arbitrari. Envia `action=search_document` al **mateix** `POST ajax/alumnes/uc116ResumDescompte.php`, amb el token CSRF UC116. A diferència de la consulta puntual per ID, el cercador imposa **dues autoritzacions**: rol administratiu real de lectura UC116 i `LegacyInvoiceReadAuthorization::assertCanView($user, '/alumnes/mostrar-alumne/')`, contra `apartats.ROLS_VISUALITZAR` revalidats. Qualsevol permís desconegut o BD no accessible falla tancat.

`UC116DiscountSummaryReader::searchDocument` executa `SELECT` parametritzat sobre `inscripcions.DNI=?`, en ordre d'ID decreixent i amb `LIMIT 21`, retornant **com a màxim 20 selectors** `id_insc/course/edition`. **No retorna el document d'entrada, nom, correu, DNI, UUID ni dades documentals**. La UX avisa si hi ha més de 20 coincidències; no s'ofereix enumeració massiva ni paginació per ara. En seleccionar un ID es reutilitza el formulari de detall original i el seu lector amb CSRF; les respostes de cerques anteriors no poden activar matrícules si es canvia el document cercat.

El cercador és un increment acotat basat en les entrades de document de Consulta alumne a `codi-drive`, no un cercador per noms, pagaments, factures ni una prova de titularitat. Si la permís `apartats` no es pot comprovar, la lectura per ID amb el rol UC116 continua independent, sense obrir aquesta cerca.

Identificador d'UI aïllat: **no** `#modalConsultaInformacio` ni `#id-insc`; cap callback UC106, UC002 o del JS de l'editor antic. El diàleg no exposa el DNI, el nom, documents, URL, hash, flags de cobrament ni controls de mutació. Amb navegador sense `HTMLDialogElement.showModal`, la lectura existent en línia continua funcionant.

**No es promou** el JS `general_v5.js` ni `alumnes-mostrar-alumne.js` antic. Tampoc es crea una ruta alternativa `mostraModalConsultaInformacio.php` amb permisos inventats. La resta de la Consulta / Modifica alumne **segueix PARCIAL** mentre el seu front reconstrueixi cercador, editor, sidebar, HTML, autenticació i connectors transversals. La candidata no altera `original/`, `codi-drive/`, `SIF`, taules o pressupostos.

## Diagrama de seqüència del tall nou

```mermaid
sequenceDiagram
    actor Administratiu
    participant P as Consulta alumne (UI)
    participant A as POST uc116ResumDescompte
    participant ACL as Sessió+rol+CSRF
    participant DB as WEB inscripcions
    Administratiu->>P: ID de matrícula WEB
    P->>A: action=detail, id_insc, csrf
    A->>ACL: revalidar usuari/rol real
    alt autoritzat i registre únic
        A->>DB: SELECT preparat per ID
        DB-->>A: TIPUS_DESC, VALID_DESC, A_PAGAR
        A-->>P: metadades sense permís de pagament
        P-->>Administratiu: resum read-only i fitxa en diàleg separat
    else denegat/estat ambigu
        A-->>P: error sense dades
        P-->>Administratiu: consulta no disponible
    end
```

## Proves previstes — no executades en aquest lot

`node intranet/tests/uc1120-safe-readonly-modal.test.cjs` incorpora contractes estàtics contra la font canònica del diàleg, ACL/CSRF, absència de mutadors retirats i renderitzat via `textContent`. La prova és **NOVA PERÒ NO EXECUTADA**; inclou ara també límit de 20, permís de pàgina addicional, selecció per ID i protecció contra respostes de cerca obsoletes; s'inclou a la campanya global ajornada. Falta executar lint PHP/Node, compatibilitat real d'HTML dialog, MySQL de lectura `SIF_LEGACY_DB`, sessió i rols, autorització de `apartats`, navegador, verificació d'accés al document, SMTP/Redsys i E2E DEV/PRE.

**Criteri de tancament de #1120 (no assolit):** encara cal completar la cerca general per noms i altres filtres, llistats/identitat del llegat, resultats filtrats, fitxa de matrícula completa, modal/edició funcional sense mutadors legacy i integracions UC001/002/042/106/111, amb evidència dels fronts propietaris. Aquest lot no afirma això: acredita únicament una peça de consulta documental segura sense duplicacions.
