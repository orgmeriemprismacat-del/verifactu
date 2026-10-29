# SIF: composició de la matriu d'efectes i de recuperació

[Matriu dels 88 pendents](MIGRACIO-SIF-EFECTES-88-PENDENTS-2026-10-29.md) ·
[Procediment consolidat](MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md).

**Actualització vigent17:** el prefix canònic delimitat suporta1–20, amb
nou helpers i procedència segons ledger. Per sobre14 només laboratori aïllat;
EXEC17 permet les sis substitucions exactes de cinc noms15/16/18. Sense
DROP CHECK/TABLE/seeds/UPDATE20, absència després de DROP en revisió, límit21.
La matriu literal dels88 conserva21 fitxers amb DROP,4 amb DML,12 amb triggers
i3 dinàmics, sense deduir aplicabilitat o propietat dels65 UNKNOWN.
Resten68 passos per qualificar.
[Implementació i proves17](MIGRACIO-SIF-TRANSICIONS-LAB-IMPLEMENTACIO-2026-10-29.md).
Les evidències15/16 conserven els seus SHA i resultats, sense requalificació retroactiva.

La continuació de #1410 concreta la revisió per fitxer de l'acord08. No substitueix
`MigrationRunner`, els guards, l'inventari Python o el manifest estructural
existents, ni amplia l'autorització d'executar SQL. L'eina nova és
[`prepare_execution_effect_matrix.py`](../../scripts/migration/4bd-2026-10-29/sif_dev/prepare_execution_effect_matrix.py).
El [catàleg de notes revisades](../../scripts/migration/4bd-2026-10-29/sif_dev/execution_effect_review_notes.json)
vincula els casos mixtos/dinàmics a línies i anchors de les fonts; no conté SQL
nou, dades de files, plans executables o aprovacions funcionals.

La continuació12 actualitza els intervals del guard ampliat i les notes dels
tres primers pendents. La matriu es regenera amb aquestes proves de codi;
el preflight nou no acredita routing propietari, recuperació o autorització.
En aquell tall12 es conservaven66 fitxers sense propietat acreditada i el
prefix literal zero; les actualitzacions14/15 següents en delimiten la vigència.
[Controls del primer bloc](MIGRACIO-SIF-PREFLIGHT-PRIMER-BLOC-2026-10-29.md).

**Actualització14:** supera les xifres de routing i el buit d'outbox d'aquell
tall12, sense reetiquetar-ne les proves. La procedència documental UC013 del
prelude estàtic està acreditada:23 fitxers amb routing i65 UNKNOWN. El guard
existent es crida ara per als dos preludes i el fitxer històric posterior,
també als inspectors quan un d’ells és el primer pendent. El prefix literal
dels SQL originals continuava zero; aquesta correcció14 no implementava la
recuperació15. [Assaig i límits dels controls seleccionats](../05-proves-i-evidencies/MIGRACIO-SIF-OUTBOX-PREFLIGHT-PRELUDE-2026-10-29.md).

## Què reutilitza i què afegeix

L'eina compon `pending_baseline.json`, `snapshot_structure.json` i
`structure_manifest.json` del lliurament estructural existent. Reutilitza
`export_structure_sources.export()` per regenerar i comprovar el manifest; no
afegeix parser o classificació SQL alternativa. Les fonts canòniques han de
conservar exactament els SHA revisats. Els 88 noms, l'ordre, la font del snapshot
i els anchors documentals es comproven abans de generar cap sortida.
També es comprova l'inventari complet de146 fonts canòniques:58 noms aplicats
i88 pendents de l'inventari existent, més un digest dels bytes de codi revisats.
Una font afegida/eliminada o un canvi d'un SQL ja aplicat exigeix una nova
revisió. Aquest digest és integritat de fonts, **no un segon ledger**: no acredita
els hashes o l'estat de la BD actual. Els snapshots, notes i baseline d'un
checkout comparat també han de coincidir amb els revisats; no s'executa el seu
codi Python.

Per cada fitxer mostra:

- font completa, SHA i totes les línies, sense promoure fragments a migracions;
- efectes DDL, DML persistent, triggers i DDL dinàmic de l'inventari existent;
- presència física al snapshot i declaracions prèvies/tardanes de taules i FK;
- predecessor segons l'ordre del runner, separat de les dependències semàntiques;
- routing acreditat amb proves o `UNKNOWN`, sense deduir propietari del nom;
- precondicions, bloquejos i feina de recuperació després d'un error parcial.

Les dependències de taules/FK són **declaracions parcials, no un graf complet
d'execució**. El snapshot no demostra equivalència de l'estat actual. El routing
UC010 es basa en el guard, UC011 en el dispatch/encàrrec #870 i els nou SQL
UC090 106–114 en els dossiers 41/42 i #1403. Aquests vincles no autoritzen DDL.
La procedència del prelude estàtic UC013 es basa en el dossier canònic del
26/10, no en el nom de fitxer. Els65 fitxers sense routing acreditat en aquest
catàleg continuen `UNKNOWN`. El fitxer històric no hereta automàticament aquell
routing d'origen.

## Resultat observat i bloquejos concrets

