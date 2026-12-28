# DEC-SIF-CRON-AUDITORIA-TRANSITORI-2026-12-28-01

Data: 28/12/2026. Responsable: Meriem. Aprovació en conversa: «resol les incidencies» després de l'auditoria dels crons en mode transitori. Abast: correccions tècniques de PAY/SIF, manifest, observabilitat i guia operativa; no nova aprovació de negoci, fiscalitat o activació de tasques.

## Motiu i resolució

1. Referències runtime DEV/TEST/PRE/PROD: AEAT, QR i correu d'incidències fiscals desactivats; gate TEST PRE a 0. El sender d'incidències exigeix gate AEAT explícit i el seu propi, abans d'obrir BD/SMTP. No afecta avisos interns de workers ni dry-run. No autoritza cap nou enviament fiscal.
2. PDF, quan AEAT=0 i QR=0 explícits en DEV/PRE/PROD: seleccionar només PDF amb exactament un ALTA i marcador immutable JSON booleà false. La mateixa frontera limita claim, leases, recuperació d'artefacte i incidents terminals. Revalidació del snapshot hash-verificat abans de custòdia. Comptar backlog no elegible com REVIEW, després de processar lot elegible. No transformar ni eliminar cap job, snapshot, PDF o hash històric. Alternativa descartada: aturar tota la cua per un job antic o consumir-lo amb un QR diferent.
3. Catàleg exacte: 27 entrades, 24 al manifest PAY (s'hi afegeixen els tres wrappers de conciliació FAC044 existents), tres emissors/preparadors d'autoritat exclosos. Els reconciliadors conserven gates/fence/ACL, límits i cursor previs; únicament s'afegeix receipt privat i lock de diagnòstic. Els wrappers de l'autoritat reconeixen DISABLED en el seu receipt; no s'incorporen claus, autoritat ni scripts de signatura a PAY.
4. Supervisor: els informes FAC044 host-locals es llegeixen via noms permesos i sota private; absència només és incidència si el cron està declarat a EXPECTED. RUN esperat no equival a DISABLED/INSPECT_ONLY/DRY_RUN; els preflight/QA legítims no requereixen RUN. Detecció de RUNNING estancat. No lectura entre hosts; els entorns independents conserven els seus avisos Comvive.
5. Guia operativa vigent: 13 candidats recurrents de negoci/supervisió segons gates verificats, tres AEAT pausats, dos QA puntuals i nou FAC044 no recurrents per defecte (sis PAY, tres autoritat independent). La via ordinària V5 és directa; no recuperar cadena anterior com a precondició d'operativa. No canviar IDPAG, procedència, titularitat ni moneder/saldos.

## Traçabilitat i evidència

Base revisada: `edf9516ab893f1a6c4b6843f462bc38508718ef3` (comparació amb `b90e1ac019ca88453a38e9a29fca7094d10e6a56`: cap fitxer de codi afectat modificat al main; registre reconciliat).
Referència operativa: `sif/scripts/cron/README.md`; manifest `sif/config/pay-domain-deployment.json`.
Inventari INTRA consultat: FAC044, factures i correus. No es modifica cap acció de negoci, UI, ACL ni funcionalitat INTRA; canvis limitats a selecció tècnica de cua PAY i observabilitat. L'inventari funcional no canvia d'estat.
DOCUMENTAT/IMPLEMENTAT en candidata. PROVAT: regressió sintètica SQLite (adaptadors de funcions MySQL JSON; 11 tipus de cas, 5 estats), inventari i manifests 24/3, quatre plantilles a 0 sense duplicats. Proves PHP sense BD afegides/actualitzades; execució PHP nativa no disponible en aquesta sessió. MySQL real, locks, SMTP, FTP, Redsys, Comvive i hosting no verificats. DESPLEGAT: NO. No executar migracions, cues reals ni activar flags o tasques. No s'infereix GO fins a proves/autorització de l'entorn.
