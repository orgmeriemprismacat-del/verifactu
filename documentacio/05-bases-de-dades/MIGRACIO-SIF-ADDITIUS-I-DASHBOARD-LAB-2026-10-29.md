# Continuació 18: traces, journal UC111 i dashboard al runner canònic

L’encàrrec continua sent preparar estructura i dades de les quatre BD, amb
còpia incremental sobre dades existents i descomposicions explícites. Aquesta
continuació amplia el prefix SIF de 20 a 26. **No completa els 88 pendents del
snapshot ni autoritza aplicar-los a DEV.** Resten 62 fitxers per qualificar.

Font: [EXEC18](../../00-control/01-governanca/EXEC-MIGRACIO-ADDITIUS-I-DASHBOARD-LAB-2026-10-29-18.md).
Es conserva el mateix MigrationRunner, lock i ledger; els 146 SQL originals
no es reescriuen. Per sobre de 14, API i CLI rebutgen els esquemes protegits
abans de connectar. L’excepció de DROP continua limitada als cinc noms de
triggers i transicions 15/16/18 aprovats a EXEC17.

| Pas | Existia | Canvi de preparació | Límit |
| --- | --- | --- | --- |
| 21 | SQL UC010 amb quatre triggers append-only | Extensió del guard UC010 existent: absència/exactitud, cos, ordre i context, postflight | CREATE inicial; cap DROP addicional. Les traces existents es preserven. |
| 22 | CREATE del journal UC111 | Mateix guard additiu, 18 columnes, índexs, FK i CHECKs complets | Estructura, sense inventar decisions de secretaria. |
| 23 | Dues columnes nullable de hash | Recuperació absent/parcial/exacta, compatible amb replay del 22 | NULL històrics conservats, sense calcular hashes o enviar SMTP. |
| 24 | Dos índexs no únics de lookup | Recuperació de qualsevol dels dos índexs absent | Sense deduplicar files. |
| 25 | SQL dashboard i SifUnregisteredDashboardSchemaGuard | Reutilitzar el catàleg existent i qualificar creació parcial/exacta o perfil antic | Distingir cinc taules/zero CHECKs de creació canònica/vuit CHECKs. |
| 26 | Índex d’auditoria ACTION/REQUEST_ID/ID | Guard additiu que qualifica també els dos triggers audit legítims del 21 | Índex no únic; cap exempció genèrica de triggers. |

## Planificació, execució i represa

El preview del 23/24 pot descriure l’ALTER futur quan encara falta el journal
22, només si el predecessor anterior i el seu SHA estan seleccionats. Abans
d’executar-los, l’ordre contigu, el ledger i el postflight exigeixen el
predecessor físic complet. Un preview no autoritza registrar-lo ni executar-lo
abans d’hora. Al replay del 22 només s’admeten les ampliacions exactes 23/24
del context seleccionat, amb totes les altres columnes/restriccions revisades.

El perfil estable del dashboard forma part del binding immutable:
`LEGACY_ZERO_CHECKS` o `CANONICAL_CREATION_OR_COMPLETE`. L’absència inicial,
els prefixos de CREATE i el final canònic comparteixen el segon valor; passar
d’un perfil a l’altre exigeix nova revisió. S’evita així que un esquema nou
que perdi CHECKs sigui reclassificat silenciosament com a antic abans del
registre. Per a seleccions fins al 24 no es consulta el dashboard ni s’afegeix
aquest camp. El guard ordinari conserva el contracte anterior.

El perfil antic exacte fa no-op al 25: els vuit CHECKs continuen diferits al
88 existent. Crear o registrar el 25 no prova la conciliació del 88. El perfil
nou completa només CREATEs originals, sense reparar divergències o fer DROP.

## Evidència i preservació

[Evidència pública agregada de la continuació](../05-proves-i-evidencies/migracions-4bd-2026-10-29/continuacio-prefix26-additius-dashboard-lab.json).
Els rebuts complets, snapshots de comparació i fingerprints resten fora del
repositori. Cada evidència diferencia el codi executat, les proves pures,
l’assaig natiu complet i les verificacions recuperades després d’interrupció.
No reetiquetar un unittest interromput com a PASS.

El corpus incremental acreditat amplia el tall anterior amb les 89.069 files
originals de sif_audit_event: 294.413 originals en quatre taules, a més dels
63.977 claims tècnics existents. La restauració es fa només al laboratori
conegut, sobre taula inicialment buida i sense FK/triggers, amb els mateixos
camps i identificadors; no s’infereixen operacions o moviments financers.
La comprovació conserva totes les cel·les carregades, singleton, comptadors
del laboratori i els 78 registres previs del ledger inclosos els timestamps.
Els sis registres nous corresponen als passos 21–26; replay sense registres.

Això no restaura les dades de totes les 95 taules ni els triggers originals
del dump. No acredita conversió independent de cada literal a tipus MySQL,
comptadors originals del dump, importació UC011, conciliació financera,
orfes globals, custòdia documental o funcionament al hosting.

## Propietaris i següent tram

UC011 #870 conserva importador, classificador, writer i gates materials.
El perfil revisat 126b continua seleccionat; una observació d’un HEAD posterior
no n’autoritza l’adopció. INTRA/permisos conserva la via d’export/backfill
existent. UC090 exigeix conciliació dels seus propis contractes i acceptació
d’entorn, separades del DDL.

Els onze CREATE següents, 27–37, es desenvolupen dins #1410. El 38 substitueix
un CHECK i no està emparat pel permís de cinc triggers d’EXEC17. No saltar-lo,
registrar-lo manualment o presentar l’assaig de 26 com a migració completa.
[Procediment consolidat](MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md).
