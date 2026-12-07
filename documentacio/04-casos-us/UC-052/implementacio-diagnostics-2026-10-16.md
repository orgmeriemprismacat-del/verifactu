> **SUPERADA PARCIALMENT, 16/10/2026:** C02 ja està implementat directament a #976, commit `b10b22b6b40cc185760ac214c1a9b15a5d0c6bb0`; queda integració, no una nova implementació pendent. [Estat del recorregut i 87 comprovacions locals](estat-desenvolupament-2026-10-16.md). El contingut següent conserva el tall anterior de 56 PASS.

# UC-052 — correcció executable dels diagnòstics (16/10/2026)

## Autorització, baseline i abast
Continuació expressa de Meriem: «continuem fins a accabar d'implementar el cas d'ús».
Main reconsultat `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`; candidata única #919 abans del canvi `1894d36800d3304a6fae7f1a439ed49df4f65113`. Sense nova PR, merge o rebase.
Aplicació del contracte de privacitat/error existent (AGENTS, DEC-GOV-2026-10-11-01 i UC52-IN-002/OUT-001 de la fitxa històrica contrastada). No es modifica cap regla fiscal, permís, backoff o límit de cua.

**IMPLEMENTAT EN BRANCA:** lot propi de consulta operativa i salut de cua, inclosa la fallada d'arrencada de health, inspecció i preflight. **NO INTEGRAT A MAIN.** La UC global conserva dependència de codi compartit C02; no es declara acabada globalment.

## Correcció C01 i procedència
- `sif/scripts/verify-redsys-callback-queue-health.php`: resultat segur inicial amb environment=null; autoload i config passen dins de try; l'entorn s'assigna només després de carregar config. Qualsevol Throwable d'aquests trams retorna JSON ok=false/read_only=true amb `REDSYS_CALLBACK_QUEUE_HEALTH_CHECK_FAILED`, exit 1, sense missatge d'excepció.
- `sif/scripts/inspect-redsys-callback-queue.php`: el require d'autoload també queda dins de try; manté el codi d'error `REDSYS_CALLBACK_QUEUE_INSPECTION_FAILED`.
- `sif/scripts/preflight-redsys-callback-queue.php`: bootstrap/config dins de try; en error retorna JSON sanititzat amb `REDSYS_CALLBACK_QUEUE_PREFLIGHT_FAILED`, exit 1 i checks buits (no és un GO). Les comprovacions i captures de connectivitat posteriors es preserven.
- Es preserven exactament les consultes SQL de lectura, camps, filtres, doble binding, límit 50 (+1), rangs d'arguments i significat d'ok. La validació completa dels arguments precedeix autoload/config/BD.
- Adaptació selectiva de la mateixa #919, no promoció de callbacks legacy. Original i codi-drive intactes.

| Fitxer | Blob final |
|---|---|
| health CLI | `54eed805c12b96a0ea3f6350096c9a80ded28aee` |
| inspect CLI | `4a0dd8222bb16cdf9aa452fa88d037b3a086a8aa` |
| preflight CLI | `c124cde1ed371d53c4e4e8843ba2b215a46a119a` |
| runner d'errors ampliat | `2a5986a36aae38807bba293e8a0cdb67a1689e57` |
| workflow UC-052 | `76b17dbcec9baea45f3c060744b112d08326b243` |

