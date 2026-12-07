# UC-116 · Diagnòstic de consistència del cicle documental (sense mutacions)

**Data:** 16/10/2026. **Main auditat:** d86dbe48e24dc3156296b071f99cc0354ad4f418. **Base del canvi:** PR #972 @ 841bcd9bf7923a3eed8013f639de32a73ccf649d, apilada sobre #958 @ dd43d489da3cba41fb1275fd50c0b29a8fc5b7c7. **Estat:** implementat en branca, no integrat ni desplegat; UC-116 PARCIAL / NO-GO.

## Regles vigents i fonts

Revisats AGENTS.md, registre i protocol de governança, README de WEB/SIF/INTRANET, fitxa històrica de UC-116 (blob e4eb68a90be247b28f7b685fa12cc44a227b6c1d), dossiers i fitxers de les PR #941, #950, #958, #972 i #996. La fitxa històrica conserva DEC116-01…05: revisió MANUAL per Secretaria; lectura/decisió/supressió amb permisos diferenciats per rol i expedient; retenció de TRES MESOS des de la resolució; cobrament BLOQUEJAT en pendent; si es denega, CONSERVAR matrícula i oferir tarifa Alumne PrisMa quan sigui elegible o ordinària en cas contrari, sense cobrar automàticament. Aquesta documentació no inventa permisos, proves mínimes per categoria ni interpretació del final de mes. Les DEC116 històriques encara no consten reconciliades al registre canònic; no s'ha editat el registre compartit amb altres PR. Les fitxes i UML antics continuen a documentacio-pendent-validacio com a històric, no es promouen sense revalidació.

## Procedència i classificació

| Fitxer / component | Estat respecte de main inicial i codi-drive/original |
| --- | --- |
| web/ajax/enviarImatgeCarnetInscripcio.php | Main blob b1c2be26, idèntic a codi-drive; original 48c6962d. Upload antic sota webroot encara a main; substitució de contenció en branca #950. No restaurar-lo. |
| web/ajax/enviarInscripcio.php | Main blob 1ed5040a, codi-drive 8bbb14c7, original 2c730d91. Adaptacions modernes UC-107 ja integrades; gate d'alta/identitat documental pendent de propietaris WEB, sense duplicació. |
| intranet/ajax/alumnes/sendMsgValidatCurosDescomptes.php | Main blob 453bae55 amb 503 inicial; codi-drive a8ff0df3 i original 69258e60. Mutació legacy substituïda/bloquejada; via canònica de Secretaria pendent, solapament amb UC-019/111. |
| intranet/js/alumnes-validar-descomptes.js | Main blob 42e4823e, codi-drive dce06c04. Adaptat per altres fronts; no editar en competència amb #906/#915. |
| discount_validation i discount_evidence | DDL ja definit en main (000004/000005), lifecycle 000031; existència de taules al codi NO certifica migració física ni custòdia. |
| Custòdia, API, revisió, retenció | Implementacions en PR #958 i #972, no integrades. Work REVIEW/PENDING_PROJECTION no aplica el preu WEB. |
| Bloqueig cobrament documental 5–8 | Adaptació en PR #996 (WEB i SIF), no a main. No substituir els guards vigents. |
| Fitxers d'aquest increment | Nous a sif/src/Service/DiscountEvidenceIntegrityInspector.php, sif/scripts/inspect-discount-evidence.php, sif/tests/run-uc116-integrity-inspection-pure.php. Implementació canònica independent, no còpia legacy. |

Ser diferent de codi-drive/original no prova un defecte. Original/ i codi-drive/ romanen immutables.

## Recorrregut auditat i límits funcionals

WEB: selecció de TIPUS_DESC 5/6/7/8 → matrícula → falta produir i vincular server-side un UUID_VALIDATION/UUID_OPERATION amb la persona real → càrrega privada i hash a #958/#972 → Secretaria consulta i decideix amb autorització separada. La resolució de #972 crea una feina durable PENDING_PROJECTION; el consumidor que actualitzi estat i oferta comercial WEB, notifiqui genèricament i conciliï reintents encara no existeix. La via de denegació ha de revalidar AP per edició abans d'oferir tarifes 1/0 i conservar la matrícula. #996 bloqueja el cobrament pendent només en branca. No deduir que VALID_DESC=1 implica custòdia, aprovació amb procedència o GO econòmic. Les decisions fiscals i Redsys segueixen altres UC; no es fan escriptures fiscals.

