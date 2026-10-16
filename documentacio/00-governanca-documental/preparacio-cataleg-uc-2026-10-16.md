# Preparació de tots els dossiers del catàleg UC

**Data:** 16/10/2026. **Decisions:** DEC-DOC-UC-PREPARACIO-CATALEG-2026-10-16-02 i correcció DEC-DOC-UC-REFERENCIES-2026-10-16-03. **Lliurament:** índex comú amb enllaç directe als documents que ja existeixen; vigència pendent de revalidar segons cada dossier. Canvis locals a `codex/docs-uc-069-087-128`; no s'han publicat ni integrat a GitHub en aquest lot.

## Abast i recompte

| Element | Quantitat | Significat |
| --- | ---: | --- |
| Identificadors canònics | 142 | 129 numèrics, UC-001–UC-129, i 13 variants amb sufix |
| Dossiers individuals ja existents abans d'aquest pas | 26 | Es conserva fitxa/UML/codi i es completen els enllaços d'antecedents al manifest |
| Índexs individuals nous | 116 | Perfil reference-v1: obren fitxes i UML existents en altres carpetes, amb pla de revisió |
| Dossier compartit UC-015-016 | 1 | Conservat separat; no suma cap ID canònic |
| Carpetes UC resultants | 143 | 142 individuals més una compartida |

Les variants són UC-014a/b, UC-016a/b, UC-018a, UC-019a/b, UC-020a/b/c/d, UC-025a i UC-029a. No s'absorbeixen en el cas pare ni es canvien els seus estats funcionals. Crear la carpeta no reprèn una variant aparcada.

Els 27 índexs del pas anterior eren les carpetes materialitzades, no tot el catàleg. **SUPERADA PER aquesta preparació només la limitació de cobertura estructural a 27 carpetes**; els estats funcionals i les evidències del pas anterior mantenen el seu tall.

## Fonts i reconciliació

El [catàleg verificable](../04-casos-us/cataleg.json) conserva identitat, denominació i dossier de cada cas. Es comprova la coincidència exacta entre les 142 files de la reconciliació del 12/10 i la taula del catàleg mestre històric; també es comproven els 129 números i les 13 variants. Cap títol nou ni ID s'ha deduït dels noms d'una carpeta.

Cada dossier canònic enllaça la fitxa funcional històrica i els documents UML trobats amb el seu prefix exacte. Els hashes `sha256_lf` normalitzen només CRLF a LF per identificar el mateix text entre checkouts Windows/Linux; no són hashes de producció ni evidència de validació semàntica. Els materials romanen a `documentacio-pendent-validacio/`: no es copien o promocionen en bloc com a contingut revisat.

Els documents conservats a `documentacio/06-fitxes-funcionals/` i `documentacio/07-uml-integrat/` també s'enllacen, sense moure'ls a l'arxiu ni substituir-los. Els dos README d'entrada tenien 358 enllaços a documents ja traslladats: s'han reparat 140 de fitxes i 218 d'UML perquè obrin la seva ubicació real. Això corregeix navegació, no el contingut de les fonts.

Les famílies candidates, ampliacions i casos sense ID de la reconciliació continuen fora d'aquest recompte, pendents de formalització. Les seves evidències es conserven; no s'han inventat dossiers amb números nous per aparentar cobertura total del negoci.

## Què conté cada índex nou

- Portada comuna i `dossier.json`, identificats amb el catàleg.
- Enllaç principal a la fitxa funcional ja escrita en la seva ubicació.
- Índex UML amb enllaços directes als documents integrats o a les peces separades de classes, seqüència, activitats i altres tipus localitzats. Es prioritza el document específic quan existeix.
- Pla de revisió amb vuit passos pendents, sense crear una segona fitxa buida o una segona sèrie de diagrames.
- Enllaços i hashes dels antecedents. REFERENCIA_NO_REVALIDADA significa que el document existeix i cal comprovar-ne vigència; PENDENT significa peça específica encara no localitzada per l'índex, que necessita cerca manual.

El resultat permet repartir i reprendre les UC amb el mateix punt d'entrada mentre es decideix el treball funcional, aprofitant el material escrit. Els documents originals i les seves limitacions es conserven a les ubicacions existents.

**Correcció del primer intent de preparació:** s'havien generat una fitxa i sis apartats UML buits per cadascun dels 116 dossiers. Aquestes 812 plantilles pròpies s'han retirat després de verificar-les exactament contra el generador anterior. No s'ha eliminat cap fitxa o UML preexistent. Els enllaços principals apunten ara al contingut existent, evitant que la preparació faci pensar que encara s'ha d'escriure de zero.

## Comprovacions i manteniment

```text
python .github/scripts/prepare-uc-dossiers.py
python .github/scripts/prepare-uc-dossiers.py --write
python .github/scripts/check-uc-documentation.py
python .github/scripts/test-uc-documentation.py
```

El preparador mostra el pla per defecte; `--write` crea només els índexs que falten i actualitza índexs/manifests comuns. Rebutja fonts canòniques divergents i carpetes alienes al catàleg sense classificació. No genera ni sobreescriu fitxes o UML; localitza el contingut existent. La funció de recompte del validador exigeix els 142 dossiers exactes, incloses variants, i el dossier compartit declarat.

L'[evidència del primer pas](verificacio-preparacio-cataleg-2026-10-16.json) conserva el tall anterior amb plantilles; la [verificació de referències existents](verificacio-referencies-existents-2026-10-16.json) descriu la correcció actual. El workflow de format queda preparat per GitHub; execució remota i configuració d'obligatorietat del check encara pendents.

## Què continua pendent

Llegir i revalidar el contingut de cada UC, decisions i PR actuals; concretar actors/pàgines/accions i permisos; contrastar codi i dades; completar UML i exportacions quan pertoqui; definir i executar proves; obtenir evidència d'entorn i decidir tancament. Aquesta preparació no acredita implementació, fiscalitat, E2E ni producció i no modifica codi de negoci, BD, flags o desplegament.
