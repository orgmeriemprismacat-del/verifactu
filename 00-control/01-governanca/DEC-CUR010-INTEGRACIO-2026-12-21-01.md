# DEC-CUR010-INTEGRACIO-2026-12-21-01 — Conciliació de lectura i interfície amb main

**Estat:** ACORDADA, integració de codi condicionada a la coherència de les proves locals.
**Aprovació:** Meriem, 21/12/2026, encàrrec explícit: «Integra la branca integration/cur010-lectura-interficie-20261215 amb el main vigent [...] Mantén mode transitori, escriptures bloquejades, sense desplegament ni activació de funcionalitats».
**Abast:** CUR-010 i lectura exacta CUR-002; no modifica criteris fiscals, econòmics, acadèmics ni d'enviament.

- Main de referència: `5f778a38d5c65d3c91083eb7c7ab9a515e831b9d`. Branca: `4b36a6f2296ac8c072359c68e488996d76c46533`. Ancestre: `3860acf49451fcc1dcce4e624056d8f04dd1e237`. 402 commits de main i 18 de la candidata.
- Conciliació de tres vies per als vuit fitxers comuns (un únic conflicte, inventari CUR-010); 33 fitxers nous absents a main. Preservar el productor #2188/FAC044 i tots els canvis aliens a CUR-010; no incorporar els executors pendents.
- Es manté DEC-INTRA-ARQUITECTURA-COMUNA-2026-12-15-01 (#2196): incorporació documental de la decisió ja acordada, sense fusió separada de les PR propietàries. No tornar al dispatcher arbitrari ni duplicar el lector.
- Només lectura DEV i preview READ ONLY, amb permís exacte, sessió i CSRF/WRITE per al preview. El botó i el POST de confirmació continuen bloquejats; la funció legacy d'estat també falla amb 503 **abans** de SMTP/SQL.
- Alternatives descartades: substituir els fitxers compartits per còpies antigues; habilitar provisionalment els escriptors antics; esperar la compleció dels executors per integrar la lectura.
- DOCUMENTAT i IMPLEMENTAT en candidata. PROVAT: PHP 8.5.13 WASM, sis suites CUR-010/CUR-002, lint de 32 PHP i sintaxi de dos JS; comprovacions pures de la frontera (5 rutes). No és PHP natiu del hosting ni verificació de MySQL, ACL real, HTTP o navegador.
- GO només per integrar codi reconciliat; NO GO operatiu/activació/desplegament. QA real, #2192/#2195, #2193/#2188, #2194 i canals compartits continuen pendents (vegeu [evidència](../../documentacio/05-proves-i-evidencies/CUR-010-integracio-lectura-ui-2026-12-15.md)).
