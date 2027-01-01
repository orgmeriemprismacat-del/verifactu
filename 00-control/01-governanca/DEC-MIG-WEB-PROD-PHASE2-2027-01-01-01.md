# DEC-MIG-WEB-PROD-PHASE2-2027-01-01-01

**Aprovació i abast:** 01/01/2027, Meriem, «prepara el segon pla de migració de
WEB PROD amb els camps nous i les projeccions històriques pendents. integra-ho
amb el main, sense activar cap flag ni modificar el migrador SIF que estic
executant». Aprovada la preparació, no l'aplicació ni nous criteris fiscals.

**Motiu:** primer pla WEB informa 118.986 matrícules, IDs i claims; IDPAG màxim i
seqüència 184749. Les quatre columnes noves es van deixar diferides expressament.
Mentre el pla documental SIF continua, separar una observació sense escriptures.
Reutilitzar la fotografia inicial WEB renovada i les regles aprovades de
DEC-MIG-PROD-INSC-FIRST-2026-12-31-01 i DEC-MIG-DEV-LOTS-DEFINITIUS-2026-12-31-14.
No substituir cap decisió; no ampliar el permís del motor actual.

**Alternatives descartades:** copiar en bloc WEB DEV; fer un UPDATE general,
inferir domicili/USOC a partir d'un document; recrear notificacions, quotes o
UUID de DEV; reobrir el pla actiu. Aquestes vies poden consolidar proves
incorrectes o generar col·lisions amb el SIF en execució.

**Implementació:** lector private CLI PAY DEV, transaccions de només lectura,
config i estat aïllats de tot lot versionat. Candidats per pàgina de 500,
contrast de valor original i propietat; projeccions inventariades, amb cinc
famílies revisades per clau natural i titularitat. Candidats segellats NO_GO,
sense permís. Cap prova documental comercial/fiscal nova s'assumeix.
No s'aplica ni es genera cap registre. Els camps no acreditables i les
projeccions amb prova pendent requereixen revisió. No canvis de funcionalitat
INTRANET.

**Traçabilitat:** [runbook i ubicacions FTP](../../sif/private/migration/tools/WEB-PROD-SECOND-PLAN.md).
Proves locals PHP 8.3 WASM: contracte de camps, ownership, discrepàncies,
projeccions i regressions del motor existent. Verificació real de MySQL,
execució al hosting, segell d'aplicació i executor independent encara pendents.

**Seguiment 01/01/2027:** Meriem comunica que no es crea el directori del run
malgrat revisar permisos. Corregir només el lector independent: l'empremta
`candidate_pin_sha256` de la primera inspecció (schema, server UUID, compte)
no és el fingerprint del lector del cens (hostname, port, db, compte).
Verificar cadascuna amb el seu contracte, sense substituir ni eliminar cap
pin. Arrencar també des d'un wrapper CLI privat i generar `boot-report.json`
després de confirmar PAY DEV, abans de la configuració i dependències;
diagnosticar errors de run sense credencials o dades personals. No tocar el
migrador, l'estat SIF, els plans previs, flags o dades. Validació real del
cron al hosting pendent. Prova local PHP 8.3 WASM: execució directa amb
dependència absent, configuració absent, wrapper amb GESTIO absent i rebuig
PROD sense report; comprovació separada de les dues empremtes i suites
de regressió sense canviar cap fitxer del motor.

**Seguiment, pla segellat (01/01/2027):** rebut el pla complet amb SHA-256
`908d6e44a3447f95c948c883db86f5edb31de733ba93bd0430318913ae64aea1`, 118.986
matrícules amb propietat i 118.137 candidates DNI/NIE i ES. 849 excepcions i
22 projeccions amb prova pendent queden fora. Preparar motor independent de
preview i futura aplicació document-only per lots, sense autoritzar escriptura.
[Operativa](../../sif/private/migration/tools/WEB-PROD-PHASE2-EXECUTION.md).
Permís futur privat, vinculació a preview i còpia, tall real i SIF quiescent;
cap flag ni dada modificats, cap fitxer computat per lotVersion() canviat.

