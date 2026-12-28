# DEC-UC004-MULTILINIA-EMISSOR-EXTERN-2026-12-28-01

**ACORDADA:** 28/12/2026, Meriem demana explícitament revisar/adaptar tots els emissors externs d'evidència als selectors signats, corregir el codi pendent, fusionar a main en mode transitori i no activar flags. Continua DEC-UC004-MULTILINIA-RETORN-CONJUNT-APLICACIONS-2026-12-28-01 (#2538) i DEC-UC004-MULTILINIA-RESERVES-CONJUNTES-2026-12-28-01 (#2541).

## Font revisada i frontera de confiança

El contracte UC028 independent existia al consumidor (verificador, CLI i HTTP d'importació). La revisió dels fitxers i manifest de release identificats no troba un emissor UC028 executable. Els signadors FAC044/DIRECT d'acreditació de titularitat i d'aprovació d'anul·lació, i els importadors UC090/família, tenen dominis, permisos i contractes diferents. No convertir-los en autoritat de devolució bancària. No hi ha accés acreditat al programari extern de banc/TPV ni a la seva clau. No s'infereix ni s'acredita una devolució a partir únicament de files SIF.

## Exercici de l'acord

- `tools/uc028-evidence-attestor`: nou productor CLI **extern** a PAY, directe (banc/REDSYS), agrupat, línia nativa, línia lliure i quota USOC, incloses aplicacions indirectes múltiples. El manifest revisat conté cada assignació i selectors adjacents. Membre: reserva(s) d'expedient i lot amb imports exactes; línia/USOC indirectes: UUID d'aplicació obligatori. Redsys: cobrament original amb DS_ORDER signat. No s'ordena cap operació, no es fabriquen imports, titularitats, consentiments ni estats.
- Comparteix el verificador UC028 refactoritzat: política de clau, validació estructural i del document original, total exacte i resolució del pla sense BD. La verificació de signatura continua sent obligatòria i anterior a l'acceptació/custòdia del sobre. No ampliar els gates ni la llista de claus autoritzades.
- Separar preparació/revisió del digest canònic i signatura. Opció de signer independent extern/HSM amb Base64 canònic o Sodium amb secret file privat de l'autoritat ja autoritzada. Verifica amb clau pública pinada i validador abans de publicar fitxers per digest. Mateixa parella privada .source/.json que ja poden consumir els importadors. Publicació exclusiva i reintent immutable.
- Els emissors nous són només DEV transitori i exigeixen selectors explícits; les evidències UC028 v1 antigues continuen llegibles sense modificar-les. Mantenir la verificació de drets i reserva a PAY (no és responsabilitat del productor de documents). No crear claus, flags, endpoints ni migracions.

Alternatives descartades: signar des de PAY (trencaria independència); deduir selectors d'import i NIF o seleccionar una aplicació al vol (ambiguïtat); modificar un sobre ja custodiat (trencaria signatura i identitat). Les fonts externes sense dades aprovades o sense clau disponible queden en revisió. Amb un proveïdor extern no accessible, cal integrar el manifest al seu propi procés de revisió/signatura; el CLI és el contracte executiu, no certifica el canvi remot.

## Traçabilitat i lliurament

[Guia externa i schema d'entrada](../../tools/uc028-evidence-attestor/README.md). Codi: ReviewedRefundEvidence, PrivateAttestorFiles, issue.php; verificador UC028 i proves dedicades; inventari FAC-002/009/016/036/037/044. **DOCUMENTAT/IMPLEMENTAT:** productor i contracte. **PROVAT parcialment:** 36 comprovacions PHP WASM i Ed25519 natiu Node sobre bytes canònics PHP amb mutacions denegades; no simulació d'emissors reals. Èxit de publicació amb hardlinks i verificació PHP Sodium no disponibles en WASM; prova nativa/DEV, integració de l'autoritat independent i emissió real NV. **DESPLEGAT:** no. Cap migració nova ni modificació de configuració/flags. No GO per a devolucions reals fins a validació de l'entorn i dels emissors.
