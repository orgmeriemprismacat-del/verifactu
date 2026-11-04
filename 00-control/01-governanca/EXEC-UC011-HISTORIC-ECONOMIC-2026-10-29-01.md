# EXEC-UC011-HISTORIC-ECONOMIC-2026-10-29-01 — Reconstrucció de trajectòria econòmica

**Estat: ACORDADA (encàrrec explícit de desenvolupament); desplegament NO autoritzat.**

- **Data i font:** petició expressa de la responsable, 29/10/2026, continuació del treball UC-011 a PR #870.
- **Abast:** reconstrucció per alumne de snapshots d'inscripcions, documents SIF, pagaments/assignacions SIF, baixa i canvi de curs documentats, diferències i revisió individual. Reutilitzar el sistema de pagaments autoritatiu de SIF. Les dades generals són responsabilitat de PR #1410.
- **Regla fiscal:** cap nova factura VeriFactu per operacions històriques; no alterar fiscal_sequence, factura_registres, fiscal_queue ni fiscal_chain_state. Importació històrica a través del servei canònic només si està autoritzada. **PENDENT VALIDACIÓ FISCAL** per als documents dubtosos i rectificatius.
- **Regla econòmica:** inscripció, PAGAMENT, DATA PAG, FRACCIO, IDPAG i DATA_BAIXA no són, per si sols, moviments acreditats. Un CHARGE històric marcat MIGRACIO al SIF és una traça del SIF, no una nova evidència bancària. Els moviments no acreditats no augmenten ni disminueixen els saldos de pagament SIF.
- **Alternativa descartada:** INSERT massius a payment_transaction/payment_allocation, backfill de saldo a partir de textos lliures, inferència de factura per FACTURA_RELACIONADA, taula paral·lela de cobrament o reconversió de números fiscals.
- **Alternativa adoptada:** generació privada, reversible i idempotent d'una projecció de consulta JSONL i resum agregat; les fonts autoritatives es mantenen a GESTIO original i als ledgers SIF. Pendent decisió separada de possible cache Intranet i les seves autoritzacions; qualsevol DDL l'ha de coordinar PR #1410.
- **Sortida:** motor sif/src/Service/HistoricalStudentEconomicReconstructor.php, runner sif/scripts/rebuild-uc011-student-economic-history.php, tres SQL SELECT, dues suites i dossier documentacio/04-casos-us/UC-011/06-reconstruccio-historic-economic-alumne-2026-10-29.md.
- **Proves disponibles:** 21/21 càlcul, 10/10 lots, execució completa offline dels exports aportats (118.703 inscripcions, 42.099 trajectòries, 0 errors de processament). Cap MySQL real, FTP, Redsys, AEAT, permisos Intranet, merge o desplegament.
- **Bloquejos:** claims històrics absents del dump sif_dev, material fiscal/custòdia, relacions originals gestio.facts_rels sense files, 499 claus fiscals només GESTIO, 18 només SIF, 13 grups duplicats, 49 assignacions no atribuïbles individualment, evidència de traspassos i devolucions incompleta.
- **Traçabilitat:** PR #870 candidata; PR #1410 dades generals/esquema; PR #1405 paquet; issues #561 i #737. **No declara DESENVOLUPAMENT COMPLET global** fins a conciliació material, permisos i importador governat.
