# DEC-MIG-PACK-FINAL-QA-2027-01-01-01 · Verificació PACK DEV no destructiva

**01/01/2027. Acordada per Meriem:** comprovar normalització i conciliació SIF a DEV, corregir errors i integrar a main, sense modificar dades ni activar flags. No canvia la regla comercial ni el migrador actual.

- Contracte d'auditoria coherent amb el PLAN_COUNT actual: set plans, cadena estable i hashes únics. No acceptar sis com a auditoria completa.
- Segell del cens: rebutjar altes/baixes dels IDPAG i canvis de casos sense clau fora del pla; comprovació del graf de moviments, fons i procedència exacta; journals coherents.
- Completar manifest PAY per al lector derivat dels snapshots normalitzats; evitar sobrescriure marcadors duplicats o ambigus.
- Cron diagnòstic exclusiu DEV, sense configuració nova, sessions de lectura, sense DDL ni mutacions. Diferenciar origen local independent i WEB-only, projecció del graf en memòria i journals existents; no autoritza GO.
- Proves PHP WASM locals amb fixtures, no connexió a MySQL del hosting. Pendent report de l'execució real a DEV. No s'ha aplicat el pla, modificat dades, activat flags, cobrat ni desplegat.
