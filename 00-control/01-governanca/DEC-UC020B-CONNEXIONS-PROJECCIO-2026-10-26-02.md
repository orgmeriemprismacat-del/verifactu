# Connexió del binder i de l'outbox UC020b

**ID:** DEC-UC020B-CONNEXIONS-PROJECCIO-2026-10-26-02. **Data:** 26/10/2026.
**Estat:** PROPOSADA TÈCNICAMENT / IMPLEMENTADA EN BRANCA PER REVISIÓ. Cap nova regla funcional/fiscal aprovada.
**Encàrrec:** instrucció expressa de la responsable «continua amb el qu queda per donar-la per implementada», preservant la prohibició inicial d'inventar elegibilitat, permisos, retenció, consentiment o fiscalitat. Autoritza desenvolupar aquestes connexions; no concedeix grants ni aprova cap provider, plantilla o activació.

## Problema i solució implementada

El binder d'import aprovat ja existia, però l'aplicació de projecció no el podia invocar: el preflight reclamava un import persistent que la pantalla no podia preparar. L'outbox també existia, però la fàbrica de l'endpoint no l'injectava.

- Nova acció `bind-approved-amount` amb la mateixa identitat signada i un **rol/grant UC020B_* propi, explícit i sense valor per defecte**. Reutilitza `SensitiveDiscountApprovedAmountBinder`; consulta la matrícula WEB i l'oferta privada autoritzada, verifica absència d'efectes econòmics i persisteix només `RESULT_DISCOUNT_AMOUNT` a SIF. No modifica WEB ni crea cap oferta de pagament. `inspect` continua sense escriptures.
- Secció privada opcional `notification` amb `template_code`, `template_version` i closure `approve_template`. Sense secció vàlida no hi ha servei de notificació. La fàbrica l'injecta exclusivament per a `reconcile-notification`, acció amb el seu propi grant; `complete/reconcile` mantenen el comportament de no encolar implícitament. El servei comprova expedient, journals DONE, rebut WEB i aprovació de plantilla per cas abans de l'outbox.
- La fàbrica exposa composició de dependències PHP de backend per provar els serveis reals. L'endpoint HTTP continua carregant el provider només del path privat fix; cap POST/JSON selecciona callbacks o fitxers.

Alternatives descartades: executar el binder des d'`inspect` (trencaria la lectura sense mutació), acceptar un import del navegador, inferir el grant comercial del rol documental, assignar una versió de plantilla fictícia o forçar `INSCRIPCIO` a `UC116_DOC`.

## Abast i límits

UC020b, SIF/PAY i Secretaria; sense DDL ni canvi de taules, UC107, UC116 o promocions. Les set closures privades preexistents continuen obligatòries; la política de negoci i l'emissor de consentiment no es donen per implementats. La idempotència del binder és la del servei existent, per expedient/import; el `request_id` de la resposta és correlació del missatge, i el journal de projecció posterior manté el seu binding durable propi.

No s'aprova cap nova elegibilitat/prova mínima, concessió de permisos, excepció de retenció, consentiment, fiscalitat o pas al checkout. La retenció UC116 de **tres mesos des de la resolució manual ja està acordada**; final de mes/excepcions continuen oberts. La verificació de tots els canals del fence i les proves d'entorn són pendents separats.

## Traçabilitat i lliurament

PR [#1317](https://github.com/orgmeriemprismacat-del/verifactu/pull/1317), codi `f85d80836d25b4a06f1bab4bf00c5b2cae9683e2`. [Dossier 63, fitxers/proves/pendents](../../documentacio/04-casos-us/UC-020b/63-binder-i-outbox-connectats-2026-10-26.md).

DOCUMENTAT / IMPLEMENTAT EN BRANCA / PROVAT OFFLINE: sí. 43 runners documentals, 59 comprovacions de fàbrica real amb PDO simulat, 27 runners Node, 46 casos UI, 15 lints i 7 controls del runner. VERIFICAT EN ENTORN / DESPLEGAT / INTEGRAT A MAIN: no. No autoritza DDL, flags, FTP, cobrament, SMTP o merge a main.
