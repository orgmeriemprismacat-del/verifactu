# DEC-MIG-SIF-RECTIFICATIVES-RESIDUALS-2026-12-31-01

Data: 31/12/2026. **ACORDADA per Meriem la preparació**, no l'aplicació.

Petició: resoldre les 10 rectificatives pendents i preparar-les per al següent pla, integrar a main, sense activar cap flag ni modificar els plans anteriors. L'informe del quart lector conté 10 pendents per original no inclòs en els plans anteriors i 10 ponts bloquejats; no acredita l'elegibilitat efectiva dels 10.

Decisió:
- Sisè suplement aïllat, només els 10 IDs originals extrets del quart manifest segellat i els ponts bloquejats d'aquests mateixos IDs.
- Validar els cinc manifests previs, la cadena de dependències, la no-superposició, el pin del GESTIO original i DEV en només lectura i el graf canònic de cada rectificativa.
- Original acreditat si l'ID i l'empremta exacta figuren en els índexs de SIF dels cinc plans, o a l'entrada real i índex d'empremtes del primer pla coordinat procedent de GESTIO. No es confon un pla segellat amb un registre aplicat en producció. Revalidació PROD i conciliació dels cinc plans anteriors abans d'autoritzar res.
- Si l'original manca o ha canviat, queda en revisió; no es fabriquen originals, detalls, ponts, cobraments, PDFs, numeració ni noves emissions. No reescriure plans o flags.
- Compilador i coordinador afegeixen únicament el sisè cas condicional; amb els cinc casos anteriors conserven els bindings i resultats existents.

Fitxers i operativa: [manual del sisè pla](../../sif/private/migration/lots/SIF-DEV-RESIDUAL-RECTIFICATIONS.md). Validació local: PHP 8.3 WASM, 4 fitxers parse OK i 23 comprovacions de contracte. Sense accés al MySQL real, no es confirma el nombre resolt fins a l'informe del lector; sense flags, autoritzacions ni execució de migració. NO GO.
