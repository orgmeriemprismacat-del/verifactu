# Format comú dels dossiers UC · v1

**Decisió:** DEC-DOC-UC-FORMAT-2026-10-16-01. **Abast:** dossiers de `documentacio/04-casos-us/`, individuals i compartits. Criteri demanat per la responsable el 16/10/2026: la documentació va a GitHub i totes les UC han de seguir el mateix estil.

## Punt d'entrada a GitHub

`README.md` és la portada canònica de cada dossier. Els enllaços de navegació són relatius al repositori, amb text descriptiu. Cap instrucció essencial depèn d'un servidor `localhost`, un fitxer temporal, JavaScript o un visor HTML. GitHub mostra el Markdown i les imatges SVG estàtiques. `index.html` és una vista complementària descarregable; GitHub no el publica automàticament com una web.

Totes les portades tenen, en aquest ordre:

1. `Identificació i estat`: UC, títol, versió de format, abast de la revisió, estat tècnic separat.
2. `Fitxa funcional`: enllaç o pendent explícit.
3. `UML`: la mateixa taula de sis tipus, amb cobertura DESENVOLUPAT/FINAL i estat per peça.
4. `Traçabilitat, proves i evidències`: fonts, decisions, codi, proves i límits.
5. `Pendents i criteri de tancament`: buits documentals i funcionals sense falsos PASS.
6. `Documents conservats`: antecedents complets i SHA del README substituït, si existia.

El manifest `dossier.json` fa comprovables la identitat, els enllaços de portada i els pendents. Les portades antigues es preserven íntegres abans de substituir-les. No reanomenar ni promocionar en bloc documents històrics per adaptar-ne només el nom.

## Contingut de la fitxa funcional

La [plantilla](plantilles/fitxa-funcional-uc.md) recull el contingut mínim: metadades i fonts; objectiu/abast; actors/permisos; precondicions; entrades; regles; flux principal; alternatives/errors/recuperació; sortides/postcondicions; pàgines/accions/codi; dades/transaccions; efectes fiscals i econòmics; comunicacions; concurrència/idempotència; acceptació/proves; decisions i pendents.

Per a fitxes noves, usar `00-fitxa-funcional.md`. Si una fitxa existent té un altre nom, conservar-la i declarar-ne el camí al manifest. La plantilla no converteix el contingut en verificat. El generador històric `sif/tools/functional-card/` continua sent una eina d'esborrany; la seva síntesi ha de cobrir aquests camps, sense substituir les fonts aprovades.

## Peces UML i convencions

| Peça | Document nou recomanat | Fonts i imatges |
| --- | --- | --- |
| Casos d'ús | `03-casos-us.md` | `uml/03-casos-us-{actual,final}.{mmd,svg}` |
| Classes | `04-classes.md` | `uml/04-classes-{actual,final}.{mmd,svg}` |
| Seqüència | `05-sequencia.md` | `uml/05-sequencia-{actual,final}.{mmd,svg}` |
| Activitats | `06-activitats.md` | `uml/06-activitats-{actual,final}.{mmd,svg}` |
| Estats | `07-estats.md` | `uml/07-estats-{actual,final}.{mmd,svg}` |
| Components | `08-components.md` | `uml/08-components-{actual,final}.{mmd,svg}` |

`01-uml.md` és la galeria; les fonts/evidències s'enllacen des de la portada, encara que mantinguin noms antics. No cal fer dos diagrames d'estats o components sense utilitat: declarar `NO_APLICA` amb motiu revisat. Cap peça es considera existent només per una plantilla buida. Les activitats es concreten per pàgina/apartat quan el cas ho requereix; es poden afegir sufixos per acció mantenint índex i traçabilitat.

**ORIGINAL** és la còpia històrica; **ACTUAL PRODUCCIÓ** necessita evidència desplegada; **DESENVOLUPAT** fixa commit/branca; **FINAL** identifica objectiu i pendents. El sufix `actual` dels tres primers dossiers renderitzats vol dir DESENVOLUPAT, mai PROD. Les vistes pendents o conceptuals ho han de dir en el document i en el diagrama. No inventar APIs, classes, permisos, enums ni proves per omplir una peça.

Cada SVG porta títol/identificació i es referencia amb `![descripció](uml/nom.svg)`, juntament amb un enllaç a la font editable. Cada document té enllaç a fitxa, galeria i portada. Per exportacions: fons clar, tipografia Arial/sans-serif, text fosc, blau discret per dades/classes, i avís explícit de FINAL pendent. Les imatges han de ser llegibles i ampliables des del propi SVG, sense dependre del color per entendre l'estat.

La [configuració Mermaid compartida](mermaid-config.json) fixa paleta, tipografia i etiquetes de text SVG, amb `htmlLabels=false` global per evitar `foreignObject` que GitHub pot retirar. Els manifests renderitzats incorporen `style_profile=uc-v1` i SHA-256 d'aquesta configuració. Un canvi de configuració exigeix regenerar les exportacions i la seva evidència; el control detecta hashes desfasats. Les fonts Mermaid i els SVG usen LF; les còpies exactes de portades substituïdes conserven els bytes originals per `.gitattributes`.

## Adopció progressiva sense certificació fictícia

