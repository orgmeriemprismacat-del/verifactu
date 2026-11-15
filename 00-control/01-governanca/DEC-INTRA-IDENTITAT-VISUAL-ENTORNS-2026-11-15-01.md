# DEC-INTRA-IDENTITAT-VISUAL-ENTORNS-2026-11-15-01

**Data d'aprovació:** 15/11/2026.
**Estat:** ACORDADA pel criteri visual funcional, amb colors/material gràfic proposats per a revisió de la responsable.
**Origen:** confirmació al xat de la responsable: imatge de login i imatge del menú diferents per entorn, barra lateral de colors diferents, **sense nova etiqueta d'entorn**.
**Abast:** Intranet de gestió exclusivament, no WEB, PAY ni altres portals.

## Decisió

- PROD: conservar el blau PrisMa (`#496BAA`) i els recursos actuals `bg-login.jpg` i `sidebar.jpg`, sense modificació.
- DEV: violeta (`#65529A`), fons de login `/assets/img/bg-login-dev.svg`, menú lateral `/img/sidebar-dev.svg`.
- PRE: terracota (`#A56738`), fons de login `/assets/img/bg-login-pre.svg`, menú lateral `/img/sidebar-pre.svg`. És una proposta preparada per al shell propi de PRE, sense activació.
- No incorporar cap badge, etiqueta nova, barra de proves ni text identificador nou.
- No alterar estructura, menús, formularis, autorització, sessions, base de dades, SIF, icones ni variables corporatives globals.
- Només el login i el menú lateral es diferencien; les capçaleres de les targetes de gestió i els components funcionals continuen amb els colors PrisMa.
- Les imatges alternatives són fitxers vectorials locals SVG, sense recursos externs, scripts, dades personals o connexions de xarxa.

## Implementació i frontera d'entorns

`intranet/public/css/intra-environments.css` declara els dos temes, condicionats a classes de `body`:
- `intra-theme--dev` afegida només pel shell `intranet/app/IntranetDevAccess.php`, que ja restringeix host i entorn a DEV.
- `intra-theme--pre` és inactiva fins que el shell específic de PRE sigui verificat, publicat i explícitament configurat per carregar el CSS i afegir aquesta classe.
- PROD no afegeix classe nova ni carrega aquesta funcionalitat; per tant, segueix amb el comportament original.

No inferir l'entorn amb JavaScript, `HTTP_HOST` sense validació ni una configuració client que pugui alterar les fronteres de servidor. Els fons visuals **no** són cap mecanisme de seguretat.

## Deploy, proves i rollback

1. Publicar CSS i SVG nous al DocumentRoot de DEV segons les seves rutes relatives. Publicar el PHP del shell només amb tots els seus recursos presents.
2. La modificació de `IntranetDevAccess.php` pot invalidar els pins del manifest privat de control d'accés. Comparar i regenerar el manifest V2 autenticat al hosting segons el procediment existent; **no** relaxar els pins ni canviar el gate.
3. Verificar primer GET 200 i `Content-Type: image/svg+xml` (o configuració MIME equivalent) per als nous SVG, i 200 pel CSS. Comprovar CSP, estat de login, logout, desplegable lateral, scroll mòbil, contrast i focus de botons.
4. Comparar captures del login i la barra lateral sense i amb la sessió a DEV; comprovar a PROD que es mantenen assets/colors preexistents.
5. Rollback: retirar la càrrega `/css/intra-environments.css` i la classe `intra-theme--dev` del shell, amb el pin correcte per a la versió revertida. Els SVG nous no alteren PROD.

## Traçabilitat i estat

**DOCUMENTAT:** en aquesta candidata.
**IMPLEMENTAT:** només CSS + fitxers SVG i wiring del shell DEV dins la branca.
**PROVAT:** verificacions estàtiques sense certificar render navegador, autenticació PHP 8.4 o hosting.
**VERIFICAT A DEV / PRE / PROD:** NO.
**DESPLEGAT:** NO.
**Fusió a main:** pendent de revisió explícita i comprovacions.

Alternatives descartades: tintar només la imatge de PROD sense substituir-la; canviar variables cromàtiques globals; introduir etiqueta permanent; reutilitzar l'aplicació DEV a PRE/PROD sense separar hosts i control d'accés.

**Risc:** els fons generats són il·lustracions SVG en lloc de fotografies; cal revisió visual de la responsable abans de considerar el disseny definitiu.

## Ampliació proposada del 15/11/2026 — icones de la capçalera

**Estat: PROPOSADA, pendent de revisió visual.** La responsable observa que el botó circular de menú i la icona de tancar sessió encara són blaus malgrat el tema violeta de DEV i suggereix alinear-ne el color amb l'entorn. La proposta candidata afecta només els estils de color, hover i focus visible dels controls existents de la capçalera:
- DEV: violeta `#65529a`, hover `#4c397a`.
- PRE: terracota `#a56738`, hover `#864b29`, preparat però no activat.
- PROD: estils originals intactes.

No es modifiquen les icones pròpiament dites, el HTML/PHP del shell, el login, ni la paleta dels formularis de gestió. La responsable comenta que el fons actual del login li sembla coherent però no la convenç del tot; **no se substitueix** sense una alternativa visual escollida.

La primera fase es va fusionar a `main` a la PR #1799 (SHA `b5b219233db8eecce79c8a9f111d4007f8b8378f`). Aquesta ampliació és candidata independent sense desplegament ni proves HTTP.
