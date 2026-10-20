# UC-014 — render PlantUML i regressions aïllades (20/10/2026)

## Tall i abast

- Repositori: `orgmeriemprismacat-del/verifactu`; base de treball `main@d195e5a2b8d5057ab6bccd0eb3c6e5841db9341a`.
- Font UML canònica inalterada: [U1–U7](../../04-casos-us/UC-014/18-uml-vigent-2026-10-17.md) (7 blocs) i [P-CUR-01..07](../../04-casos-us/UC-014/20-activitats-per-pagina-2026-10-17.md) (8 blocs).
- No es modifica el codi de cobrament, la política fiscal ni cap fitxer de configuració d'entorn. `original/` i `codi-drive/` intactes.

## Comprovacions i resultat efectivament acreditat

| Control | Resultat en aquest tall | Evidència |
| --- | --- | --- |
| Existència del conjunt editable de 15 UML a main | COMPROVAT per lectura dels dos Markdown (7 + 8), no equival a sintaxi vàlida | Fitxers d'origen enllaçats |
| Render gràfic PlantUML | **NO EXECUTAT localment**: Java i Graphviz presents, executable/jar PlantUML absent; cap PASS atribuït | La suite nova resta en branca fins a resultat CI |
| Runner reproduïble amb validació PlantUML i SVG | IMPLEMENTAT EN BRANCA, pendent execució | `.github/scripts/render-uc014-plantuml.py` |
| Evidències automàtiques | PREPARAT, no publicat cap artifact executat en aquest tall | `.github/workflows/uc014-plantuml-offline.yml` |
| Contractes funcionals offline PHP/Node | PENDENT de resultat d'execució del job posterior al render | Job `safe-offline-contracts` |
| SQL/MySQL E2E, navegador, Redsys, SMTP, AEAT, PDF/QR, hosting | **NO EXECUTATS** i NO-GO d'activació | [Matriu de gates](../../04-casos-us/UC-014/19-matriu-documental-i-proves-2026-10-17.md) |

Aquest registre **no declara** que PlantUML hagi renderitzat els 15 diagrames. L'estat es canviarà a `PROVAT` únicament després de consultar el resultat d'una execució real contra el SHA concret, sense inferir un PASS dels YAML ni dels parells `@startuml/@enduml`.

## Executor i artefactes d'evidència

El workflow de PR `uc014-plantuml-offline.yml` utilitza un runner aïllat Ubuntu, PlantUML i Graphviz locals (mai un servei extern) i fa:

1. Extreure els 15 blocs, preservar els títols, generar `.puml` per diagrama i exigir el recompte 7 + 8.
2. Executar la comprovació sintàctica `plantuml -checkonly` i el render `plantuml -tsvg` per a cada font.
3. Comprovar SVG com a XML, detectar marcadors d'error i produir `render-result.json` i `render-result.md` amb estat individual, SHA-256 d'origen/SVG, versió de motor, commit, enllaç CI i errors.
4. Publicar SVG/fonts/manifest com a artifact de GitHub Actions `uc014-plantuml-svg-and-evidence`, sense commitejar binaris. El pas de publicació funciona també quan falla un render, sempre que el runner arribi a executar-lo.
5. Només si el job de PlantUML acaba correctament, executar contractes *sense BD* PHP/Node amb `SIF_ENV=test`, `SIF_REDSYS_COURSE_CUTOVER_ENABLED=0` i `SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=0`. Log separat `uc014-offline-tests-log`.

Ordre de reproducció des d'un checkout segur amb `plantuml` i `dot` locals:

```bash
python3 .github/scripts/render-uc014-plantuml.py --output-dir uc014-plantuml-artifacts
```

El mode `--extract-only` només extreu fonts i registra `EXTRACTED_ONLY`; **no** es pot citar com a render o PASS.

## Condicions de proves funcionals pendents

Proves offline en CI (després de render): contracte PAY→SIF (cURL substituït, PHP `-n`), política de confirmació fiscal, token checkout, cablejat WEB/PAY, frontend retorn i cobertura de factura prèvia amb fixtures. Són regressions parcials del codi, **no** una compra funcional completa.

Per fer una prova E2E més endavant cal un entorn TEST *descartable* (mai `sif_dev`, `sif_pre`, `factures`, `gestio` ni `intranet_prisma`), evidència verificable de BD, secrets, host i permisos, i autorització explícita del gate corresponent. `sif/tests/run-uc014-tests.php` invoca `TestDatabase::fresh()`: **no executar-lo contra BD persistents**. Les proves Redsys/SMTP/AEAT o l'activació de flags queden fora d'aquesta feina.

## Estat de lliurament

**DOCUMENTAT:** aquest registre. **IMPLEMENTAT:** script i workflow en branca; no es modifica runtime. **PROVAT:** únicament la comprovació documental de fonts, no el render ni els contractes. **VERIFICAT A HOSTING:** NO. **DESPLEGAT:** NO. **GO PRE/PROD:** NO.

Les incidències històriques de runner (#235 i jobs #1123 amb passos buits) obliguen a comprovar logs i artifacts de l'execució real abans d'actualitzar aquesta fitxa. No atribuir fallades d'assignació de runner a errors de PlantUML.
