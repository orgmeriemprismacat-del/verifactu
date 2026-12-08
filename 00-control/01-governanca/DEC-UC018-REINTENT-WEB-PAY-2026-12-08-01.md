# DEC-UC018-REINTENT-WEB-PAY-2026-12-08-01 — Separació del reintent públic i recuperació administrativa REGAL

**Acordada** el 08/12/2026: la responsable respon «FES» a la proposta de recuperar selectivament les millores WEB/PAY de #2089, mantenint ajornada la recuperació INTRANET/SIF dependent de #2081. Motiu: protegir les modificacions de Secretaria sense reobrir l'abast administratiu. Alternativa rebutjada: fusionar #2089/#2081 íntegres o reconstruir el POST a partir del DOM després d'una resposta incerta. No modifica les decisions de pagament SIF ni UC087/UC107. No autoritza merge, DDL, activació o desplegament.

## Contracte
- El POST complet i tipat es congela en memòria; en resultat incert (503/xarxa/5xx o resposta no reconeguda), la represa requereix confirmació explícita i envia el mateix objecte sense repetir prechecks ni llegir camps editats. No desar PII a storage/URL. No renderitzar HTML remot inesperat.
- Un 409/422 en la represa elimina el payload congelat i manté una barrera de revisió en la vista, amb indicació de contactar amb Secretaria. No reintentar automàticament ni navegar a un altre curs mentre la sol·licitud és incerta. Primera resposta 409/422 conserva via de correcció i missatge neutre; es manté el missatge UC087 de capacitat USUARI. El guard servidor existent continua sent autoritatiu; no s'ha relaxat.
- Només un token giftconf2 formalment vàlid permet la redirecció original. Ignorar callbacks d'una vista obsoleta. En pagehide/reset s'allibera el payload. No és una barrera persistent després d'una recàrrega o altra pestanya; no acredita el resultat fiscal per si sol.

## Evidència i límits
Base main d64f092af96d1b804a2438ea534ae104b0e7002e. Miralls JS i pàgina PHP WEB/PAY byte-equivalents, dos SHA256 del manifest recalculats després de contrastar els anteriors, asset versionat. Sintaxi JS compilada i 14/14 comprovacions per còpia del runner web/tests/gift_redemption_exact_retry_no_db.cjs amb mocks V8 (28/28); no prova de navegador, PHP, MySQL, CI, HTTP o DEV/PRE. No s'ha canviat el writer, SIF ni Intranet.

**Ajornat**: [#2143](https://github.com/orgmeriemprismacat-del/verifactu/issues/2143) (Intranet → Gestió de regals): control HMAC de versió, TTL/permisos pendents, concurrència amb escriptures de Secretaria, notificacions i recuperació privada, dependents de #2081 i #2089. No declarar garantia global de concurrència ni tancament UC018. Refs #722/#1916/#2036/#2042.
