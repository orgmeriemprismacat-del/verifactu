# UC-111 #1109 — lliurament del preu/factory sobre main vigent

Implementació de preu/factory: `995193977`; reconciliació **només dins de la
branca propietària**: `28ae8bf1e0c6ebf1fb5914d2ba4a034596ce8434`, amb
`main@1cd9bfc12737c71e136ea03cd64bdfa88291f2b4` (134 commits nous des del tall
`46da43261`). Cap merge a main, migració executada, activació o desplegament.

## Integració revisada

L'únic conflicte textual era la capçalera del registre de decisions: es
conserven íntegrament els registres UC111 i els UC075/076 entrants. No s'aplica
a UC111 l'autorització de merge que les altres UC tenen documentada.

`web/ajax/enviarInscripcio.php` incorpora sense conflicte els dos controls nous
UC020b: admissió abans de BD i comprovació del tipus servidor sota mutex. Es
preserven juntament amb la font de preu UC111 i la transacció UC107. La via
documental provisional no substitueix JASOM novell: el seu selection guard
rebutja `novell`/`checkNovell` i altres combinacions no aprovades. Els seus
runners reals s'han executat sobre el resultat combinat.

Les decisions UC020 -02/-03/-04 noves de main s'han consultat; no es restaura
una acceptació de preu eliminada ni s'introdueixen grants, DDL o correus. El
registre fiscal UC111 continua buit perquè no s'ha acreditat la dada fiscal
JASOM. Les regles comercials del saldo ja aprovades no es reobren.

## Proves del resultat reconciliat

[Sortides completes i 44 blobs exactes](../../05-proves-i-evidencies/UC-111/2026-10-26-reconciled-price-factory-offline.txt).
Contenidor local sense xarxa i fonts només lectura:

- PHP 8.4.24 `-n`: 44 lints i 21 runners WEB UC111, tots exit 0.
- Preu/calculador/outbox/lector: 94 PASS; factory real amb autoritat fiscal
  sintètica declarada: 12 PASS; política fiscal real indisponible: 9 PASS.
- Client HMAC real #1018 fixat a `81dfe148ca6dd8d9f1e0a207184c3ac1a47a1560`:
  50 PASS, amb cURL/mysqli simulats, sense copiar fitxers de la dependència.
- Quatre regressions PHP del pricing: 33 + 19 + 10 + 21 PASS.
- UC020b selection: 51 PASS; admission: 20 casos, 0 fallades.
- Node: 39 + 27 PASS estructurals, sense MySQL/E2E.
- PHP 8.4.27, runners purs SIF: journal 10/10 i recipient 13/13, sense SQL/SMTP.

Els lints/proves anteriors acrediten els seus blobs; aquest lot acredita el
writer combinat nou. No s'han executat MySQL real, Performance Schema,
concurrència amb dues sessions, HTTP/TLS, hosting ni E2E. CI remota no es declara
PASS a partir dels resultats locals. El delta propietari passa
`git diff --check origin/main HEAD`; els espais històrics entrants es preserven.

## Què continua impedint el tancament funcional

1. **Dada fiscal real:** confirmar el tractament IVA/exempció que correspon a
   JASOM, amb causa o percentatge i procedència autoritzada. No és decidir de
   nou el saldo. `Uc111JasomFiscalPolicy::APPROVED_POLICIES` és buit i la factory
   falla abans de BD a la CLI. La prova fiscal positiva usa un doble explícit,
   no una regla de producció. Si escau: **PENDENT VALIDACIÓ FISCAL**.
2. **Esquema d'entorn:** migració additiva de `SOURCE_SNAPSHOT_JSON` preparada,
   no executada. El productor exigeix la columna i el gate de pricing existent,
   que no s'ha activat. Files antigues sense snapshot/regla no es backfillejen
   amb tarifes o fiscalitat actuals.
3. **Dependències propietàries:** #1018 continua OPEN/DRAFT i separada; el seu
   client no és al canal canònic d'aquesta branca. Secretaria/journal #915,
   custòdia #965/#1044 i grants #1046 mantenen els seus fronts. No se'n dona per
   completada la integració en provar el consumidor offline.
4. **Qualificació real:** BD/InnoDB/Performance Schema/permisos/dues sessions,
   transport signat, resultats incerts i recorregut complet quan s'autoritzi
   l'entorn. No s'executen operacions prohibides per intentar certificar-lo.

**DOCUMENTAT / IMPLEMENTAT / PROVAT LOCALMENT:** font d'identitat, captura i
lectura del preu servidor original, factory, worker/coordinador i recuperació
fins a les dades/dependències disponibles. **VERIFICAT AL HOSTING / DESPLEGAT:
NO.** #1173 continua oberta per la dada fiscal, no per manca de codi de factory
ni per un directori de persones absent.
