# WEB-DEV — separació CSS Bootstrap 4 / PrisMa (03/11/2026)

> **Actualització de fase 2 (03/11/2026):** `estructura.min.css` és ara només el carregador estable d'imports. Els estils estructurals de PrisMa són al fitxer propi `prisma-estructura.css` sense alterar-ne el contingut. També hi ha Bootstrap 4.5.0 oficial **intacte**, overrides de PrisMa i un CSS candidat no activat. Per a l'inventari vigent, la pujada FTP i l'A/B al navegador, seguir el [protocol de la fase 2](WEB-CSS-BOOTSTRAP45-OFICIAL-PREVIEW-2026-11-03.md), que supera l'inventari de fitxers de la fase 1.


## Inventari del canvi

- **Nou:** `web/public/css1619773569/bootstrap4-prisma-legacy.min.css` (108.490 caràcters, CSS Bootstrap 4 històric modificat).
- **Actualitzat:** `web/public/css1619773569/estructura.min.css` (import de variables i Bootstrap legacy, import de `prisma-estructura.css` amb 7.075 caràcters de CSS PrisMa en fitxer propi; versió URL `6.4`).
- **Actualitzat:** `web/public/css1619773569/variables.min.css` (19 tokens propis `--prisma-*`, 13 àlies compatibles; import `2.5`).
- **Actualitzats per caché:** `web/app/inc/PublicPrismaShell.php`, `web/public/index.php`, `web/public/pagina_curs.php`.
- **No modificats:** JavaScript Bootstrap 4.5, continguts, altres CSS funcionals i el framework actiu. No s'introdueix Bootstrap 5.3/6.

## Ordre CSS obligatori

```css
/* web/public/css1619773569/estructura.min.css */
@import url(variables.min.css?ver=2.5);
@import url(bootstrap4-prisma-legacy.min.css?ver=1.0);
@import url(prisma-estructura.css?ver=1.0);
```

L'`@import` manté la compatibilitat amb tots els punts d'entrada que ja carreguen `estructura.min.css`. En la fase posterior, un inventari de templates permetrà moure els imports a `<link>` explícits (millor paral·lelització de càrrega). El CSS legacy conté **sobreescriptures integrades**; no substituir-lo per Bootstrap 4 oficial sense refactor i regressió.

## Proves estàtiques efectuades

- Extracció exacta d'un bloc de 108.490 caràcters + 7.075 caràcters de regles pròpies.
- Concatenació dels dos blocs igual a l'arxiu original, llevat de l'import inicial de variables.
- Blocs equilibrats en el punt de tall, al final de `@media print`.
- Presència de 13 àlies amb valors inicials equivalents als colors anteriors.
- Bump de la referència d'`estructura.min.css` en els tres entrypoints auditats.

**Limitació:** aquestes comprovacions són estàtiques. No s'ha executat Chromium, comparació de captures, regressió HTTP, PHP real ni desplegament FTP.

## Deploy WEB-DEV (FTP; no fer en PRO sense QA)

1. Desar una còpia dels CSS i PHP actuals per rollback.
2. Pujar **primer** `bootstrap4-prisma-legacy.min.css`, perquè la nova `estructura.min.css` no resolgui un import inexistent.
3. Pujar `variables.min.css` i, tot seguit, `estructura.min.css`.
4. Pujar els tres PHP modificats per forçar l'URL `?ver=6.4`. Revisar les altres plantilles directes, si n'hi ha, i invalidar la seva caché.
5. Confirmar a Network que `estructura.min.css?ver=6.4`, `variables.min.css?ver=2.5` i `bootstrap4-prisma-legacy.min.css?ver=1.0` responen HTTP 200 amb `text/css`; cap CSS 404, redirecció HTML ni CSP.
6. Comparar amb l'original (mòbil 360/390 px, tauleta 768 px, escriptori 1280+ px):
   - `/`: capçalera, cursos, carousel, peu, botons.
   - `/cursos/diversitat-linguistica-aula-adquisicio-catala-castella`: vídeo/portada, resum/modal, formulari.
   - `/competencia-digital`: cards de cursos, accordions, tastet, fons de secció.
   - `/reconeixements-certificacio` i `/metodologia`: accordions.
   - `/perfils-professionals`, `/tastets`, `/contacte`: llistes, imatges, formularis i menú mòbil.
   - `/descompte-curs-grup/acompanyar-infants-adolescents-perdues-dol`: formulari i estats.
7. Verificar la prioritat dels estils en DevTools: variables → Bootstrap 4 compatibilitat → `estructura` PrisMa → CSS específics de cada pàgina.
8. Registrar les captures i diferències al dossier de QA. **No promocionar** sense acceptació visual.

## Rollback

Restaurar les versions anteriors d'`estructura.min.css`, `variables.min.css` i els tres PHP de caché; invalidar novament la caché. L'arxiu nou no interfereix si deixa de ser importat. No fer canvis a bases de dades.

**Comparació amb el framework oficial ja feta:** [informe de 4.3.1, 4.4.1, 4.5.0, 4.5.3 i 4.6.2](../05-proves-i-evidencies/WEB-CSS-COMPARATIVA-BOOTSTRAP4-OFICIAL-2026-11-03.md). La versió més semblant és 4.5.0; hi ha canvis substancials en tipografia, formularis, modals i utilitats. El pas següent és extreure els overrides i provar paritat, no substituir ara el CSS de compatibilitat.

## Següent pas (separat d'aquesta PR)

Auditar les regles exclusives de PrisMa encara intercalades dins el fork de Bootstrap 4 i moure-les a sobreescriptures explícites; comparar amb el CSS oficial 4.5 abans de substituir el fork i avaluar una migració independent a 5.3/6 amb JS/markup i regressió visual.
