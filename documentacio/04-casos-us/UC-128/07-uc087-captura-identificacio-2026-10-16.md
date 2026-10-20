# UC-128 / UC-087 · Captura i preflight d'identificació fiscal

**16/10/2026. Pare d'aquest lot #945: 06b8515994f54e8af0fc84c29173d2bcc098867e.** Main ac7ca979e6e9019bf425f60054038c9f60a8b6d4. Continuació UC-087 aplicada a la PR propietària; cap confirmador competidor a #942.

- Preservats els guards Unicode i totes les proves publicades pel front UC-128 durant aquesta sessió. La fase mínima i el transport INTRA #944/#852 no es reobren com a codi absent.
- Quatre formularis afegeixen captura condicional de tipus i país emissor, resum escapat i recuperació editable. No hi ha JS nou ni canvi de CSP.
- CourseBillingConfirmation i CourseBillingConfirmationPolicy consumeixen el mateix normalitzador pur UC087. Metadades a sessió, nonce i confirmació signada; país documental independent del domicili; passaport no es converteix a majúscules ni perd separadors.
- NIF espanyol explícit amb domicili FR admès; domicili estranger sense tipus → 422. IDOtro OFF → revisió abans de consentiment/intenció, mai país inventat o cobrament fictici.
- Promoció exacta i petita de les dependències de #942: guard i catàleg a SIF; els mateixos dos fitxers més SifException al canal WEB/PAY separat. La prova de paritat detecta divergències. No require entre servidors, cap còpia massiva ni secret.
- Les metadades modificades no reutilitzen una intenció congelada: el comparador estricte existent ara les conserva i les compara també.
- Prova amb entrada real RedsysCoursePaymentIntentService, inicialització omesa i PDO tripwire: els errors UC087 arriben abans de qualsevol servei de dades/intenció. Nominal complet d'intenció NO EXECUTAT.
- **180 casos PHP PASS**, dels quals **32 nous UC087**, preservant els 148 anteriors; **104 comprovacions de render PHP PASS** (88 anteriors + 16 de metadades), **4/4 contracte CSP** i node --check. Lectura/autorització/BD de render doblats; tokens/sessió/confirmadors reals. **36 lint PHP PASS** del snapshot focal; no tots són fitxers modificats.
- Control negatiu amb els dos confirmadors del pare: el nou test falla perquè perd id_type. No és un error d'entorn.
- Log i manifest: [2026-10-16-connexion-pay.json](../../05-proves-i-evidencies/UC-087/2026-10-16-connexion-pay.json).

**SUPERADA PARCIALMENT** la falta de captura/transmissió/preflight indicada als dossiers previs UC087. El suport de representació no aprova la validesa fiscal dels documents. El nou selector és condicional; ES manté el contracte anterior i no requereix país emissor per a NIF.

**Límits:** gate internacional OFF en entorns; no habilitació comercial. #856 ha de revalidar claus/agrupacions abans d'internacional; operadors UC004 estrangers i validació fiscal/NIF semàntica no es donen per resolts. Transport HTTP HMAC, MySQL, Redsys, documents, AEAT/SMTP/hosting i E2E NO EXECUTATS. Sense merge/rebase, deploy, FTP, migracions, dades reals ni flags.

La fase mínima UC128 continua implementada en candidates; UC087 global parcial. Aquest lot no substitueix els dossiers 06 o els antecedents més enllà del tram d'identificació especificat.


## Addenda UC-087 · Validació de documents invisibles (16/10/2026)

**SUPERADA PARCIALMENT** la incidència UC087-IDOTRO-WHITESPACE-01 com a codi en la PR propietària (no a main). Amb el guard canònic #942 corregit, s'han sincronitzat exactament `sif/src/Service/FiscalRecipientIdentificationBoundary.php` i `web/inc/uc087/FiscalRecipientIdentificationBoundary.php`: blob compartit **33ebfedaddca438fd23169f72bd800b370953c93**. Publicacions `153929fb24fcaebc90579969ff166af69e3ccd9b` i `eff55b7389fc22a39b3233f5d95f423377832242`. La paritat anterior continua exigida; no es crea normalitzador rival.

`web/tests/uc087_checkout_identity_test.php` afegeix **12 comprovacions preparades** de documents IDOtro amb només U+00A0/U+2003/U+202F o barreja, al confirmador WEB, política SIF i servei d'intenció (commit `62b48c710be0756014b2c97bb293236764d6fe40`). Workflow #945 estès amb lint dels dos guards i el runner (`811cb079b358fa4789748017817460984a9cfa93`). **NO EXECUTAT** en aquest HEAD: suite completa WEB/PAY, HTTP/BD/E2E i CI sense evidència de passos, no reutilitzar PASS de HEAD històrics.

La prova **52/52 PASS** és només del runner canònic #942 sobre classe exacta amb SifException/CountryCatalog doblats (veure [evidència exacta del front principal #942](https://github.com/orgmeriemprismacat-del/verifactu/blob/49f8792617df491ca198fa0d97df687062d01a05/documentacio/05-proves-i-evidencies/UC-087/2026-10-16-guard-idotro-52-pass.md) a #942). No prova aquesta captura/nonce ni autoritza activar IDOtro. Gate real OFF, resta d'UC-128 i contracte internacional pendents d'integració, validació i proves d'entorn. Cap merge, FTP, DDL, deploy ni flag.


## Addenda posterior UC-087 · Formats Cf (16/10/2026)

**SUPERADA PARCIALMENT per aquest increment** la fotografia anterior del guard `33ebfed...`. El guard compartit **actual** de #942/#945/#880 és el Git blob **18baaabd999c65a31ad5f10d9cb248bd982a3b3b**; les còpies SIF i WEB de la PR #945 s'han rellegit després de publicar, amb els commits **693d8054dfd861a0f21345c8a4cfd955e180e9ed** i **d4d174144ce21b06f93c1481760f01ea4540e23b**. Aquest delta rebutja caràcters invisibles de format Unicode Cf (ZWSP, BOM, controls bidi), sense introduir una política fiscal de documents.

`web/tests/uc087_checkout_identity_test.php` afegeix **15 comprovacions noves** (commit **0970af0fe113486c4a90fa21529675601efd0c3f**) de recepció WEB, normalització SIF i entrada real d'intenció amb PDO tripwire. Les 12 comprovacions del lot anterior romanen. **NO EXECUTAT** aquest runner complet al HEAD nou; el resultat de **67 PASS** correspon exclusivament al runner de guard canònic #942 amb auxiliars doblats, documentat al [dossier 08 font](https://github.com/orgmeriemprismacat-del/verifactu/blob/d9449576f31b22c8a8bfd0ef98ef789015fd6198/documentacio/04-casos-us/UC-087/08-controls-format-invisible-2026-10-16.md). Sense merge, flags, BD, FTP ni desplegament.
