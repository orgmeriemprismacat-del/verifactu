# DEC-PAY-PROD-PDF-FONT-CACHE-2027-01-01-01 — Recuperació del PDF pendent després del cobrament

**Data:** 2027-01-01. **Estat:** ACORDADA PER ENCÀRREC TÈCNIC.
**Origen:** Meriem encarrega revisar i corregir la generació PDF i els correus, comparar DEV/PROD i integrar a main, sense activar flags ni duplicar el cobrament. No s'autoritza cap DML, reemissió, consulta bancària, canvi de destinataris ni enviament de prova.

## Context i regla
La incidència reportada té cobrament CONFIRMED, factura ISSUED i job PDF PROCESSING, un intent i LAST_ERROR nul. El consumidor CURS declara WAIT_PDF; no hi ha evidència d'error SMTP en aquest recorregut. El codi comú tFPDF confia en memòries cau PHP portables només aparentment: contenen una ruta TTF absoluta i es validen per mida; un trasllat DEV→PROD pot acabar en die() amb codi de sortida 0. La reproducció local acredita aquest defecte, no la causa exacta al hosting.

- No carregar ni escriure els fitxers derivats .mtx.php, .cw.dat, .cw127.php. Calcular mètriques amb la font actual real, mantenint una memòria cau només de procés, limitada i indexada pel camí i SHA-256.
- Convertir les terminacions del parser TTF en excepcions capturables, sense exposar rutes. Respectar la recuperació existent del job, la custòdia/hash i els límits d'intents.
- Mostrar comptadors agregats de PDF en procés, pendents i amb error preexistent al report batch. Un job ocupat no és IDLE.
- No enviar el correu de confirmació sense el PDF immutable verificat ni alterar els gates de notificació. Alternativa descartada: forçar la cua, regenerar factura o suprimir l'adjunt.

## Traçabilitat
Preserva DEC-DOC-RETRY-2026-10-12-01, DEC-DOC-PDF-2026-10-12-01, DEC-PAY-SMTP-PERFIL-CIRCUIT-2026-12-31-01 i DEC-PAY-CRON-PROD-DIAGNOSTIC-2027-01-01-01. Cap criteri fiscal nou ni decisió substituïda. UC-004, UC-014 i consumidors del PDF fiscal comú.
[Runbook](../../documentacio/07-operacio-i-desplegaments/PAY-PROD-PDF-FONT-CACHE-2027-01-01.md).
PROVAT: PHP 8.3 WASM, reproducció del codi antic amb font traslladada i regressió no-DB amb dos PDFs UTF-8 i errors capturables. Hosting, MySQL real, fonts privades i lliurament de correus pendents de verificació. Desplegament no executat.
