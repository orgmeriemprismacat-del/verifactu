# UC-001 · Classificació fiscal i cerca de traça real

**12/10/2026. PENDENT VALIDACIÓ FISCAL i ACTUAL PRODUCCIÓ PENDENT.** Implementació local sobre `main@b70bad733553e75cd5426c71c8853b09d164412d`; no publicada ni desplegada. Les afirmacions següents separen les regles aprovades, els controls tècnics i l'evidència operativa que encara falta.

## Fiscalitat: regla, control i límits

DEC-FRAC-2026-10-11-06 estableix que una formació realment exempta indica l'exempció i requereix qualificació específica quan escau. No aprova automàticament l'elegibilitat de tots els cursos. Les decisions sobre fraccions, pagador i cobertura no equivalen a un dictamen tributari.

Contrast oficial consultat el 12/10/2026:

- El [Reglament de facturació, RD 1619/2012, text consolidat](https://www.boe.es/eli/es/rd/2012/11/30/1619/con), articles 2, 3, 6 i 11, exigeix distingir obligació d'expedir, excepcions per operacions exemptes i requisits de destinatari. En factura exempta cal referència legal o indicació d'exempció; els terminis depenen del supòsit. No se'n deriva que qualsevol inscripció impagada exigeixi una nova factura.
- El [Manual IVA 2026 de l'AEAT, activitats educatives](https://sede.agenciatributaria.gob.es/Sede/ayuda/manuales-videos-folletos/manuales-practicos/manual-iva-2026/capitulo-03-entregas-realizadas-empresarios-profesionales/entregas-bienes-servic-realizadas-empresarios-profesionales/operaciones-exentas/exenciones-operaciones-interiores/exenciones-relativas-actividades-educativas.html) descriu condicions i exclusions de l'exempció educativa; denominar un producte «curs» o distribuir materials a distància no acredita per si sol el tractament fiscal. Aquesta referència orienta el contrast; la qualificació concreta continua pendent.

El delta de [#501](https://github.com/orgmeriemprismacat-del/verifactu/pull/501), head `a2cca79b49782d47d288df00a09081ec6f7e8eca`, s'ha reconciliat **per funció**, conservant el servei modern d'emissió, fraccions, cobertura compartida i job PDF. No s'ha substituït `InvoiceService` per una versió antiga de la PR.

| Fitxer local | Abans en main | Diferencial preparat | Evidència |
|---|---|---|---|
| `sif/src/Service/InvoicePayloadValidator.php` | Acceptava EXEMPT sense causa; línia sense règim | Règim explícit en capçalera i línies; EXEMPT exigeix E1–E8 i percentatge/quota zero exactes; causa fora d'EXEMPT rebutjada | Casos capçalera/línia, formats invàlids i imports molt petits no arrodonits a zero |
| `sif/src/Service/ManualInvoicePayloadBuilder.php` | Inventava E1 si faltava | Conserva la classificació aportada; el validador central rebutja absència | Builder no modifica totals/línies; servei manual revalidat |
| `sif/src/Repository/InvoiceRepository.php` | Fallback silenciós a EXEMPT | Persisteix el règim validat explícit | Emissió real MySQL; manca de classificació no consumeix seqüència ni crea graf |

Els tests de `IssueInvoiceTest` comproven abans/després en factura, línies, ALTA, seqüència, cua, job PDF, esdeveniment operatiu i audit. El validador comprova la coherència estructural de la causa; **acceptar E1–E8 en un payload no verifica la seva aplicació jurídica**.

**Impacte de compatibilitat:** els callers que ometin classificació o tributació zero explícita fallaran 422 abans de l'emissió. Els builders de prepagament, rectificació i altres canals poden conservar inferències històriques: no s'han reescrit en bloc. L'auto-E1 restant, les variants USOC/grup/pack, els descomptes, el receptor, els anticipaments i el model de documentació legal exigeixen un lot propi contrastat. No activar aquest diferencial a PRE/PROD sense tancar aquestes dependències i revisar el criteri fiscal.

## Cerca d'ACTUAL PRODUCCIÓ

La responsable indica «se suposa que hi ha d'aver-hi alguna traça». S'ha cercat, sense tractar aquesta expectativa com una evidència:

| Font accessible | Observació | Què acredita |
|---|---|---|
| Repositori real, dossiers UC-001, migracions i `InvoiceService::appendIssueAudit` | Taula `sif_audit_event`, acció ISSUE_INVOICE/FACTURA, esdeveniment operatiu i graf; no fitxers de runtime productiu localitzats | Disseny i implementació de traça, sense files del servidor |
| [Auditoria HTTPS DEV/PRE del 12/10](../../05-proves-i-evidencies/HOSTING-DEV-PRE-2026-10-12/auditoria.json) i integrity.json | `deployed_sha=null`, punts DEV/PRE | Observació datada d'altres entorns, sense versió UC-001 ni PROD |
| [SIF EXPORT RAW 01](https://docs.google.com/document/d/172-Z-F2fRwxBN8Wn0ZspK6ddcTE8A1RQcKr6UJlx7ik/edit), modificat 21/09/2026 | Registres path/sha/content de fonts | Export de codi, no events d'execució |
| [SIF EXPORT RAW 04](https://docs.google.com/document/d/1i9cEHp-PYzi7pdW_dUVMa80UcWXE2yryYU7CD41KFPQ/edit), modificat 21/09/2026 | També exporta fonts i tests | No és log de factures productives |
| [Garantir la inalterabilitat de la taula factures](https://docs.google.com/document/d/1eC9cbN3AD-Dh-3mGFn7KX5BYaQsyuoJpoWYGDcw7EbQ/edit), modificat 18/10/2025 | Proposta d'aïllament i futur registre d'accessos | Disseny històric; no manifest de release ni traça datada |
| [RELEASE.md retornat per la cerca](https://drive.google.com/file/d/1u-oAnoasHOBv43N7Ica5p2QmViw3Vwg_/view) | Notes d'una dependència HTML5, versions antigues | No release de l'aplicació |

Consultes Drive: UC-001, Verifactu/producció, auditoria, Verifactu logs i Prisma release; resultats accessibles limitats pel connector. No s'han exportat cossos de logs personals, secrets ni dumps. No poder localitzar la traça **no prova que no existeixi**. Tampoc les fonts de `original/`, `main` o Drive substitueixen observació del servidor.

## Extractor preparat i procediment operatiu pendent

`sif/scripts/export-uc001-runtime-trace.php` és CLI, sense emissió ni migració. Llegeix els 50 últims events d'emissió i counts del graf dins `START TRANSACTION READ ONLY`, retorna refs SHA-256 d'identificadors, data bruta d'event, entorn/canal, hashes de codi i el commit de release només si està declarat. No publica actors, receptors, payloads, DSN ni excepcions del driver.

El camp `production_evidence` només pot ser cert quan l'execució declara production, la BD real és `factures` i hi ha events marcats PROD/PRODUCTION. **Això acredita metadades de traça, no una release completa ni validació de pantalla/fiscal/AEAT.** La zona horària de l'event continua UNVERIFIED fins que es contrasti el rellotge del sistema que el va produir. Un commit declarat no substitueix el manifest físic del desplegament.

Proves reals sobre BD **sintètica localhost**: buit → PENDENT; metadades limitades/redactades i counts sense canvis; events artificialment etiquetats PROD a test → `production_evidence=false`; production sobre BD test → PENDENT; DSN test amb host duplicat → rebuig abans de connectar. No s'ha executat l'extractor sobre hosting.

Per recuperar evidència real, un operador amb accés de només lectura a l'entorn pertinent ha de:

1. Identificar l'entorn i el circuit desplegat real. Si és legacy `gestio.factures`, no presentar-lo com `factures` SIF; identificar el seu registre existent separadament.
2. Recuperar la traça ja existent del circuit: data, versió/manifest físic, entorn, acció/canal i refs redactades. No crear una factura ni fer un cobrament per generar evidència.
3. Si aquest extractor revisat ja està disponible al runtime SIF corresponent, executar `php scripts/export-uc001-runtime-trace.php` amb la configuració privada existent i permisos SELECT; guardar la sortida fora de public. No desplegar-lo per inferència d'aquest dossier.
4. Vincular l'event a la release i a evidència redactada de permisos, número/cadena, estat PDF/QR/custòdia i AEAT. El verificador existent d'UC-001 pot contrastar una factura identificada amb accés readonly, preservant la seva sortida sanejada.
5. Si manca accés, esquema, event o release, conservar PENDENT amb font/entorn/data i motiu; sense omplir camps per inferència.

**Pendent extern actual:** disponibilitat d'accés readonly o d'un extracte real redactat i manifest del servidor. No s'han fet desplegaments, canvis de flags, contactes amb tercers ni escriptures sobre dades reals.
