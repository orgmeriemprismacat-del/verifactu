# EXEC-UC035-DESENVOLUPAMENT-2026-10-28-03 · Dependència d'auditor temporal

## Autorització i correcció d'abast

Continua el mateix encàrrec exprés de la responsable: **«completa la implementacio fins a donar el cas d'us com a DESENVOLUPAMENT COMPLET»**, amb UC035 i les dependències que intervenen en el recorregut. No és una autorització de merge, desplegament, FTP, DDL d'entorn, concessió real d'accessos o activació de flags.

**SUPERADA PARCIALMENT PER aquesta continuació** la conclusió de l'[EXEC-02](EXEC-UC035-DESENVOLUPAMENT-2026-10-28-02.md) que deixava UC045/059 com a codi absent. La revisió addicional no ha trobat una PR propietària ni una decisió que impedeixi desenvolupar la dependència. L'etiqueta històrica DISSENY acredita absència, però no és un bloqueig d'autorització. No es declara completa UC035 retallant-ne l'actor auditor.

Es conserva el desenvolupament intern publicat a `9fd69e3260cf097bd7bc4fd3d909aff67f48db13` i se n'amplia la mateixa candidata #1394. El nou tall de main revalidat és `e1a7f3bd9f0777b942e5a7e2bafba02af0bb6c6b`; els avenços integrats d'UC128 i UC031 es preserven.

Revalidació final addicional: `94a80d08f6ea42491c2eeb2452df22e2c1f03a6f`, amb UC007/053. Cap font runtime invocada d'UC035 ni manifest afectat en aquest delta; registre i README preservats. Reconsulta abans de publicar: `d459ac45a1407994ea21a64aa3b97f054659518d`, amb 26 canvis exclusivament documentals i sense delta runtime/manifest respecte del tall anterior. Es preserva el registre canònic final. La rebase de la branca pròpia conserva els commits antics a `archive/uc035-v2-20261028` i no modifica main ni constitueix merge de la PR.

## Concreció tècnica de les regles existents

La dependència mínima del recorregut UC035 implementa concessió, llistat, caducitat en cada petició, revocació versionada i consulta de l'historial real. Reutilitza el compte Intranet, la sessió revalidada, el menú canònic, l'HMAC intern, el journal antireplay i `sif_audit_event`. No crea comptes ni amplia rols efectius.

- Beneficiari existent comprovat pel servidor Intranet, amb comparació literal d'identitat i rols actuals; l'atestació viatja dins el cos signat. El navegador no pot aportar-la.
- Gestora diferent del beneficiari, autoritzada per la intersecció de les llistes de gestió, lectura interna i lectura AEAT.
- Recursos exactes: entre 1 i 100 UUID de factures existents, immutables i sense wildcard. La concessió de registre no atorga drets PDF UC080 ni paquet UC037/084.
- Interval UTC explícit, límit màxim de durada configurat sense valor implícit, lectura i exportació separades.
- Secret aleatori independent de 32 bytes, mostrat una vegada després del commit; només SHA256 a la taula de grants. No reutilitza payment_link, token d'alumne o contrasenya.
- Unicitat de REQUEST_ID i de l'autorització equivalent; cap reemissió del secret en una repetició. Resposta perduda: llistar/revocar i tramitar una concessió diferent si cal.
- Cada cerca, continuació, història, detall o exportació revalida el grant i el seu abast. Un grant explícit invàlid mai no recupera automàticament el rol intern global.
- La lectura parcial filtra abans de LIMIT i usa ancoratge propi; no exposa el cap global ni permet la comprovació global. La integritat local dels registres autoritzats continua disponible.
- L'auditoria d'accés conserva els recursos tècnics seleccionats i la concessió/versió; l'historial restringit a la gestora permet revisar consultes, exportacions i denegacions.
- Concessió i revocació escriuen només les taules d'autorització i el journal. Cap factura, registre, pagament, cua, intent, outbox o correu es modifica.

La revocació es serialitza amb les lectures admeses mitjançant lock del grant fins al commit del journal. El venciment es comprova en entrar i de nou abans de l'auditoria: cap petició nova o pàgina posterior s'admet després del termini. No es promet retirar una resposta ja admesa ni bytes ja descarregats.

## Alternatives descartades

- Deixar el codi necessari pendent només perquè la fitxa anterior era DISSENY.
- Simular l'auditor extern afegint-lo a l'allowlist interna global.
- Confiar en UUID, token de PDF, flag del navegador o rol guardat sense revalidació.
- Fer que la caducitat depengui d'un worker, o que la revocació només amagui botons.
- Atorgar nous rols, executar DDL o distribuir credencials reals per acreditar el desenvolupament.
- Convertir aquest canvi en implementació general de tots els consumidors UC045/059/080/037/084.

## Certificació i límits

El [contracte del recorregut complet](../../documentacio/04-casos-us/UC-035/07-acces-auditor-i-complecio-2026-10-28.md) i les proves identifiquen què està desenvolupat en la candidata. La [DEC-GOV-UC-DEV-2026-10-16-01](DEC-GOV-UC-DEV-2026-10-16-01.md) exigeix codi i dependències integrats a main per a la **certificació canònica** de desenvolupament. L'encàrrec actual manté la prohibició expressa de merge: completar i publicar la implementació no modifica aquest permís.

La configuració, els comptes i permisos reals, MySQL/concurrència, navegador real i hosting continuen separats. Es respecta l'ajornament exprés de l'entorn: completar la compra, pujada del codi per la responsable i accés posterior; no es demanen credencials ara.
