# Classificació documental del SIF PrisMa en quatre àmbits

**Estat:** classificació i índexs documentals preparatoris. **No és una auditoria exhaustiva ni un dossier de lliurament validat.**
**Base inspeccionada:** `main@999286dba23351ee60692858e8bd337fc643520b` (17/10/2026).
**Decisió:** [DEC-DOC-QUATRE-AMBITS-2026-10-17-01](../../00-control/01-governanca/DEC-DOC-QUATRE-AMBITS-2026-10-17-01.md).

## Quatre àmbits sense confondre les fonts de veritat

| Àmbit | Índex | Què documenta | Lliurament |
| --- | --- | --- | --- |
| **Producte** | [01-producte.md](01-producte.md) | Abast, prestacions reals, usuaris, manuals, límits i procediments d'ús | Sí, un cop validat i vinculat a versió |
| **Compliment fiscal** | [02-compliment-fiscal.md](02-compliment-fiscal.md) | Abast AEAT, declaració responsable, controls fiscals i evidències per versió | Sí, documents aplicables després de verificació i signatura, quan pertoqui |
| **Desenvolupament** | [03-desenvolupament.md](03-desenvolupament.md) | Arquitectura detallada, UC, UML, APIs, BD, migracions, tests i desplegament tècnic | Intern; annexos tècnics seleccionats segons destinatari |
| **Control** | [04-control.md](04-control.md) | Decisions, auditories datades, seguiment, riscos, PR, inventaris i Trello | Intern, no incloure massívament al dossier |

Aquests quatre índexs **classifiquen rutes existents sense copiar-les ni canviar-ne la propietat**. Hi ha documents amb contingut transversal: la classificació principal segueix la funció del document, i els índexs dels altres àmbits hi poden enllaçar sense duplicar la font.

## Regles de vigència

1. Distingir **ORIGINAL**, **ACTUAL PRODUCCIÓ**, **DESENVOLUPAT** i **FINAL proposat**; `main` no és producció.
2. Distingir **DOCUMENTAT**, **IMPLEMENTAT**, **PROVAT**, **VERIFICAT** i **DESPLEGAT**. Una PR o UML no és una prova E2E.
3. `documentacio-pendent-validacio/` es manté històrica/pendent: no promocionar massivament ni convertir esborranys en documents signables.
4. Les decisions aprovades mantenen la font canònica a `00-control/01-governanca/`. Una decisió pot ser aplicable al producte i, alhora, tenir com a font un document de control.
5. Els UML de `documentacio/04-casos-us/UC-XXX/`, `documentacio/07-uml-integrat/` i l'històric requereixen revalidació per UC i per SHA abans de publicar-se com a finals.
6. No renumerar ni moure directament les carpetes `01-*`, `05-*`, `06-*`, `07-*`: poden existir enllaços i manifests. No suprimir Markdown de controls.
7. No modificar executables, migracions, fluxos fiscals o comprovacions CI com a part d'aquesta classificació.

## Porta d'entrada a la revisió final

La **consolidació i el paquet de lliurament** esperaran la validació funcional mínima del circuit **WEB → PAY/SIF → compra CURS**, incloent confirmació de dades fiscals, intenció, cobrament/retorn Redsys, emissió, persistència i recuperació aplicables. Això és el **disparador de la revisió**, no una acreditació de tot el SIF, ni un substitut de la resta de proves fiscals, de seguretat o d'entorn.

Després d'aquest primer E2E, cal:
- fixar versió del SIF, SHA i entorn efectivament verificat;
- auditar document per document (vigent / pendent / superat / no aplicable), sense inventar-ne el contingut;
- consolidar el dossier de **producte** i el de **compliment fiscal**;
- seleccionar només els UML i annexos tècnics comprovats;
- generar una publicació versionada i un manifest amb fonts, checksums i aprovacions.
