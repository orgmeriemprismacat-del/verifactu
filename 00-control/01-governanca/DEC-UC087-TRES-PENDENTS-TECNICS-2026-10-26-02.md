# DEC-UC087-TRES-PENDENTS-TECNICS-2026-10-26-02

26/10/2026. Encàrrec de continuació tècnica; no és una nova regla d’identitat o fiscalitat.

## Origen i interpretació acotada

Després del lliurament de #1307, la resposta de l’agent identifica tres pendents: consumidor GRUP legacy, composició comercial PACK i capacitat SIF de 20 caràcters. La responsable respon literalment «fes». Es tracta com a encàrrec de preparar aquestes tres correccions de codi a la mateixa PR #1307. S’ha demanat un aclariment opcional de l’abast; aquesta interpretació es basa en «fes» i el seu context, no en l’absència de resposta ni en una aprovació de política nova.

1. PACK: exigir una lectura completa del conjunt seleccionat abans d’efectes; mateix SQL, filtres, ordre, mínim de cursos i preus.
2. SIF: preparar suport físic acadèmic fins a 30 sense truncar. Migració nova, no executada; guard de capacitat abans de nous INSERT. La facturació continua NIF9/IDOtro20, IDOtro OFF i receptor separat. No modificar elegibilitat, identitat ni snapshots existents.
3. GRUP: reparar la confirmació acadèmica amb una lectura privada vinculada al token original emès i al journal confirmat. No restaurar desxifrat CBC amb IV no autenticat; el token legacy es tracta com bearer opac amb coincidència binària exacta del registre. No crear intents, credencials gp2 o controls nous de pagament. Confirmació fiscal i pagament continuen al front propietari.

Les correccions són selectives sobre el codi actual, sense absorbir ni duplicar les branques propietàries #1006/#856/#1096/#976. Es contrasten els seus SHA i es conserva la resta del contracte.

## Límits preservats

No nova identitat composta (#1314), username Moodle o revisió física del document. No canviar el receptor per cobrament UC088. No executar PHP/Node natius, lints, MySQL/SQL/HTTP/navegador, SMTP, Redsys/AEAT, DDL, secrets, flags, FTP, merge a main o desplegament. Les proves natives/d’entorn continuen expressament ajornades. El suport de codi i la verificació operativa són estats separats.

Baseline de la petició: fdb63b80c817f4620f36345b3b9e535139e92606. Main reconsultat cf062bcf0260d551f0c0f2d6dfd4471adfbc718c, incorporat només a la branca amb merge a598476ad0fe62c4c68b92a1fd67385a87045c71. Les autoritzacions UC008/UC054 del nou main no amplien les d’UC087.

DOCUMENTAT abans de la implementació. Implementació, proves de font/JS, pendents d’entorn i commits s’actualitzaran al dossier UC087. Cap GO operatiu derivat d’aquest encàrrec.

Execució acotada registrada al [dossier UC087/38](../../documentacio/04-casos-us/UC-087/38-tres-pendents-pack-grup-capacitat-sif-2026-10-26.md): codi `ed47df4becd1542c22854cdd368171d625e1c83d`, tres lots implementats a la branca. Tretze suites V8/fonts/models i nou comprovacions Python; cap prova nativa, BD, DDL, main o desplegament. Fiscalitat/identitat i fronts propietaris pendents conservats.
