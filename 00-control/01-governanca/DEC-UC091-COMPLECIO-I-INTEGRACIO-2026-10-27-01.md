# DEC-UC091-COMPLECIO-I-INTEGRACIO-2026-10-27-01

Data: 27/10/2026. Estat: **ACORDADA EXPRESSAMENT** per Meriem, responsable del projecte.

## Origen i regla

Encàrrecs explícits en aquesta conversa, sobre UC-091: «SI ESTÀ DESENVOLUPADA COMPLETA INTEGRA'L AMB MAIN», «REVISA I MIRA D INTEGRARLA» i «completa la impelementacio fins a tenir-lo en l'estat DESENVOLUPAMENT COMPLET».

Autoritza completar i publicar la implementació, reconciliar la candidata #1364 amb el main vigent preservant les funcionalitats dels altres fronts, i integrar pel circuit normal de PR quan la composició de codi estigui resolta. No autoritza forçar o eludir proteccions del repositori. No s'ha de presentar una branca amb conflictes com a integrada ni extrapolar a la composició nova els PASS de la candidata anterior.

## Abast

Circuit ordinari UC-091: oferta de preu de grup WEB, composició exacta i edició acceptades, journal immutable dins del COMMIT d'alta, lectura PAY/SIF, fraccionament sobre cobertura SIF bloquejada i frontera anterior a DS_ORDER. Es preserven UC-087, UC-088, UC-107, UC-118 i UC-130. No es creen escriptors fiscals ni bancaris alternatius.

La promoció és selectiva: #1364 aporta el nucli UC-091 i les garanties transaccionals; #1372 aporta les entrades UC-016 compatibles amb UC-088/130; #1370 aporta la conciliació WEB del treball UC-118/087. S'han de comparar els blobs i resoldre regressions, no copiar aquestes branques senceres ni assumir que estan integrades.

## Límits

Aquesta decisió supera només la restricció d'integració pendent de l'encàrrec anterior. No aprova regles noves de tarifes CURS/MES, receptors fiscals o tractament d'IVA; les dades ambigües continuen fallant tancat. La validació de dades i fiscalitat resta separada.

Cap autorització de desplegament, FTP, DDL d'entorn, activació de flags, SMTP, Redsys, AEAT, dades reals ni ampliació d'accés. Les proves pendents no es converteixen en PASS. Les exempcions de QA d'altres UC no s'estenen implícitament a aquesta UC.

## Alternatives descartades

- Reemplaçar main per la candidata antiga: perdria les proteccions UC-088/130 i la renderització segura UC-087.
- Declarar que manca accés GitHub: la connexió i els permisos d'escriptura ja estan comprovats.
- Crear una segona implementació o abandonar els canvis en un ZIP local: cal publicar la composició a la branca propietària amb procedència i evidència.

## Traçabilitat i estat de lliurament

PR propietària #1364, branca `integration/uc091-sif-hardening-uc118-20261027`. Baseline candidat `4bc993d4f52d4d1edfae3d7a816ec3db33c71d6e`; main consultat `5e5a7f90c21bed9f7ed574969fbda4fc57389e81`; WEB #1370 `612f4918228daaf71e629c0f326010df5defd531`; UC-016 #1372 `ed3206a286d033902fa7219df4e4b3b80fd894c1`.

**DOCUMENTAT:** aquest acord. **IMPLEMENTACIÓ:** conciliació en curs; el dossier de tancament registrarà els SHA publicats i els pendents exactes. **PROVAT:** només les execucions associades a les fonts exactes. **INTEGRAT:** no fins a confirmar la fusió real i la presència a main. **DESPLEGAT:** no.
