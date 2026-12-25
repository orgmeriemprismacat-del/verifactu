# DEC-INTRA-FACTURA-MANUAL-EDITOR-2026-12-25-01 — Editor de factura manual i diagnòstic de cerca

**Acordada per Meriem, 25/12/2026:** corregir la cerca i recuperació que donaven 503, mostrar el registre de cobrament i les línies i adaptar el formulari i la previsualització a les captures acordades. Es conserva el mode transitori, el shell compartit i tots els gates OFF.

## Implementació i límits

- La factura independent mostra operació / cobrament, dades fiscals i conceptes al mateix pas. Layout responsive; radio natiu, comprovació de cobrament, línies amb detall opcional, IVA, descomptes i import local orientatiu en cèntims exactes. Normalització de coma decimal abans d'enviar el contracte existent. El servidor segueix decidint la validesa fiscal.
- Entrada explícita per cobrar una factura existent per número, i situació de cobrament visible al principi del detall vinculat. No es canvien propietaris, cobertura ni assignació canònica. Els conceptes originals només si acreditats.
- Previsualització sense QR fictici, imports locals formatats i documents marcats no emesos. No es crea ni envia factura o registre des de la previsualització.
- Cerca WEB: deixa de requerir evidència de mètodes de cobrament per a una simple autorització FULL. A PAY-DEV, l'acció read-only `manual_invoice_discovery_access` exigeix HMAC, antireplay i resolució FULL; no retorna dades econòmiques i no activa el gate d'escriptura. L'alternativa de transport només s'aplica en DEV quan manca la URL explícita i hi ha l'origen canònic de consulta ja configurat; no hi ha salt de domini, ni bypass de credencials o ACL. Si la font no és disponible, es conserva el bloqueig i la referència de diagnòstic sense dades sensibles. Les recuperacions es renderitzen independentment.
- Alternativa descartada: fer passar la indisponibilitat SIF com a zero, eliminar l'ACL FULL, inventar formes de pagament, fer una previsualització fiscal no verificada o habilitar l'emissió. L'associació independent a cobrament existent continua limitada a consulta i conciliació; la transferència independent conserva acreditació bancària. No s'incorporen notes de cobrament o múltiples contactes sense contracte durable existent.
- Sense modificacions de flags, permisos efectius, migracions, escriptors fiscals, SMTP ni Redsys. PRE/PROD no s'amplien. El terminal REGAL directe i recuperació de cua USOC continuen amb els límits de la decisió anterior.

## Evidència i promoció

PHP WASM lint dels cinc fitxers PHP, `node --check` i `node intranet/tests/manual-invoice-editor-no-db.cjs` PASS: estructura, modes, càlcul enter, descompte, IVA, fraccions de cèntim, recuperació i contractes. Render local intentat, Chromium no té el binari; visual real NV. HMAC/HTTP/MySQL/FTP DEV i acceptació física NV, no GO operatiu. Desplegar coordinadament INTRA i PAY-DEV (fitxers PHP, JS i CSS modificats), comprovar cerca i recuperar amb la sessió real; si falla, correlacionar `INTRA_MANUAL_PAGE ref=...` del log PHP. No activar cap flag.

Regressions prèvies: `manual-invoice-enrollment-search.test.cjs`, `manual-invoice-page-diagnostic.test.cjs` i `manual-invoice-v10-workspace.test.cjs` PASS. S'han actualitzat les assercions dels contractes substituïts. `manual-invoice-mail-workspace.test.cjs` no s'ha pogut executar completament en la còpia QA local: no s'han pogut recuperar totes les seves dependències originals (inclòs el runner de cron pur). No es considera provat el correu.
