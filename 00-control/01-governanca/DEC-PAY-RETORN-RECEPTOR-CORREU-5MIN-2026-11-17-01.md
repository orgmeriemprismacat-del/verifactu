# DEC-PAY-RETORN-RECEPTOR-CORREU-5MIN-2026-11-17-01 — Correu de confirmació a la pantalla de retorn de PACK/GRUP

**Data d'aprovació:** 17/11/2026  
**Estat:** ACORDADA expressament per la responsable al xat de revisió de `respostaPagamentReceptor.php` (petició «afegim» després de consensuar la frase).  
**Abast:** només presentació de la resposta del pagament a destinatari fiscal de PACK/GRUP, sense canviar el TPV ni el flux econòmic.

## Decisió
- Mostrar **només quan el SIF confirma el cobrament** (estat `CONFIRMED`) el text: «Rebràs un correu de confirmació del pagament. Pot trigar aproximadament 5 minuts a arribar.»
- No dir «en un màxim de cinc minuts» ni garantir lliurament o termini SMTP; és una orientació aproximada per tranquil·litzar l'alumne.
- Retirar de la interfície pública el paràgraf intern «La factura i el correu de confirmació es gestionen per separat. Aquesta pantalla no acredita que el PDF estigui disponible ni que el correu s’hagi enviat.»
- Simplificar la confirmació a «Hem rebut correctament el teu pagament.» i evitar afirmar res del saldo de **tota la compra** quan l'API d'estat només acredita un rebut.
- La continuació ja existent indica que es pot consultar el saldo restant **si queda import pendent**; no es crea ni s'autoritza un altre cobrament des del retorn.

## Motiu i alternatives
- **Motiu:** evitar que una notificació tècnica del pipeline PDF/SMTP generi inquietud quan el pagament s'ha confirmat.
- **Descartat:** mostrar el disclaimer tècnic a l'alumne; prometre que el correu arribarà dins un màxim de cinc minuts; mostrar l'estimació abans de confirmació bancària.

## Implementació i límits
- Codi de la vista: `web/public/respostaPagamentReceptor.php`; missatges dinàmics: `web/public/js1619773569/pay-recipient-return.js`.
- Actualitzar igualment les còpies de `sif/private/checkout-release/`, el manifest SHA-256 i la versió de cache bust del JavaScript.
- Prova de paritat/status sense BD: `web/tests/uc088_recipient_return_course_parity_no_db.cjs`.
- **No altera** correus reals ni worker, SMTP, document fiscal, hash, Redsys, autoritzacions, sessions, estats `PENDING/PROCESSING/REVIEW/REJECTED/CANCELLED` ni el payload de l'API. La vista no pot determinar si el saldo global del pack/grup és zero amb les dades disponibles actualment.
- **Estats:** DOCUMENTAT + IMPLEMENTAT a la branca de codi; tests estàtics/DOM, QA HTTP a PAY-DEV, verificació de SMTP real i desplegament FTP pendents fins a executar-los i documentar el resultat.
