# DEC-UC020A-INTEGRACIO-MAIN-2026-11-03-03 · Integració de la correcció Carnet Jove / Alumne PrisMa

**Data:** 03/11/2026 (Europe/Madrid). **Estat:** ACORDADA per la responsable amb la instrucció textual «de moment sino integra la pr i reviso», després d'aclarir què passa si no hi ha descompte d'alumne. **Àmbit exacte:** PR #1505, correcció de visualització i preview WEB de Carnet Jove en UC-020a.

## Regla i aprovació

L'usuari autoritza integrar la PR #1505 al `main` perquè en revisi el resultat. Quan el Carnet Jove és denegat pel proveïdor i AP tampoc no s'acredita, es mostra la tarifa ordinària, **sense deixar seleccionat el checkbox de Carnet Jove**; el missatge de no associació es conserva i les altres opcions de descompte tornen a estar disponibles. Quan AP sí s'acredita, s'aplica el seu preu i es mostra tant l'avís CJ com la confirmació AP. Un error 503 tècnic no equival a denegació: segon preview independent amb `checkCarnet=0` en cas controlat; la nova tarifa se sotmet al POST autoritatiu existent.

**SUPERADA per aquesta aprovació limitada:** la prohibició de merge de #1505 expressada a la decisió -01/-02 i a la descripció inicial de la PR. **Es manté** la prohibició d'activar preus CJ no verificats, saltar `CourseRegistrationPriceGuard`, concedir drets ficticis, modificar SIF, desplegar WEB-DEV/PROD o activar altres flags sense comprovació.

## Revisions abans de la fusió

- Contrast `main` i branca: `web/public/js1619773569/mostrarInscripcions.min.js`, `web/public/ajax/calcularPreu.php`, `web/public/pagina_inscripcions.php` i el test de preview PHP no havien canviat al main respecte de la base comuna revisada; canvis de governança en main són additius.
- El fitxer de pàgina a main contenia marcadors de conflicte pendents; la candidata els elimina i deixa un únic JS i CSS, amb cache-busting actualitzat.
- Es verifica que el descompte CJ només s'aplica si el proveïdor retorna `true`, i `CJ_NOT_ASSOCIATED` només apareix després d'un `false` literal. La resposta no incorpora cap document, dada personal ni credencial.
- Test JS versionat executat en V8 amb adaptadors de les APIs Node/DOM: **11 escenaris i 111 assercions PASS** amb la font exacta de la branca; sintaxi JS completa PASS. Aquesta prova **no és un navegador real ni Node natiu**.
- Prova PHP real, MySQL, SOAP extern, HTTP i WEB-DEV E2E: **NO EXECUTATS**. CI no acredita proves executades.
- La PR #1495 (modal d'errors/diagnòstic CJ) ja és a main. La PR #1505 manté el modal d'errors per a fallades no recuperables i evita presentar les denegacions reals com a errors tècnics.

## Abast de lliurament

**DOCUMENTAT:** sí. **IMPLEMENTAT EN CANDIDATA:** sí. **PROVAT AÏLLADAMENT EN JS:** sí. **INTEGRACIÓ EN MAIN:** per confirmar amb SHA de merge; aquest document no afirma que s'hagi fusionat. **VERIFICACIÓ HOSTING i DESPLEGAMENT:** pendents. El `main` no equival automàticament a WEB-DEV publicat; l'usuari revisarà el comportament després del seu procés de publicació. No implica FTP, secrets, canvis de BD ni operacions Redsys/SIF.
