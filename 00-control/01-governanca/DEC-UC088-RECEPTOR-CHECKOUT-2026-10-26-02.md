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

**Actualització d'implementació — PR #1346, base main `159745089`:** el
primer increment del productor intern queda completat pel circuit PACK de
selecció PAY → confirmació/nonce → API HMAC → intent independent → worker
atòmic → factures/CHARGE/fons/outbox → projecció WEB i retorn del rebut.
La instrucció expressa de continuació és «CONTINUA FINS A ACABAR LA IMPLEMENTACIO».

La selecció es vincula al hash del PACK complet i al receptor/import confirmats;
cada DS_ORDER/UUID_PAYMENT només assigna factures d'aquell receptor. Es reutilitza
el motor atòmic existent amb abast explícit, mantenint bloquejat el bypass antic.
El saldo WEB es contrasta amb SIF abans del banc. Historial ambigu, ajustaments,
receptor ja vinculat diferent o evidència bancària pendent exigeixen conciliació.
L'absència de callback no autoritza una nova ordre: caducitat i retirada amb
prova de banc continuen sota UC112, també en fraccions successives.

**IMPLEMENTAT en branca / PROVAT localment:** 15 escenaris MySQL8 amb esquema
SIF complet, HTTP/HMAC/rol/replay, concurrència, rollback i postcommit; 23 controls
PAY de selecció/nonce. [Dossier del circuit complet i evidència](../../documentacio/04-casos-us/UC-088/19-circuit-pack-receptor-per-pagament-2026-10-26.md).
**No integrat a main ni desplegat per aquesta anotació.** Flags OFF per defecte,
runtime només DEV/TEST i bases sif_dev*/sif_test*. El perímetre és PACK amb NIF
admès per UC087 i límit defensiu UC088 de 500 membres; no obre IDOtro ni modifica
altres canals o factures emeses. La comprovació tributària externa continua
separada de la confirmació funcional aprovada; no afegeix una aprovació manual.

UC023, UC047, UC058 i UC087 es mantenen com a implementades; es consumeixen
els seus contractes i no es reobren per aquesta implementació UC088.
Sense activació, hosting, DDL operatiu, SMTP, FTP, banc o AEAT reals.
