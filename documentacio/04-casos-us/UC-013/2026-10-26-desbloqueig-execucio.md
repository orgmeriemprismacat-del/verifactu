# UC-013 — bloqueig de migracions resolt i execució fiscal connectada

**Encàrrec:** «fes i resol el bloqueig». Continuació local de la branca
`feat/uc013-intranet-financing-20261026`, baseline `802fb3dc2`.
**Estat:** implementat i provat en l'abast següent; sense merge ni desplegament.

## 1. Recuperació del bloqueig MySQL 3780

El fitxer històric `2026_10_14_000001_add_web_invoice_relation_outbox.sql`
creava dos `UUID_FACTURA` com `ascii/ascii_bin`, incompatibles amb la columna
referenciada del model canònic `factura`, `utf8mb4/utf8mb4_unicode_ci`.

S'afegeix `2026_10_14_000000_prepare_web_invoice_relation_outbox.sql`, que
s'ordena abans del fitxer problemàtic i crea les dues taules amb les FK
compatibles. El `CREATE TABLE IF NOT EXISTS` històric passa a ser un no-op.
**No s'han modificat els bytes del fitxer antic, els hashes aplicats, les
files de negoci ni les FK per fer passar la instal·lació.** No es desactiven
les claus foranes en executar les migracions de recuperació.

El runner de recuperació reprodueix primer l'error amb els SQL històrics,
comprova que el fitxer fallit no s'ha apuntat al ledger, executa la correcció,
valida tot l'esquema, conserva un registre sentinella preexistent i repeteix
l'execució comprovant que dades i hashes es preserven. Cas de prova exclusiu:
`sif_test_uc013_migration_recovery`, localhost i `SIF_ENV=test`.

**Resultat real: 113 comprovacions PASS i 110 migracions aplicades/inspeccionades.**
La prova cobreix recuperació sobre l'esquema canònic i reexecució, no una
certificació de totes les divergències possibles d'un hosting existent.

## 2. Execució del canvi USOC

Regles existents reutilitzades: DEC-GOV-2026-10-11-01,
DEC-SIF-2026-10-12, DEC-FRAC-2026-10-11-04/05,
DEC-USOC-JASOM-SALDOS-2026-10-15-01 i
DEC-USOC-TARIFA-DESCOMPTES-2026-10-16-01. No s'aprova una nova tarifa,
qualificació fiscal o regla de devolució.

- Reconciliats els mètodes de checkpoint que faltaven al repositori:
  `recordRequestedResult` i `advanceRequestedResult`. Exigeixen transacció,
  operació COURSE_CHANGE, estat REQUESTED, fase esperada i payload immutable
  en replay. Transicions: reserva → acadèmic verificat → fiscal en execució.
- `UsocCourseChangeLegacyHandoffService` comprova ara també la identitat DNI
  entre origen/destí, model ENTITY_FINANCING i pressupost immutable de WEB
  carregat amb el lector canònic, inclosa revocació i conveni. L'API el torna
  a verificar just abans de la primera execució. Un replay COMPLETED no
  depèn de rellegir WEB ni recalcular preus.
- El handoff **verifica** la reserva i l'operació acadèmica ja persistides;
  no crea ni tanca matrícules i no simula una crida a Moodle. La fixture
  acadèmica usada als tests és sintètica i explícita.
- `UsocCourseChangeFiscalService` prepara cada correcció exacta de l'origen,
  exigeix una aprovació UC-074 pròpia per pagador, verifica versió de política,
  entorn i fingerprint immutable del document original i crida el mateix
  `RectificationCommandService` UC-005 de preview/confirm. No dedueix R1/R4
  d'un canvi de curs ni usa el servei manual com a via alternativa.
- Correcció proposada de canvi: delta íntegre negatiu del document origen,
  mode I/DIFERENCIES i motiu CANVI_CURS. El tipus fiscal prové de l'aprovació
  humana UC-074. Sense aprovació vàlida no es rectifica ni s'emet el destí.
- El builder de destinació factura la quota real de cada part. Ex.: conveni
  90 €, alumne 10 € i entitat 80 €; la factura de l'alumne no mostra els
  80 € d'USOC com un descompte fictici. La gestió, si correspon, pertany a
  l'alumne; original/descompte comercial/net continuen al pressupost guardat.
- Eliminada la dependència de la classe absent `OfficialAeatInvoicePayloadPolicy`
  i del mètode absent `validateIssuePayload`: es reutilitzen validador,
  FiscalSnapshotFactory i FiscalMapper centrals abans del primer efecte fiscal.
  L'any fiscal és el d'emissió del servidor, separat de l'any del curs.
- El marcador FISCAL_EXECUTING es confirma abans d'efectes. Una interrupció
  requereix revisió i no es repeteix automàticament. El replay COMPLETED
  comprova identitat, destí i hash de l'input executat abans de reutilitzar-lo.

## 3. Fons per pagador i atomicitat

