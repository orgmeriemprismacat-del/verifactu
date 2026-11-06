# EXEC-MIGRACIO-APLICACIO-DEV-ACOTADA-2026-11-06-51

## Estat actual posterior al build — excepció DEV ACORDADA

**06/11/2026, Europe/Madrid.** La responsable ha respost literalment
«Sí, només aquestes substitucions acotades» a la pregunta concreta sobre els
cinc triggers i dos CHECK de la proposta publicada. L’acord, pregunta,
resposta, abast, alternatives i traçabilitat es registren a
[DEC-MIGRACIO-SIF-DEV-SUBSTITUCIONS-ACOTADES-2026-11-06-01](DEC-MIGRACIO-SIF-DEV-SUBSTITUCIONS-ACOTADES-2026-11-06-01.md).

**SUPERADA PARCIALMENT** la pendència general DEV del text històric següent
i l’exclusió de DEV d’EXEC17/EXEC20, només per a la via explícita C51 amb els
set noms delimitats. La resta de prohibicions es manté. La ruta ordinària
superior a 14 continua LAB-only; aquest acord no aprova automàticament cap
servidor, pla físic o permís concret. Cal preflight real, revisió i permís
extern `APPROVED` vinculat al destí, amb escriptors aturats.

La resposta és posterior al build `1ab5b6493a00a7bcecf24f4ee03998f1e399c534`. El runtime, perfil,
ZIP i 971 fonts ja qualificats no s’editen: aquesta és una actualització de
governança externa. El document SHA `b8cd2325d45d38a317acaf6f0c15d05cd9110dbe2d50d4dedc4f82833c0e3485`
i el registre SHA `1bd70e091b8154b71d6178cf5cfdb4ba92a7121fdeea6ecfeabb00efc2ce6832`
continuen essent els testimonis correctes de l’estat al moment del build.
Usar el checkout immutable qualificat i la referència externa al nou acord;
no donar per qualificat un checkout posterior només per compartir el perfil.

No hi ha autorització de SQL real per a l’agent, producció, desplegament,
activació fiscal ni merge. No esborra taules o dades, modifica factures,
executa seeds o amplia l’excepció a altres objectes. L’aprovació general no
substitueix la de la revisió concreta; no s’ha executat cap migració a DEV.

## Text històric qualificat al build — conservar-ne la procedència

El cos següent és el text de la proposta `b8cd…`, sense canvis. La seva
etiqueta PROPOSADA/PENDENT i les referències a una futura aprovació descriuen
el moment anterior al nou acord; **queden SUPERADES només en l’abast de
l’excepció general DEV aprovada més amunt**. Les condicions físiques, els
permisos per destí, les fronteres de propietat i prohibicions continuen vigents.

---

**Data:** 06/11/2026, Europe/Madrid. **PR responsable:** #1410.
**Estat de la preparació:** ACORDADA per la responsable. **Estat de l’excepció
estructural a DEV:** PROPOSADA / PENDENT D’APROVACIÓ EXPLÍCITA.

## Encàrrec acreditat i correcció de l’estat anterior

La responsable demana expressament al mateix xat de migració:

> «llavors fes el que queda i dona’m una vesio per poder executar i cumplir la migracio. portem més d’una setmana treballanthi»

La petició arriba després de l’explicació que el paquet C50 s’ha reproduït en
laboratori però la via estructural superior a 14 encara rebutja DEV. Autoritza
completar el procediment, implementar-lo i provar-lo, empaquetar codi i guies i
actualitzar #1410. No s’interpreta com autorització perquè l’agent executi SQL,
incloses lectures, a `web_dev`, `gestio_dev`, `intra_dev`, `sif_dev` o producció.
No autoritza desplegament, activació ni merge a `main`.

C50 continua essent la preparació reproduïble qualificada del tall aportat.
L’afirmació «preparació acabada» no acreditava la via d’aplicació completa a DEV;
C51 documenta i desenvolupa aquesta part pendent. No es reetiqueten les proves
C50 com proves del codi nou, ni es modifica el seu ZIP o els seus rebuts.