Els 88 fitxers revisats contenen 21 fitxers amb DROP, 4 amb DML persistent, 12 amb
definicions de triggers i 3 amb DDL dinàmic. Els quatre DML persistents són les
normalitzacions UC010 de singleton, estat de declaració i lock legacy, i el
backfill d'identitat UC011. Un UPDATE dins un trigger no s'ha classificat com
un altre backfill executat per importar història.

El primer pendent conté `ALTER TABLE ... DROP CHECK`: el prefix dels SQL
originals executats literalment sota la prohibició de DROP continua sent
**zero fitxers**. És una dada diferent del suport additiu delimitat15, que
arriba a vuit fitxers sota les precondicions estrictes descrites, incloent
el backfill tècnic d’identitat8. L’assaig anterior de tres no acredita
automàticament el recorregut ampliat. El
compositor no executa aquell suport, salta fitxers, desactiva seeds o registra
DDL parcial com a migració completa.

S'ha identificat un risc addicional d'ordre i col·lació: el pas 42 crea l'outbox
amb UUID `utf8mb4_unicode_ci`, abans del pas 43 que hereta la col·lació del pare.
Si falten les taules i `factura.UUID_FACTURA` usa 0900, el 42 pot fallar amb FK3780
abans d'arribar al guard del43 en el codi anterior. **Era una condició detectada
al codi, no un error acreditat al hosting.** La continuació14 el bloqueja abans
del DDL al mateix guard, sense canviar aquells bytes o l'ordre. També protegeix
el pas històric posterior quan és el primer pendent després de preludes
registrats pel runner. Els controls són seleccionats, sense provar equivalència
completa de CHECK/defaults/prefixos d'índex/triggers/índex del pare o concurrència
DDL. No se'n deriva una ruta general de recuperació.

La recuperació global dels88 fitxers segueix pendent: el nou executor15 només
té el primer bloc de tres provat en l’estat buit inicial i una ampliació
implementada fins al8, amb assaig integrat nou pendent d’acreditar. La resta80
no té fallback en aquesta modalitat: encara és feina de desenvolupament i
qualificació dins #1410. El pas8 de claims/identitat legacy és backfill de
#1410, diferent de l’importador fiscal de #870; reutilitza el preflight
classificador existent i disposa d’un guard de recuperació focal provat.
Els58 `requires_review=false` del report estàtic tampoc són58 execucions
provades. [Ruta pendent i substitucions concretes de triggers](MIGRACIO-SIF-RUTA-PENDENT-RESOLUCIO-TRIGGERS-2026-10-29.md). El guard fund-scope només contempla el seu
ALTER complet exacte; aquest precedent no és una adopció genèrica. El ledger
es registra després del fitxer sencer i MySQL DDL fa commits implícits. La
represa15 revalida el contracte físic complet abans del registre, sense
fabricar entrades, substituir objectes divergents o generar un rollback.

## Reproducció offline

Des de l'arrel del repositori, sense credencials o connexions:

```sh
python3 scripts/migration/4bd-2026-10-29/sif_dev/prepare_execution_effect_matrix.py \
  --out-report /ruta/privada/sif-efectes.json \
  --out-matrix /ruta/privada/sif-efectes.md
```

Per vincular-lo al pla que ha produït el preparador de quatre BD:

```sh
python3 scripts/migration/4bd-2026-10-29/sif_dev/prepare_execution_effect_matrix.py \
  --reviewed-plan /ruta/privada/paquet/sif_pending_plan.json \
  --expected-plan-sha256 SHA_REVISAT_DEL_PLA \
  --out-report /ruta/privada/sif-efectes-vinculats.json
```

Les sortides han de ser noves; no se sobreescriu una revisió prèvia. Exit 0 vol
dir inventari produït, **no GO d'execució**; exit 2 indica entrada o procedència
bloquejada. El camp de metadades nou `bounded_recovery_mode` identifica el
límit tècnic desenvolupat i les
referències de codi/guard. No modifica el recompte d’efectes originals, la
qualificació actual del destí o l’autoritat de la matriu.
El JSON manté `application_allowed=false`,
`ledger_adoption_allowed=false`, `semantic_effects_approved=false`,
`partial_failure_recovery_proven=false` i certificació global false. Aquests
camps són globals; no neguen l’assaig
acotat del primer bloc, que té la seva evidència separada.

## Proves executades

`test_sif_effect_matrix.py`: 12 casos offline correctes. Comproven 88 fonts i
ordre, 21/4/12/3 efectes, prefix 0, propietari no inferit del nom, fitxer mixt UC011,
hazard 42/43, SHA/pla divergent, anchors obsolets, refusar deriva del SQL/manifest,
dependència tardana no autoritzada i preservació d'una sortida prèvia.
També rebutgen snapshots/notes alterats en un checkout comparat, SQL canònic nou
i canvis de bytes en una font de les58 migracions aplicades inicials.

La nova recuperació s’ha assajat separadament en MySQL8.0.40:95 taules del
snapshot,58 registres de ledger restaurats fidelment i tres nous registres
només pel runner, singleton intacte, interrupció/represa i replay CLI amb
zero registres nous. No restaura totes les dades SIF ni els triggers originals
i no acredita el hosting. Aquest resultat no converteix les12 proves de la
matriu en proves SQL.

No s’ha executat SQL, MySQL, seed, importació, ledger, activació, desplegament o
merge per aquesta eina de composició. La cobertura dels fitxers no és
aprovació dels seus
efectes complets ni un procediment SIF executable ja resolt.
