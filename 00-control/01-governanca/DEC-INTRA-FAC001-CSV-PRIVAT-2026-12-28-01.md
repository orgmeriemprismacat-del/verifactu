# DEC-INTRA-FAC001-CSV-PRIVAT-2026-12-28-01 — Custòdia privada dels CSV analitzats

**ACORDADA expressament per Meriem, 28/12/2026:** conservar cada CSV analitzat a `private` d'INTRANET, consultar-lo per FTP; no cal pantalla d'històric ni accés públic. Històric ajornat a [#2616](https://github.com/orgmeriemprismacat-del/verifactu/issues/2616).

## Abast i regla
- Només l'original rebut després de la validació CSV i límit de 5.000 registres i projecció de l'anàlisi. Inclou anàlisi amb cobertura incompleta SIF/GESTIÓ. No es guarda un fitxer invàlid ni se n'alteren bytes o codificació.
- Carpeta `private/analitzador-tpv/` del domini INTRANET (si DocumentRoot és `htdocs/public`, destí `htdocs/private/analitzador-tpv/`). Creació automàtica si l'arrel privada existeix i és writable; directori nou 0700, fitxers 0600, noms amb data/hora Europe/Madrid, nom net del fitxer i sufix aleatori; una còpia per anàlisi, sense sobreescriptura. Rebutja rutes públiques o symlinks, verifica mida i SHA-256 de l'original, publicació atòmica.
- L'estat d'arxivat retorna un booleà a l'AJAX existent. Si l'arxiu falla, el resultat de consulta segueix disponible i l'avís és explícit. No es registra cap moviment ni factura. No s'exposen noms o paths privats per HTTP, no s'afegeix cap endpoint de lectura, índex ni captura de resultats.
- Es conserven ACL/CSRF i gates originals. Cap flag, migració SQL, secret, ruta nova ni cron. No s'aplica caducitat o eliminació automàtica sense decisió separada; gestió dels originals per FTP i política interna de conservació pendent de concretar.

## Alternatives
Descartades ara: històric visual o descarrega web, guardar l'arxiu sota public, segona base de dades o sobreescriure el CSV si es reanalitza. El CSV conservat no constitueix per si sol autorització econòmica/fiscal.

## Desplegament i proves
Pujar `intranet/app/IntranetTpvCsvArchive.php`, `intranet/app/ajax/facturacio/analitzadorTPV.php` i `intranet/public/js/facturacio-analitzador-tpv.js` als destins equivalents de cada entorn autoritzat. Si manca permís de creació, crear la carpeta privada per FTP i garantir escriptura de PHP i lectura només pels comptes autoritzats. No publicar fitxers reals al repositori.

Lint PHP WASM i regressions de bytes, permisos, noms únics, hash i rutes públiques/symlinks PASS; test shell Node (estat arxivat i resultats visibles si falla) PASS. FTP, HTTP real, permisos del hosting i desplegament NV.
