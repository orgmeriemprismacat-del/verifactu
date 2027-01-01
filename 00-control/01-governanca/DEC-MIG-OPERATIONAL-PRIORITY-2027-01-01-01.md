# DEC-MIG-OPERATIONAL-PRIORITY-2027-01-01-01
**01/01/2027 · Acordada per Meriem quant a prioritat, programació i integració. PENDENT VALIDACIÓ FISCAL; NO GO.**

Meriem exigeix començar per l'operativa WEB/SIF, després reconstruir les
dades històriques, amb seguiment al mateix panell i main, sense repetir
migracions, modificar dades ni activar flags.

- **A**: cens independent PROD per IDPAG complet de GESTIO, WEB i SIF,
  estats actius/desconeguts, deute/imports divergents i intents no processats;
  documents originals i ponts, indicis de cobrament/assignació/fons, i
  lector PACK existent. Observació conservadora, no declara aptitud ni
  liquida rebuts, no consulta Redsys. No depèn del tancament dels set plans.
  Fitxers privats granulars i resum del panell, cursor durador; repetir
  una fotografia requereix run nou, mai reobrir un manifest.
- **B**: cadena documental 1→7 i conciliació originals, economia i
  reconstrucció amb propietaris existents, normalització final PACK i
  custòdia. Nou contrast de custòdia d'un PDF/XML original per run: claim,
  pont, SHA i bytes natius, metadades existents. No és custòdia real, no
  s'inventa un document i la prohibició de custòdia PROD es manté.
- Mateixa cua; tasques A primer, B separades, només POST explícit, un cron
  mestre. Les decisions i registres de lots previs es preserven; no es
  toca public/migracio.php, motor, manifests, versions, DDL, secrets ni
  flags. La conciliació documental i els gates de les escriptures
  econòmiques i PACK final **no es redueixen**.
- Alternatives descartades: repetir importacions, dividir plans segellats,
  deduir rebuts a partir de factures, considerar absència de banc com a
  prova d'impagat, regenerar PDFs o inventar consentiments.
- Límits: diagnòstic rolling, no està congelat en un snapshot global;
  contrastar les altes posteriors, propietaris natius i casos sense IDPAG,
  dependències i acceptació funcional. No declara completitud històrica;
  casos sense proves originals, custòdia productiva, regles especialistes
  no derivables i credit_balance continuen subjectes a decisions. No
  modifica el comportament del WEB, INTRANET o circuits fiscals.
- Validació: PHP 8.3 WASM, lint/parser i 29 proves noves de contracte,
  més 56 reconstrucció, 20 panell i 41 cua. No MySQL DEV/PROD, ni proves
  de pagament, ni desplegament, ni execució de migració o canvi de dades.
- Runbooks: [A](../../sif/private/migration-priority/README.md),
  [custòdia B](../../sif/private/migration-custody-preview/README.md),
  [panell](../../sif/private/migration-master/README.md).

### Addenda tècnica: abans de crear el registre PENDING_ISSUE (01/01/2027)

Correcció del contracte A ja aprovat, no nou criteri fiscal. El report PROD `priority-prod-20270101-01` indica PDO_1146, zero famílies i zero escriptures. El cens PROD anterior `coverage-prod-20270101-01` acredita `historical_pending_issue` no present i 1.397 originals sense evidència de pendent observable. No avançar B ni crear aquesta taula per satisfer un lector. Reutilitzar classificació canònica de cobertura: absència o esquema incompatible = evidència no observable, comptador pendent null, bloqueig dels documents sense claim; no confondre amb zero pending ni relaxar la conciliació. Mantenir NO_GO, només lectura, pins i gates. Report d'error amb etapa fixa. Preservar el run fallit; nou run de lectura obligatori pel fingerprint canviat. Proves de contracte amb PDO sintètic sense connexió: absència, incompatibilitat, presència, claim independent, error SQL literal no absorbit i report conservador. 44 comprovacions del cens incloses 15 noves, 138 auth, 56 reconstrucció, 20 panell i 41 cua PASS PHP 8.3 WASM, parser PASS. Cap execució real, DDL, DML, permisos, flag, UCs o canvi fiscal; pendent verificació de hosting. [Procediment actualitzat](../../sif/private/migration-priority/README.md).