## Regla de preparació i frontera d’aprovació

1. Es conserva el mateix `MigrationRunner`, lock per esquema, 149 fonts SQL
   canòniques, hashes, ordre, ledger i comprovació física abans del registre.
   No s’editen SQL antics ni s’afegeix un ledger paral·lel.
2. El comportament ordinari del prefix superior a 14 continua LAB-only sota
   [EXEC17](EXEC-MIGRACIO-TRANSICIONS-TRIGGERS-LAB-2026-10-29-17.md) i
   [EXEC20](EXEC-MIGRACIO-TRANSICIONS-CHECK-LAB-2026-10-30-20.md). No es retira
   el guard ni s’utilitza `migrate()` ordinari per executar seeds o esquivar-lo.
3. Es prepara una modalitat DEV explícita, separada del mode ordinari, limitada
   a `sif_dev`, servidor/UUID, pla, fonts, prefix i contractes físics exactes.
   El seu preflight fa només lectures i produeix una proposta de permís amb
   estat pendent; generar-la no és aprovar-la.
4. L’aplicació requereix un permís extern aprovat, íntegre i vinculat a la
   revisió concreta, juntament amb confirmació explícita i escriptors aturats.
   Un document pendent, un pla UNBOUND, un UUID de laboratori, un canvi de nom
   de BD, un simple flag o un hash recalculat sobre contingut divergent no
   constitueixen permís. Les credencials no s’inclouen en cap permís.
5. Aquesta decisió **no declara SUPERADA** l’exclusió de DEV de les excepcions
   DROP. El desplegament de la proposta i la seva futura aplicació queden
   separats. Abans d’aplicar, l’aprovació humana ha d’identificar expressament
   les substitucions següents, amb el destí i la revisió que s’executaran.

## Excepció proposada: objectes de protecció, cap taula ni dada

La prohibició original és «no fer DROP/TRUNCATE». EXEC17 la va superar només
per a cinc noms de trigger al laboratori; EXEC20 només per a dos noms de CHECK,
amb les transicions finites indicades. C51 proposa preparar la mateixa seqüència
canònica per a l’aplicació controlada a DEV, sense ampliar objectes ni efectes.

| Família | Passos originals | Objectes exactes |
| --- | --- | --- |
| Triggers UC010 | 15, 16 i 18; hi ha substitucions successives d’un mateix nom | `trg_sif_version_validate_insert`, `trg_sif_version_validate_update`, `trg_sif_declaration_validate_insert`, `trg_sif_version_activation_validate_insert`, `trg_sif_version_state_validate_pointer` |
| CHECK de baixa | 38 | `withdrawn_course_debt_authorization.chk_withdrawn_auth_state` |
| CHECK de revisor UC090 | 78, 80, 84, 85, 86 i 87 | `uc090_postpayment_reviewer_grant.chk_uc090_review_action` |

Hi ha com a màxim cinc noms de trigger i dos noms de CHECK; les repeticions
formen part de la successió canònica, no permeten noms addicionals. El pas 38
inclou la modificació exacta de la columna generada després de comprovar
predecessor, dades i unicitat prospectiva. Els CHECK es substitueixen amb
DROP+ADD en una mateixa sentència atòmica. Les definicions finals conserven
els valors anteriors i incorporen els que exigeix el codi revisat.

No es permet DROP TABLE, DROP DATABASE, TRUNCATE, buidar dades, desactivar FK,
retirar proteccions, crear noms alternatius, adoptar objectes divergents,
modificar factures, hashes fiscals o cadena, executar seeds, GRANT/REVOKE,
activar el circuit fiscal, enviar AEAT/correus o generar diners/drets nous.
No es creen factures noves per la mera migració: l’històric conserva números,
imports, dates i identitats, mitjançant l’importador UC011 propietari.

## Condicions físiques i represa

La revisió ha de comprovar el servidor i l’esquema, inventari i procedència,
58 registres inicials i progrés contigu de les 90 fonts del pla pendent,
triggers/CHECK complets —incloent context, definer i ordre—, dades compatibles
i singleton de governança inicial. Les condicions de governança buida dels
guards existents no es presumeixen ni es relaxen. Cap absència desconeguda
es converteix en zero. Una revisió antiga no autoritza canvis posteriors.

