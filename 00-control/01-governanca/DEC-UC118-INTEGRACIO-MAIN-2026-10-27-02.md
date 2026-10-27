# DEC-UC118-INTEGRACIO-MAIN-2026-10-27-02

**Estat:** ACORDADA EXPRESSAMENT. **Data:** 27/10/2026. **Responsable:** titular del projecte PrisMa.

## Origen i decisió

1. La responsable determina que la validació d'entorn queda ajornada: «LA VALIDACIÓ ESTA AJORNADA I MARCAHO EN UNA ISSUE».
2. Ordena reconciliar els dos fronts i completar la implementació: «RECONCILIA I completa la impelementacio fins a tenir-lo en l'estat DESENVOLUPAMENT COMPLET».
3. Autoritza integrar el codi complet: «SI LA IMPLEMENTACIÓ ESTA COMPLETA INTEGRA-LA AL MAIN».
4. Reitera l'encàrrec de reconciliar i completar en el missatge actual.

S'autoritza **només la integració de la implementació de codi reconciliada** d'UC-118 a main, sense esperar les proves ajornades registrades a l'[issue #1368](https://github.com/orgmeriemprismacat-del/verifactu/issues/1368). La instrucció no autoritza desplegament, operació real, canvis de preus, nous responsables fiscals, DDL, activació de flags ni alteració d'altres UC.

## Abast exacte i regles que es mantenen

Alta pública WEB de **GRUP d'un curs/edició**, entre 3 i 500 persones en el canal actual, amb representació segura dels documents acadèmics, preu/edició autoritatius, confirmació explícita GET→POST, CSRF/HMAC, idempotència, journal d'acceptació, recuperació de només lectura i correus **síncrons només post-COMMIT** amb estats d'incertesa.

La quota acceptada es verifica amb **saldo SIF bloquejat** abans del primer DS_ORDER, en el propietari fiscal UC-016. Conservar els guards existents UC-087, UC-088, UC-107 i UC-130; no importar els seus executors de branques antigues.

**Sense regla comercial nova:** trams `CURS/MES` amb solapament/ambigüitat es rebutgen en lloc d'inventar prioritat. El canvi posterior de la política de trams requereix una altra decisió. L'outbox asíncron NO forma part d'aquest tancament: les notificacions síncrones tenen estat `PENDING/SMTP_ACCEPTED/REVIEW_REQUIRED` i no reintenten incertesa automàticament.

**Fora d'abast:** editor Intranet multicurs UC-130, cobrar/facturar fora de l'orquestrador UC-016/UC-088, modificacions postcobrament, migracions i configuració d'entorn.

## Alternatives descartades

- Fusionar en bloc #1370 o els seus 200+ commits divergents de main: substituiria manifest i lògica d'UC-080/111 i altres UC.
- Copiar l'escriptor SIF de la branca UC-016 antiga: podria introduir dependències no integrades de UC-088/130.
- Fer passar tests ajornats o controls estàtics per aprovació funcional/E2E.
- Posar en funcionament pagaments o SMTP per completar la revisió.

## Candidata i traçabilitat

Repositori `orgmeriemprismacat-del/verifactu`, origen main `bb9437827a3a8c3df985efeb6b63c31231320f07`.

- WEB i SQL preparat: `b2486c879cf884a960a0f7505d21ac189f06aac6`.
- SIF UC-091 i connector preservant el servei propietari de main: `504bf8cafb5ff82ac8ce2249a197e66a4a9747ac`.
- 32 proves WEB versionades, **no executades**: `aefb25c45fab97866d39de94a4300556ed740afb`.
- Manifest unit amb main sense perdre cap ruta i gate WEB+SIF: `9cf995780e401f4f59af230baaa924a898d21a49`.
- [Dossier tècnic](../../documentacio/04-casos-us/UC-118/README.md) i [evidència estàtica](../../documentacio/05-proves-i-evidencies/UC-118/2026-10-27-main-selective-static.json).

Els **25/25 predicats estàtics** sobre nou fitxers GitHub versionats són controls de codi font, **no proves PHP/Node ni MySQL/HTTP/SMTP/Redsys/AEAT**. Validació ajornada exclusivament a #1368.

**Estats independents:** DESENVOLUPAMENT COMPLET EN CANDIDATA, QA AJORNADA, integració a main només després de registrar el SHA de fusió real, desplegament NO. Mai inferir un merge pel títol de la PR.
