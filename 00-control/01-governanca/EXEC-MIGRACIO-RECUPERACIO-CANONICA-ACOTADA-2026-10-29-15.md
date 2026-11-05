# EXEC-MIGRACIO-RECUPERACIO-CANONICA-ACOTADA-2026-10-29-15

**Encàrrec ACORDAT:** «continua fins acabar la migracio», després de
`14e3ec528dd3d6a4debad86b6c6141d655b5508a` de #1410. Registra el desenvolupament
necessari per completar la preparació; no autoritza SQL a DEV/producció,
efectes fiscals, resolució de divergències, desplegament o merge.

## Buit que es tanca i precedent existent

El pla SIF només era de lectura i `migrate()` executa tots els pendents i
després seeds. No hi havia aplicació delimitada al prefix estructural revisat.
Afegir aquesta modalitat al **mateix MigrationRunner**, compartint inventari
complet, validació de hashes/ledger, lock, ordre i registre després del
postflight. No filtrar l'inventari real per ocultar predecessors o errors de
ledger; no crear executor, ledger o classificador SQL alternatius.

Reutilitzar el precedent acotat `UsocFundScopeMigrationGuard::executionSql`
que preserva el SHA del fitxer immutable, executa la seva equivalència DDL
qualificada i retorna DO 0 quan el contracte complet ja existeix. Aquest
precedent no aprova una adopció genèrica: cada recuperació nova exigeix font
exacta, estat inicial admès i postcondicions completes provades.

**SUPERADES PARCIALMENT** les exclusions de desenvolupament de recuperació i
prefix de les continuacions12/14: ara s'implementa el prefix tècnic acotat
següent. Es conserven el seu diagnòstic històric, els bloquejos per estats
divergents i totes les prohibicions d'execució real. No s'afirma que els
fitxers originals hagin deixat de contenir DROP/DML, ni que tots els88 siguin
executables. L'abast efectiu i els pendents s'han de mostrar explícitament.

## Recuperació dels tres primers fitxers

El snapshot aportat té zero versions i activacions, zero execucions USOC i
un singleton inicial ID=1, pointer NULL i lock0. Això no acredita l'estat actual
del hosting. L'adaptació només accepta governança buida i singleton inicial,
revalidats abans/després; no adopta pointer o versió ACTIVE.

1. `2026_10_02_000033_allow_usoc_course_change_execution.sql`: CHECK final
   absent → ADD exacte; CHECK final exacte i ENFORCED → DO 0. CHECK antic,
   diferent, col·lisió o dades incompatibles → revisió, sense eliminar res.
2. `2026_10_04_000001_harden_uc010_version_governance.sql`: comprovar la
   definició completa de la columna generada/índex preexistents; afegir només
   columnes, índexs, CHECKs i triggers absents segons la font canònica.
   Objecte existent només s'accepta si és exacte; trigger divergent no es
   substitueix. Visibilitat qualificada i noms d'esquema revisats.
3. `2026_10_04_000002_harden_uc010_singleton_state.sql`: provar que l'UPDATE
   canònic tindria zero files afectades en aquell estat buit inicial; no
   executar-lo. Afegir CHECK/trigger absents o verificar-los exactes. Cap
   canvi a pointer, lock, versió, activació o journal.

La modalitat ordinària manté el seu contracte anterior. La modalitat delimitada
requereix pla concret revisat, hashes, identitat de servidor/esquema, quiescència,
límit i confirmació d'execució explícits; no executa seeds i no passa del límit.
Revalida fonts, estat i postcondicions; només el runner registra el fitxer complet.
Una interrupció de DDL deixa el ledger pendent fins que es pot tornar a provar
tot el contracte. No es registren fragments ni s'infereix autoria/història fiscal.

Les altres fases només es poden incorporar si la font completa, els efectes i
els guards existents en qualifiquen una execució compatible amb l'encàrrec.
UC011, DML de governança amb efecte, substitucions de triggers/restriccions i
altres estats no demostrats continuen bloquejats. No s'executa un fitxer mixt
només perquè el seu UPDATE acostuma a afectar zero files.

