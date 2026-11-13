# UC-087 / UC-076 — Destinatari espanyol «07 — No censado»

**Estat:** implementació acotada en PR Draft; sense activació en DEV/PRE/PROD ni prova amb AEAT.  
**Font:** AEAT, *Validaciones y errores VERI*FACTU*, v1.2.2 (08-04-2026), apartats de destinatari i identificació «07».  
https://www.agenciatributaria.es/static_files/AEAT_Desarrolladores/EEDD/IVA/VERI-FACTU/Validaciones_Errores_Veri-Factu.pdf

## Decisió fiscal i de producte

- El codi **07** és un valor d'`IDType` dins `Destinatarios.IDDestinatario.IDOtro` amb `CodigoPais=ES`. No és un identificador de l'emissor ni un permís per ignorar errors de nom o NIF.
- Un NIF formalment correcte que no figura al cens AEAT pot justificar el supòsit, però el codi **1239** és genèric i **no prova** que el destinatari no estigui censat.
- Un resultat **`ACCEPTED_WITH_ERRORS`** és un registre enviat/acceptat amb incidència de correcció, **no** una fallada de transmissió ni un `REJECTED`. No tornar-lo a enviar automàticament.
- Es manté la factura original, el seu número, el PDF, les dades congelades, l'empremta i els registres fiscals anteriors. Una subsanació aprovada crea un **registre nou**, encadenat i relacionat amb el mateix identificador de factura.
- **No** s'exigeix a l'alumnat consultar el cens de l'AEAT abans de comprar. Només el tractament excepcional d'una incidència fiscal requereix revisió humana documentada.

## Abast del primer tram implementat

**Inclòs:** un registre `RegistroAlta` de factura F1/R1/R3/R4 amb identificació original per `NIF`, rebutjat per AEAT amb **1239**, resposta terminal íntegra i certificada, sense cap registre acceptat per l'AEAT per aquella identitat (`remote_presence=ABSENT`). Per a aquest cas, després de confirmar manualment la identitat i el resultat censal, UC-076 proposa una subsanació `SIN_REGISTRO_PREVIO` amb:

```yaml
Destinatarios:
  IDDestinatario:
    - NombreRazon: "Nom fiscal original verificat"
      IDOtro:
        CodigoPais: ES
        IDType: "07"
        ID: "12345678Z" # exemple sintètic
```

**No inclòs encara:** selecció de `07` al checkout, conversió massiva de 1239, via d'alta inicial de tipus 07 sense rebuig previ, substitució automàtica d'un `ACCEPTED_WITH_ERRORS`, reparació de noms fiscals o un client de consulta censal AEAT. L'única comprovació matemàtica local de DNI/NIE/NIF reconegut no demostra mai censament.

El motiu aprovat ha d'estar autoritzat a la política `SIF_UC074_SUBSANACIO_REASON_CODES` i el workflow UC074 ha de tenir els seus permisos d'aprovació i execució activats específicament. **Tots els flags continuen OFF per defecte.**

## Contracte signat d'aprovació

```json
{
  "action": "preview_record",
  "record_type": "SUBSANACIO",
  "uuid_factura": "<UUID_FACTURA>",
  "input": {
    "reason": "RECIPIENT_NOT_CENSADO_07",
    "subsanation_kind": "SIN_REGISTRO_PREVIO",
    "reference": "CASE-07-<IDENTIFICADOR_INTERIOR>",
    "recipient_identity_review": "NIF_AND_NAME_CONFIRMED",
    "census_review_result": "NOT_CENSUSED_CONFIRMED",
    "census_review_reference": "REFERENCIA-DE-VERIFICACIO-DOCUMENTADA",
    "census_review_date": "2026-11-13",
    "detail": "Justificació operativa no sensible"
  }
}
```

La data i referència han de correspondre a la comprovació **real** de l'operador. Els valors aquí són exemple, **no** una comprovació practicada. L'etapa `approve_record` requereix `expected_proposal_fingerprint` vigent i `approval_evidence` amb `legal_basis` i `business_facts`; `execute_record` exigeix la identitat de l'esdeveniment autoritzat. No es permet passar `corrected_fields` ni XML AEAT des del navegador.

La comprovació consta de dues afirmacions **separades**, registrades sota responsabilitat humana:
1. La identificació i el nom fiscal del destinatari de la factura original han estat corroborats.
2. El resultat de la consulta censal acredita **no censat**, no una discrepància de nom.

Sense ambdues afirmacions, l'operació falla. Si el nom és incorrecte, cal tramitar la correcció adequada en lloc de forçar un 07. Si l'estat d'AEAT és acceptat amb errors, cal conservar-lo, seguir la incidència fiscal i aplicar el mecanisme de subsanació que correspongui al seu estat remot, **no** aquest camí reservat al rebuig sense registre.

## Integració SIF

- `FiscalRecipientIdentificationBoundary::toAeatNonCensado07Identifier()` forma l'identificador especial ES/07 amb un NIF matemàticament reconegut; no amplia la llista de tipus d'identificació acceptats al checkout.
- `FiscalRecipientNonCensado07Correction` comprova evidència humana, resposta terminal 1239, estat de `DEAD_LETTER` i `ABSENT`, concordança del NIF i nom amb la factura congelada.
- `FiscalSubsanationFrozenInvoiceSource` només canvia el camp del destinatari al registre **nou**. `assertAuthoritative` recomputa la proposta amb la mateixa entrada aprovada.
- `FiscalRecordUc074ApiRequest` refusa camps censals en altres motius i exigeix totes les declaracions per al motiu 07.
- `FiscalSubsanationWorkflow` conserva els camps de revisió en la identificació de l'aprovació i el replay idempotent.
- La cua ja té `ACCEPTED_WITH_ERRORS -> SENT` i crea una incidència `AEAT_ACCEPTED_WITH_ERRORS` mitjançant `FiscalQueueIncidentRepository::terminalResponse()`. El `REJECTED` queda a `DEAD_LETTER` fins a la resolució certificada UC-031. **No es modifica la política d'ordenació del worker en aquesta PR.**

## Proves i activació

Proves sense BD afegides: `php sif/tests/run-uc087-no-censado-07-pure.php` i els casos de XSD dins `php sif/tests/run-uc087-aeat-mapper-no-db.php`. Proves encara pendents de realitzar i documentar:
- PHP lint i regressions UC074/UC076/UC087, manifest i origen congelat.
- Prova d'integració amb `sif_dev` i permisos UC074, en entorn controlat, sense tocar cap factura real.
- Preflight AEAT TEST, XML validat, prova de resposta `ACCEPTED_WITH_ERRORS`, custòdia d'evidències, incidències, auditoria, idempotència i reprocessament segur.
- Revisió humana explícita de les excepcions i aprovació del pas a PRE.

**NO-GO** a fusió/desplegament/activació fins a aquestes comprovacions. La referència d'una consulta real no es pot inventar.
