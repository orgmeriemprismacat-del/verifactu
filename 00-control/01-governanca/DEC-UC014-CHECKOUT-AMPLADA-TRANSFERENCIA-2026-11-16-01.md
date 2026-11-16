> **SUPERADA PARCIALMENT (16/11/2026):** [DEC-UC014-RESTAURAR-ESTIL-TRANSFERENCIA-FRACC-2026-11-16-02](DEC-UC014-RESTAURAR-ESTIL-TRANSFERENCIA-FRACC-2026-11-16-02.md). L'estil de targeta bancària i la columna global 940/1140 px de les PR #1849/#1857, així com l'exclusió de transferència quan `TIPUS_DESC==1 && FRACCIONAT`, queden revocats. La descripció següent és històrica; continuen vigents els guards de descompte validat i el cas especial JASOM.

# DEC-UC014-CHECKOUT-AMPLADA-TRANSFERENCIA-2026-11-16-01 — Una sola columna de pagament i aclariment de transferència

**Data:** 2026-11-16  
**Decisió:** ACORDADA en l'àmbit estètic; **sense autorització per ampliar els mètodes de cobrament**.  
**Origen:** captura de PAY-DEV amb resum de preu/pagat/pendent ample i formulari/OTP en una columna més estreta. La responsable pregunta «queda raro i perquè no apareix el pagament per transferencia?».

## Problema i solució visual acordada

La pàgina CURS té un resum econòmic a tota l'amplada Bootstrap (~1140 px), però la secció «Pagament amb targeta», el formulari i el codi d'accés es limiten a 720 px. Això trenca l'alineació i fa difícil descobrir que hi pot haver una alternativa per transferència per sota del formulari.

S'alinea **tota la pàgina CURS** en una columna centrada d'un màxim de **940 px**: títol, dades, resum, text introductori, import, verificació i, quan pertoqui, dades de transferència. El resum continua amb tres columnes i barra de progrés. El formulari i OTP comparteixen la mateixa amplada visual del resum, amb el CSS restringit exclusivament a CURS. A mòbil s'utilitza el 100% de l'amplada disponible.

## Transferència: elegibilitat conservada, no ampliada

La condició existent a `PagamentCursAutomatic::mostrar()` **no es canvia**:

- Dins del circuit CURS ordinari, només s'ofereix transferència/ingrés bancari si `VALID_DESC == 1` i **no** és simultàniament `TIPUS_DESC == 1` (descompte Alumne PrisMa) **i** pagament fraccionat.
- La branca especial `JASOM` manté el seu flux propi. No es dedueix de la captura l'estat real de `VALID_DESC`, `TIPUS_DESC` o `JASOM`, de manera que no es pot afirmar quina exclusió afecta la matrícula mostrada.
- **Quan està permesa**, el bloc bancari es mostra en una targeta equivalent al final de la pàgina, amb un enllaç visible des de «Pagament amb targeta» fins a la secció. Els IBAN/conceptes i avisos existents no canvien.
- **Quan està exclosa**, s'ofereix un avís neutral indicant que la transferència no està habilitada per aquella modalitat i que cal consultar Secretaria abans de fer cap ingrés; no s'exposen dades internes, permisos ni estats fiscals.

L'alternativa d'eliminar el guard i mostrar sempre els comptes **queda PENDENT DE DECISIÓ I VALIDACIÓ OPERATIVA/FISCAL**, perquè el cobrament manual necessita conciliació de l'operació, l'import exacte, el receptor, la factura i el saldo pendents i no és equivalent a una fracció confirmada per Redsys.

## Garanties

- No es modifiquen descomptes, import autoritzat, fraccions, custòdia, OTP, Redsys, conciliació bancària, SIF/AEAT, DDL, notificacions ni permisos.
- S'actualitzen còpies a `web/` i `sif/private/checkout-release/`; els sis hashes corresponents de `release-manifest.json` i el paquet FTP selectiu continuen coherents.
- Revisió de pantalla `uc014-20261116d`, recursos `uc014-ui-20261116d`.
- **DOCUMENTAT:** aquest acord i l'índex. **IMPLEMENTAT:** fusionat a `main` per [PR #1849](https://github.com/orgmeriemprismacat-del/verifactu/pull/1849), commit `3185dd79e0a3af4f488c0505deaeafcd380789e8`. **PROVAT:** 110 assertions PASS amb fonts GitHub executades a V8 i mòduls Node simulats; 14 comprovacions postfusió. No equival a PHP/Node natius ni a HTTP/FTP. **VERIFICAT A PAY-DEV:** pendent. **DESPLEGAT:** pendent de FTP, no acreditar-ho per una fusió GitHub.

**Decisions relacionades:** [DEC-UC014-FORMULARI-IMPORT-UX-2026-11-16-01](DEC-UC014-FORMULARI-IMPORT-UX-2026-11-16-01.md) i [DEC-UC014-PAGAMENT-RESUM-VISUAL-2026-11-15-01](DEC-UC014-PAGAMENT-RESUM-VISUAL-2026-11-15-01.md). Aquest acord només n'afina la maquetació; no les supera en les regles econòmiques.

## Rectificació de disseny 16/11/2026 — uc014-20261116e

La revisió real de PAY-DEV **revoca el límit visual anterior de 940 px** i restaura el contenidor corporatiu Bootstrap fins a 1140 px. Es manté el resum de preu/pagat/pendent i la barra amb accent blau PrisMa. S'elimina el paràgraf/enllaç «També pots pagar per transferència…» de dins «Pagament amb targeta» perquè el mètode bancari és un apartat independent; també l'avís nou de transferència no disponible introduït a la PR #1849. No canvia l'elegibilitat de `VALID_DESC`, `TIPUS_DESC` i fraccionament ni s'altera Redsys, la conciliació, SIF/AEAT o les dades bancàries. Revisió visual i FTP a DEV pendents després de fusionar.