## Regressions i recuperació
`run-uc052-health-config-error-no-db.php` cobreix health/inspecció amb tres punts d'injecció cadascun i preflight amb dos (bootstrap/config): bootstrap, config, fàbrica de connexió. Les dependències són fitxers sintètics en directori privat; un probe acredita que s'ha arribat efectivament a l'excepció (no un ClassNotFound/ParseError accidental). No carrega config real ni PDO/credencials, no imprimeix el marcador i neteja les fixtures.
- **Control negatiu sobre els dos blobs anteriors:** 3 PASS / 3 FAIL, exit 1; sis injeccions arribades. Fallen bootstrap/config health i bootstrap inspect.
- **Control negatiu addicional C03:** health/inspect corregits però preflight antic `362b03ced462b9119a9e10aef59fbdbe2e2c8c82`: 6 PASS / 2 FAIL, exit 1; vuit injeccions arribades. El test final retorna 8 PASS, 0 FAIL.
- **Codi final:** 8 PASS / 0 FAIL, exit 0; en cada cas fill exit 1, JSON vàlid, error constant i cap marcador exposat.
- Health parser: 20 PASS / 0 FAIL.
- Inspecció per ordre: 20 PASS / 0 FAIL.
- Recuperació/claims amb classes main i PDO simulat: 8 PASS / 0 FAIL.
- **Total funcional executat PHP 8.3.6: 56 PASS / 0 FAIL.** Sis lint PHP PASS; estructura YAML PASS. Les proves de locking amb PDO simulat no acrediten concurrència de MySQL.

Nou workflow `.github/workflows/uc052-queue-diagnostics-no-db.yml`: PHP 8.2/8.4, checkout del head exacte, lint i els 48 casos de diagnòstic; cap servei MySQL ni credencials. **Preparat, no executat remotament en aquest lliurament.**

**SUPERADA PER aquesta correcció**, només en C01 i resultat vigent: l'afirmació de FAIL pendent al [dossier anterior](reauditoria-main-2026-10-16.md) i la seva evidència de 48 PASS/1 FAIL. Es conserva la reproducció històrica; C02 continua obert, i no s'atribueixen els 56 PASS al commit anterior.

## Què cobreix el recorregut i què resta
La base funcional de la fitxa UC-052 és claim únic, lock caducat, retry, cinc intents, incidència i consulta operativa. Cua/worker/locks/journal són codi main revalidat al dossier anterior; consulta acotada i health són la candidata #919. No s'elimina cap fila ni es torna a cobrar per diagnosticar.
La fitxa no aporta un contracte aprovat de mutació manual d'INCIDENT. El futur replay manual continua pendent de decisió (rol, evidència, lock/CAS, efectes SIF i journal); aquesta continuació no l'inventa ni el presenta com ja implementat. Gestió d'incidències, projeccions, AEAT, PDF i SMTP mantenen els seus recorreguts.

**Pendent de codi d'un altre front:** C02 en `sif/scripts/process-redsys-callback-queue.php` (sortida getMessage crua i config fora de try), compartit amb #882, head revisat `2eadce6db2aa0f5c8c7e531a8e16fb552a156231`. Es manté la dependència descrita i la prova proposada; no es substitueix aquell script ni es copia el fallback PROCESSED antic de #882. La frontera d'error de preflight queda resolta en aquesta candidata (C03), després de comprovar que #882 no modifica aquest path i de buscar PR obertes pel nom exacte sense trobar-ne cap. No declarar acabada la UC global mentre C02 del worker compartit continuï pendent.

**Pendent d'integració:** #919 no fusionada; aquest encàrrec continua prohibint merge sense autorització expressa.
**NO EXECUTAT / AJORNAT:** MySQL descartable, dues connexions reals, crash postcommit real, HTTP/Redsys sandbox, hosting, SMTP, PDF, AEAT i CI remota.
**Configuració posterior:** verificar entorn, claus/merchant/terminal, permisos i credencials SIF/WEB diferenciades, taules ja existents i supervisió/cron, sense repetir migracions per inferència.
**DESPLEGAT: NO.** Cap FTP, DDL, dada real ni flag modificat.

**SUPERADA PARCIALMENT PER C03:** l'afirmació de preflight pendent de la primera versió d'aquest document (commit e1d74c26) i dels dossiers anteriors. El tall de 54 PASS queda conservat a l'evidència històrica d'aquell commit; el resultat vigent és 56 PASS / 0 FAIL. Cap canvi al worker compartit.
