# UC-005 · Contrast AEAT de factures rectificatives

<!-- graphics-pages-129:2026-10-16 -->
## Contrast gràfic i fronteres del canal · 16/10/2026

**Tall local:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** `CODI_PARCIAL`, parcial.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-005.md) · [Pàgines, permisos i fonts amb línies](../../documentacio/04-casos-us/UC-005/revisio-grafica-pagines-permisos-2026-10-16.md) · [Portada comuna](../../documentacio/04-casos-us/UC-005/README.md).

RectificationCommandService separa preview i confirmació amb evidència; ManualRectificationService consulta l'original, construeix un payload nou i el passa al nucli; factura rectificativa i devolució monetària continuen essent execucions diferents.

**Frontera funcional:** Hi ha 4 superfícies HTTP relacionades al tall local, amb 0 tancaments incondicionals. Cal llegir cada frontera i delegació; una associació per component compartit no atribueix la pàgina a la UC.

Les classes mostren signatures i dependències tipades, sense inventar relacions entre peces compartides. La seqüència condensa el contracte del fragment citat, sense representar tots els missatges interns ni connectar automàticament totes les pàgines. L’activitat sintetitza el flux revisat; no és una traça d’execució.

### Classes · signatures locals

![UC-005 classes · contrast parcial](../../documentacio/04-casos-us/UC-005/uml/04-classes-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-005/uml/04-classes-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-005/uml/04-classes-contrast-grafic-2026-10-16.mmd).

### Seqüència · contracte parcial

![UC-005 sequencia · contrast parcial](../../documentacio/04-casos-us/UC-005/uml/05-sequencia-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-005/uml/05-sequencia-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-005/uml/05-sequencia-contrast-grafic-2026-10-16.mmd).

### Activitat · flux i límits

![UC-005 activitats · contrast parcial](../../documentacio/04-casos-us/UC-005/uml/06-activitats-contrast-grafic-2026-10-16.svg)

[Obrir SVG ampliable](../../documentacio/04-casos-us/UC-005/uml/06-activitats-contrast-grafic-2026-10-16.svg) · [Font Mermaid editable](../../documentacio/04-casos-us/UC-005/uml/06-activitats-contrast-grafic-2026-10-16.mmd).

### Cobertura dels sis tipus

| Tipus | Contrast d’aquest lot |
| --- | --- |
| Classes | Signatures i dependències tipades dels components citats, no model complet de domini. |
| Seqüència | Contracte de fragment amb mètode/línia citats, no call graph exhaustiu. |
| Activitats | Síntesi del flux i frontera de permisos; branques/pàgines completes pendents. |
| Casos d’ús | Objectiu/actors de l’antecedent conservats; rols efectius només on hi ha evidència a la matriu. |
| Estats | Estats anteriors continuen com a antecedent o FINAL; no se certifica que tots tinguin writer/transició executables. |
| Components | Fonts PHP/HTTP concretes a la matriu; una dependència no acredita un adaptador de canal complet. |

<!-- /graphics-pages-129 -->

<details>
<summary>Antecedent íntegre anterior al contrast gràfic: consultar-ne el tall i els pendents</summary>

<!-- detailed-flow-139:2026-10-16 -->
## Contrast detallat del flux · DESENVOLUPAT / FINAL

**Tall:** `5693958af0e6f79311f35b75797d9f0b5db231cd` · **Abast:** CODI_PARCIAL.

RectificationCommandService separa preview i confirmació amb evidència; ManualRectificationService consulta l'original, construeix un payload nou i el passa al nucli; factura rectificativa i devolució monetària continuen essent execucions diferents.

**Correspondència amb la fitxa:** `UC05-FLOW-001`, `UC05-COMP-001`, `UC05-FISC-001`, `UC05-FIN-001`.

[Fitxa existent corregida](../06-fitxes-funcionals/uc-005.md) · [Traça de canvis](../../documentacio/00-governanca-documental/revisio-detallada-fluxos-139-uc-2026-10-16.json).

**Lectura de l’UML conservat:** contrast de flux textual i components acotat a les fonts citades. Les classes conceptuals, les fletxes i els apartats ACTUAL/FINAL antics continuen requerint revisió per acció; aquesta correspondència no valida íntegrament tots els diagrames.
<!-- /detailed-flow-139 -->

**Data de contrast:** 2026-10-03  
**Àmbit:** VERI*FACTU / registre de facturació d'alta de factures rectificatives  
**Estat:** contrast oficial completat; mapper AEAT UC-005 simple implementat en branca, casos complexos i evidència CI/preproducció pendents

## 1. Fonts oficials consultades

1. AEAT · Informació tècnica SIF / VERI*FACTU  
   https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/informacion-tecnica.html
2. AEAT · XSD `SuministroInformacion.xsd` publicat al portal de desenvolupadors  
   https://prewww2.aeat.es/static_files/common/internet/dep/aplicaciones/es/aeat/tikeV1.0/cont/ws/SuministroInformacion.xsd
3. AEAT · Documento de validaciones y errores VERI*FACTU, versió 1.2.2  
   https://www.agenciatributaria.es/static_files/AEAT_Desarrolladores/EEDD/IVA/VERI-FACTU/Validaciones_Errores_Veri-Factu.pdf

