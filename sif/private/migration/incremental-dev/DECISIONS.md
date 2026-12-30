# Contracte de decisions privades

decisions.json es lliura buit. Omplir només les decisions que tenen font comprovada. Un camp proof és el SHA-256 hexadecimal en minúscules d'un justificant privat. El panell torna a calcular el hash dels bytes. El hash protegeix la integritat, la validació del contingut correspon a la revisió funcional. No utilitzar justificants inventats ni marcar approved en bloc. Per preparar còpies amb el nom esperat en una carpeta privada hi ha aquesta eina local.

    python motor/evidencia.py evidencies fitxer1 fitxer2

Els imports són cadenes decimals en euros, sense separador de milers. Els imports dins de funds són cèntims enters. Els identificadors de registre són enters positius. Els exemples de noms i tipus són orientatius i no constitueixen una autorització d'aplicació.

## rows

Objecte indexat pel token de revisar.jsonl. Cada valor conté approved igual a true i proof. El token identifica les quatre fotografies de la fila. keep igual a true conserva DEV. fields és una llista de noms de camps d'origen que cal recuperar en un conflicte. La clau primària, identitats protegides de matrícula i factures preexistents no es poden reescriure. extra pot informar TIPUS_DOCUMENT i PAIS_EMISSOR_DOCUMENT en una alta acreditada de respGrups. També pot informar TIPUS_DOCUMENT, PAIS_EMISSOR_DOCUMENT o USOC_PAYMENT_MODEL en una alta de matrícula amb dades explícites. El fitxer de revisió mostra els camps, no els valors personals. Les dades es poden consultar localment a la taula files de la SQLite per base, taula i clau.

Les altes i canvis ordinàries sense conflicte es proposen directament. Només s'apliquen si s'autoritza explícitament el pla. Els registres d'inscripcions i altes d'històric administratiu requereixen també l'evidència individual. Una fila ja acceptada pot ser necessària per generar la proposta d'una altra fase.

## pricing

Llista de grups. Cada element requereix approved, proof, idpag, type, total i members. type admet CURS, PACK o GRUP. Per a PACK afegir pack amb l'ID_PACK. Per a GRUP afegir payer amb l'ID de respGrups. Cada membre conté student, base, discount, kind, code, mode i, si escau, pct i promotion. Els valors kind, code i mode han de correspondre als literals aprovats del model WEB instal·lat. Per a afiliació USOC, substituir kind, code i mode per affiliate amb l'ID de descomptes de tipus 4. No convertir en afiliació un curs finançat. Es compara el net de cada membre amb A_PAGAR i es verifica el grup complet.

## invoices

Objecte indexat per id de gestio.factures en format de text. Camps de cada decisió:

- approved, proof, source amb el resum de fila que mostra revisar.jsonl, entity amb l'entitat exacta, issuer amb nif i name verificats, country, type i before. before val 0 o 1 i és independent d'E_FACT. students és la llista completa d'ID de matrícula amb relació acreditada. Pot ser buida per a un document independent sense cobertura anticipada.
- totals té import_base, taxable_base, total, iva_regim i els altres imports fiscals aplicables. Per EXEMPT cal exemption_reason acreditada. lines és la llista ordenada de línies amb concept, quantity, unit_price, import_base, taxable_base, total, iva_regim i classificació fiscal acreditada. S'admeten els camps fiscals i de descompte reconeguts per HistoricalInvoicePayloadBuilder. No s'infereix l'impost d'un import. La suma i el receptor es contrasten amb l'original.
- Per a R, rectifies conté una entrada per original amb invoice, mode S o I i reason. Per a A no s'adjunta. document és opcional, amb type PDF o XML, path relatiu al directori vault i hash SHA-256. Només per a material privat existent.
- Si l'alta administrativa encara no està acceptada, la primera passada marca FALTA_GESTIO. Incorporar la decisió de fila i regenerar el pla. Els casos de número no canònic queden per a resolució documental.

## bridges

Objecte indexat per ID original. Inclou approved, proof, family, uuid, document i method. family correspon a la referència de GESTIÓ DEV, no a una referència anterior que s'hagi desdoblat. uuid és l'UUID ja cobert o null quan el mateix pla crea primer la factura. document i method corresponen al tipus i forma de pagament documentats de WEB. El panell exigeix cobertura, família, línies, import i existència de matrícules. Si el pont ja existeix amb dades diferents, atura el lot.

## events

Llista ordenada per dependències. Cada fet té kind, ref estable, approved i proof d'una evidència individual diferent. No reutilitzar el mateix justificant per crear moviments independents. Una ref de Redsys ha de preservar els zeros inicials. No introduir cap secret. Els noms exactes dels camps són els següents.

| kind | Camps específics |
|---|---|
| CHANGE | origin i target amb les dues matrícules del mateix alumne, fee_hint opcional. Registre documental, sense conciliació automàtica. |
| CHARGE | method REDSYS o TRANSFERENCIA, settled true, amount, date en format YYYY-MM-DD HH:MM:SS, idpag i parts. Cada part requereix invoice amb l'ID administratiu, line amb l'ordre de línia, student i amount. |
| TRANSFER | origin, target, amount i funds. El traspàs conserva procedència i no crea un altre CHARGE. |
| EXIT | origin, amount i funds per a una sortida no retornable acreditada. |
| CREDIT | origin, original, rectifier, amount, funds i holder amb holder_type, holder_name, holder_nif_cif i opcionalment holder_id. |
| REFUND | Els camps de CHARGE amb una sola part assignada a la rectificativa, i també origin, original, rectifier, beneficiary amb el NIF acreditat i funds. Només per a una devolució efectivament liquidada. |

origin i target són ID de matrícula. original i rectifier són ID de gestio.factures. funds és un objecte que associa cada UUID de moviment d'origen amb els cèntims exactes que consumeix el nou moviment. Si el cobrament d'origen encara no existeix, primer cal completar i conciliar el seu lot i recuperar els UUID reals. No es creen identificadors ficticis. Les decisions de saldo i devolució de la v3 es restringeixen a titulars coincidents i rectificatives negatives sense sortida prèvia. En cas de diversos receptors o titulars diferents, falta de liquidació, rectificatives per substitució amb saldo positiu o devolucions parcials successives, el circuit especialitzat ha de resoldre el cas. No dividir artificialment un mateix rebut.

## Proves reproduïbles

    python tests/test.py
    python tests/pipeline.py
    php tests/test.php

La prova PHP és autònoma per a controls bàsics i el doble PDO. També comprova el constructor i el validador del projecte si SifException.php, HistoricalInvoicePayloadBuilder.php i PaymentPayloadValidator.php es troben al mateix directori de proves. En la verificació local s'han carregat aquestes classes de main com a dependències temporals. No cal copiar-les al panell de desplegament.
