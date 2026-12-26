# DEC-INTRA-AL005-GESTIO-NOTES-2026-12-26-01 — Observacions generals de l’alumne

**ACORDADA expressament per Meriem, 26/12/2026:** «aobservacions esta a gestio_dev» i «1. arreglho doncs 2. no existeix la segona taula». Es corregeix la connexió DEV, no es traslladen dades ni es duplica la taula. La segona taula absent és `web_dev.academic_identity_projection_history`, ja prevista a la decisió DEC-INTRA-2023-IDENTITAT-ACADEMICA-HISTORICA-2026-12-20-01; no es redefineix ni s'autoritza cap DDL.

## Abast i contracte
- AL-005 Consulta alumne V12 (POST notes/add_note/hide_note): el WEB acredita DNI històric exacte; `ConnexioGestio` llegeix només observacions visibles i acotades del propietari `gestio_dev.aobservacions`. El renderitzador de lectura delega al mateix lector. No retorna un buit davant un error.
- Escriptura específica DEV amb compte GESTIÓ dedicat i tres claus privades noves; no usar el lector històric, el compte d'administració ni l'escriptor WEB. Mateixa ACL WRITE/CSRF d'entrada, mateix actor autenticat i data; alta visible, ocultació condicional ID+DNI+VISIBLE, exactament una fila. No hi ha DELETE.
- No es pressuposa una transacció distribuïda: l'escriptor manté el lock WEB que també usa la correcció d'identitat durant la verificació del DNI i la mutació GESTIÓ. El candidat d'edició directa del DNI consulta la font GESTIÓ sota el mateix lock, incloses notes ocultes; si falla, es bloqueja. No modificar notes històriques ni concedir DML a altres comptes.
- Es manté l'original no-DEV i no es modifica el model econòmic/fiscal. Cal qualificar els altres possibles escriptors legacy i la coincidència física de les autoritats abans d'ús. El lock no promet exclusió d'escriptors externs que no el respecten.

## Preparació privada, sense activació
Lectura: reutilitzar `SIF_LEGACY_HISTORY_DB_DSN/USER/PASSWORD` existents, amb SELECT també sobre `gestio_dev.aobservacions`. Escriptura: proveir exclusivament el compte dedicat de GESTIÓ, a través d'un DBA, amb INSERT de dni/observacio/data/qui/VISIBLE i UPDATE només VISIBLE (SELECT ID/DNI/VISIBLE per predicat); no donar DELETE ni permisos sobre factures. Revisar els grants efectius i la compatibilitat de les columnes, caràcters, límits i engine. Els noms exactes de configuració (sense valors secrets):
```ini
INTRA_STUDENT_NOTES_WRITE_DSN="mysql:host=<host-gestio-dev>;dbname=gestio_dev;charset=utf8mb4"
INTRA_STUDENT_NOTES_WRITE_USER="<compte-dedicat>"
INTRA_STUDENT_NOTES_WRITE_PASSWORD="<secret-privat>"
```
No lliurar secrets ni executar grants automàticament. Sense flags nous ni activats; el runtime agrupa DSN/USER/PASSWORD.

## Projecció acadèmica
La taula que manca ja consta a [proposta SQL manual DEV](../../documentacio/05-bases-de-dades/PROPOSTA-2023-ACADEMIC-IDENTITY-PROJECTION-DEV.sql). Verificar primer esquema i grants del lector WEB i del compte dedicat. No ocultar la incidència ni tractar el journal absent com a buit; la cerca parcial i la protecció de certificats queden vigents. No executar automàticament, ni posar flags a 1. No alterar DNI, IDPAG, factures, PAY, Moodle ni diners.

**Estat:** codi candidat, 23 contractes estàtics executats en V8 sobre el contingut candidat (PASS); PHP/MySQL/HTTP i desplegament NV. NO GO operatiu fins a verificació de lectura, alta/ocultació, DNI aliè, concurrència, grants i recuperació. Inventari AL-005/AL-003 actualitzat.