**Incidència de preview PROD:** report 01/01/2027, 237 lots verificats de 238,
118.500 matrícules i 117.810 candidates, zero escriptures, error
WEB2_ORIGINAL_OR_OWNER_DRIFT a l'últim lot. Afegir només lector de diagnòstic
segellat a l'estat i binding originals, sense alterar el cursor ni l'executor.
Separar divergències de font, destí, propietat i classificacions ja excloses;
no obviar cap discrepància ni autoritzar cap canvi. Diagnòstic real pendent.

**Diagnòstic rebut i represa (01/01/2027):** 325 de 327 candidates de l'últim
lot concorden; 159 exclusions concorden. ID 125548 i 125549 tenen canvis
a WEB PROD amb font i claim originals intactes. Preparar quarantena exacta
d'aquests dos IDs, 118.135 candidates per a un preview propi, sense mutacions
ni permisos; conservar segellats el pla i els 237 lots. Qualsevol altre drift
bloqueja. Aplicació futura requereix revalidació i autorització independent.

### Aplicació online dels camps documentals — 01/01/2027

L'operadora autoritza preparar una via independent, sense aturar WEB/SIF,
preservant el preview de recuperació complet (118.986 files, 118.135
candidates després de les dues quarantenes originals). El nou executor
`tools/web-prod-phase2-online-cron.php` no pren el lock nominal SIF, només
l'observa; usa transaccions de màxim 50 IDs segellats amb espera de fila
acotada, owner i DNI exactes, comprova l'origen segellat i conserva tots els
camps aliens a la documentació. Noves files no afectades; divergències
documentals o d'origen queden en revisió, no se sobreescriuen. Cap canvi al
motor SIF, al pla ni a l'executor/previsualització anteriors. L'aplicació
requereix una còpia real declarada, permís privat lligat al preview i al codi,
i configuració local explícita; no parar serveis ni afirmar que no hi ha
contenció puntual. Procediment i conciliació de rebuts a
`sif/private/migration/tools/WEB-PROD-PHASE2-EXECUTION.md`.

### Simplificació operativa — 01/01/2027

A petició de l'operadora, l'execució deliberada del cron privat dedicat
`tools/web-prod-phase2-online-apply-cron.php` constitueix l'autorització
d'aplicar el pla documental ja previsualitzat. Reutilitza el motor online
inalterat (empremta exacta), mateix binding, cursors i rebuts. No calen
permisos/configuracions/rebuts redactats manualment. Es recomana conservar
la còpia prèvia real de WEB; la via simplificada no verifica aquesta còpia
i ho identifica expressament a l'informe. Tests de paritat del circuit
d'aplicació amb el motor original; cap execució real de producció.


### Addenda tècnica: CHECK del panell mestre (01/01/2027)

Report PROD rebut `ERROR / check / PROOF / PREPARATION_HASH / state=null`. El diagnòstic no identifica el fitxer divergent. S'adapta el propietari de lectura `web-check` a la mateixa validació aprovada de les quatre proves que usa la via simplificada, sense canviar executors d'aplicació, bytes originals, binding, estats, dades o flags. El nou punt d'entrada només pot comprovar; si les proves necessiten normalització, no genera una proposta de permís per a l'antic APPLY estricte. No és GO ni autorització. Manté la còpia real i l'autorització separades. El panell mostra etapa, codi i classificacions fixes. [Procediment FTP després del cens i proves](../../sif/private/migration/tools/WEB-PROD-PHASE2-EXECUTION.md). Proves PHP WASM: entrada CHECK, paritat direct, regressions panell/cua/accés/prioritat/reconstrucció/progrés; cap DML, cron real o hosting. No canvi de criteri fiscal.
