# DEC-MIGRACIO-SIF-DEV-SUBSTITUCIONS-ACOTADES-2026-11-06-01

**Data d’aprovació:** 06/11/2026, Europe/Madrid. **Estat:** ACORDADA.
**Qui aprova:** la responsable del projecte, usuària d’aquest xat de migració.
**PR responsable:** #1410. **Origen:** resposta expressa a la pregunta concreta
sobre les substitucions tècniques finites de la proposta EXEC51 publicada.

## Pregunta, resposta i ordre temporal

La pregunta remetia a la [proposta immutable EXEC51](https://github.com/orgmeriemprismacat-del/verifactu/blob/1b5f33f16bb72c02129cf73d0a5af7fcaf5d8efc/00-control/01-governanca/EXEC-MIGRACIO-APLICACIO-DEV-ACOTADA-2026-11-06-51.md),
commit `1b5f33f16bb72c02129cf73d0a5af7fcaf5d8efc`, SHA de document
`b8cd2325d45d38a317acaf6f0c15d05cd9110dbe2d50d4dedc4f82833c0e3485`.
**ID de la pregunta/resposta:**
`["request_user_input_async","call_9986a8b70e9347edaecb18c9abff72a8",0]`.
La pregunta literal va ser:

> Per deixar executable la versió C51 a `sif_dev`, autoritzes les substitucions canòniques dels cinc triggers i dos CHECK delimitats a [la proposta publicada](https://github.com/orgmeriemprismacat-del/verifactu/blob/1b5f33f16bb72c02129cf73d0a5af7fcaf5d8efc/00-control/01-governanca/EXEC-MIGRACIO-APLICACIO-DEV-ACOTADA-2026-11-06-51.md), amb servidor i pla revisats, sense esborrar taules ni dades ni modificar factures històriques? Aquesta aprovació és per al procediment que aplicaràs després; jo continuaré sense executar SQL a les BD reals.

**Resposta literal de la responsable:**

> «Sí, només aquestes substitucions acotades»

L’aprovació arriba **després** de construir, qualificar i publicar el codi
C51 al commit `1ab5b6493a00a7bcecf24f4ee03998f1e399c534`, perfil `current91-c51`, SHA
`e6d5d88bfcd755f2b673a4020c4f80a1db27bee4f09a5f7bf5ab5eaeee5d6302`.
No es reescriu la data ni l’estat dels documents, proves o del ZIP d’aquell
build: la pendència que hi consta era certa quan es van generar. Aquest
acord és una autoritat de promoció posterior, amb traça separada.

## Problema, motiu i regla aprovada

L’encàrrec exigeix una via executable sobre les BD existents, conservant
MigrationRunner i el ledger. Les migracions canòniques posteriors al
prefix 14 substitueixen proteccions per ampliar els estats/accions ja previstos
pel codi. Fins aquest acord, les excepcions DROP d’EXEC17/EXEC20 eren només
de laboratori i la proposta DEV d’EXEC51 continuava pendent.

La responsable aprova **només per a `sif_dev` i per a la via explícita C51**
les substitucions canòniques delimitades a continuació. No es transforma en
una autorització general de DROP o d’execució remota de l’agent.

| Família | Passos originals | Noms exactes |
| --- | --- | --- |
| Triggers UC010 | 15, 16 i 18; substitucions successives segons les fonts i predecessor/successor exactes | `trg_sif_version_validate_insert`, `trg_sif_version_validate_update`, `trg_sif_declaration_validate_insert`, `trg_sif_version_activation_validate_insert`, `trg_sif_version_state_validate_pointer` |
| CHECK de baixa | 38 | `withdrawn_course_debt_authorization.chk_withdrawn_auth_state` |
| CHECK de revisor UC090 | 78, 80, 84, 85, 86 i 87 | `uc090_postpayment_reviewer_grant.chk_uc090_review_action` |

Són **cinc noms de trigger i dos noms de CHECK**, no set autoritzacions
obertes a objectes semblants. Les repeticions segueixen la mateixa seqüència
canònica; no amplien noms, taules, tipus o efectes. La substitució dels CHECK
conserva la sentència atòmica DROP+ADD i la comprovació de dades prospectives;
el pas 38 inclou la modificació exacta de la columna generada ja delimitada.
Els triggers conserven els controls de definició, context, definer i ordre.

**SUPERADA PARCIALMENT PER aquest acord**, exclusivament per aquesta via i
abast DEV, l’exclusió de DEV de les excepcions d’
[EXEC17](EXEC-MIGRACIO-TRANSICIONS-TRIGGERS-LAB-2026-10-29-17.md) i
[EXEC20](EXEC-MIGRACIO-TRANSICIONS-CHECK-LAB-2026-10-30-20.md), i l’estat
PROPOSADA/PENDENT de l’excepció DEV d’
[EXEC51](EXEC-MIGRACIO-APLICACIO-DEV-ACOTADA-2026-11-06-51.md).
La reiteració LAB-only d’EXEC38 queda superada només en aquesta mateixa
exclusió de la via explícita. La resta de regles i autoritzacions prèvies
es conserva; la ruta ordinària superior a 14 continua rebutjant DEV.

La prohibició original de DROP/TRUNCATE només s’exceptua per aquestes
substitucions de proteccions. Continuen prohibits DROP TABLE/DATABASE,
TRUNCATE, eliminar dades, desactivar FK, retirar proteccions o ampliar
l’excepció a altres objectes. Es mantenen factures, imports, dates, relacions,
identificadors, comptadors i cadena fiscal; no es reemeten factures ni es
creen cobraments, devolucions, drets, AEAT o hashes fiscals per la importació.
L’ETL, els seeds i els propietaris UC011/UC090/INTRA conserven els seus
contractes i aprovacions separats; aquest acord no n’amplia el tractament.

## El destí concret encara requereix una revisió i un permís

L’acord aprova l’excepció general finita, **no un servidor o pla físic encara
no capturats**. L’operador ha de seguir la guia del build: preflight actual,
servidor/UUID i esquema explícits, fonts i ordre qualificats, comprovacions
físiques i de dades, còpia de seguretat i escriptors aturats. No es presumeix
que les BD siguin buides o que no hi hagi canvis parcials.

`--dev-transition-review` continua generant `PENDING_EXPLICIT_APPROVAL` per
aquella revisió física concreta. Després de comprovar-la, la persona
autoritzada completa un permís extern nou amb `status=APPROVED` i els camps
`approved_by`, `approved_at`, `source_reference` i `scope_statement`, sense
canviar els altres bindings. `source_reference` ha d’identificar aquest
acord versionat i la revisió concreta. El camp `decision` del permís conserva
`EXEC-MIGRACIO-APLICACIO-DEV-ACOTADA-2026-11-06-51`; no es canvia pel nou ID
de l’addenda per forçar l’admissió. El literal de `scope_statement`
continua essent:

`ALLOW_ONLY_LISTED_TRIGGER_AND_CHECK_REPLACEMENTS_WITHOUT_DATA_DELETION_OR_HISTORICAL_INVOICE_OR_FISCAL_EFFECTS`.

La confirmació CLI i `--writers-quiesced` continuen exigits. El permís
pendent, la proposta publicada, aquest acord per si sol, un simple flag o
la còpia d’un permís LAB no autoritzen una escriptura sobre un destí sense
verificar. Un tercer estat o divergència continua en revisió. No canviar
fonts, col·locar marques manuals al ledger, executar seeds implícits,
rebatejar DEV com LAB o repetir blocs de 14 per saltar el control.

La represa manté els vectors qualificats. Una interrupció entre DROP TRIGGER
i CREATE no es considera recuperació automàtica; conservar les traces i
revisar la protecció absent, sense inventar un registre o esborrar historial.
MySQL DDL multi-sentència no es presenta com un rollback global.

## Promoció del build immutable i governança actual

El runtime que s’ha d’utilitzar és el build verificat al commit
`1ab5b6493a00a7bcecf24f4ee03998f1e399c534`, amb el perfil i els manifests que el qualifiquen.
El paquet executable immutable és `Migracio-4BD-C51-PRIVATE-2026-11-06.zip`,
de **55.019.398 bytes**, SHA-256
`76ecf74acb8bfee812ec9eea6135d30aeeac8c91bd34850776f0c465d21b3cde`;
el perfil `current91-c51` conserva el SHA-256
`e6d5d88bfcd755f2b673a4020c4f80a1db27bee4f09a5f7bf5ab5eaeee5d6302`.
El document EXEC51 SHA `b8cd2325d45d38a317acaf6f0c15d05cd9110dbe2d50d4dedc4f82833c0e3485`
i el registre SHA `1bd70e091b8154b71d6178cf5cfdb4ba92a7121fdeea6ecfeabb00efc2ce6832`
són bytes de procedència d’aquell build, no l’estat actual de l’aprovació.

Aquesta actualització documental s’aplica com a **overlay de governança
extern al runtime immutable**. No editar dins del ZIP o del checkout de
reproducció els documents pinats, el perfil, els manifests o els rebuts per
fer-los semblar aprovats abans del moment real. Tampoc executar per defecte
un HEAD de branca que ha avançat amb l’overlay com si fos el checkout
qualificat anterior: s’han de conservar i verificar els bytes del build.
El nou acord i el permís de destí es referencien externament amb els seus
hashes i versions. La guia i els reports congelats es llegeixen amb la seva
data/context; la pendència general antiga queda superada per aquest acord,
però la comprovació i aprovació del pla concret continuen vigents.

No s’han repetit o reetiquetat les proves natives, la preparació, la
comparació o l’extracció com a conseqüència d’aquest acord. El codi i els
resultats anteriors es mantenen amb els seus hashes; l’aprovació posterior
no inventa una prova nova ni acredita el hosting.

## Alternatives i límits d’execució

Es rebutja eliminar el guard, habilitar DROP genèric, usar `migrate()` amb
seeds, executar SQL autònom per esquivar el registre, ometre migracions,
reanomenar objectes per evitar les proteccions o reconstruir les BD buidant-les.
Afegir una segona restricció no amplia la primera; un trigger amb un nom
nou no substitueix el cos existent. La via aprovada conserva la successió
canònica i el registre natural després de les postcondicions.

**Aquest acord no autoritza l’agent a executar SQL, inclòs SELECT, sobre les
BD reals.** L’aplicació posterior correspon a l’operador i al pla revisats.
No autoritza producció, desplegament, activació del circuit fiscal ni merge
a `main`. L’activació o acceptació de serveis i les condicions efectives del
hosting continuen sent passos separats.

**Estats:** DOCUMENTAT i ACORDADA l’excepció acotada. IMPLEMENTAT/PROVAT segons
els rebuts del build immutable ja qualificat; aquest acord no els amplia.
APLICAT A DEV / VERIFICAT AL HOSTING / DESPLEGAT / MERGED: NO.
