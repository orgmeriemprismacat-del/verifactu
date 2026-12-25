# DEC-INTRA-SHELL-COMU-2026-12-25-01 — Regla transversal de disseny i navegació de la intranet

**ACORDADA expressament per Meriem, 25/12/2026:** mantenir l'estil acordat de Gestió de devolucions, convertir-lo en regla en tots els xats i aplicar-lo i integrar-lo al main. Afecta tots els apartats nous o redissenyats de la intranet de gestió de PrisMa.

## Patró obligatori

- Reutilitzar el shell autenticat únic (`IntranetDevHome` / `IntranetDevAccess`) i el menú real de la intranet, amb la visibilitat i ACL vigents. No duplicar la capçalera ni el sidebar ni crear una segona font de navegació.
- Capçalera superior compacta: botó circular hamburguesa a l'esquerra que obre/tanca el sidebar, títol de l'apartat al costat i informació de sessió i tancament a la dreta (adaptables a mòbil).
- Sidebar inicialment ocult a les pantalles noves/redissenyades, recuperable en qualsevol moment des del botó; teclat i estat aria-expanded coherents. No confondre'l amb menús interns de gestió.
- Fons gris clar uniforme fins al final de la finestra, encara que hi hagi poc contingut. Mantenir l'estructura, colors d'estat, targetes i controls propis de cada circuit; CSS específic encapsulat al workspace, sense afectar el shell.
- Evitar breadcrumbs duplicats, capçaleres independents, enllaç redundant «Tornar a la intranet» i la banda informativa «Mode transitori»/«Mode de treball» quan el flux funciona. Conservar les alertes d'error, incidències, diagnòstics segurs i instruccions indispensables per prendre decisions.
- Mantenir la diferenciació d'entorns del login i del menú lateral acordada a DEC-INTRA-IDENTITAT-VISUAL-ENTORNS-2026-11-15-01; no substituir la paleta corporativa ni alterar identitats d'entorn.
- Cap canvi d'autorització, sessions, ACL, gates, mode transitori, dades, imports, escriptors o operacions fiscals per un canvi estètic. No activar flags. Adoptar el patró progressivament quan es treballi cada apartat; l'aprovació no acredita adaptació de tots els apartats ni desplegament.

## Motiu i alternatives

La capçalera pròpia de FAC044 duplicava navegació, no tenia el menú lateral del portal i el fons no ocupava tota la finestra. Es descarten repetir el shell a cada pantalla, mantenir breadcrumbs redundants o eliminar avisos d'error/controls operatius. La capçalera comuna es basa en l'estil de la intranet original aprovat per Meriem.

## Implementació i evidència

Primera aplicació d'aquesta regla transversal: [PR #2290](https://github.com/orgmeriemprismacat-del/verifactu/pull/2290), ACC-002 i FAC-044. GET de Gestió de devolucions comparteix shell, menú i sessió; ruta antiga/actual sota l'ACL única existent; CSS local, recursos versionats, logout protegit i diagnòstics conservats. POST i contracte econòmic no es modifiquen. La cerca existent filtra tota la cua carregada i autoritzada, no només una pàgina de 25; no és cerca global d'alumnes o factures.

- DOCUMENTAT: aquesta decisió, `AGENTS.md`, registre i inventari.
- IMPLEMENTAT: codi de #2290; integració autoritzada, comprovar l'estat del PR.
- PROVAT: Node --check, `refund-inbox-v5-projection-no-dom.cjs` i `refund-inbox-v53-change-option-no-dom.cjs` PASS en executor local; proves aïllades, no navegació real.
- VERIFICAT / DESPLEGAT: NO. PHP CLI no disponible en executor; lint PHP, contrast del manifest privat/pins existent, QA visual, HTTP, sessió i permisos reals, DEV/PRE/PROD i FTP pendents. No implica GO operatiu.
