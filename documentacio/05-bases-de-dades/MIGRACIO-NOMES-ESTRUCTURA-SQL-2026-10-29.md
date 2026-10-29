# Quatre SQL d'estructura, sense migració de dades

**ANTECEDENT — SUPERAT com a via d'aplicació per l'acord08 i el [procediment consolidat](MIGRACIO-PROCEDIMENT-CONSOLIDAT-2026-10-29.md).** Els fitxers no s'han eliminat ni modificat per ocultar l'error d'enfocament. El DDL SIF autònom deixa guards/ledger descoordinats; no aplicar-lo. L'error IDPAG amb metadades no visibles es resol com a prerequisit guardat del flux de dades, no repetint aquest SQL. Si hi hagué aplicació parcial, cal inventari actual de lectura abans de qualsevol altra acció. La descripció següent conserva l'abast i les proves del lliurament06.

Lliurament demanat expressament per la responsable:
[EXEC-MIGRACIO-NOMES-SQL-2026-10-29-06](../../00-control/01-governanca/EXEC-MIGRACIO-NOMES-SQL-2026-10-29-06.md).
Substitueix la presentació dels ZIP com a lliurament principal. Reutilitza els
SQL, contractes, dumps i decisions auditats de #1410. No selecciona una BD ni
executa cap migració real durant la preparació.

| BD | Fitxer SQL únic | Estructura prevista respecte del dump |
| --- | --- | --- |
| WEB | [web_dev_estructura.sql](../../scripts/migration/structure-2026-10-29/sql-only/web_dev_estructura.sql) | 21 taules, 9 camps nous, DNI mínim30, índexs, CHECK/FK i8 triggers d'immutabilitat. 35 operacions. |
| GESTIO | [gestio_dev_estructura.sql](../../scripts/migration/structure-2026-10-29/sql-only/gestio_dev_estructura.sql) | Només `estat` MyISAM→InnoDB. Una operació. |
| INTRA | [intra_dev_estructura.sql](../../scripts/migration/structure-2026-10-29/sql-only/intra_dev_estructura.sql) | Cinc CHECK, `ORIGEN_UPDATED_AT` nullable i índex de versió d'origen. Cinc operacions. |
| SIF | [sif_dev_estructura.sql](../../scripts/migration/structure-2026-10-29/sql-only/sif_dev_estructura.sql) | 74 taules noves amb definicions finals i21 ALTER sobre taules existents; final169 taules i140 CHECK. 95 operacions. |

Cada fitxer és SQL autònom per a un client MySQL; no requereix Python, paquets
ZIP ni un executor extern. Els SET, PREPARE i SELECT de control integren
preflight, comprovacions d'equivalència, repetició i postflight. Els deltes
estructurals segueixen sent CREATE/ALTER i els triggers WEB només impedeixen
canvis de snapshots; no escriuen dades. Els SHA de control són d'estructura,
no hashes fiscals.

No hi ha INSERT/UPDATE/DELETE/REPLACE de dades, seeds, backfill, reconciliació
del comptador IDPAG, importació històrica o escriptura d'entrades de ledger.
Tampoc DROP/TRUNCATE, staging UC011 opcional, taules UC130 candidates, contrasenyes
o dades personals. `gestio.intranet` continua fora del circuit, sense esborrar-la.

## Controls inclosos

WEB i INTRA comproven globalment les definicions dels objectes afectats abans
del primer DDL. Un objecte equivalent se salta; una definició parcial o diferent
produeix REVIEW_REQUIRED. Es preserven els DNI més amples que30, la col·lació,
el default i el comentari. IDPAG només rep el CHECK singleton, sense crear files
o tocar el comptador. INTRA verifica també els valors dels cinc CHECK.

GESTIO valida l'estructura exacta d'`estat`, l'absència de triggers/FK no revisats
i el motor. Si ja és InnoDB no fa DDL. Les dates històriques incompatibles amb
el sql_mode no es normalitzen; una fallada requereix revisió.

SIF reconeix96 empremtes físiques: l'estat inicial reconstruït i cadascun dels95
passos. Compara columnes, defaults, col·lacions, comentaris, índexs, FK, CHECK
i triggers, excloent registres i valors AUTO_INCREMENT. Això permet reprendre
després d'una interrupció i saltar el DDL si ja és a l'estat final. Una estructura
desconeguda s'atura. Abans del primer CREATE comprova14 CHECK i3 UNIQUE sobre
les dades preexistents, sense corregir-les. Els passos següents queden bloquejats
si falla un postflight. Exigeix utf8mb4/utf8mb4_0900_ai_ci de BD, context assajat;
una col·lació diferent requereix revisió, no una conversió global automàtica.

En SIF els canvis intermedis de taules noves s'han incorporat directament a la
definició final canònica; no cal crear un estat provisional ni fer DROP CHECK.
No s'inclouen les substitucions de triggers SIF que necessitarien DROP: aquesta
fase no certifica tots els controls operatius del runner. Crear les taules i
restriccions tampoc activa cap circuit fiscal.

## Ús posterior i límits

L'encàrrec actual prohibeix SQL a WEB_DEV/GESTIO_DEV/INTRA_DEV/SIF_DEV i producció.
Els fitxers es lliuren preparats per revisar; no s'han aplicat a aquests servidors.
No hi ha autorització de merge o desplegament.

Per a un assaig, seleccionar un clon descartable `migration_lab_*`, amb el DDL
original reconstruït. Usar una sessió autocommit dedicada i un client que s'aturi
al primer error, amb escriptors aturats. WEB necessita suport DELIMITER/triggers
(MySQL8.0.29+; provat8.4.13). No emprar --force. El DDL fa commit implícit.
Després de l'assaig, repetir exactament el mateix SQL: ha d'aplicar zero DDL.

El ledger canònic SIF roman sense entrades noves: aquest SQL no equival a aplicar
i registrar els88 fitxers originals, alguns dels quals també contenen dades o
operacions prohibides. Cal una conciliació tècnica amb el mecanisme canònic abans
de tornar a executar `migrate()`/seeds; no escriure el ledger manualment.

La preparació de dades i la importació/conciliació de factures continuen en les
seves fases i propietats existents, especialment UC011/#870. Aquest lliurament
no les dona per completades.

## Evidència

[Resultats locals dels quatre SQL](../05-proves-i-evidencies/migracions-4bd-2026-10-29/nomes-sql.json).
Reconstrucció del DDL real dels dumps i files sintètiques preexistents en MySQL8.4.13,
contenidor network=none, únicament migration_lab_*. No es carreguen registres
originals dels dumps. Els resultats s'acoten als casos executats i no acrediten
migració de dades integral ni validació funcional al hosting.
