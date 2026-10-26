# DEC-UC075-INTEGRACIO-MAIN-2026-10-26-02 — Autorització i verificació d'integració

**Estat:** ACORDADA. **Data:**26/10/2026. **Font:** la responsable respon
«fes» després de concretar que el pas següent és fusionar la PR#1332 amb main.
L'autorització és de codi/documentació amb flags OFF; no inclou desplegament,
FTP, migracions, configuració efectiva ni serveis/dades reals.

En reconsultar GitHub, #1332 ja consta fusionada pel front compartit UC076,
sota [DEC-UC076-FUSIO-2026-10-26-02](DEC-UC076-FUSIO-2026-10-26-02.md).
Fusió efectiva `c9c055b642502ceab7777dc7256348061e807a30`, head
`ac732830f48b24f04998842b5e7638e1eba2d8fd`. El lliurament UC075
`2ad35a6dd94f307cb67fa7060c026b0f552cf28d` és ancestre de main.
Aquesta revisió comprova l'efecte real i registra el rebut, sense una segona
fusió del codi ni cap canvi d'aplicació.

**Abast:** verificar UC075 i les dependències consumides, preservar els altres
fronts i reflectir la integració efectiva als dossiers i memòria canònics.
La factura immutable, els permisos, l'aprovació humana, la cua/AEAT i la regla
de tres intents no canvien. Causes, rols i política efectius continuen
PENDENT VALIDACIÓ FISCAL / CONFIGURACIÓ APROVADA abans d'activar.

**SUPERADA PARCIALMENT PER aquesta verificació:** la fotografia «candidata/no
main» i la restricció de merge del lliurament UC075 anterior, amb història i
SHA preservats. No se superen els límits operatius ni els ajornaments d'entorn.
Alternatives descartades: refusionar #1332/#1316/#1333, publicar un segon motor,
revertir main recent o deduir desplegament de la integració.

Traça: [rebut de main i proves](../../documentacio/04-casos-us/UC-075/2026-10-26-integracio-main-verificada.md).
Main verificat `9755203d58a6b87092844288e8d2b1c0d07a75b4` després d'UC087.
DOCUMENTAT/IMPLEMENTAT A MAIN, proves locals diferenciades, entorn ajornat i
NO DESPLEGAT. Aquest rebut documental manté aquestes fronteres.