**Consolidació posterior del 16/10/2026:** el [traspàs de fragments contrastats](traspas-fragments-102-uc-2026-10-16.md) incorpora extractes parcials amb els sis apartats de dossier, conservant la fitxa completa com a referència. No substitueix una fitxa de setze apartats per un extracte. Deu dossiers passen de `reference-v1` a `index-v1` perquè classes, seqüència i activitats ara tenen document local revisat parcialment, amb els SVG/Mermaid ja existents. Recompte canònic posterior: 106 `reference-v1`, 33 `index-v1` i 3 `rendered-v1`, més el dossier compartit. Els recomptes de la preparació inicial que segueixen es conserven com a antecedent.

Hi ha tres perfils vigents de conformitat mecànica:

- `index-v1`: portada i manifest comuns, referències existents o pendents explícits; contingut heretat **NO REVALIDAT** en aquesta homogeneïtzació.
- `rendered-v1`: a més, les sis peces tenen document i dues fonts/imatges (o excepció `NO_APLICA` motivada), amb hashes en un manifest de renderització. La fitxa i els diagrames continuen podent ser tècnicament parcials.
- `reference-v1`: índex que obre directament fitxa i peces UML ja existents en altres carpetes, sense fitxes ni diagrames buits duplicats. Estat REFERENCIA_NO_REVALIDADA per al document localitzat; PENDENT només quan l'índex no localitza una peça específica, amb comprovació manual encara necessària.

Els tres dossiers UC-069/087/128 adopten `rendered-v1`. Hi ha 23 dossiers canònics heretats amb `index-v1`, 116 amb `reference-v1` i el dossier compartit UC-015-016 separat. L'[inventari complet](../04-casos-us/README.md) i el [registre de preparació](preparacio-cataleg-uc-2026-10-16.md) detallen els 142 IDs i la diferència d'abast. No s'ha reauditat el contingut funcional de tot el catàleg.

**Correcció del 16/10:** el perfil inicial `scaffold-v1` ha quedat substituït en aquests 116 dossiers per `reference-v1`, perquè les fitxes i els UML ja eren a `06-fitxes-funcionals/` i `07-uml-integrat/` de l'arxiu documental. S'han retirat únicament les plantilles buides pròpies verificades, conservant íntegres les fonts. El validador manté comprovacions del perfil anterior com a compatibilitat de lectura, però el preparador ja no el genera. El camp `source_path` identifica el document principal existent; no equival a una revalidació.

També s'inventarien els documents que romanen a `documentacio/06-fitxes-funcionals/` i `documentacio/07-uml-integrat/`, com a `existing_sources`; els de l'arxiu es conserven a `historical_sources`. Les referències poden obrir qualsevol d'aquestes ubicacions registrades. Quan hi ha document específic de classes/seqüència/activitats se'l prioritza davant d'una referència genèrica; la selecció documental no atribueix autoritat tècnica o fiscal nova. Els dos README d'entrada antics mantenen el material i apunten a la ubicació real dels fitxers traslladats.

`cataleg.json` enumera les identitats canòniques i les fonts concordants. El validador rebutja IDs duplicats, variants absents, carpetes no declarades o un dossier compartit comptat com a nova UC. El recompte ha de distingir sempre IDs canònics, dossiers individuals i dossiers compartits.

## Comprovació en PR

**Fragments de contrast:** els deu casos del [lot de fluxos del 16/10](revisio-detallada-fluxos-139-uc-2026-10-16.md) conserven `reference-v1`, perquè només s’han reescrit tres fragments DESENVOLUPAT. Exporten SVG i font editable sota `uml/`, amb evidència `09-evidencia-fragments-2026-10-16.json`. No s’han de promocionar a `rendered-v1` sense completar-ne les exigències, ni presentar els tres fragments com les sis peces íntegrament revalidades.

**Continuació del 16/10/2026:** la [primera passada funcional parcial dels altres 139 casos](revisio-funcional-139-uc-2026-10-16.md) afegeix una revisió específica al dossier i notes sobre les fitxes/UML existents. Conserva els perfils i els estats de referència: la revisió de frontera i components no equival a revalidar íntegrament la peça històrica. No es creen noves fitxes o diagrames buits. L’evidència distingeix proves pures/offline executades i criteris d’acceptació encara pendents.

```text
python .github/scripts/check-uc-documentation.py
python .github/scripts/test-uc-documentation.py
```

El workflow `UC documentation format` executa aquests controls amb accés de lectura. Rebutja carpetes UC sense portada/manifest, seccions divergents, referències inexistents, un pendent sense motiu, recursos renderitzats absents o alterats, SVG amb XML invàlid/contingut actiu i dependències locals dins dels enllaços nous de portada. Comprova els manifests de custòdia dels README substituïts. No reescriu fitxers ni executa HTML, PHP, SQL, Mermaid o serveis externs.

El control **no garanteix** exactitud semàntica de fitxa/UML, que una referència antiga sigui vigent, validesa fiscal, E2E ni deploy. La revisió humana i el protocol UC del 09/10 continuen aplicant. Un PASS de format amb pendents segueix sent parcial. L'exigència de checks abans de merge s'ha de configurar a les regles de GitHub; afegir el workflow no activa aquesta protecció automàticament.
