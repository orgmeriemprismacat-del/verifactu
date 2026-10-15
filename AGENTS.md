# Estructura de treball de PrisMa

## Decisió obligatòria: memòria del projecte a GitHub (11/10/2026)

**Abans de modificar una UC, servei, migració, regla de negoci o PR**, consultar:
1. `00-control/01-governanca/registre-decisions.md` (registre canònic).
2. `00-control/01-governanca/PROTOCOL-DECISIONS-2026-10-11.md` (regles i estats).
3. Les decisions transversals i fitxes UC relacionades; per fraccionament, `00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md`.
4. Les PR afectades, especialment si una decisió nova existeix en branca i encara no és a `main`.

**Tota decisió expressament aprovada per la responsable (a ChatGPT, Work, Codex o fora d'aquestes eines) s'ha de documentar i versionar al repositori, amb ID, aprovació, motiu, abast, alternatives i traçabilitat, abans o conjuntament amb la seva implementació.** Les converses i la memòria d'un model no són font de veritat; no aprovar implícitament una proposta ni substituir una regla prèvia sense registrar `SUPERADA PER`. Si una decisió només figura en una PR oberta, Codex a `main` ha d'assenyalar la dependència i no assumir que està integrada. Diferenciar sempre DOCUMENTAT, IMPLEMENTAT, PROVAT, VERIFICAT i DESPLEGAT. Si la PR canvia criteris fiscals pendents d'assessorament, marcar explícitament **PENDENT VALIDACIÓ FISCAL**. Consultar la checklist de `.github/PULL_REQUEST_TEMPLATE.md`.


Llegir `README.md`, `documentacio/README.md` i el README de l'aplicació afectada.
Aquestes regles recullen la decisió de carpetes de GitHub i la instrucció explícita
de la responsable en aquesta tasca (11/10/2026).

## Codi

- WEB: `web/`.
- PAY i nucli fiscal: `sif/`; conservar-ne l'estructura i les fronteres existents.
- Intranet de gestió: `intranet/`.
- Portal tutor/col·laborador: `intranet-tutor/`.
- Portal alumne: `intranet-alumne/`.
- `original/` és immutable; `codi-drive/` és referència de comparació. No aplicar-hi
  desenvolupament nou ni copiar-los en bloc com a release.
- Promocionar només fitxers revisats, amb les dependències i proves identificades.
  Una carpeta de canal parcial no és una aplicació autònoma desplegable.

## Documentació i eines

- Els dossiers UC de `documentacio/04-casos-us/` segueixen el [format comú v1](documentacio/00-governanca-documental/format-dossiers-uc-v1.md). Mantenir `dossier.json` i generar la portada comuna amb `python .github/scripts/check-uc-documentation.py --write-index`; després executar el mateix script sense opcions. Les UC noves han de tenir fitxa, sis tipus UML o pendents/NO_APLICA motivats, i navegació relativa compatible amb GitHub. No confondre conformitat de format amb revalidació de contingut ni desplegament. Preservar els README substituïts i els documents anteriors.
- El [catàleg verificable](documentacio/04-casos-us/cataleg.json) distingeix 142 IDs i el dossier compartit UC-015-016. Els índexs `reference-v1` obren les fitxes i UML ja existents a les seves carpetes; no crear plantilles duplicades ni marcar una peça com a absent perquè encara no s'ha revalidat. El preparador `.github/scripts/prepare-uc-dossiers.py` mostra el pla per defecte i només escriu amb `--write`, sense substituir fitxes/UML existents. No afegir IDs per candidats no aprovats ni confondre variants amb el cas pare. L'existència documental no acredita implementació, vigència ni desplegament.

- Arquitectura a `documentacio/01-arquitectura-i-context/`; procediments de
  desplegament a `documentacio/07-operacio-i-desplegaments/`; proves i evidències
  a `documentacio/05-proves-i-evidencies/`; dossiers UC a `documentacio/04-casos-us/`.
- `00-control/` conserva decisions, índexs i registres. Respectar l'històric a
  `documentacio-pendent-validacio/`; no reclassificar-lo en bloc.
- Apache/httpd, MySQL i FileZilla no són mòduls d'aplicació. Les descàrregues,
  dades sintètiques i paquets generats són temporals, exclosos de Git. Retirar
  només els temporals propis, amb els processos aturats; conservar l'evidència.
- Les regles `.htaccess`, plantilles de configuració i tests són codi versionat.
  No confondre una plantilla amb la configuració efectiva del hosting.

## Entorns

Consultar `sif/config/ENVIRONMENTS.md`. El destí indicat per a aquesta separació
és `pay-dev.prisma.cat`, amb `SIF_ENV=development`. `sif/public/` correspon al
DocumentRoot PAY-DEV `htdocs/public/`; no crear un segon `sif/` o `public/`.
No copiar secrets, dades reals, binaris de proves o paquets complets del repositori.
Distingir sempre implementat, provat localment, validat al hosting i desplegat.

Confirmat posteriorment per la responsable: `web-dev.prisma.cat` envia
confirmacions/pagaments a `pay-dev.prisma.cat`. Les inscripcions, continguts i
recursos WEB han de romandre al WEB del mateix entorn; no deixar URLs de
`www.prisma.cat` fixes als fluxos de DEV/PRE ni connectar WEB-DEV a PAY productiu.

Fonts: `00-control/02-planificacio/pla-reorganitzacio-repositori-2026-10-08.md`
(decisió de carpetes) i `documentacio/README.md` (organització vigent).
