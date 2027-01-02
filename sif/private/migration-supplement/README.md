# Suplement privat del traspàs històric DEV → PROD

Decisió 2027-01-02: conservar el snapshot original de les 4.431 matrícules
històriques (2007–2013) amb DATA_INSC zero, sense fabricar una data ni elevar
identity_verified=false a identitat acreditada; i preparar les 19 parelles
cobrament REDSYS / rectificativa identificades amb evidència DEV. Els quatre
altres cobraments sense procedència suficient no es reconstrueixen aquí.
La cohort és disjunta del manifest original: cada arrel ha de correspondre a
un hold original i a la seva clau i hash exactes. No és exclusió residual
global ni autorització de reconstrucció o d'activació fiscal.

## DEV

Només cal afegir els fitxers d'aquest directori; no editar ni substituir
l'exportador de grafs ni el seu checkpoint. Copiar dev.local.example.php a
dev.local.php (0600), fixar el run original i el SHA-256 exacte de l'evidència.
Pujar el fitxer privat prisma-retinguts-evidencia-20270102.json a
htdocs/private/migration-supplement-input/ (directori 0700, fitxer 0600).
No enviar mai l'evidència ni els grafs a public o al repositori.

Si l'exportador encara està a la cua mestra, executar NOMÉS aquest lector
independent per cron (cada 2 minuts; pressupost 8 s); el lector té lock i
checkpoint propis, no agafa el lock ni reescriu l'estat de l'exportador.
Alternativament, quan la cua mestra estigui lliure:
PREPARAR dev-graph-supplement-export dev-supplement-20270102-01.
Mai els dos crons del mateix propietari alhora. No reexecutar un run FINISHED.

Llegeix les arrels per PK/UUID, comprova snapshots, vinculacions i conversió
exacta de cèntims; dos recorreguts de la cohort (no cens global), i segell
independent amb paquets gzip. Les divergències queden com a holds. Després
de FINISHED, transferir NOMÉS el manifest amb nom manifest_sha256 i els
paquets .gz referenciats (i components directes, si existeixen), de
private/migration-supplement-dev-data/{run}/ a
PROD private/migration-supplement-import/{run}/ (0700/0600).

## PROD (després de l'APPLY/VERIFY principal)

Copiar prod.local.example.php a prod.local.php (0600). Fixar source_run,
manifest_sha256, run i mode PREVIEW. Encarregar al mateix panell:
PREPARAR dev-graph-supplement-preview prod-supplement-20270102-01.

PREVIEW valida la matrícula de GESTIO i WEB per ID, IDPAG, any i l'estat
original, imports i snapshot. Només s'accepten grafs additius sense nodes
fiscals, de pagament, intents ni fons. Es conserva el registre d'importació
original i la traducció canònica de les relacions. El report segellat separa
ready, coberts, holds i plans de parelles (carpeta privada). Els documents
existents no es reescriuen.

Per parella, els plans privats indiquen els originals exactes absents o
divergents, claims, relació rectificativa, ocupació dels rebuts i titularitat.
Els originals pendents han d'anar pel pla documental canònic disjunt; no
reemetre factures. Si la dependència documental, el membre i el rebut són
exactes i sense conflicte, es prepara una prova candidata pel propietari
econòmic canònic. Si falta membre, assignació o root de fons, no es fabrica
cap moviment. El retorn proposat es basa en la rectificativa original,
sense certificar una devolució bancària. Cal contrastar la parella després
de la resolució documental i aplicar el propietari econòmic amb una
autorització pròpia; aquest APPLY no escriu pagaments ni rectificatives.
Els artefactes de proves són privats, no són permits ni còpies al vault.

APPLY de matrícules: només després de PREVIEW FINISHED, el seu
report_sha256 exacte com preview_sha256, còpia real i prodFreeze amb les
pins vigents, i permit al vault (SHA al prod.local.php). El permit exigeix
exactament environment, run, manifest_sha256, preview_sha256,
backup_sha256, approval=APPLY_HELD_ENROLLMENT_SUPPLEMENT i expires unix
(entregat i autoritzat separadament, màxim 24 h). Encarregar
APLICAR dev-graph-supplement-apply {run} amb confirmació del propietari.
Transacció per component, checkpoint per commit, comprovació d'identitat i
de l'absència d'efectes fiscals. Mode VERIFY, mateix run i preview_sha256:
PREPARAR dev-graph-supplement-verify {run}. No activa flags, no habilita
l'exclusió residual global, i no tanca els altres holds.

No iniciar cap APPLY suplementari en paral·lel amb un altre escriptor
de migració. No modificar els manifests, el fitxer d'evidència o el codi
propietari durant un run.
