# WEB completa — 29 destinacions PHP de WWW (12/10/2026)

## Estat i decisió tècnica

Incidència [#688](https://github.com/orgmeriemprismacat-del/verifactu/issues/688), després de la release parcial [#661](https://github.com/orgmeriemprismacat-del/verifactu/pull/661).

**NO-GO de substitució completa WWW, PAY, PRE i PROD.** No es pot inferir cobertura WEB completa de l'inventari del checkout. Els 29 destins de la revisió original queden enumerats amb la font exacta (blob Git) a [`web/config/full-web-route-dispositions.json`](../../web/config/full-web-route-dispositions.json).

Els 24 destins de contingut **requereixen recuperació, inspecció del JS/AJAX/CSS, canvi d'URLs de producció i proves**. Aquest document no aprova la seva recuperació com a còpia literal. Els 3 destins `pagina_confirmacio_inscripcio.php`, `pagina_pagament.php` i `pagina_efectuar_pagament.php` **no** poden tornar a WWW amb el codi antic; cal decidir compatibilitat segura a PAY o retirada explícita amb gestió dels intents històrics, GET/POST i callbacks. Els 2 sense font (`pagina_autor.php` i `pagina_tallers.php`) necessiten reconstrucció funcional o retirada SEO revisada.

## Protecció aplicable immediatament

`web/.htaccess` tenia `ErrorDocument 404 /pagina.php`, però `pagina.php` falta a la release WEB. Es canvia a `/errors/404.html`, resposta estàtica sense scripts, formularis, dependències, dades ni URLs productives. L'HTML s'afegeix al manifest de paquet. És una **correcció de fallback**, no una substitució del contingut real de `pagina.php` ni una solució dels 29 destins.

## Verificació reproduïble

```sh
node web/tests/web_full_release_route_plan_test.cjs
node web/tests/web_full_release_route_plan_test.cjs --require-full-web-ready
node web/tests/web_release_route_coverage.cjs --require-all-php-rewrite-targets
```

La primera ordre comprova l'inventari i la inclusió del fallback estàtic; les altres dues han de continuar fallant mentre faltin destins o proves. No considerar una resposta HTTP 404 del fallback com una pàgina funcional.

## Pendents per GO

1. Revisar cadascuna de les 24 pàgines de contingut i els seus recursos, amb proves de navegador i origen per entorn.
2. Substituir/retirar les 3 pantalles de cobrament després de verificar compatibilitat de tokens, ordres antigues i callbacks tardans, sense REDSYS legacy.
3. Decidir i documentar les 2 rutes sense font segons SEO, navegació i contingut.
4. Després de la implementació, reconciliar el pla i el manifest amb el nou main, construir el paquet, validar hashes, DNS/TLS, grants BD, Apache i E2E DEV.

**Aprovació:** només la correcció defensiva del 404 i la classificació tècnica. **Decisions funcionals de redirecció/retirada:** pendents, no inventades. Cap FTP, SQL, emissió o activació real autoritzats.
