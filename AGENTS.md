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

## Seguiment obligatori de funcionalitats de la intranet (27/11/2026)

Consultar [l'inventari viu de la intranet de gestió](00-control/03-inventaris/inventari-funcional-intranet.md) abans de treballar en qualsevol funcionalitat original o nova d'INTRANET, també si la PR és d'un altre canal però l'afecta. Identificar els IDs estables i **actualitzar les files afectades a la mateixa PR** amb estat de desenvolupament, codi/PR/issue, ruta/ACL/gates, evidència i següent pas; si no hi ha impacte funcional, justificar-ho a la descripció. Mantenir separats QA i DEV/PRE/PROD; mai inferir validació de presència a main, proves simulades o merge. Si QA o desplegament es comproven després, actualitzar amb PR documental i evidència. No retirar gates ni modificar funcionalitats originals per fer quadrar l'inventari. [Decisió DEC-INTRA-INVENTARI-2026-11-27-01](00-control/01-governanca/DEC-INTRA-INVENTARI-2026-11-27-01.md).

## Regla transversal d'estil INTRANET (25/12/2026)

Tots els apartats nous o redissenyats de la intranet de gestió han de seguir el [shell comú aprovat per Meriem](00-control/01-governanca/DEC-INTRA-SHELL-COMU-2026-12-25-01.md): reutilitzar `IntranetDevHome` / `IntranetDevAccess`, capçalera compacta amb hamburguesa circular i títol, menú real segons permisos inicialment ocult i accessible, sessió i tancament, fons gris clar a tota la pantalla, CSS interior encapsulat. No duplicar breadcrumbs/capçaleres ni mostrar bandes de mode transitori redundants; preservar avisos operatius, diagnòstics, controls, ACL, gates i diferències de login/sidebar per entorn. No activar flags. Aplicar-ho en cada intervenció nova; no donar per adaptades pantalles no revisades.

## Codi

- WEB: `web/`.
- PAY i nucli fiscal: `sif/`; conservar-ne l'estructura i les fronteres existents.
- **Mirall privat PAY-DEV del retorn CURS:** quan es modifica `web/public/resposta{Ok,Ko}PagamentAutomatic.php`, `web/public/js1619773569/pay-course-return.js` o els CSS de retorn, actualitzar també les cinc còpies sota `sif/private/checkout-release/` i els cinc SHA-256 corresponents de `sif/private/checkout-release/release-manifest.json`. Comprovar-ho amb `node sif/tests/pay-course-return-private-mirror-no-db.cjs` abans de proposar la fusió. [Causa i rutes FTP](documentacio/07-operacio-i-desplegaments/PAY-DEV-RETORN-CURS-COPIA-PRIVADA-2026-11-13.md).
- Intranet de gestió: `intranet/` és el destí de tota la intranet principal amb VeriFactu integrat, inclòs el codi conservat sense canvis; vegeu [DEC-INTRANET-CODI-COMPLET-2026-10-14-01](00-control/01-governanca/DEC-INTRANET-CODI-COMPLET-2026-10-14.md). La completitud i el desplegament s'acrediten per separat.
- Portal tutor/col·laborador: `intranet-tutor/`.
- Portal alumne: `intranet-alumne/`.
- `original/` és immutable; `codi-drive/` és referència de comparació. No aplicar-hi
  desenvolupament nou ni copiar-los en bloc com a release.
- Promocionar només fitxers revisats, amb les dependències i proves identificades.
  Una carpeta de canal parcial no és una aplicació autònoma desplegable.

## Aclariment de les carpetes finals (14/10/2026)

Les carpetes canòniques han de reunir el **codi del canal més totes les
dependències revisades necessàries**, també quan una dependència no necessita
canvis funcionals. No són, com a objectiu final, només un conjunt de pegats.
PAY és el canal allotjat a `sif/`, no una nova carpeta `pay/`.

**SUPERADA PER aquest aclariment:** la interpretació restrictiva dels README
antics segons la qual només s'hi admet codi «modificat o nou». Es conserva
l'històric i continua vigent la promoció selectiva: no copiar `codi-drive/` en
bloc, no sobreescriure millores de `main` ni reconstruir o duplicar `sif/`.
`codi-drive/` conserva procedència i comparació, mai dependències operatives
ocultes; una còpia privada generada per a PAY no és una segona font canònica.

Abans de promocionar, registrar origen, destí, dependències, estat, acció,
prioritat i evidència. Reutilitzar l'inventari i els inspectors existents;
un manifest de transferència no substitueix l'auditoria de les dependències.
La completitud del codi i la validació d'entorn/desplegament són estats separats.

[Auditoria inicial i matriu de consolidació, amb límits i evidències](00-control/05-qualitat-i-cobertura/auditoria-carpetes-finals-2026-10-14.md).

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

**PRE (decisió expressa 17/11/2026):** consultar
`00-control/01-governanca/DEC-ENV-PRE-DEV-PARITY-NATURAL-MAIL-2026-11-17-01.md`
i el runbook PRE enllaçat. PRE pot executar els fluxos funcionals ampliats
amb `SIF_ENV=preproduction`, BDs `sif_pre`/`web_pre`/`intra_pre` i destinataris
originals de correu. No identificar PRE com DEV ni usar-ne la bústia QA.
DEV manté QA; Redsys i AEAT PRE són de proves. Conservar els gates de negoci,
les credencials independents i els límits PROD. Hosting i desplegament
continuen sent estats que requereixen evidència pròpia.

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
