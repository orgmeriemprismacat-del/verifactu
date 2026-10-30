> **NOTA DE VIGÈNCIA — C25, 30/10/2026:** [Dossier 42](42-estats-fiscals-literals-i-handoff-c25-2026-10-30.md) **SUPERADA PARCIALMENT** la conclusió d'aquest dossier C24 segons la qual els cinc DNI U+00A0 i el cas TAB, per si sols, obliguen a retenir el manifest del transport. El contracte del lector existent admet els literals sense canviar-los: C25 prepara els cinc CSV i el manifest (exit 0), però conserva la revisió d'identitats i **no autoritza importació**. La revisió individual documentada aquí segueix vigent, així com el resultat històric REVIEW/exit 2 de C24.

# UC-011 · Dossier 41 — UUID literals de rectificatives i encaix del handoff C24

**Data:** 30/10/2026. **Estat:** PRs #870, #1410 i #1432 encara DRAFT; migració física/fiscal **NO-GO**.

## Rectificatives històriques R: claus literals, també amb múltiples originals

El grup canònic `historical_r_lineage_inconsistent_present` de #870 i #1432 comprova ara **igualtat byte a byte** (addicional a l'INNER/LEFT JOIN de MySQL) entre:
- UUID de `factura_rectificacio.UUID_FACTURA_RECTIFICATIVA` i el document R `factura.UUID_FACTURA`.
- UUID de `UUID_FACTURA_RECTIFICADA` i cada document original, sense col·lapsar originals múltiples.
- UUID del vincle `fact_rels` de cada original i el de la factura original.

S'han modificat exactament els dos preflights propietari/integració, **sense cap DDL, migrador nou ni hash de ledger**. Blobs actuals: owner `1fc98a47bff97feb6bc70b4ca1911499dab808f6`; integració C23 `4876749605d16e6d426552eebd28242b7e25c9c0`. Confirmat per lectura de GitHub: els 15 SELECTs i la funció de readiness són byte-idèntics entre ambdues branques. **6/6 comprovacions estructurals PASS**, no equivalen a execució MySQL.

Els runners fake PDO incorporen **3 assercions SQL**: **42 casos definits** a #870 (`0c2cc5912bbec0409c8afe4ca329874819ef3c8a`) i **43 casos definits** a #1432 (`68d074800fe91daebbbe9e36f22f6845c8eaef35`). **Les suites PHP completes encara no s'han executat**. En #1432 hi ha dos casos addicionals al runner real de recuperació MySQL8 amb UUID R/original només diferents per majúscules; blob `cb73540b87dd78ffb65d12dd9df760388a2895f1`, **NO EXECUTAT**.

**Prova efectivament executada:** `scripts/migration/tests/test_uc011_rectification_uuid_literal.py`, font local i fitxer GitHub mateix blob `eaea11a3b42877e90573a902aa1acbfb0d83114d`; Python `sqlite3` en memòria amb `NOCASE`/comparació `BLOB` — **5/5 PASS**. Detecta tres UUID casefolded i conserva vàlid el cas de dues originals. Aquesta equivalència de model **no certifica MySQL8**.

Diagnòstic agregat `sif/database/diagnostics/2026_10_30_uc011_rectification_uuid_literal_readonly.sql`: només SELECT, compta discrepàncies, no retorna identificadors, **no executat encara**. És important revalidar les 145 relacions R de l'snapshot anterior: no s'ha comprovat encara si algun UUID existent difereix literalment, encara que la classificació anterior fos coherent.

## Handoff C24 de #1410: propietari econòmic UC-011 sense duplicar-lo

La nova continuació C24 de #1410 (`fdf9a418182026cfaec9068f500115f749d0e21c`) prepara les cinc projeccions del contracte `UC011-HISTORY-EXPORTS-V1`, **però no invoca el reconstructor, no activa un writer ni genera factures o pagaments**. S'han comparat els **9 blobs Git** del seu contracte `uc011_student_history_handoff_contract.json` (blob `214ad0aad4ae1c0950d347000f68f5536ad198ff`) amb l'última branca owner #870: **9/9 coincidències**, malgrat que l'owner HEAD s'ha mogut. No hi ha derivació d'un nou esquema ni d'una segona implementació.

La prova documentada a C24 sobre dumps històrics queda en **REVIEW, exit 2**, per **5 DNI no ASCII** i **1 DNI amb diferència de tractament d'espais SQL/PHP**. No publicar cap DNI/ID privat, ni transformar-ne el valor automàticament per fer passar el manifest. Els cinc CSV privats són només materials de revisió i **no hi ha manifest acceptat ni autorització del consumidor**. Cal resoldre les sis incidències amb evidència de font i decisió expressa, més la simultaneïtat/frescor de snapshots.

