# Control de coherència documental de les bases de dades · 10/10/2026

**Abast:** actualització transversal de la nomenclatura dels entorns de PrisMa / VERI*FACTU sobre el repositori. **Font dels noms:** confirmació expressa de la responsable del projecte el 10/10/2026. No és una inspecció dels servidors ni del contingut de MySQL.

## Contracte físic de noms

| Sistema | DEV | TEST | PRE | PROD |
|---|---|---|---|---|
| PAY/SIF | `sif_dev` | `sif_test` | `sif_pre` | `factures` |
| WEB | `web_dev` | *no identificada* | `web_pre` | `gestio` |
| INTRANET | `intra_dev` | *no identificada* | `intra_pre` | `intranet_prisma` |

- **Deu BDs de desplegament declarades**, sense WEB/INTRANET TEST dedicades confirmades.
- `sif_ptre` és un error ortogràfic; el nom operatiu és `sif_pre`.
- `factures` és la **BD SIF productiva**, mentre que `gestio.factures` és la taula històrica de WEB en PROD. No convertir un identificador de taula en el nom de BD.
- Els literals `web.factures`, `dades_fiscals.factura` dels documents de disseny antic poden representar **àlies conceptuals**; no emprar-los com a DSN físics.
- Les fixtures locals `sif_legacy_test` i `sif_legacy_intranet_test` són bases auxiliars de tests, no nous esquemes físics WEB/INTRANET TEST.
- La selecció de rol DEV/PRE de la intranet no certifica la base MySQL real associada: verificar la connexió en runtime.

## Intervencions del lot

1. **Catàleg vivent** `documentacio/05-bases-de-dades/CATALEG-DEV-TEST-PRE-2026-10-10.md`: 10 noms, propietat, absència de TEST WEB/INTRANET, excepcions locals i límits de la confirmació.
2. **Topologia i deployment** `sif/config/ENVIRONMENTS.md`: matriu completa, DSN de PROD, fluxos web/intranet, separació d'entorns i prohibició d'escriptures de prova productives.
3. **Plantilles versionades** `sif/config/environments/*.runtime-secrets.example.ini`: `SIF_DB_DSN` i `SIF_LEGACY*_DB_DSN` amb noms confirmats DEV/PRE/PROD; placeholders TEST de fixtures aïllades, sense reutilitzar BDs de producció.
4. **Model i proves** `documentacio-pendent-validacio/02-context-i-estat-actual/13-mapa-bases-dades-i-taules.md`, `04-estat-final/17-estat-final-bd-relacions.md`, `04-estat-final/05-model-bd-sif.md`, `05-governanca-operacio/20-pla-proves-validacio-sif.md`: es corregeixen taules o s'afegeixen notes datades per no esborrar antecedents.
5. **Índexs i README operatius** `README.md`, `00-control/README.md`, `documentacio/README.md`, `documentacio-pendent-validacio/README.md`, `intranet/README.md`, `sif/README.md`, `sif/config/README.md`, `sif/database/README.md`, `sif/tests/README.md`: enllaços al catàleg canònic.

## Controls que resten per tancar abans de desplegar

- **Validació física:** confirmar `DATABASE()`, `CURRENT_USER()`, `information_schema.SCHEMATA` i privilegis reals per cada host i rol, a través d'un compte sense escriptura quan sigui possible. Alguns hosts poden exposar només part dels esquemes autoritzats.
- **DDL WEB/INTRANET:** encara manca exportar només estructura real de `web_dev`, `web_pre`, `gestio`, `intra_dev`, `intra_pre` i `intranet_prisma`. No es dedueixen FKs, índexs ni taules desconegudes d'una llista de noms.
- **Migracions PAY:** reconciliar els CREATE incompatibles de `course_change_event`, `reconciliation_run` i `reconciliation_item` documentats al catàleg, sense reescriure migracions registrades al ledger.
- **Test/CI:** no existeixen BDs WEB/INTRANET TEST oficials en el mapa; documentar qualsevol fixture addicional i impedir que els scripts destructius acceptin `gestio`/`intranet_prisma`/`factures`.
- **Corpus complet:** l'arbre del repositori conté molts documents funcionals, històrics i evidències. Aquesta revisió cobreix els documents canònics de BDs/configuració i els índexs identificats, **no afirma** haver examinat el contingut de totes les fitxes UC, PDFs o snapshots. Les referències antigues no verificades s'han de confrontar amb el catàleg en l'auditoria específica de cada UC.
- **Proves:** verificar el diff, integritat Markdown/enllaços i que els fitxers d'exemple no contenen secrets. Les modificacions d'aquest lot són documentals i exemples de configuració; no són execució de migracions, canvi de secrets en hosts ni desplegament.

### Consultes MySQL de comprovació (només lectura)

Executar en **cada connexió**, sense mostrar ni copiar credencials:

```sql
SELECT DATABASE() AS schema_actiu, CURRENT_USER() AS compte_autenticat;

SELECT SCHEMA_NAME
FROM information_schema.SCHEMATA
WHERE SCHEMA_NAME IN
 ('sif_dev','sif_test','sif_pre','factures',
  'web_dev','web_pre','gestio',
  'intra_dev','intra_pre','intranet_prisma')
ORDER BY SCHEMA_NAME;
```

El segon SELECT no provarà que existeixin els deu esquemes si el compte no té visibilitat de tots. Conservar data, host lògic, entorn, nom visible i evidència **sense dades personals**.

**Criteri de tancament:** la documentació no substitueix ni la inspecció MySQL, ni la verificació de rutes HTTP, ni el GO/NO-GO de producció.
