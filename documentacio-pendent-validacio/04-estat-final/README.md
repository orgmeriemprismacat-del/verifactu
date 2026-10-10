# Arquitectura i estat final objectiu

Aquesta carpeta descriu el **TO-BE** del projecte: model de BD, sistema, pantalles, operació, diagrames, casos d'ús, traçabilitat, mapa de components i auditories de cobertura.

## Important

“Estat final” significa **disseny objectiu**, no “ja desplegat”.

Per saber si una peça del disseny existeix realment cal contrastar:

- `../../sif/`;
- integracions a codi legacy/candidat;
- `../../sif/tests/`;
- CI;
- `../09-evidencies/` i `../09-proves-qa/`.

## Documents clau

- model BD, incloent WEB/INTRANET/SIF per DEV/TEST/PRE/PROD;
- estat final de BD i relacions, incloent ordre de migracions i evidencies d'aplicacio;
- estat final del sistema i pantalles;
- catàleg de casos d'ús;
- diagrames generals;
- matrius de traçabilitat;
- mapa de components;
- auditoria de `codi-drive`;
- matriu de transformació funcional;
- auditoria de fitxes i buits;
- superfície executable.

El criteri és mantenir la diferència AS-IS / TO-BE / GAP explícita.


## Criteri de completitud de BD

La documentacio de BD no es considera completa si nomes descriu el SIF. Ha d'identificar, per cada entorn, les BDs WEB, INTRANET i SIF, les taules que es reutilitzen, les que es modifiquen, les noves, les migracions aplicables i l'evidencia de validacio.

La documentacio funcional no substitueix els SQL versionats: WEB i INTRANET han de disposar de paquets de migracio propis abans del tancament del desplegament.
