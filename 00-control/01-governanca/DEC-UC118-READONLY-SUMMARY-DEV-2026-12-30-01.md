# DEC-UC118-READONLY-SUMMARY-DEV-2026-12-30-01 · Resum GRUP amb sessió de lectura

**Origen i estat:** seguiment tècnic de l'encàrrec de Meriem del 30/12/2026, mantenir transitori sense activar flags. No canvia cap decisió de negoci, seguretat o fiscalitat.

## Reproducció DEV real
- Catàleg GRUP 30h, ACO gener 2027, tres participants QA sintètics incorporats a sessió, preu anunciat 57 EUR/persona. Continua envia GET del resum `mostrar_resum_dades_descompte_grup.php` i retorna HTTP 503; el contingut es queda ocult. No s'ha arribat al POST d'alta ni pagament.
- Causa de codi: el controlador crea `ConnexioBBDDSTMT('READ_ONLY')`, passa `WebReadOnlySession` al handoff, que només admet `mysqli`. El lector UC091 de tarifes ja admet la unió. Aquest desajust de tipus és incompatible amb el GET, independent dels imports/credencials. L'excepció exacta del hosting no s'ha correlacionat al log.
- Carnet Jove: document de QA no associat; la UI rebutja aplicar descompte, correctament sense acreditar import reduït. Cal una credencial sintètica autoritzada de proves per validar el cas positiu; no inventar prova ni desactivar control.
- CURS normal/fractional, refs 9594d84de3d05064 i 0d2383536088b44e: log WEB DEV de Meriem manté stage=BEFORE_UC107 i no inclou reason/source/caller. Contradictori amb la versió de main de PR #2836; verificar còpies FTP i OPcache. No acredita la causa del RuntimeException.

## Implementació
Ampliar només el paràmetre de lectura de readCurrentQuote a mysqli|WebReadOnlySession; mantenir mysqli per stageBeforeCommit i transaccions. GET conserva tots els controls UC091, HMAC, l'edició i els cèntims. En 503/network, tornar al pas quatre i recuperar els membres/edició amb el GET existent, amb un avís i referència segura si existeix. No repetir cap POST ni generar una nova sol·licitud. Fallback Throwable emet trace, etapa i classe sense dades (manté 503). Actualitzar cache-bust i còpies PAY i manifest. Alternativa descartada: convertir la lectura en writer o relaxar signatures/guards dels efectes.

## Evidència i límits
PROVAT: PHP 8.3 WASM, handoff real + lector/política amb sessió de lectura de fixture (3 SELECT, 171 EUR, divergència rebutjada, boundary d'escriptura mysqli), parsers PHP, node --check i VM de recuperació 503/network per les dues còpies. No MySQL real ni FTP post-merge. VERIFICAT: reproducció GET 503 al hosting abans del canvi; resum nou i alta/pagament encara no verificats. DESPLEGAT: NO. FTP WEB DEV els quatre fitxers runtime d'aquesta PR sota htdocs/app o htdocs/public; còpies PAY juntament amb manifest si s'utilitza aquesta release. Sense DDL, secrets, flags o cobrament.
