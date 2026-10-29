# EXEC-MIGRACIO-TRANSICIONS-TRIGGERS-LAB-2026-10-29-17

**Estat: ACORDADA. Data: 29/10/2026 (Europe/Madrid).** La responsable respon
«si» a la pregunta posterior al lliurament `c6bb6020` de #1410: «autoritzes
DROP TRIGGER exclusivament al laboratori aïllat, sobre els cinc triggers
delimitats en aquesta proposta concreta?». Font: missatges consecutius
d’aquest encàrrec, amb la
[proposta versionada](../../documentacio/05-bases-de-dades/MIGRACIO-SIF-PROPOSTA-TRANSICIONS-TRIGGERS-2026-10-29.md).

## Abast exacte i substitució parcial

**SUPERADA PARCIALMENT PER aquesta decisió** la prohibició de DROP d’EXEC16,
únicament per desenvolupar i assajar les substitucions canòniques15/16/18
en `migration_lab_*` de prova, MySQL8.0.40 aïllat sense xarxa. Els cinc noms són:

- `trg_sif_version_validate_insert`;
- `trg_sif_version_validate_update`;
- `trg_sif_declaration_validate_insert`;
- `trg_sif_version_activation_validate_insert`;
- `trg_sif_version_state_validate_pointer`.

Només predecessors/successors íntegres de les fonts/SHA i vectors de la
proposta. Cap substitució divergent, DROP CHECK/TABLE, TRUNCATE, eliminació
de dades, GRANT/REVOKE o ampliació a altres noms. No SQL, incloses lectures,
a WEB/GESTIO/INTRA/SIF DEV o producció. Cap aplicació real, activació,
desplegament, merge, cobrament, AEAT, SMTP, factura modificada/reemesa o hash
fiscal nou. La modalitat ampliada ha de rebutjar un destí DEV abans de connectar.

Conservar MigrationRunner, fonts originals, lock i ledger canònics únics;
validar inventari146/baseline58, ordre contigu, procedència de cada objecte,
context/definer/ordre i postcondicions completes. No seeds ni registres
provisionals/manuals. Els guards antics amb context buit conserven el contracte.
El17 estructural crea/verifica el ledger de seeds sense executar-los; el19
crea/verifica el trigger nou i ordre1/2. El20 només admet prova de zero efecte
de l’UPDATE i el trigger exacte ja vigent, sense DROP ni DML.

La instrucció original8 demana també «migració incremental sobre un esquema
de prova existent». L’assaig pot continuar sobre una còpia de laboratori
prèviament acreditada, inclosa la del tall16, comprovant origen, servidor,
aïllament, dades i ledger abans de qualsevol canvi, amb un nou pla vinculat
al codi actual. No reutilitzar la revisió de hashes antiga ni tocar DEV.
Aquesta precisió tècnica manté la pregunta aprovada: només laboratori aïllat.

## Represa i alternatives

Un successor exacte sense registre pot reprendre només si acredita tot el
vector parcial admès del primer pendent. Un predecessor registrat absent
després de DROP continua REVISIÓ: no hi ha intent durable autenticat i no
s’aprova crear-ne un nou mecanisme/ledger en aquesta decisió. Conservar
laboratori i logs; provar la interrupció i el bloqueig sense avançar el ledger.
Repetir en una còpia nova és una prova, no reparació de l’esquema fallit.

Rebutjats: noms alternatius, saltar passos, cos futur prematur, comprovacions
parcials del cos, ledger manual i inferir autorització per a les BD reals.
UC011 #870 manté importador, classificació material i custòdia propis.

## Verificació i lliurament

Qualificar abans d’ampliar el límit: vectors de transició, absents exactes,
divergents, metadades/context/ordre/fonts/ledger alterats, interrupció després
de CREATE abans del registre, interrupció entre DROP/CREATE rebutjada,
replay0 i preservació de totes les dades carregades/ledger inicial/singleton.
Dumps, deltes, resultats personals i fingerprints romanen fora de Git.

**DOCUMENTAT:** aquest acord. **IMPLEMENTAT/PROVAT:** només amb codi i
resultats efectius a #1410. **APLICAT A DEV/PRODUCCIÓ/DESPLEGAT:** NO.
L’autorització no completa els74 passos pendents ni resol els seus altres
contractes o dades divergents.
