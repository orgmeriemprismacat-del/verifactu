# UC-008 · Aïllament de cache per sessió Intranet — 18/10/2026

**Estat:** implementació en PR #1159 DRAFT, **NO** integrada a main ni desplegada. No s'ha fet merge/FTP/DDL, activació de flags, accés a BD, sessió real o petició HTTP.

## Defecte i contracte

El JS de lectura d'incidències a la intranet utilitzava la clau `sif-verifactu:last-valid-summary:v1` de `sessionStorage` compartida per tota la pestanya, independentment de l'usuari autenticat. Després d'un logout/login dins la mateixa pestanya, si el SIF fallava, el fallback podia recuperar el resum de la sessió anterior. És un defecte d'aïllament de les dades operatives (el resum són comptadors; el llistat no es desa en aquesta cache).

Canvis selectius sobre fitxers canònics:
- `intranet/sif-verifactu.php`: crea i reutilitza un marcador aleatori de sessió de 128 bits, `sif_verifactu_cache_scope` (32 hex), separat del CSRF. Es valida el format de qualsevol valor preexistent abans de publicar-lo amb escapament HTML en `data-cache-scope`.
- `intranet/js/sif-verifactu.js`: només llegeix o escriu cache si `data-cache-scope` conté exactament 32 hex; clau `sif-verifactu:last-valid-summary:v2:<scope>`. Cap valor de CSRF ni identificador de pagament/usuari s'emmagatzema com a clau. Si falta el marcador, no hi ha fallback local, però es preserva la consulta remota.
- `intranet/tests/uc008-intranet-read-contract.test.cjs`: tres casos més d'aïllament entre dos scopes i absència del marcador. `.github/workflows/uc008-evidence-contract.yml` inclou el PHP a lint i els canvis en paths triggers.

**Font i SHA (publicats):** pàgina PHP `a3ba91f13f04c4cdb38224f4836648ca48a782d3`, JS `996d20f0694bbda4f2f8e8566645430d0f45b351`, runner JS `602074749d4052a5a0bb38b93d87b4f89a52ce4d`. Main abans del delta: pàgina `0f66a1b015c9189459e80ef3677038339ccf4f2a`. Històric de cache v1 conservat com a procedència; **SUPERADA PARCIALMENT** l'ús d'una clau fixa no associada a la sessió.

## Resultats executats

- **PHP 8.4.24**: el fitxer PHP de pàgina recuperat byte a byte de GitHub coincideix amb `git hash-object` i `php -l` = **PASS**.
- **PHP natiu, 6/6 PASS**, aïllant el bloc exacte de generació del marcador en una còpia local amb sessions sintètiques: longitud/format, estabilitat dins la mateixa sessió, regeneració en sessió nova, regeneració de marcador malformat, sortida escapada i absència de dependència del CSRF. Aquesta execució **no prova** el bootstrap/login/logout real.
- **V8 amb dependències Node simulades**: sintaxi del JS i runner **PASS**; el contingut del runner publicat, utilitzant el JS real recuperat de GitHub, dona **39 PASS / 0 FAIL**, inclosa lectura de dos scopes en un mateix emmagatzematge simulat, cache desactivada si no hi ha marcador, JSON estricte, recompte i storage denegat. **NO equival a Node CLI natiu ni a navegador.**
- De la tanda anterior d'aquest mateix lot: **24 PASS PHP natius** del contracte d'evidències i guard CLI PRE que rebutja PROD, documentats a [proves PHP natives](2026-10-18-php-native-contract.md).

## Pendents i límits

Cal provar el comportament real del logout/renovació de sessions i rols, CSRF, HTML al browser i `sessionStorage` entre usuaris reals amb identitats sintètiques i hosting DEV autoritzat; comprovar també el gate actualment desactivat. No s'ha executat cap E2E ni configuració d'entorn.

#864 manté el JS de mutació del panell SIF, #920 el lifecycle/AEAT, #1023 el menú DEV i #819 el projector. No es duplica cap dels seus writers o serveis. L'acceptació PRE continua bloquejada per menú, lectura `intra_pre`, permisos reals i evidència d'entorn.

**UC-008: codi parcial en branca; proves locals delimitades; NO-GO PRE/PROD.**
