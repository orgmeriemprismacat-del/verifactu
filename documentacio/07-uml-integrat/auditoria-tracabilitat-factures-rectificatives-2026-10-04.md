# Auditoria de traçabilitat de factures rectificatives

Data: 2026-10-04  
Base auditada: `main`  
Àmbit: `fact_rels`, `factura_rectificacio`, emissió UC-005 i read model de factures.

## Conclusió

La traçabilitat anterior era fiscalment bidireccional però incompleta per a la recuperació per participant:

- `ManualRectificationPayloadBuilder` crea la relació tècnica `RECTIFICATIVA / RECTIFIES` cap a la factura original.
- `factura_rectificacio` conserva l'enllaç UUID rectificativa ↔ UUID original.
- `InvoiceReadRepository::findRectifications()` ja permetia veure l'enllaç des de qualsevol dels dos costats.
- En canvi, `InvoiceReadRepository::search()` només cercava les relacions de `fact_rels` de la factura candidata. Una rectificativa sense relació `INSCRIPCIO`, `PACK`, `GRUP` o equivalent quedava fora d'una cerca basada en la factura original.

S'adopta una estratègia híbrida:

1. **Persistència nova:** les rectificatives noves hereten el scope de traçabilitat de la factura original.
2. **Compatibilitat històrica:** el read model resol la família fiscal amb `factura_rectificacio`, de manera que una rectificativa antiga sense relacions heretades també es recupera.

## Invariants de seguretat i domini

Les relacions heretades utilitzen `RELATION_TYPE = RECTIFICATION_SCOPE` i només copien:

- `FACTURA_RELACIONADA`;
- `SOURCE_TYPE`;
- `SOURCE_ID`;
- `VISIBLE_ALUMNE`.

No es copien:

- `IDPAG`;
- `DS_ORDER`;
- `ID_FACTURA_LINIA`.

Aquests camps descriuen el cobrament o la línia de la factura original i no s'han de reinterpretar com si la rectificativa fos el mateix moviment econòmic.

La relació tècnica `RECTIFICATIVA / RECTIFIES` no s'hereta com a scope.

`VISIBLE_ALUMNE` es conserva exactament a les relacions heretades. La relació tècnica `RECTIFICATIVA / RECTIFIES` queda sempre amb `VISIBLE_ALUMNE=0`, perquè l'enllaç fiscal no és un permís de lectura. La migració `2026_10_04_000035_harden_rectification_visibility.sql` corregeix també aquesta marca en dades històriques.

Això és essencial perquè:

- factura individual i pack poden tenir relacions d'inscripció visibles;
- factura de grup conserva les seves relacions d'inscripció amb `VISIBLE_ALUMNE=0`;
- factura d'entitat USOC conserva la relació d'inscripció `USOC_ENTITY` amb `VISIBLE_ALUMNE=0`;
- el fet que una persona participi en una factura d'empresa o grup no converteix automàticament la factura ni la seva rectificativa en visible per a l'alumne.

## Casos revisats

### Factura individual

La relació canònica és `INSCRIPCIO -> ID_INSCRIPCIO`, habitualment visible per alumne. La rectificativa hereta aquesta traça.

### Pack

La factura pot portar una relació `PACK` i diverses relacions `INSCRIPCIO`. Totes les relacions de scope s'hereten individualment, mantenint la visibilitat de cadascuna.

### Grup

La factura de grup porta `GRUP` i relacions `INSCRIPCIO` dels participants amb `VISIBLE_ALUMNE=0`. La rectificativa conserva aquest zero; no s'obre visibilitat accidental als participants.

### Empresa / responsable

El model actual no disposa d'una relació homogènia `EMPRESA` o `RESPONSABLE` per a tots els fluxos. En grups, el responsable és principalment receptor fiscal i el scope funcional es representa amb `GRUP` + inscripcions. En USOC entitat, la relació funcional és `INSCRIPCIO / USOC_ENTITY` amb `VISIBLE_ALUMNE=0` i el receptor empresarial queda al snapshot de billing.

