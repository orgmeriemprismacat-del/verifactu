# UC-058 · ordre de claus JSON al correu de rebut manual (26/10/2026)

## Defecte i abast
A main `175bb506144a2b13223f310a83e5a79e8eb4536f` i #1221 `733330015f3348df2d0b10738e2cb5e77932d77d`, `ManualCourseReceiptMailComposer::prepare` compara el payload decodificat amb `$storedPayload !== $plan['payload']`. La identitat estricta d'arrays PHP inclou l'ordre de claus; un objecte JSON amb les mateixes claus, tipus i valors en un ordre diferent pot ser rebutjat abans del claim. El bootstrap versionat declara `notification_outbox.PAYLOAD_JSON JSON NOT NULL` (blob `aa50acd6de91de4f9d66e9c2166c16cbff257e6c`). No s'ha reproduït una lectura MySQL ni una incidència de hosting; el cas de reordenació s'ha incorporat com a regressió pendent.

## Correcció al mateix front #1221
Composer original `c42f31dd923317fb47e95155cd94b086f9b06003`, idèntic a main i candidata. Normalitzar només l'ordre de claus amb `ksort(..., SORT_STRING)` en còpies locals del payload pla, després conservar comparació estricta `!==`. No hi ha conversions de tipus: id_insc string vs integer, import numèric vs decimal textual, camps absents/addicionals o contingut alterat continuen rebutjats. Ni es modifica la fila persistent ni es canvia destinatari, plantilla, idempotència, claim, transport o cap productor fiscal.

No s'utilitza igualtat laxa ni s'ordenen llistes o valors. L'esquema actual és pla; si en el futur incorpora objectes/llistes imbricats, aquest contracte requereix revisió explícita.

## Regressions preparades
S'amplia el runner existent `sif/tests/run-uc002-manual-notice-offline.php`, original `6c218455e7f1ea4a4635950c6f650306f10f7a3c`, sense substituir cap cas anterior:
- Objecte amb ordre invers: mateixa preparació per rebut ordinari i fracció, en PENDING i SENDING.
- Rebuig de sis variants de payload per cada tipus de rebut: camp absent, addicional, import canviat, import numèric, ID textual i valor imbricat inesperat.
- Worker en dry-run amb objecte reordenat: SIMULATED_READY, sent=false, cap COMMIT/rollback ni transport.

Ordre de validació futura: `php sif/tests/run-uc002-manual-notice-offline.php`; després recorregut amb JSON natiu MySQL8 i pre/postclaim quan es reprengui #1239.

## Evidència i límits
7/7 predicats JS/V8 de revisió estructural executats: comparació antiga eliminada, dues ordenacions de claus presents, igualtat estricta preservada, absència de SQL d'escriptura al composer, noves regressions preparades i resta del composer byte-idèntica. Això **no executa PHP ni acredita el comportament del runner**. El runtime actual no té PHP CLI disponible; tampoc s'ha instal·lat ni s'ha revocat l'ajornament #1239. Proves natives, lint, MySQL, concurrència, HTTP i SMTP **NO EXECUTATS**.

Consultats AGENTS, registre/protocol i DEC-UC002-023-047-058-INTEGRACIO-CONJUNTA-2026-10-24-01. Correcció d'equivalència de representació, sense política funcional/fiscal nova. No modificar original/codi-drive, manifest ni el recuperador propietat #1218.

## Estat i pendents
DOCUMENTAT i IMPLEMENTAT EN BRANCA #1221; PROVAT funcionalment/VERIFICAT EN ENTORN/DESPLEGAT: no. El pendent de recuperació WEB → resum UC-047 → encolament UC-058 continua al front #1218, mateix HEAD `cefd4e74bcc10a0613b268476dbf0729490764bc` consultat en aquesta continuació. No s'ha fet merge, desplegament, DDL, activació de flags, cap CHARGE/F1 ni enviament real. Preservar 503/410 i incertesa SMTP SENDING sense reenviament automàtic.
