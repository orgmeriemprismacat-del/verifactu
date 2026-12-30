# DEC-UC017-BUYER-FORM-2026-12-30-01 · Recuperació del formulari comprador REGAL

**Data:** 2026-12-30 · **Origen:** encàrrec explícit de Meriem de provar i corregir WEB DEV, integrar a main i conservar el mode transitori sense activar flags. Seguiment tècnic; no modifica cap decisió de negoci, fiscal o seguretat.

## Evidència WEB DEV abans del canvi
- CURS normal: POST real amb identitat sintètica QA, HTTP 503 `CURS_PREPARATION_FAILURE`, ref `9594d84de3d05064`. No confirmació de matrícula.
- CURS fraccionat: POST real amb identitat sintètica QA, HTTP 503 `CURS_PREPARATION_FAILURE`, ref `0d2383536088b44e`. No confirmació.
- PACK: POST real després de validar formulari i preu 105 EUR; modal de resultat no confirmable. No inferir absència de commit; preservar la petició i no repetir-la.
- REGAL: després de refrescar, catàleg i previsualització correctes (30h). En prémer Continua, modal Espera un moment... no es tanca. El GET real `/ajax/mostrar_formulari_comprador.php` presenta Dades del comprador, els camps i la classe `prisma-issuer-error`. L'antiga comparació `page.toLowerCase().includes("error")` classifica l'HTML vàlid com a error. No s'ha arribat a l'alta del regal.
- Enllaços i intents bloquejats: NO VERIFICATS en aquestes proves; no s'ha realitzat cap cobrament, canvi de flag, SQL d'escriptura manual o conciliació automàtica.

## Canvi i criteris
Detectar el fragment comprador per estructura DOM i unicitat dels IDs requerits, no per una subcadena. Si falta el formulari o hi ha error/timeout en aquest GET de lectura, tancar el modal, tornar a habilitar els controls de la previsualització existent i avisar; no tornar a crear la previsualització o el codi, no autoenviar una compra. El token, l'autorització, el càlcul d'import, els gates i l'ordre del pagament no canvien. Actualitzar versió del recurs i miralls privats PAY amb SHA-256. Alternativa descartada: suprimir globalment els errors o tornar a enviar automàticament la matrícula.

## Lliurament
- DOCUMENTAT / IMPLEMENTAT: aquesta PR, `web/public/js1619773569/mostrarRegal.min.js`, `web/public/pagina_regal.php`, còpies privades i manifest.
- PROVAT: regressió local amb LinkeDOM i mock DOM (fragment vàlid amb classe error, error HTML, fragment buit, IDs absents/duplicats, reactivació controls i preservació token); JS syntax i PHP 8.3 WASM parse correctes. El binari Chromium local no era disponible; test Chromium preparat, pendent.
- VERIFICAT: causa REGAL al navegador de DEV abans del pegat. La recuperació completa REGAL, matrícula, confirmació/pagament, causes definitives CURS/PACK i altres modalitats segueixen pendents de verificació real després de FTP. Cal la línia correlacionada del log de CURS (stage/reason/source/caller); no convertir la manca d'evidència en una nova excepció de seguretat.
- DESPLEGAT: NO; només main després de merge. FTP WEB DEV: `public/js1619773569/mostrarRegal.min.js`, `public/pagina_regal.php`. Si s'actualitza el release privat PAY, desplegar les dues còpies + manifest conjuntament. Cap flag ni DDL.
