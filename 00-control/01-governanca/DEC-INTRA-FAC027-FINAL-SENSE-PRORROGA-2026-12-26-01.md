# DEC-INTRA-FAC027-FINAL-SENSE-PRORROGA-2026-12-26-01

**ACORDADA expressament per Meriem, 26/12/2026.** La responsable indica que es prescindeixi de les pròrrogues per a aquest apartat, que es reutilitzi el circuit de baixes preparat i que s'adapti el disseny als nous apartats i als acords del 25/12.

## Evidència i abast

- Les consultes originals `cnsCursosClaimBaixes` i `cnsAlumnClaimPag`, contrastades amb `original/intranet/Intranet.php` i `codi-drive/intranet-actual/`, seleccionen inscripcions actives amb pendent positiu quan han passat més de set dies de la fi del curs. No consulten un registre de pròrrogues.
- FAC-027: no pressuposa un registre UC096, ni condiciona FINAL a `LEGACY_NONE`. Conserva data, estat, saldo, resultat acadèmic, atribució econòmica i pagador, ACL, CSRF, bloquejos, registre, idempotència, confirmació i post-ACK. No canvia la política genèrica ni les altres etapes UC012, ni activa flags.
- **SUPERADES PER aquesta decisió** exclusivament les precondicions UC096/LEGACY_NONE de l'executor, preparació UC006 i lliurador FINAL candidat descrites en els increments anteriors del dossier FAC-027. Es preserva l'històric. No s'elimina UC096 de la resta del projecte ni s'aprova cap nova regla de pròrrogues.
- Reutilitzar l'amo UC006, incloent el servei de baixa acadèmica compartit; mantenir la ruta Consulta alumne i els permisos vigents. No executar el propietari individual ordinari amb un ticket FINAL d'origen diferent. Per a X compartit, la consulta del deute i el salt al propietari UC006 són implementats; el vincle automàtic del seu ACK amb el journal de FINAL i el deute post-X continua sense acreditar-se. No es duplica ni es modifica la regla comercial de baixa.
- Estètica: [DEC-INTRA-SHELL-COMU-2026-12-25-01](DEC-INTRA-SHELL-COMU-2026-12-25-01.md), PR #2297 Control de morosos, #2290 shell. Capçalera i menú ACL compartits (plegat inicial), fons del shell, contingut i CSS encapsulats, filtres i taula compactes, imports alineats, pendent destacat i estats llegibles, sense capçalera ni avís transitori duplicats. Es mantenen els avisos operatius de revisió i QA.

## Alternatives descartades

Exigir UC096 complet per tancar FAC-027 introdueix una condició no contemplada a les consultes originals. Crear una altra baixa, un motor de correus o un nou circuit fiscal produiria doble autoritat. Reutilitzar indegudament una baixa ordinària d'una altra procedència podria alterar el deute post-X o els efectes acadèmics.

## Seguiment

PR #2224; [dossier UC012](../../documentacio/04-casos-us/UC-012/10-fac027-reclamacio-final-transitori-2026-12-21.md). **IMPLEMENTAT:** ajust FINAL, shell i estil, preservació UC006. **PROVAT:** contractes estàtics FAC027/FAC028/recordatoris/termes i 95 proves JS offline. **NO VERIFICAT:** PHP executat, BD, locks, HTTP, visual al hosting ni E2E; X compartit només handoff, no tancament automàtic de journal. Cap correu real, flags, migracions, merge o desplegament.

## Continuació tècnica 27/12/2026 (mateix acord, no regla fiscal nova)

La responsable demana completar i integrar #2224 a main. Es connecta el propietari individual especialista UC006 (#2363, #2367, DEC-INTRA-INDIVIDUAL-SPECIALIST-CANCELLATION-2026-12-26) a FINAL per al cas PACK sense entitat i sense cobrament, lot ni document fiscal: evidència original i preflight, doble ACL, ticket i aprovació nativa, lease d'edició/família, locks PAY/curset i FLOW; REQUESTED UC012 atòmic amb aprovació, confirmació separada UC006, mateixa projecció acadèmica FINAL (X, preservació PERENNE i retirada de l'edició), comprovació de la traça nativa, ACK i outbox UC012 atòmics, cap avís ordinari duplicat. Recuperació d'aprovació a Consulta alumne; no es torna a crear un FINAL. No es revoca l'autorització de tota la família PACK, ni es reprèn una invitació anul·lada. La memòria UC012 conserva el destinatari acadèmic original.

Les baixes X grup/entitat (incloent PACK amb entitat) **no** es poden confondre amb la baixa ordinària: el codi original no retira campus i conserva reclamació del deute al responsable. El circuit ordinari retira accés i deriva a resolució econòmica; l'abast PAY compartit actual exclou X. D'acord amb DEC-PAY-DEUTE-ENLLAC-2026-10-12-01 i DEC-UC006-BAIXA-DEUTE-CURS-2026-10-12-01, la quantia exigible post-X i la seva autorització s'han d'acreditar en l'amo PAY existent; no es promet un enllaç que exclogui la matrícula ni es fabrica un ACK. Igualment, PACK amb documents o diners no pot prometre la reserva original a partir d'una decisió pendent. Es manté consulta i derivació per conciliació, sense mutació automàtica. No és una dependència UC096. No s'inventen condicions econòmiques o fiscals.

Contractes JS i estàtics PASS (96 proves JS, 18 grups FAC027); prova PHP pura ampliada, sense intèrpret PHP en l'executor, QA física, locks MySQL/HTTP/Moodle i SMTP NV. Cal provisionar la fàbrica UC006 existent i autoritzar als comptes dedicats els accessos mínims dels journals UC012, UC006 i outbox; no s'han provisionat grants, activat flags ni executat SQL/DDL. Es manté NO-GO operatiu i 503 de consolidació.
