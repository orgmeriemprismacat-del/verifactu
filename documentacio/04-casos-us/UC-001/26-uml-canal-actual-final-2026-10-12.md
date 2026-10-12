# UC-001 · UML del canal de lectura i els seus límits

12/10/2026, diferencial local sobre `b70bad733553e75cd5426c71c8853b09d164412d`. Complementa [21](21-uml-quatre-perspectives-2026-10-12.md) i [24](24-canal-sessio-i-dependencies-2026-10-12.md); no supera les seqüències d'emissió ja contrastades.

## ORIGINAL: codi històric, no producció observada

```mermaid
sequenceDiagram
    participant N as Navegador legacy
    participant A as AJAX de referència
    participant C as Context legacy
    participant I as Intranet serialitzada
    participant D as BD llegades
    N->>A: Acció de consulta
    A->>C: Bootstrap / sessió
    C->>I: Recuperar objecte serialitzat
    I->>D: Consulta/render legacy
    D-->>N: Resultat o document
```

Fonts exactes: original i referència al manifest. No s'ha executat aquest circuit al servidor productiu.

## ACTUAL DESENVOLUPAT LOCAL: circuit selectiu provat

```mermaid
sequenceDiagram
    participant F as Client HTTP fixture
    participant P as Proxy intranet POST
    participant G as Gate DEV/TEST i pins
    participant C as Context modern
    participant D as BD identitat sintètica
    participant S as API SIF
    participant V as Custòdia privada
    F->>P: Cerca / detall / inscripció / document
    P->>G: Flags, pins, origen i entorn
    alt Prerequisit no aprovat
        G-->>F: Rebuig sense accés SIF
    else Canal preparat
        P->>C: Autenticar aquesta petició
        C->>D: Clau vigent, credencial i rols actuals
        D-->>C: Política/rol revalidats
        C-->>P: Actor i rols actuals
        P->>S: POST HMAC, sense redirects
        S->>S: Permís FULL/MINIMAL o documental
        alt Consulta autoritzada
            S-->>F: Projecció segons rol, sense ruta privada
        else Document autoritzat
            S->>V: Llegir bytes i comprovar hash
            V-->>F: Attachment o error d'integritat
        end
    end
```

48 comprovacions MySQL/HTTP reals locals. El client fixture crea una sessió sintètica; no comprova el formulari de login ni la pantalla en navegador. La pantalla continua 503 per 10 dependències absents i aprovacions no aportades.

## ACTUAL PRODUCCIÓ: PENDENT

No hi ha prou evidència per representar actors, rutes, versions, permisos i dades reals d'UC-001 en producció. No dibuixar main com si fos el servidor. La cerca i el procediment readonly són a [25](25-fiscalitat-i-traça-produccio-2026-10-12.md).

## FINAL acordat: integració pendent de qualificar

```mermaid
flowchart TD
    A[Pantalla completa i login validat] --> B[Permisos per pàgina i acció]
    B --> C[Consulta / descàrrega autenticada SIF]
    B --> D[Comanda d'emissió amb origen autoritatiu]
    D --> E[Classificació fiscal explícita i elegible]
    E --> F[Transacció idempotent i cobertura comercial]
    F --> G[Factura / ALTA / cadena / cua / audit / job PDF]
    G --> H[PDF / QR / custòdia i workers validats]
    C --> H
    H --> I[Evidència d'entorn, release i traça real]
```

Els nodes pendents no són una nova aprovació de regles fiscals, pins o desplegaments. Tutor/alumne i WEB mantenen fronteres i auditoria pròpies. Aquest document conserva UML font; render visual i prova navegador completa encara pendents.
