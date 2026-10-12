# PR #775 — validació local Work (12/10/2026)

Autorització: encàrrec adjunt de Meriem «VERIFACTU — Continuar i tancar el cicle econòmic real», amb integració ordinària de codi verificat i sense desplegament. Decisions: DEC-FRAC-2026-10-11-01..06 i DEC-UC006-GRUP-ESCOLA-2026-10-12 (contracte pendent de completar); cap canvi de receptor fiscal autoritzat.

Baseline revisada: #775 head `00569e39c33d0688b68f3d327463c62eac8c4261`. Main ha avançat després de la sincronització anterior; comparació sense solapaments als nou fitxers de #775. La fusió conserva main i #747/#743, sense force.

PHP CLI local 8.3.6: lint dels cinc PHP de #775 PASS; lector exacte blob `6e04060dbb0b1d4771606c2afa91de117301aba4` contrastat separadament. `php sif/tests/run-school-payer-takeover-pure.php`: **13 PASS / 0 FAIL, exit 0**, política/runner/fixtures exactes de la branca. La suite prova saldo 200−40=160, preservació de cobraments, precisió, identitat de família i revisió fiscal; no prova SQL ni concurrència.

Actions run 38295051299, job 114964005718: failure sense passos retornats. Intent de llegir log: BlobNotFound 404; no es declara CI PASS ni defecte de codi a partir d'aquest resultat.

Integració limitada: política pura i lectura restrictiva, sense endpoint públic ni escriptor financer a #775. **NO-GO d'activació/PRE/PROD**; MySQL amb dues connexions, lector SQL real, Redsys i E2E pendents. No tancar #679/#702/#741. #790 s'ha de revisar a continuació: conté escriptor i guards addicionals, amb defectes detectats que s'han de corregir abans d'integrar-la.