La migració additiva `2026_10_26_000001_scope_usoc_course_change_fund_transfers.sql`
afegeix abasts opcionals de factura origen/destí als traspassos interns.
Els traspassos genèrics anteriors mantenen NULL i el seu comportament.
Aquest codi de ledger requereix aplicar la migració abans de publicar-lo.

`UsocCourseChangeFundTransferService` reconcilia càrrecs/retorns confirmats,
reutilitza els lots existents i valida que els fons no consumits de cada
factura coincideixen amb el pla. Una compensació d'un canvi anterior només
és admissible quan ja té traça exacta de traspàs amb el mateix abast.
No s'inventa un crèdit a partir d'un provider_ref USOC.

La compensació de destinació i el traspàs amb procedència es confirmen dins
la mateixa transacció de PaymentService, mitjançant afterPersist. Si el
traspàs no té cobertura, es desfà també el nou pagament. El consumidor només
pot usar lots de la factura/pagador origen; no pot cobrir la quota d'alumne
amb fons de l'entitat. Es conserven lots, consum previ, reversions i cadena
A→B→C; no es duplica una entrada de diners per una compensació comptable.

L'excés continua pendent de resolució expressa. No s'executen càrrecs bancaris
ni devolucions reals. Com que les factures són commits independents, una
interrupció després d'efectes no es declara rollback global: queda en revisió.

## 4. API, client i límits operatius

Accions connectades a `/api/usoc/manage.php` i al client/proxy canònics:
`bind_course_change_destination`, `confirm_course_change_legacy_handoff`,
`course_change_fiscal_proposal` i `execute_course_change`. Preserven sessió,
origen, CSRF, HMAC, propietat de la petició i els rols del servidor.
Els IDs origen, imports i target total provenen del checkpoint, no del navegador.

Gates nous, desactivats per defecte, sense cap activació en aquesta tasca:

- `SIF_USOC_COURSE_CHANGE_EXECUTION_ENABLED`.
- `SIF_USOC_COURSE_CHANGE_WRITE_ROLES`.
- `SIF_USOC_AEAT_EXEMPTION_REASON`, sense qualificació implícita per executar.

També calen la porta/rols UC-005 i la política UC-074 configurades. La porta
USOC s'exigeix a l'API i al servei executable. El rol genèric de gestió no
n'autoritza l'execució. La proposta fiscal és de lectura: no aprova UC-074.

La pantalla existent continua amb calcular/guardar/consultar preparació.
El tram de reserva/operació acadèmica i aprovació fiscal s'integra mitjançant
els callers autoritzats; no s'ha fet un E2E de navegador/Moodle/hosting ni
una activació dels seus consumidors. No es declara la UC global desplegada.

## 5. Evidència actual

[Comandes, sortides reals, estabilitat i hashes finals](../../05-proves-i-evidencies/uc013-2026-10-26/resultats-desbloqueig-execucio.json).

```sh
php sif/tests/run-uc013-migration-recovery-mysql.php
php sif/tests/run-uc013-course-change-execution-mysql.php
```

**10 mètodes d'integració PASS** amb l'esquema SIF complet: doble factura,
quotes sense descompte fictici, compensació separada, procedència, replay,
input alterat, manca/creuament d'aprovacions, dades postals incompletes,
marcador interromput, impossibilitat d'usar diners de l'altre pagador,
HTTP/HMAC real, pressupost revocat abans d'executar i flags OFF.
S'han tornat a executar les regressions acotades d'entrada, permisos,
preparació i JS. CI ampliada a recuperació/execució; no executada remotament.

Els tests de tarifació/emissió que depenien de classes inexistents o de la
tarifa antiga s'han adaptat al lector i conveni canònics, conservant a Git
l'històric; no es restaura codi a `codi-drive/` ni `original/`.

## 6. Suite global: desbloquejada, però no verda

La primera col·lecció completa després de corregir l'esquema fallava per
includes legacy inexistents i col·lisions entre noms de classes legacy i
canòniques. El runner general ara carrega cada fitxer en un procés separat,
amb el lock de BD mantingut pel controlador i resultat explícit per worker.
Errors de càrrega, exit inesperat o resultat invàlid computen com a fallada;
no s'amaguen ni se salten silenciosament.

[Diagnòstic global conservat](../../05-proves-i-evidencies/uc013-2026-10-26/diagnostic-suite-global.json):
**2934 PASS / 375 FAIL**, en el tall diagnòstic anterior a la correcció final
de replay amb claus reordenades i a l'assertion de jobs només PDF.
Inclou errors d'altres fluxos i contractes/fixtures legacy desactualitzats.
No s'ha executat una nova suite global completa després d'aquestes correccions;
les comprovacions finals corresponents són les acotades enllaçades amunt.
**No és una acreditació de suite global verda ni GO de desplegament.**

SUPERADA PER aquest lot la descripció del bloqueig FK i dels mètodes/execució
fiscal absents dels documents anteriors, únicament en aquest abast. Es
conserven els resultats històrics de fallada. PENDENT VALIDACIÓ FISCAL dels
supòsits reals, configuració, E2E dels canals, diagnòstic global pendent i
autorització/desplegament, cadascun separat de la implementació local.
