# DEC-UC118-CONTACTE-DOCUMENT-TIPAT-2026-11-03-02

**Estat:** ACORDADA expressament el 03/11/2026 per la responsable de PrisMa.
**Abast:** WEB, alta grup/centre escolar (UC-118), llegat `respGrups`,
amb frontera explícita envers UC-016/UC-088/UC-091 i PAY/SIF.

## Petició i motiu

La responsable mostra que el contacte d'un grup només disposa del selector
«NIF/NIE / Altres», quan la inscripció ordinària ja admet
DNI/NIF, NIE, passaport, document d'identitat estranger i altre document
acreditatiu, així com país emissor del document. Pregunta si aquest camp
també és important per al pagament; després d'explicar la separació entre
contacte, pagador i destinatari fiscal, ordena explícitament «fes».

La dada del document del contacte s'ha de validar i conservar amb el tipus
i país emissor declarats. **La classificació documental acadèmica/de
contacte NO és una identificació fiscal automàtica.** Abans de crear un
intent de pagament, PAY exigeix continuar confirmant per separat qui paga
i qui rep la factura; no es pressuposa que sigui el contacte.

## Regla aprovada

1. WEB de GRUP mostra els cinc tipus documentals de la inscripció ordinària,
   en l'ordre tipus → número → país emissor → telèfon. DNI/NIF i NIE
   requereixen emissor ES no editable; els altres tipus permeten
   un codi ISO-3166-1 de país emissor explícit, validat amb el catàleg
   UC087 existent.
2. Centre escolar conserva el camp CIF, amb un tipus `CIF` i emissor `ES`
   tipats explícitament. No convertir el CIF en DNI de l'alumne.
3. El servidor valida el document abans de preparar el grup; el tipus i
   emissor s'afegeixen al final de `dadesContacte[0]`, sense alterar
   les nou posicions històriques. El hash comercial ja conté
   `dadesContacte`; canviar document després del resum obliga a
   tornar a confirmar.
4. Per a les matrícules noves, persistir `TIPUS_DOCUMENT` i
   `PAIS_EMISSOR_DOCUMENT` amb el document normalitzat de `respGrups`,
   dins la mateixa transacció UC-118 que l'alta de participants. Ampliar
   `respGrups.DNI` a mínim VARCHAR(30) per no truncar documents estrangers.
   Les columnes noves són NULL per a registres històrics, **sense inferir
   retrospectivament tipus ni país**.
5. L'esquema es valida per lectura `information_schema` abans de
   reservar IDPAG, acceptar SMTP o escriure una alta. Si falta la
   migració, **fallar tancat** (`UC118_CONTACT_SCHEMA_MIGRATION_REQUIRED`).
   La migració és preparada i versionada, **no executada** en aquest
   lliurament; requerirà autorització operacional, còpia prèvia,
   InnoDB i prova real sobre `web_dev`.
6. El pagador/beneficiari/receptor fiscal es declara i confirma de
   forma independent a la pantalla PAY existent. No copiar el tipus
   acadèmic directament a l'XML AEAT, no deduir que el contacte és
   propietari del mitjà de pagament, ni substituir la comprovació UC088.

## Alternatives descartades

- Mantenir l'opció genèrica «Altres»: perd classificació i país.
- Arrossegar DNI o país del contacte directament a factura o pagador,
  sense verificació ni confirmació: viola la separació de subjectes.
- Retallar passaports a l'amplada històrica DNI VARCHAR(10).
- Afegir les columnes sense preflight o backfillejar les files antigues
  com si es conegués el tipus: dades inferides falsament.
- Reutilitzar la categoria fiscal IDOtro per al document acadèmic:
  els dos règims no són equivalents.

## Implementació i evidències

- `web/app/inc/Uc118GroupContactDocument.php`: normalització server-side.
- `web/app/DescompteGrup.php`: selector, resum, hash, validació al
  POST final i registre responsable.
- `web/public/js1619773569/mostrarDescompteGrup.min.js`: selector,
  validacions i POST de contacte tipat fins a la sessió.
- `web/public/ajax/mostra_dades_curs_i_grup.php`: validació a la
  frontera del pas 4.
- `web/app/inc/Uc118GroupContactSchemaGuard.php` i
  `web/database/migrations/2026_11_03_uc118_group_contact_document.sql`.
- CSS de grup i versió d'assets actualitzats, sense actualització Bootstrap.
- Proves pures PHP i de contracte/DOM JS preparades en `web/tests`.

**DOCUMENTAT:** aquesta decisió i el registre canònic.
**IMPLEMENTAT:** codi a PR de desenvolupament; SHA final de main a confirmar.
**PROVAT:** proves de font/simulacions locals en aquesta revisió; PHP/Node
complets sobre checkout pendent.
**VERIFICAT A WEB-DEV / MySQL8:** no.
**DESPLEGAT / MIGRACIÓ EXECUTADA:** no.

## Dependències i NO-GO

Sense migració efectiva a `web_dev` i validació d'InnoDB, el
registre d'una nova alta de GRUP està bloquejat deliberadament.
No activar pagaments ni interpretar una prova estètica com a E2E.
Els controls del receptor únic UC-088, de l'oferta UC-091, de
la traça documental UC-087, d'IDPAG i del pagament Redsys
romanen independents i vigents. La validació d'entorn diferida
continua a la issue #1368.