## Bloquejos de sortida, separats

**Tècnics:** revalidar la composició #1432 respecte a C24 (la base havia avançat posteriorment al merge C23), executar 42/43 fake PDO PHP i la recuperació MySQL8 en un host descartable, postflights i snapshots frescos. **Fiscal/material:** revisió individual de 293 R, 81 A no-SL, custòdia d'originals, 49 cobraments sense atribució individual/prova externa i cinc discrepàncies de dates. Les 121 A-SL continuen excloses. **Cap DDL/DML real, ledger, nova factura/CHARGE, AEAT, FTP ni merge a main.**

[Evidència agregada sense dades personals](../../05-proves-i-evidencies/UC-011/2026-10-30-r-uuid-literal-c24-pins.json).

## Contrast nou dels 118.703 registres originals: les sis incidències DNI queden tipificades

S'ha materialitzat **en una ubicació privada i sense modificar** el dump original \`gestio (2).sql\` de 169.476.482 bytes, i verificat el seu SHA-256 \`291a0e8c7fb1611296e58cb126c40fc9c9660ca5fd72f1ddc8f6ae9e93a06e9f\`. Una lectura SQL-literal només d'auditoria ha comprovat les capçaleres i columnes dels **1.182 INSERT i 118.703 files** d'\`inscripcions\`, sense crear cap taula o exposar DNI.

La classificació confirmada per un segon mètode independent coincideix amb els comptadors del preparador C24:

- **Cinc DNI no ASCII:** tots tenen longitud original 9 i un únic **U+00A0 NO-BREAK SPACE final**. Retirar-lo hipotèticament deixaria **només vuit dígits** en els cinc casos, sense una lletra de control. Cap dels cinc candidats té coincidència literal exacta amb un altre DNI existent entre les 118.703 files. **Això no prova que sigui correcte eliminar l'espai ni inventar una lletra.**
- **Un DNI amb diferència de retall SQL/PHP:** conté un **tabulador U+0009**. Retirar-lo hipotèticament produiria un identificador amb forma de vuit dígits i una lletra, però **el text candidat ja és present exactament en una altra inscripció** del mateix dump. Agrupar les dues inscripcions com un sol alumne sense evidència de titularitat podria ser erroni.
- **Zero solapaments** entre els grups dels cinc U+00A0 i el cas del tabulador. S'han comptat **43.726 valors literals de DNI diferents**; no són un recompte de persones.


**Comparació privada addicional del cas TAB:** la coincidència literal de DNI candidat correspon a una altra inscripció, però **NOM/COGNOMS no coincideixen** ni literalment ni després de normalització de majúscules/espais, i els **correus electrònics tampoc coincideixen**. El telèfon no nul sí que coincideix; és una dada compartible i **no prova identitat individual**. **No agrupar automàticament ni assignar pagaments** entre aquestes inscripcions. Aquest contrast només publica flags agregats, cap valor ni ID personal; queda pendent la comprovació documental individual.

**Cap normalització aprovada ni aplicada.** L'examen de correspondències és estrictament hipotètic, sense inferir titularitats, moviments, imports o custòdia documental. No s'han incorporat noms, DNI, correus, IDs individuals o adreces al repositori. Aquest resultat no converteix el snapshot en fresc/simultani, no autoritza un manifest acceptat de C24 i no obre el writer econòmic o fiscal.

[Comptadors agregats, metodologia i límits — evidència sanititzada](../../05-proves-i-evidencies/UC-011/2026-10-30-dni-gestio-full-scan-sanititzat.json).


**Llista interna per a Secretaria:** creat un JSON privat amb sis `ID` d'inscripció d'origen, la categoria de revisió i l'ID de l'única coincidència literal candidata; tots tenen `REVIEW_REQUIRED_NO_UPDATE`. No incorpora noms, DNI o correus. **No s'ha pujat a GitHub** ni al DocumentRoot. SHA-256 del JSON privat: `b41978d06958acf8c640e5f52f0a72e5f328e58e92017a8026f26cbf5da350d8`. El fitxer es lliura només a la responsable en aquesta conversa.

**Resolució necessària:** secretaria/gestió ha de revisar individualment les fonts documentals dels sis casos, confirmar el valor canònic i la correspondència d'alumne abans d'aprovar una correcció o un àlies explícit amb procedència immutable. Després s'ha de reconstruir el handoff C24, conservar el literal original com a evidència i repetir el preflight del read-model propietari de UC-011. No aplicar \`TRIM\`, \`REPLACE\` ni \`UPDATE\` global sobre DNI.