## Ampliació tècnica preparada abans de tancar aquesta continuació

La revisió independent distingeix desenvolupament pendent de validació d’entorn:
els passos4–7 són additius i no s’atribueixen a propietaris externs. Incorporar-los
al mateix prefix, amb fonts/SHA exactes i postcondicions completes: columna
calculada i índex de serialització USOC; columna nullable/índex de release AEAT;
dues taules buides de reclamació amb els seus pares/FK/CHECK; i columna calculada
amb unicitat de canvi de curs actiu. Crear estructura no activa cap circuit.
Objectes existents divergents i duplicats queden en revisió, sense DROP o dades
sobreescrites. La qualificació de cada fitxer ha de ser provada, no inferida del
nom o d’un `requires_review=false` estàtic. El límit només s’amplia als fitxers
qualificats; els rebuts del primer assaig de tres passos es conserven històrics.

El pas8 d’identitat legacy UC011 conté CREATE i INSERT SELECT i pertany a
l’estructura/backfill de #1410; no és l’importador fiscal de #870. Preparar la
recuperació només si el preflight existent i els objectes/claims complets
permeten acreditar absents, exactes i divergents, amb represa sense duplicació.
Afegir-lo al prefix executable només després d’acreditar aquests controls; la implementació qualificada d’aquesta continuació arriba a8 i rebutja9. El backfill tècnic es distingeix del DDL pur i del writer fiscal. No crea
factures, cobraments, AEAT o hashes fiscals.

Les substitucions repetides de `trg_sif_version_validate_insert` als passos14–16
i del pointer als13/18/20 requereixen una resolució específica: MySQL no té
ALTER TRIGGER del cos. Aquesta continuació no aixeca la prohibició de DROP,
no inventa adopció final i no registra com aplicat un pas no satisfet.

## Consumidors i classificació que cal completar

La propietat administrativa GESTIO ja aprovada inclou `aobservacions` i
`mailing_trobades`, però alguns mètodes executables d'Intranet encara els
consulten/escriuen amb WEB. Corregir només aquests routing amb un connector
administratiu adequat, sense convertir el connector històric SELECT-only
`ConnexioGestio` en writer, copiar portals o activar enviaments.

Precisar el component econòmic i regenerar el pla: el perfil126b ja admet R,
transporta `data_pagament` i disposa de material preparat. Conservar la
distinció entre suport propietari i gates materials/custòdia/importació pendents.
Completar també el mapa explícit de descomposició cap a `factura_rectificacio`,
ja escrita pel propietari seleccionat quan disposa de proves originals:
els quatre camps de la relació requereixen evidència externa revisada, sense
cap còpia directa de grup/IDPAG o inferència d'original/mode/motiu. És un
contracte OWNER_HANDOFF sense escriptura automàtica, no un altre transformador.
No seleccionar automàticament el HEAD posterior2562697, que conserva el defecte
de representació de CandidateIndex ja reproduït; no modificar el writer UC011.

## Proves i límits

Assaigs locals en nous `migration_lab_*`, MySQL sense xarxa: absència/estat
exacte/estat divergent, interrupcions entre DDL i registre, replay, límit de
prefix, seeds no executats, coherència d'inspectors i preservació del singleton.
Es pot restaurar fidelment el ledger original immutable en una còpia de prova
com a part del backup, sense fabricar noms/hashes o marcar passos nous. Tot
registre posterior només el fa el runner. No és reparació manual del ledger.

Sense SQL a `web_dev`, `gestio_dev`, `intra_dev`, `sif_dev` o producció;
sense DROP/TRUNCATE, GRANT/REVOKE, factures modificades/reemeses, cobraments,
AEAT o hashes fiscals nous, activació, desplegament o merge. Dades personals,
exports, deltes i revisions continuen fora de Git. La completitud de cada
component s'acredita amb el seu abast; els bloquejos materials no es resolen
inventant un rebut global o una aprovació del propietari.