La modalitat nova conserva els controls específics per fragment i registra
cada font només quan el seu estat físic i de dades final està acreditat. Una
reexecució amb el mateix pla comprova els ja aplicats i treballa només en els
pendents seleccionats; la finestra continua essent la del pla original.
Repetir un bloc de 14 o regenerar-lo per saltar passos continua prohibit.

Una interrupció després del CREATE i abans del registre només pot reprendre
els vectors exactes ja admesos pel guard. Una interrupció entre DROP TRIGGER i
CREATE deixa una absència de protecció: és REVIEW, no una represa automàtica
inventada. Conservar traces, aturar l’aplicació i revisar la recuperació amb
la definició i l’intent acreditats; no editar manualment el ledger. No es
presenta MySQL DDL multi-sentència com una transacció amb rollback global.

## Dependències que la via estructural no substitueix

- UC011 #870 / revisions propietàries: importador, cobertura i materials.
  El gate d’importació real és `HistoricalInvoiceLegacyCoveragePreflight`:
  `APPLIED`, hash/ledger/backfill conciliats i totes les famílies de bloqueig
  presents i amb recompte zero. L’importador el comprova abans d’escriure;
  crear taules no el satisfà per si sol. No exigeix implícitament executar
  tots els seeds. El control global `MigrationRunner::inspect()` sí informa
  separadament de l’estat de tots els seeds: un problema de readiness
  operativa global no es confon amb aquest gate específic. Es conserven els
  seeds i els seus registres preexistents, sense executar-ne ni inventar-ne.
- Fase 149 de coexistència: requereix els 148 predecessors exactes i la seva
  ruta canònica. Crear l’estructura inactiva no activa el hold o l’emissió.
- WEB/GESTIO/INTRA: runners i journals existents per estructura additiva,
  lots no fiscals i actualitzacions aprovades. El permís SIF no els autoritza.
- INTRA: rols coneguts i quarantena 10/11/12/72; cap rol ni grant inferit.
- UC090: consentiments, pagador, saldo, devolucions i assignacions continuen
  sota propietat funcional. L’ETL no reconstrueix operacions financeres.
- Governança fiscal i hosting: dades d’emissor, permisos efectius, configuració
  d’entorn, consumidors i acceptació no es dedueixen d’una prova de laboratori.

## Alternatives examinades

Es rebutja eliminar el guard, convertir el nom de DEV en `migration_lab_*`,
invocar la ruta ordinària amb seeds, executar SQL autònom per saltar el ledger,
fer salts de fitxers o reescriure el registre. Afegir un segon CHECK no amplia
un CHECK antic: tots dos s’han de complir. Un trigger nou amb un nom diferent
no substitueix el que ja existeix. Buidar o reconstruir les BD existents
contradiu l’encàrrec i no és una alternativa d’aplicació incremental.

## Evidències i estats

DOCUMENTAT: aquesta regla i la
[guia C51](../../documentacio/07-operacio-i-desplegaments/GUIA-MIGRACIO-4BD-C51-APLICACIO-2026-11-06.md).
IMPLEMENTAT i PROVAT: s’acrediten amb els fitxers i rebuts de C51, separats dels
rebuts històrics C50. Aquest document no afirma encara cap resultat nou.
APLICAT A DEV / VERIFICAT AL HOSTING / DESPLEGAT / MERGED: NO.

La futura aprovació de l’excepció ha d’explicitar el destí i les substitucions
exactes. Formulació de revisió: «Autoritzes aquestes substitucions canòniques
dels cinc triggers i dos CHECK a sif_dev, amb el pla i servidor revisats,
sense esborrar taules ni dades?» La necessitat prové de la prohibició original
DROP/TRUNCATE i de l’abast només LAB d’EXEC17/EXEC20; no d’un requisit fiscal nou.
La pregunta només correspon quan el codi, els plans i les proves formen un
lliurament concret revisable. L’agent no executa SQL real en aquest encàrrec.