Per tant, la correcció no inventa identificadors d'empresa/responsable. Hereta les relacions existents i el read model conserva la família fiscal. Una normalització futura de parties empresa/responsable s'ha de fer com una evolució separada del model, no deduint-la del NIF de billing.

## Read model

La cerca per `source_type + source_ids` i per `factura_relacionada` ara:

1. identifica les factures directament relacionades;
2. expandeix iterativament tots els UUID connectats per `factura_rectificacio`;
3. aplica la resta de criteris de cerca;
4. deixa que `InvoiceQueryService` i `InvoiceVisibilityPolicyInterface` filtrin cada factura retornada.

Això evita que una rectificativa històrica quedi orfe en una cerca d'alumne i manté l'autorització factura per factura.

La cerca no interpreta `VISIBLE_ALUMNE` com una autorització. Aquest camp és metadata de visibilitat de la relació; l'autorització efectiva continua sent responsabilitat del scope resolt i de `ResolvedInvoiceVisibilityPolicy`. Això evita que una consulta interna de facturació perdi factures de grup/empresa que legítimament ha de poder auditar.

## Estat

| Element | DOCUMENTAT | IMPLEMENTAT | VERIFICAT | PENDENT |
|---|---|---|---|---|
| Enllaç fiscal original ↔ rectificativa a `factura_rectificacio` | Sí | Sí | Sí, proves existents de lectura bidireccional | — |
| Relació tècnica `RECTIFICATIVA / RECTIFIES` | Sí | Sí, forçada a `VISIBLE_ALUMNE=0` | Prova unitària actualitzada; CI pendent | Executar checks |
| Herència de scope a rectificatives noves | Sí | Sí | Prova d'integració afegida; CI pendent en aquesta branca | Executar checks |
| Conservació de `VISIBLE_ALUMNE` | Sí | Sí | Prova multirelació afegida; CI pendent | Executar checks |
| No copiar `IDPAG`, `DS_ORDER`, `ID_FACTURA_LINIA` | Sí | Sí | Prova d'integració afegida; CI pendent | Executar checks |
| Cerca alumne `INSCRIPCIO` inclou família fiscal | Sí | Sí | Prova d'integració afegida; CI pendent | Executar checks |
| Recuperació de rectificatives històriques sense scope heretat | Sí | Sí | Prova que elimina `RECTIFICATION_SCOPE` i cerca per família; CI pendent | Executar checks |
| Cerca per `FACTURA_RELACIONADA` inclou família fiscal | Sí | Sí | Prova d'integració afegida; CI pendent | Executar checks |
| Filtre d'autorització després d'expandir família | Sí | Sí, via `InvoiceQueryService` | Prova amb `ResolvedInvoiceVisibilityPolicy`; CI pendent | Executar checks |
| Navegació directa original → rectificativa | Sí | Sí | Prova existent `InvoiceQueryServiceTest` | — |
| Navegació directa rectificativa → original | Sí | Sí | Prova existent `InvoiceQueryServiceTest` | — |
| Normalització explícita empresa/responsable com a party canònica | Detectada com a mancança | No | No | Evolució separada del read model econòmic/parties |

## Fitxers modificats

- `sif/src/Repository/RectificationRepository.php`
- `sif/src/Service/ManualRectificationPayloadBuilder.php`
- `sif/src/Service/ManualRectificationService.php`
- `sif/src/Repository/InvoiceReadRepository.php`
- `sif/tests/Integration/ManualRectificationServiceTest.php`
- `sif/tests/Integration/InvoiceQueryServiceTest.php`
- `sif/tests/Unit/ManualRectificationPayloadBuilderTest.php`
- `sif/database/migrations/2026_10_04_000035_harden_rectification_visibility.sql`
- aquest document.

## Criteri de tancament

No marcar aquesta auditoria com a **VERIFICADA** fins que els tests d'UC-005 i consulta de factures passin sobre la base MySQL `sif_test*` i els checks de la PR siguin verds.
