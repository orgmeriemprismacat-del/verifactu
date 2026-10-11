# Separació WWW/PAY — verificació local del 11/10/2026

**Estat: proves locals superades; hosting i desplegament pendents.**
Executades sobre els canvis locals d'aquesta tasca, amb HEAD de base
`f7179fd9e`. Els canvis encara no tenen un commit propi; aquest informe no
acredita una release publicada ni una execució de GitHub Actions.

## Fonts i estructura contrastades

S'han llegit directament de GitHub `README.md`, `documentacio/README.md`,
`web/README.md`, `intranet/README.md`, `sif/config/ENVIRONMENTS.md` i el pla de
reorganització de `00-control/02-planificacio/`.
La regla vigent és desenvolupar a `web/`, `sif/`, `intranet/`,
`intranet-tutor/` i `intranet-alumne/`. Els dos portals tenen només un marcador
local, no una aplicació completa. No s'han modificat per aquest canvi de domini.

Els canvis WWW/PAY aplicats anteriorment per error a `codi-drive/web-actual/`
s'han retirat d'aquesta còpia de referència. Comparació executada:

```text
git diff --quiet 626221bd0^ -- codi-drive/web-actual
exit 0 (cap diferència)
```

El [mapa de reubicació](WWW-PAY-REUBICACIO-2026-10-11.json) conserva els noms
de les fonts i destins. Els tests executen les fonts canòniques a `web/` i `sif/`.
No s'ha alterat `original/`.

## Resultats repetits després de la revisió

Els recomptes de la taula següent corresponen al tall anterior a l'ampliació WEB
descrita al final d'aquest informe. Es conserven com a evidència d'aquell tall.

| Comprovació | Resultat |
| --- | --- |
| `php sif/tests/run-pay-domain-tests.php` | 38 passed, 0 failed |
| La mateixa suite amb `--mysql` | 116 passed, 0 failed |
| `node web/tests/pay_domain_frontend_test.cjs` | PASS |
| `node web/tests/pay_domain_http_test.cjs` | PASS |
| `node web/tests/uc108_frontend_contract_test.js` | 11/11 |
| `node web/tests/pay_domain_apache_test.cjs` | 722 assercions PASS |
| `node web/tests/pay_domain_release_test.cjs` | 169 hashes de fitxers, destins DEV i rebuig de runtime incomplet: PASS |
| PHP lint de les fonts PHP del manifest i preflight | 60 fitxers correctes |
| Enllaços locals dels nou documents d'entrada, guies i informe revisats | 53 correctes |
| Destins del mapa de reubicació a les carpetes canòniques | 61 existents |
| Neteja automàtica després de les proves Apache i paquet | PASS; cap nova carpeta temporal residual |

Entorn: Windows, PHP 8.4.22, MySQL 8.0.40 i Apache 2.4.69 portàtil.
MySQL s'ha iniciat exclusivament a `127.0.0.1:3311`, amb base sintètica
`sif_test_pay_domain`; s'ha verificat `@@datadir` abans de provar i s'ha aturat
amb `SHUTDOWN` en acabar. Cap connexió a BD productives, correu o cobrament real.

Apache prova els `.htaccess` reals de WWW i PAY amb TLS local i handlers
sintètics: 302 GET/HEAD, cos POST, tokens codificats, query, retorns, capçaleres
i bloqueig de fitxers privats. Les proves PHP/HTTP també cobreixen el pack i
el confirmador tastet real amb dobles de les dependències. Les proves MySQL
cobreixen els serveis i callbacks SIF seleccionats, amb signatures simulades.
No equivalen a una compra completa contra el hosting i Redsys.

## Correccions i material temporal

- Documentació d'arquitectura i operació a les carpetes definides pel repositori;
  pont de compatibilitat a l'antiga ruta de bases de dades.
- Plantilla Apache ajustada al nom i DocumentRoot PAY-DEV de `ENVIRONMENTS.md`.
  És una referència, no configuració activada o validada al hosting.
- Generador actualitzat per incloure la guia des de la nova ruta.
- Test del paquet amb neteja garantida; test Apache amb aturada dels processos
  abans de netejar la seva carpeta quan passa. Conserva el diagnòstic si falla.
- Descàrrega Apache/httpd, dades MySQL sintètiques, paquets i auxiliars d'aquesta
  tasca retirats de `.codex-temp/` després de conservar aquest informe i el mapa.
  Les fonts de les proves i el generador continuen versionables.

La validació de tots els fluxos al hosting continua pendent, inclosos els gates
UC-108 i callbacks legacy. Vegeu [arquitectura i límits](../01-arquitectura-i-context/SEPARACIO-WWW-PAY-2026-10-11.md)
i [procediment PAY-DEV](../07-operacio-i-desplegaments/DESPLEGAMENT-PAY-DEV-2026-10-11.md).

## Ampliació posterior: WEB-DEV → PAY-DEV

La responsable ha confirmat aquest parell de dominis. S'han corregit les URLs
WEB de les fonts canòniques adaptades: peticions de formularis, recursos HTML/JS,
capçalera, peu, enllaços públics i de correu. El control d'origen admet WEB-DEV i
WEB-PRE i rebutja per defecte els orígens productius en aquests hosts. El helper
propi `prisma-pay.js` diferencia `url()` de PAY i `webUrl()` de WEB.

També s'ha corregit un `href` de CSS mal format a la confirmació de bescanvi,
detectat en revisar els recursos que genera la plantilla.

Verificació d'aquest canvi, sobre el mateix HEAD més els canvis locals:

- PHP sense BD: **40 passed, 0 failed**, incloent URL WEB per entorn i orígens DEV.
- Frontend: vuit bundles d'inici executats amb dobles de DOM/AJAX; peticions a
  WEB-DEV i destins PAY separats, sense peticions WEB a producció.
- HTTP: **39 renderitzacions** de tretze plantilles reals en DEV/PRE/PROD;
  URLs de recursos i sintaxi del JS inline correctes. La BD del calendari i les
  metadades tenen dobles sintètics; no es consulta el hosting.
- UC-108: **11/11**. Paquet: **169 hashes** correctes, amb les fonts actualitzades.
- Sintaxi: **60 PHP i 25 JS** correctes. `codi-drive/web-actual/` continua idèntic
  a `626221bd0^`; els canvis visibles a Git són la reversió del commit erroni.

No s'ha repetit la prova Apache/MySQL per aquesta ampliació: no s'han canviat
les regles `.htaccess`, el model de dades ni els serveis de cobrament. Els
resultats anteriors d'aquestes proves no s'atribueixen al nou tall. La validació
completa dels canals i dependències al hosting continua pendent.
