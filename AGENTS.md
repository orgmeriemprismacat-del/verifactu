# Estructura de treball de PrisMa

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
