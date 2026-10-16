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
