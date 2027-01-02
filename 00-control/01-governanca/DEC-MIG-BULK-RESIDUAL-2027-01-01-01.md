# DEC-MIG-BULK-RESIDUAL-2027-01-01-01 · Traspàs massiu i preparació residual
**Aprovació:** Meriem, 01/01/2027, encàrrec explícit d'implementar i integrar a main la migració optimitzada per lots i reconstrucció residual WEB/SIF, sense dades ni flags.
**Estat:** implementació tècnica; NO GO operatiu. Complementa DEC-MIG-DEV-GRAPH-2027-01-01-01 i les decisions econòmiques i documentals existents, no les substitueix.

## Decisió i límits
- Reutilitzar cron export, diagnòstic, mestre i preparador existents. Agrupar lectures tipades acotades i les insercions d'identitat coneguda dins de la transacció d'un graf. Mantenir locks, identificadors generats, referències sensibles i originals fiscals; mai dividir grafs ni replicar una BD sencera.
- Dues passades estables DEV; empaquetament gzip per hash de components sencers, comprovació de cada artefacte i del manifest; PREVIEW paginat. APPLY únicament amb còpia, restauració provada, escriptors aturats i permís, VERIFY abans de publicar l'exclusió residual. Segells, manifests i plans anteriors immutables. Només s'admet transició dels segells exactes coneguts per al run 02 completament inicial.
- Preparació residual GESTIO/WEB per pàgines, exclou originals ocupats DEV, orfes associats i operacions natives des del 30/10/2026. Contrast del cens i segell global determinista dels lots, sense inferir moviment bancari, ni cobraments duplicats. Propietaris existents per reconstruccions no monetàries amb prova original revisada; incidències sense prova romanen retingudes. PACK, auditoria i habilitació segueixen els controls existents.
- Alternatives descartades: còpia de BD DEV (sobreescriuria PROD i identitats), SQL massiu global sense graf/locks (integritat i traçabilitat), recàlcul total de dades ja correctes (cost i riscos), deduir pagaments d'imports històrics (falta d'evidència).

## Validació
Contractes locals PHP 8.3 WASM, incloent equivalència del segell entre mides de lot, comprovació d'integritat gzip, exclusió residual i prohibició d'escriptura fiscal. MySQL real, FTP, durades i acceptació dels recorreguts reals NV, pendents de preflight i informes del hosting. No canvi de locals, DML, DDL, documents, dades, flags, plans segellats ni cron viu. Procediment a README de migration-dev-graph i migration-economic-final. No constitueix aprovació d'APPLY ni d'obertura.
