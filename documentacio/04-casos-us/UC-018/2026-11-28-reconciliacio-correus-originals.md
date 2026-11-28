# UC-018 · Conciliació dels correus originals (28/11/2026)

Seguiment #2025, #2036 i #722. Decisió ja aprovada [DEC-WEB-INSCRIPCIONS-SMTP-UNIFICAT-2026-11-13-01](../../../00-control/01-governanca/DEC-WEB-INSCRIPCIONS-SMTP-UNIFICAT-2026-11-13-01.md): adreces internes @formacio, transport WEB.params i sis correus originals. La correcció no crea una política comercial nova.

- Els quatre destinataris interns divergents del SIF ara coincideixen amb WEB/PAY. Gmail i alumne no canvien.
- El claim signat incorpora codi de missatge i SHA-256 del destinatari que rebrà el mateix MailSMTPComvive. Es comproven sota el lock de la fila abans de passar de PENDING a SENDING; no es desa el correu en clar. Els controls de redirecció QA del transport continuen independents.
- Es conserven UUID, claus idempotents, textos, remitents, sis notificacions, credencials i consum original. Les files històriques amb hash antic es reutilitzen amb la seva identitat immutable, però un PENDING divergent no s'envia; revisió manual sense reescriptura ni segon outbox. SENT no es reenvia. No migrar automàticament.
- Actualització coordinada WEB/PAY i SIF necessària: el claim antic sense metadades es rebutja. No desplegar parcialment.
- Proves: regressió d'integració ampliada (sis hashes, replay, bloqueig de destinatari històric); comprovació estructural dels sis factories i dels dos hashes previs del manifest. PHP/MySQL/HTTP/SMTP no executats.
- La correcció no acredita que el contingut complet del formulari reenviat coincideixi amb la matrícula persistent; revisió d'escapament, dades server-side i error SMTP després de consum continuen pendents a #2036/#722.
- UC-017: plantilla OK i targeta privada ja candidates a #2032; KO #2035, reserva i còpia gestió no resolts per aquesta PR. Cap merge, FTP, flag, DDL, SMTP real o desplegament.

DOCUMENTAT / IMPLEMENTAT EN BRANCA / PROVES NATIVES PENDENTS / NO VERIFICAT / NO DESPLEGAT.
