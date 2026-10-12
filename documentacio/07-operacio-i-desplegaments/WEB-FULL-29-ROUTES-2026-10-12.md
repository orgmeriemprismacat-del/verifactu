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


## 12/10 — Primer lot recuperat en codi amb gate tancat

S'han **preparat (no activat)** `pagina.php` i `pagina_nofollow.php`, 3 CSS d'origen conservat i un JS nou amb peticions WEB de lectura (header/footer); el JS legacy no es promociona perquè feia GET mutador al butlletí i crides a PRODUCCIÓ. `PublicGenericContentPage` fa lectura CMS amb consulta preparada (URL, pàgina activa, contingut, imatge), rebutja ambigüitat, limita les rutes, saneja HTML i retorna 404/503 reals quan no hi ha dades o aprovació. No s'executa `Page.php` antic (errors d'imatge i condicions). No es recuperen els imports antics de `parametres_connexio.php`.

**Activació deliberadament bloquejada:** `SIF_ENV=development`, `Host=web-dev.prisma.cat` i `WEB_GENERIC_PAGES_ENABLED=1` són necessaris simultàniament; sense aquests retorna 503 sense accedir a BD. No habilitar el flag abans d'E2E. No es pot activar a PRE ni PROD amb aquesta implementació. Les entrades encara són de **codi preparat**, no de release web funcional.

**Pendent abans de GO:** dades CMS i plantilla real de cada ruta, FAQ/FISS (AJAX no promoguts), imatges, JSON-LD, qualitat de HTML després de sanejament, consentiment de WWW, compatibilitat d'enllaços i Bootstrap/header, proves HTML i HTTP amb host/flag, verificació de CSS/fonts. La navegació de capçalera legacy utilitza atributs inline que la CSP estricta bloqueja: cal substituir-la per gestors locals. El butlletí GET queda inactiu en aquest JS; mai no s'hauria d'habilitar com a efecte lateral accidental.

Execució reproduïble:
```sh
php -l web/inc/PublicGenericContentPage.php
php -l web/pagina.php
php -l web/pagina_nofollow.php
node --check web/js1619773569/mostrarPagina.min.js
node web/tests/web_full_release_route_plan_test.cjs
node web/tests/web_release_route_coverage.cjs
```

**Estat:** fonts al Git de la PR; no hi ha proves PHP/MySQL/Apache/navegador executades ni autorització FTP.


### Conciliació del manifest fiscal amb main

El 12/10, després d'afegir les pàgines DEV, main ha incorporat la migració i els repositoris del bloqueig bilateral de pagament SIF. S'inclouen com a **fonts empaquetades, no executades**: `database/migrations/2026_10_12_000006_create_enrollment_payment_flow_lock.sql`, `src/Repository/EnrollmentPaymentFlowLockRepository.php`, `src/Repository/InvoiceBeforePaymentRedsysGuardRepository.php`. Cal repetir `--require-complete` i verificar que no hi ha altres omissions amb cada nou main. Sense accés executiu al hosting ni autorització SQL.


**Ajust de fail-closed:** `/preguntes-frequents`, `/activitats-formacio-interes-serveis-socials` i `/app/reglets-cuisenaire` retornen 503 explícit encara que el flag DEV s'habiliti, fins que es recuperin FAQ/FISS i l'aplicació incrustada. No s'accepta una pàgina visualment incompleta amb HTTP 200. Afegida prova PHP del sanejador sense BD: `php web/tests/public_generic_content_page_test.php`. No s'ha executat aquí.
