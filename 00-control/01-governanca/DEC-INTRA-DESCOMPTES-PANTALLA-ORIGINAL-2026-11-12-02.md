> **Ampliació 13/11/2026 — COMPLETADA PER** [DEC-INTRA-DESCOMPTES-DUES-VISTES-2026-11-13-01](DEC-INTRA-DESCOMPTES-DUES-VISTES-2026-11-13-01.md) aquesta presentació: s’afegeix una alternativa funcional per comparar, mantenint intactes la ruta/disposició original i l’històric separat. No s’ha escollit definitivament cap disseny nou.

# DEC-INTRA-DESCOMPTES-PANTALLA-ORIGINAL-2026-11-12-02

**Data:** 12/11/2026 (Europe/Madrid). **Decisió funcional:** ACORDADA expressament per Meriem.

## Instrucció, problema i abast

La responsable indica que l’apartat desenvolupat de Validar descomptes no
correspon a l’original, demana revisar-ne el codi i moure l’històric a
`dades/historic/validacio-descomptes`. La pantalla de #1673 havia substituït
les taules operatives per seccions tècniques i consultes per identificador.

Aquesta decisió **SUPERA PARCIALMENT**
`DEC-INTRA-DESCOMPTES-OPERATIU-DEV-2026-11-12-01` quant a la presentació,
l’abast de les cues visibles i la ubicació de l’històric. Es mantenen la font
de permisos `apartats`, la revalidació independent al SIF, els writers,
la custòdia, les concessions per expedient i les regles de negoci vigents.

## Regla de pantalla i navegació

1. `/alumnes/validar-descomptes/` conté primer **Validar recent titulat!** i
   després **Validar descomptes!**, amb les targetes blaves i set columnes de
   l’original: Tipus descompte, Nom, Cognoms, DNI, E-mail, Verificat i Aplicar
   i enviar. La decisió SÍ/NO i ENVIA pertanyen a cada fila.
2. Les cues es carreguen automàticament segons les consultes originals. No
   s’oculten inscripcions perquè no disposin d’un expedient SIF ni novells
   perquè pertanyin a un curs encara no suportat pel writer. Les files no
   accionables ho indiquen i no ofereixen una decisió executable.
3. L’històric existent de descomptes documentals resideix exclusivament a
   `/dades/historic/validacio-descomptes/`, dins **Dades → Històric → Validació
   de descomptes**. Té READ propi a `apartats`; no hereta autorització en
   temps d’execució de Validar ni concedeix WRITE o accés a justificants.
4. La migració crea o reubica les entrades de menú amb IDs AUTO_INCREMENT.
   En una alta nova, conserva els lectors anteriors copiant l’ACL READ de
   Validar. En reexecucions preserva les ACL existents. Els pares necessaris
   poden mostrar-se com a agrupacions sense autoritzar les seves pàgines.
5. Els camps d’IDs/UUIDs, els controls de projecció i les opcions
   d’administració d’expedients no formen part d’aquesta pantalla operativa.
   El frontend utilitza els serveis existents des de les accions de la fila.

## Decisions d’implementació i límits

Són decisions tècniques d’aquesta implementació, no una nova política
comercial: cues paginades de 50 files; lectura del justificant per vinculació
inequívoca inscripció/expedient; confirmació de revisió abans d’ENVIA;
identificadors de reintent conservats per actor; conciliació després d’una
resposta incerta; indicació separada d’aplicació i d’estat de l’avís.

Es reutilitzen els CSS originals de taules. Les icones que depenien del kit
Font Awesome extern tenen equivalents de Material Icons locals, mantenint
colors i llegenda. El tipus 8 mostra la categoria correcta de violència de
gènere; no es reprodueix l’etiqueta incorrecta de monoparental de l’original.

Alternatives descartades: mantenir la consola tècnica com a Validar;
deixar-hi una còpia de l’històric; ocultar pendents no migrats; restaurar GET
amb escriptura o URLs públiques de justificants construïdes amb DNI.

## Fonts, traça i estat

Original contrastat a `1dd2f8c9773cd227a108371496d49ef1f02b03c3`:

| Font immutable | Blob Git |
|---|---|
| `original/intranet/Intranet.php` | `b4b3ee742c705d823f79533bdf295a61484daf4b` |
| `original/intranet/alumnes-validar-descomptes.php` | `07cabc76adcbd05ad0d17e142d56441d5ac8ebe4` |
| `original/intranet/js/alumnes-validar-descomptes.js` | `4788bb36937e30ac68ec8ac1311d515fc02db9a2` |

Traça: aquesta decisió → UC019/020b/111/116 → renderer de taules, lector de
pendents, lookup documental, ruta/ACL d’Històric → proves PHP/DOM →
[procediment de correcció](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-DESCOMPTES-PANTALLA-ORIGINAL-2026-11-12.md).

**DOCUMENTAT / IMPLEMENTAT:** codi i migració d’aquesta correcció; base
reconciliada amb #1712, `07bd9ec4405df96ab38fefb7064bfa611f5df7e4`.
**PROVAT:** suites locals detallades al procediment; dades sintètiques,
PHP natiu, SQLite i jsdom. **VERIFICAT AL HOSTING / DESPLEGAT:** no.
La migració de menú no s’ha executat en MySQL real. No s’ha acreditat paritat
del visor privat de titulacions novelles ni del cos complet dels correus.
Cap canvi de criteri fiscal, imports o activació de cobraments.
