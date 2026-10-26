# DEC-UC088-RECEPTOR-CHECKOUT-2026-10-26-02 — receptor indicat al checkout

**Estat: ACORDADA per la responsable, 26/10/2026.**

## Aprovació i regla exacta

En continuar el pendent UC088, s'ha preguntat quina regla s'aplica quan el
receptor fiscal és diferent de l'alumne. Resposta literal: «qualsevol que posin
en la pantalla de dades de facturació. En aquella pantalla al fi i al cap, per
defecte sortiran les dades de l'alumne i una opció per canviar i afegir unes
altres dades de facturació i una frase amb un avis».

Les dades inicials són les de l'alumne; el checkout autoritzat pot substituir-les
per una altra persona o entitat. La confirmació explícita de dades vàlides,
lligada a l'import i inscripcions del pagament, és el productor del receptor.
No es requereix una autorització addicional de Secretaria o un nou registre
manual de «drets fiscals». No s'infereix el destinatari del titular de targeta.
Les dades s'han de normalitzar amb UC087, congelar server-side i comprovar amb
sessió/CSRF/token i autenticació PAY→SIF, sense acceptar un boolean del navegador.

Avís implementat: «La factura d'aquest pagament s'emetrà amb les dades de
facturació que confirmis aquí. Revisa-les abans de continuar. El destinatari de
la factura pot ser diferent de l'alumne i de qui paga.»

## Substitució, alternatives i límits

ACLAREIX DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01. SUPERADA la
interpretació tècnica dels dossiers/guardes antics que exigia una verificació
addicional indeterminada abans de poder desenvolupar el productor comercial
del receptor confirmat. No es connecta l'antic writer incondicionalment bloquejat
de #856 ni es declara aprovat un CHARGE amb receptors diferents.

Es descarten duplicar una UI d'autorització de Secretaria o obligar que el
receptor sigui l'alumne. Un pagament continua amb un sol receptor; receptors
diferents exigeixen DS_ORDER/UUID_PAYMENT separats. No es canvien factures ja
emeses, assignacions prèvies ni receptors congelats d'inscripcions ja vinculades.
No és una validació externa censal o tributària i no obre IDOtro ni excepcions
fiscals fora dels gates UC087 vigents.

## Implementació i estat

Increment en branca sobre main 9755203d5 (UC087 ja integrat). Reutilitza les
polítiques de confirmació, selecció, preparació, col·lisions i referències UC088.
Nou lector de famílies SIF amb locks i productor transaccional del receptor
comercial per primer pagament, reservat a DEV/TEST amb flag OFF per defecte.
No crea intenció Redsys, CHARGE o factura; el circuit bancari per receptor
continua pendent de connexió i no es declara UC088 implementada íntegrament.

UC023, UC047, UC058 i UC087 es mantenen com a implementades; es consumeixen
els seus contractes i no es reobren per aquesta implementació UC088.
Sense merge autoritzat d'aquest nou front, activació, hosting, DDL operatiu,
SMTP, FTP, banc o AEAT reals. Proves i evidència al dossier de l'increment.
