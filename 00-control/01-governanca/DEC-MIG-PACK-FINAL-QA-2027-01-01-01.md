# DEC-MIG-PACK-FINAL-QA-2027-01-01-01 · Verificació PACK DEV no destructiva

**01/01/2027. Acordada per Meriem:** comprovar normalització i conciliació SIF a DEV, corregir errors i integrar a main, sense modificar dades ni activar flags. No canvia la regla comercial ni el migrador actual.

- Contracte d'auditoria coherent amb el PLAN_COUNT actual: set plans, cadena estable i hashes únics. No acceptar sis com a auditoria completa.
- Segell del cens: rebutjar altes/baixes dels IDPAG i canvis de casos sense clau fora del pla; comprovació del graf de moviments, fons i procedència exacta; journals coherents.
- Completar manifest PAY per al lector derivat dels snapshots normalitzats; evitar sobrescriure marcadors duplicats o ambigus.
- Cron diagnòstic exclusiu DEV, sense configuració nova, sessions de lectura, sense DDL ni mutacions. Diferenciar origen local independent i WEB-only, projecció del graf en memòria i journals existents; no autoritza GO.
- Proves PHP WASM locals amb fixtures, no connexió a MySQL del hosting. Pendent report de l'execució real a DEV. No s'ha aplicat el pla, modificat dades, activat flags, cobrat ni desplegat.

## Seguiment 01/01/2027 — Informe DEV `DEV_ONLY`

El report privat aportat per Meriem (05:23:10) ha acabat a RUNTIME amb DEV_ONLY abans de qualsevol observació, zero escriptures, flags o APPLY. El codi agrupava entorn no DEV i estats AEAT/QR dels owners de migració sota el mateix codi: el report no acredita quin predicat concret ha fallat. Correcció tècnica dins la verificació ja acordada: connexió pròpia del diagnòstic, sense obrir l'owner del migrador; admet estats existents de QR i AEAT TEST exclusivament en DEV, conserva el veto AEAT PROD i perfils escriptors, valida totes les DSN exactes abans de connectar i imposa transaccions READ ONLY, identitats i límits de sessió. No es canvien flags, secrets, permisos ni cap gate del migrador o pagaments. Fases d'error separades, report amb booleans sense secrets. 23 contractes de política/DSN nous i regressió local completa (10.148 PASS, 20 fitxers amb sintaxi correcta). Pendent tornar a executar al hosting; no acredita conciliació real ni autoritza GO.
