# UC-049 · Reconciliació amb main de 26/10/2026 i estat de lliurament

> **Codi reconciliat en PR #1188, DRAFT / NO MERGED / NO DESPLEGAT.** Aquesta consolidació no activa pagaments, factura ni SMTP per si sola.

## Reconciliació executada
- Main revisat: `9755203d58a6b87092844288e8d2b1c0d07a75b4`.
- Antic HEAD de #1188: `fcb24050a60a0f65ef4866a1858a2d0d527c8472`. Còpia de seguretat: `archive/uc049-before-main-reconcile-20261026-fcb24050`.
- Darrera comparació abans de reconciliar: 4 ahead / 209 behind, 67 fitxers de la PR.
- Reconciliats exactament els 67 blobs revisats sobre l'arbre nou de main, sense importar en bloc altres fronts. Dos paths eren compartits: `sif/config/load-runtime-secrets.php` i `sif/scripts/run-payment-notifications.php`.
- **Runner compartit**: la versió antiga de la PR ha estat substituïda per la versió actual de main que inclou PACK/GRUP/REGAL/USOC, aplicant-li només el comportament aprovat de DEV (SMTP real redirigit per defecte, `--dry-run` explícit i controls PRE/PROD conservats).
- Arbre de reconciliació `a480eb7e2ad226c1594e40f32b15ac225f69eecd`; commit de la PR `43f0cf56b9e188b6eade0e8892d9c1b5d7a121a1`, parent directe de main. Moviment de ref fet amb `expected_sha` (force-with-lease), i comparació posterior **1 ahead / 0 behind / 67 paths**, PR oberta i DRAFT.
- El carregador de secrets manté la regla de DEV aprovada, amb bústia de proves privada obligatòria. No s'hi incorpora cap adreça personal al repositori.

## Proves exactes
Els tres contractes CJS estructurals de la PR s'han interpretat sobre blobs GitHub exactes amb V8 i sistema de fitxers en memòria:
- Perímetre fiscal/PDF: **37 PASS / 0 FAIL**.
- API signada i DEV: **22 PASS / 0 FAIL**.
- Auditoria de preview: **27 PASS / 0 FAIL**.

**Aquests 86 casos són comprovacions estructurals, no l'execució nativa d'un checkout complet.** Els PHP natius de dossiers previs han estat executats i documentats en el seu SHA concret; no s'han repetit íntegrament en aquest HEAD. GitHub Actions, MySQL 8, HMAC HTTP, PDFs/QR òptics i SMTP host encara no acrediten GO.

## Pendent estrictament d'implementació (abans de pujar a DEV)
1. Productor d'**enviament/reenviament fiscal UC-049** des de l'acció autoritzada de Secretaria, amb plantilla i idempotència, cap SMTP paral·lel. No confondre la previsualització HMAC existent amb aquesta comanda.
2. Vincular-la al sistema canònic d'outbox/worker UC-058 sense duplicar el treball de #969/#1020.
3. Tancar el control de cada adjunt fiscal de PACK #976 i GRUP #1017, perquè un correu comercial no signifiqui dret a obtenir qualsevol PDF fiscal.
4. Reconciliar el manifest PAY amb els fitxers UC-049 (propietat del front transversal), executar la suite offline nativa i integrar els cossos revisats en `main`.

## Validació posterior al desplegament DEV
- Verificar SQL/migracions, autenticació HMAC, auditoria i lectura PDF immutable; correus reals només a la bústia personal de proves configurada privadament. No habilitar enviaments a clients reals per provar DEV.
- Provar el circuit WEB → PAY → SIF → document → outbox → SMTP amb dades de prova, sense Redsys real ni AEAT real.

**No s'ha fet merge, FTP, DDL, activació de producció o enviament de correu en aquesta reconciliació.**