## 2. Contracte AEAT confirmat

Per a `TipoFactura = R1|R2|R3|R4|R5`:

- `TipoRectificativa` és obligatori.
- `TipoRectificativa = S` identifica rectificativa **sustitutiva**.
- `TipoRectificativa = I` identifica rectificativa **incremental / per diferències**.
- `FacturasRectificadas` només és admissible per R1-R5 i permet identificar la factura original amb:
  - `IDEmisorFactura`
  - `NumSerieFactura`
  - `FechaExpedicionFactura`
- `ImporteRectificacion`:
  - només s'ha d'incloure quan `TipoRectificativa = S`;
  - és obligatori quan `TipoRectificativa = S`;
  - conté `BaseRectificada`, `CuotaRectificada` i, si aplica, `CuotaRecargoRectificado`.
- El registre d'alta continua exigint `Desglose`, `CuotaTotal`, `ImporteTotal`, encadenament, informació del SIF, timestamp i huella.

## 3. Mapeig UC-005 → AEAT que sí és determinista

| UC-005 | AEAT |
|---|---|
| `mode=DIFERENCIES` | `TipoRectificativa=I` |
| `mode=SUBSTITUCIO` | `TipoRectificativa=S` |
| factura original congelada | `FacturasRectificadas.IDFacturaRectificada` |
| SUBSTITUCIO | requereix `ImporteRectificacion` amb imports substituïts originals |
| R1..R5 | `TipoRectificativa` obligatori |

## 4. Què NO es pot inferir només de `amount`

UC-005 no pot fabricar de forma segura un `Desglose` AEAT a partir d'un únic import quan:

- l'original té més d'un tipus d'IVA;
- hi ha diversos règims;
- hi ha inversió del subjecte passiu;
- hi ha recàrrec d'equivalència;
- hi ha operacions exemptes/no subjectes amb causes diferents;
- el tipus de rectificativa R1/R2/R3/R4/R5 requereix criteri fiscal específic.

Per tant, el sistema ha de fallar tancat si no disposa d'un snapshot fiscal prou complet.

## 5. Estat del codi de la branca

### Ja disponible

- `RecordFactory::ALTA` admet:
  - `TipoRectificativa`
  - `FacturasRectificadas`
  - `FacturasSustituidas`
  - `ImporteRectificacion`
- `RecordFactory::checkAlta()` exigeix `TipoRectificativa S|I` quan `TipoFactura` comença per `R`.
- `RegistrationSnapshot` incorpora qualsevol `aeat_fields` validat al snapshot congelat.
- `ManualRectificationPayloadBuilder` ja impedeix interpretar `amount` com base+total en factures subjectes a IVA sense bloc fiscal explícit.

### Implementat en la branca UC-005

- `AeatRectificationMapper` recupera `factura_registres.PAYLOAD_JSON.aeat` i valida que la identitat AEAT correspongui a la factura i a l'emissor SIF configurat;
- `TipoRectificativa` es deriva de `DIFERENCIES → I` i `SUBSTITUCIO → S`;
- `FacturasRectificadas` usa la identitat congelada del snapshot original;
- `ImporteRectificacion` de `SUBSTITUCIO` deriva base i quota originals;
- R1/R2/R3/R4/R5 és obligatori a la decisió UC-74 i el `type` enviat pel caller s'ignora;
- `SistemaInformatico` es reconstrueix amb configuració server-side, no amb dades del request;
- per un únic `DetalleDesglose`, el mapper conserva el perfil AEAT original i aplica la nova base/quota;
- al `confirm` es torna a llegir el snapshot fiscal sota lock i es recalcula el fingerprint, de manera que un canvi posterior al preview invalida la confirmació;
- el snapshot final continua passant per `RecordFactory` i `XmlCodec`, que validen les regles i XSD suportades.

### Encara pendent

- múltiples `DetalleDesglose` o diversos tipus/règims dins la mateixa factura;
- recàrrec d'equivalència;
- canvi de tipus impositiu o de perfil fiscal respecte l'original;
- ISP, no-subjecció i altres variants que necessiten regles fiscals específiques;
- productor/classificador UC-74 genèric amb criteris aprovats;
- conclusió CI de les noves proves de mapping i revalidació;
- prova d'enviament en entorn extern/preproducció i conservació d'evidència.

## 6. Decisió tècnica

**No activar l'emissió AEAT rectificativa de UC-005 només perquè el payload local SIF sigui correcte.** El mapper simple està implementat, però l'activació productiva continua condicionada als perfils fiscals suportats, CI/preproducció i configuració/certificat AEAT.

El backend local pot preparar i validar una rectificació, però l'alta VERI*FACTU no s'ha de considerar preparada fins que el mapper AEAT tingui:

1. tipus fiscal R1-R5 classificat;
2. `TipoRectificativa` S/I;
3. identitat congelada de la factura rectificada;
4. `ImporteRectificacion` quan sigui S;
5. desglose complet;
6. validació XSD i proves oficials.


</details>