Error/recuperació: document PREPARED/FAILED/LEGACY_UNVERIFIED requereix verificar bytes i replay idempotent del servei propietari; múltiples versions necessiten conciliació humana; hash/MIME/ref privats incoherents bloquegen lectura; peticions de decisió repetides han de mantenir payload/actor/hash; treball PENDING_PROJECTION reclama consumidor, no autoritza cobrament; retenció amb hold, final de mes ambigu o absència de data impedeix purga; journal ERASURE/PREPARED requereix recuperació de #972, mai esborrat inferit. Els 503 legacy romanen bloquejats, no reactivats.

## Increment executable d'aquest canvi

**DiscountEvidenceIntegrityInspector**: servei pur de detecció de contradiccions d'operació/subjecte/prova, READY i bytes SHA-256/MIME/ref, versions múltiples, decisions, work REVIEW/ERASURE, holds i retenció. Distingeix blockers de follow_up; cap ID, nom, ruta, digest ni dada personal surt del resultat. El callback de comprovació física només pot ser intern i autoritzat.

**inspect-discount-evidence.php**: CLI, només local/development/test/preproduction amb SIF_ENV explícit; no prod per defecte. SELECT dins transacció READ ONLY, màxim 500 expedients, sortida JSON amb recomptes agregats i indicador de cobertura parcial. Opcional --verify-bytes usa DiscountEvidencePrivateStorage de #958 per verificar l'objecte privat, sense retorn de bytes. No crea validacions, no repara, no decideix, no actualitza cap fila, no envia notificacions ni executa unlink.

Ús després de configuració autoritzada, **no executat contra cap BD**:

    SIF_ENV=development php sif/scripts/inspect-discount-evidence.php --limit=200
    SIF_ENV=development php sif/scripts/inspect-discount-evidence.php --limit=200 --verify-bytes

El diagnòstic no inventaria fitxers orfes del directori físic, backups, HTTP/aliases, ni els preus WEB. Sense esquema #972 o permisos mínims de SELECT retorna error genèric i sortida 2; no substitueix prova E2E ni certifica cobertura global si hi ha més casos.

## Proves i evidències

Entorn local PHP 8.4.24:
- **PASS:** php -l als dos PHP de producció i al runner.
- **PASS 32 / FAIL 0:** php sif/tests/run-uc116-integrity-inspection-pure.php, fixtures sintètiques incloent versions, referència opaca, MIME, hash, hold, decisions, treballs i recuperació.
- **PASS:** arguments CLI desconeguts o --limit=501 rebutjats amb exit 64; manca de SIF_ENV amb exit 2 i missatge sanititzat. El preflight CLI va usar autoload temporal per provar només la barrera; eliminat posteriorment.
- **NO EXECUTAT:** PDO/MySQL real (driver no disponible al runtime local), SQL/locks/concurrència, lectura física en hosting, HTTP/HMAC/CSRF, flux navegador, SMTP, pagament, callbacks, purga real, CI de PR i proves DEV/PRE. Les proves d'entorn expressament ajornades queden intactes.

## Per completar la UC

Coordinar la integració de #950/#958/#972/#996 i dels fronts de WEB/Secretaria sense PR competidores; crear vincle autenticat matrícula→validació; connectar productor d'upload/lector/decisió amb rols i grants aprovats; consumir PENDING_PROJECTION de forma durable i oferir AP/ordinari amb preu revalidat i notificacions genèriques; conciliar errors/versions i termini de conservació amb política aprovada. Confirmar configuració, taules físiques, permisos, private root fora webroot, còpies públiques antigues i backups; executar posteriorment E2E i acceptació, amb autorització. **No s'han fet merge, desplegament, FTP, migracions, activacions ni esborrats.**
