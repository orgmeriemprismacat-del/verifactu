<?php
require_once __DIR__ . '/PrismaWebLayout.php';

require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
require_once PrismaWebLayout::path('inc/RecipientScopedCheckout.php');
/**
* @class PagamentGrupAutomatic
* @brief Conté tota la informació relacionada amb una pagament.
*/
class PagamentGrupAutomatic {
   private $any; /** Numero: Any de la inscripció */
   private $mes; /** Text Mes en digits de la inscripció. ex. 03 */
   private $curs; /** Text Curs de la inscripcio. ex. ACRE */
   private $aPagar; /** Numero El valor que té pagar. ex. 90  */
   private $pagament; /** Numero El valor que ha pagat. ex. 90 */
   private $dni; /** Text El dni de la Inscripcio ex: 77922662L */
   private $idpag; /** Text El IDPAG de la Inscripcio ex: 10825 */
   private $tipusInsc; /** Text El tipus de la inscripció ex: 'D' or 'G' */
   private $titol; /** Numero El titol del curs de la Inscripcio ex: Coaching per a Docents */
   private $hores; /** Numero Les hores del curs de la Inscripcio ex: 40 */
   private $datai; /** Text La data d'inici de l'edició del curs de la Inscripcio ex: 2020-10-01 */
   private $dataf; /** Text La data fi de l'edició del curs de la Inscripcio ex: 2020-10-01 */
   private $email; /** Text El email de la Inscripcio ex: suport@prisma.cat */
   private $cursos; /** Text El email de la Inscripcio ex: suport@prisma.cat */
   private $edicions; /** Array Llistat amb les Edicions disponibles */
   private $codi; /**  */
   private $idPack; /** int ID_PACK verificat de la matrícula PACK */

   /*********************************** FUNCIONS CONSTRUCTORS ***********************************/

   public function __construct($idPag) {
      $this->idpag = $idPag;
      $this->edicions = [];
      $this->fraccInsc = false;
      $this->tipusInsc =  '';

      $connexio = new ConnexioBBDDSTMT('READ_ONLY');
      $connexio->connectarBD();

      $connexio2 = new ConnexioBBDDSTMT('READ_ONLY');
      $connexio2->connectarBD();

      $connexio3 = new ConnexioBBDDSTMT('READ_ONLY');
      $connexio3->connectarBD();

      $connexio4 = new ConnexioBBDDSTMT('READ_ONLY');
      $connexio4->connectarBD();

      // A stable representative row and exact whole-group sums. Do not mix
      // arbitrary non-aggregated course/person columns with GROUP BY IDPAG:
      // ONLY_FULL_GROUP_BY rejects that legacy query and permissive MySQL
      // selects an arbitrary participant. The SIF/PAY scope remains authoritative.
      $cnsGroup = "SELECT i.ANY, i.MES, i.CURS, c.NOM_CURS, c.HORES, c.DATAI, c.DATAF,
         i.A_PAGAR,
         (SELECT COALESCE(SUM(p.PAGAMENT), 0) FROM inscripcions p
             WHERE p.IDPAG=i.IDPAG AND p.TIPUS_INSC='G'
               AND p.`INSC CURS` IN ('0','1','M')) AS group_paid,
         rg.CORREU, i.DNI,
         (SELECT CASE WHEN COUNT(*) = COUNT(p.A_PAGAR) THEN SUM(p.A_PAGAR) ELSE NULL END FROM inscripcions p
             WHERE p.IDPAG=i.IDPAG AND p.TIPUS_INSC='G'
               AND p.`INSC CURS` IN ('0','1','M')) AS group_due,
         c.CURS_ESCOLAR, c.FISS, c.GTAF, c.DATA_RESOL, c.ESTAT
         FROM inscripcions i
         INNER JOIN curs c ON i.ANY=c.ANY AND i.MES=c.MES AND i.CURS=c.CURS
         INNER JOIN respGrups rg ON i.IDPAG=rg.IDPAG
         WHERE i.IDPAG=? AND i.TIPUS_INSC='G'
           AND i.`INSC CURS` IN ('0','1','M')
           AND c.GTAF IS NOT NULL AND c.GTAF<>''
           AND (SELECT COUNT(*) FROM respGrups r2 WHERE r2.IDPAG=i.IDPAG)=1
           AND NOT EXISTS (
              SELECT 1 FROM inscripcions mixed
              WHERE mixed.IDPAG=i.IDPAG
                AND mixed.`INSC CURS` IN ('0','1','M')
                AND mixed.TIPUS_INSC<>'G'
           )
           AND NOT EXISTS (
              SELECT 1 FROM inscripcions member
              LEFT JOIN curs member_course ON member_course.ANY=member.ANY
                  AND member_course.MES=member.MES AND member_course.CURS=member.CURS
              WHERE member.IDPAG=i.IDPAG AND member.TIPUS_INSC='G'
                AND member.`INSC CURS` IN ('0','1','M')
                AND (member_course.CURS IS NULL
                    OR member_course.GTAF IS NULL OR member_course.GTAF='')
           )
         ORDER BY i.ID ASC LIMIT 1";

      // A deterministic PACK representative with full active-member totals.
      // Selecting DNI/OBSERVACIONS beside SUM() with GROUP BY IDPAG was
      // nondeterministic and invalid with ONLY_FULL_GROUP_BY.
      $cnsInscPack = "SELECT
         (SELECT CASE WHEN COUNT(*) = COUNT(p.A_PAGAR) THEN SUM(p.A_PAGAR) ELSE NULL END FROM inscripcions p
             WHERE p.IDPAG=i.IDPAG AND p.TIPUS_INSC='P'
               AND p.`INSC CURS` IN ('0','1','M')) AS pack_due,
         (SELECT COALESCE(SUM(p.PAGAMENT),0) FROM inscripcions p
             WHERE p.IDPAG=i.IDPAG AND p.TIPUS_INSC='P'
               AND p.`INSC CURS` IN ('0','1','M')) AS pack_paid,
         i.CORREU, i.DNI, i.OBSERVACIONS,
         (SELECT MAX(p.FRACCIONAT) FROM inscripcions p
             WHERE p.IDPAG=i.IDPAG AND p.TIPUS_INSC='P'
               AND p.`INSC CURS` IN ('0','1','M')) AS pack_fractioned
         FROM inscripcions i
         WHERE i.IDPAG=? AND i.TIPUS_INSC='P'
           AND i.`INSC CURS` IN ('0','1','M')
           AND NOT EXISTS (
              SELECT 1 FROM inscripcions mixed
              WHERE mixed.IDPAG=i.IDPAG
                AND mixed.`INSC CURS` IN ('0','1','M')
                AND mixed.TIPUS_INSC<>'P'
           )
         ORDER BY i.ID ASC LIMIT 1";

      $cnsInscripcionsPack = "SELECT ANY, MES, CURS
      FROM inscripcions AS i WHERE IDPAG = ? AND TIPUS_INSC = 'P' AND
      (`INSC CURS` = '0' OR `INSC CURS` = '1' OR `INSC CURS`='M')";

      $cnsInfoPack = "SELECT TITOL, CODI FROM info_pack WHERE ID_PACK = ?";

      $cnsInfoCurs = "SELECT c.DATAI, c.DATAF, c.CURS_ESCOLAR, c.FISS, c.GTAF,
      c.DATA_RESOL, c.HORES, i.ID, i.ID_AMIGABLE, c.ESTAT
   		FROM curs AS c INNER JOIN informacio AS i ON c.CURS = i.CODI_CURS
   		WHERE ANY = ? AND MES = ? AND CURS = ? AND c.PUBLIC=1 AND c.CURS!='PROVA'
   		AND c.CURS NOT LIKE '%0%' AND c.ESTAT!='0' AND i.ESTAT = 1
   		AND c.CURS NOT LIKE '%JOR%' ORDER BY c.DATAI";

      require_once PrismaWebLayout::path('Text.php');
      require_once PrismaWebLayout::path('Numero.php');

      if ( $stmt=$connexio->prepare($cnsGroup) ) {
         if (!$stmt->bind_param("i", $idPag)
             || !$stmt->execute()
             || !$stmt->store_result()) {
            $connexio->closeStmt();
            throw new RuntimeException('GROUP_VIEW_QUERY_UNAVAILABLE');
         }
         if ($stmt->num_rows > 1) {
            $connexio->closeStmt();
            throw new RuntimeException('GROUP_VIEW_SCOPE_AMBIGUOUS');
         }
         if ( $stmt->num_rows === 1 ) {
            if (!$stmt->bind_result($any, $mes, $curs, $nomCurs, $hores, $datai, $dataf,
                $apagar, $pagament, $correu, $dni, $totalPag, $cursEscolar, $fiss,
                $gtaf, $dataRes, $estatEd) || $stmt->fetch() !== true) {
               $connexio->closeStmt();
               throw new RuntimeException('GROUP_VIEW_QUERY_UNAVAILABLE');
            }
            // Rendering cannot assert a paid-in-full GRUP from corrupt,
            // negative or over-collected legacy totals.
            self::assertDisplayBalance($totalPag, $pagament);
            $this->tipusInsc = 'G';

            if ($any!=null and $any!='')
               $this->any = new Numero($any);
            else
               $this->any = null;
            if ($mes!=null and $mes!='')
               $this->mes = new Text($mes);
            else
               $this->mes = null;
            if ($curs!=null and $curs!='')
               $this->curs = new Text($curs);
            else
               $this->curs = null;
            if ($nomCurs!=null and $nomCurs!='')
               $this->titol = new Text($nomCurs);
            else
               $this->titol = null;
            if ($hores!=null and $hores!='')
               $this->hores = new Numero($hores);
            else
               $this->hores = null;
            if ($datai!=null and $datai!='')
               $this->datai = new Text($datai);
            else
               $this->datai = null;
            if ($dataf!=null and $dataf!='')
               $this->dataf = new Text($dataf);
            else
               $this->dataf = null;

            if ($totalPag!=null and $totalPag!='')
               $this->aPagar = new Numero($totalPag);
            else
               $this->aPagar = null;

            if ($pagament!=null and $pagament!='')
               $this->pagament = new Numero($pagament);
            else
               $this->pagament = null;

            if ($dni!=null and $dni!='')
               $this->dni = new Text($dni);
            else
               $this->dni = null;
            if ($correu!=null and $correu!='')
               $this->email = new Text($correu);
            else
               $this->email = null;
            if ($idPag==0)
               throw new Exception('',2401);

            // Edicio has 14 arguments: after DATA_RESOL come FISS, ESTAT and CDD.
            // The historical extra $dniTutor was undefined and shifted all three.
            require_once PrismaWebLayout::path('Edicio.php');
            $this->edicions[0] = new Edicio($curs, "N", "ordinador", $any, $mes,
            $hores, $datai, $dataf, $cursEscolar, $gtaf, $dataRes, $fiss, $estatEd, "0");

         }
         $connexio->closeStmt();
      }
      else {
         throw new Exception('',2402);
      }

      if ( $this->tipusInsc == '' ) {
        $stmtAlumne=$connexio->prepare($cnsInscPack);
        $stmtInscAlumne=$connexio2->prepare($cnsInscripcionsPack);
        $stmtInfoPack=$connexio3->prepare($cnsInfoPack);
        $stmtInfoCurs=$connexio4->prepare($cnsInfoCurs);

        if (!$stmtAlumne) {
          throw new Exception('',24013);
        }
        if (!$stmtInscAlumne) {
          throw new Exception('',24023);
        }
        if (!$stmtInfoPack) {
          throw new Exception('',24033);
        }
        if (!$stmtInfoCurs) {
          throw new Exception('',24043);
        }

        $stmtAlumne->bind_param("i", $idPag);
        $stmtInscAlumne->bind_param("i", $idPag);
        $stmtInfoPack->bind_param("i", $idInfoPack);
        $stmtInfoCurs->bind_param("iss", $anyInsc, $mesInsc, $cursInsc);
        $this->tipusInsc = 'P';

        /* Calculem les dades de la inscripcio */
        if (!$stmtAlumne->execute() || !$stmtAlumne->store_result()) {
          throw new RuntimeException('PACK_VIEW_SCOPE_QUERY_UNAVAILABLE');
        }
        if ( $stmtAlumne->num_rows === 1 ) {
          if (!$stmtAlumne->bind_result($totalPag, $pagament, $correu, $dni, $observacions, $fraccInsc)
             || $stmtAlumne->fetch() !== true) {
             throw new RuntimeException('PACK_VIEW_SCOPE_QUERY_UNAVAILABLE');
          }

          // No derived balance becomes a bank/fiscal entitlement here.
          // PAY/SIF perform independent locked checks before any intent.
          self::assertDisplayBalance($totalPag, $pagament);

          if ($totalPag!=null and $totalPag!='')
             $this->aPagar = new Numero($totalPag);
          else
             $this->aPagar = null;

          if ($pagament!=null and $pagament!='')
             $this->pagament = new Numero($pagament);
          else
             $this->pagament = null;

          if ($dni!=null and $dni!='')
             $this->dni = new Text($dni);
          else
             $this->dni = null;

          if ($correu!=null and $correu!='')
             $this->email = new Text($correu);
          else
             $this->email = null;

          if ($fraccInsc == 0) $this->fraccInsc = false;
          else $this->fraccInsc = true;

          // Historical PACK identity is a single marker in OBSERVACIONS.
          // Missing, malformed and conflicting markers must never be treated
          // as a valid PAY checkout or as a different pack's title.
          $idPack = self::packIdFromLegacyObservations((string) $observacions);
          // ID_PACK is verified against info_pack before being used as the bank reference.
          $idInfoPack = $idPack;
          if (!$stmtInfoPack->execute() || !$stmtInfoPack->bind_result($titolPack, $codiPack)
             || $stmtInfoPack->fetch() !== true
             || !is_string($titolPack) || trim($titolPack) === ''
              || !is_string($codiPack) || trim($codiPack) === '' || strlen(trim($codiPack)) > 80) {
             throw new RuntimeException('PACK_VIEW_INFO_NOT_FOUND');
          }
          $this->idPack = $idPack;
          $this->codi = new Text(trim($codiPack));
           $this->titol = new Text($titolPack);

          $cnt = 0;

          require_once PrismaWebLayout::path('EdicioPack.php');
          if (!$stmtInscAlumne->execute()
             || !$stmtInscAlumne->bind_result($anyEd, $mesEd, $cursEd)) {
             throw new RuntimeException('PACK_VIEW_MEMBERS_QUERY_UNAVAILABLE');
          }
          while (true) {
            $memberFetch = $stmtInscAlumne->fetch();
            if ($memberFetch === null) break;
            if ($memberFetch !== true || $cnt >= 2000) {
               throw new RuntimeException('PACK_VIEW_MEMBERS_QUERY_UNAVAILABLE');
            }
            $anyInsc = $anyEd;
            $mesInsc = $mesEd;
            $cursInsc = $cursEd;

            if (!$stmtInfoCurs->execute()
                || !$stmtInfoCurs->bind_result($dataiEd, $datafEd, $cursEscEd, $fissEd, $gtafEd,
                    $dataResEd, $horesEd, $idInfoEd, $idUrl, $estatEd)
                || $stmtInfoCurs->fetch() !== true) {
               throw new RuntimeException('PACK_VIEW_EDITION_INFO_UNAVAILABLE');
            }

            // This WEB constructor only receives IDPAG; $dispositiu was never
            // initialized. Preserve the same desktop fallback as the GRUP view.
            $this->edicions[$cnt] = new EdicioPack($cursEd, $idUrl, 'ordinador',
            $anyEd, $mesEd, $horesEd, $dataiEd, $datafEd, $cursEscEd, $gtafEd,
            $dataResEd, $fissEd, $estatEd);

            // This payment view already has Curs metadata; avoid loading legacy Info.
            $cnt++;
          }
          if ($cnt < 1) {
             throw new RuntimeException('PACK_VIEW_MEMBERS_NOT_FOUND');
          }

        }
        else {
           throw new RuntimeException('PACK_VIEW_SCOPE_NOT_FOUND');
        }
        $connexio4->closeStmt();
        $connexio3->closeStmt();
        $connexio2->closeStmt();
        $connexio->closeStmt();
      }

      $connexio4->desconectarBD();
      $connexio3->desconectarBD();
      $connexio2->desconectarBD();
      $connexio->desconectarBD();
   }

   /**
    * Browser-only PACK installment availability, matching PackPaymentGate.
    * This does not authorize money: the gate and SIF repeat the checks.
    */
   private static function packFractionUiEnabled(): bool {
      $env = strtoupper(trim((string) (getenv('SIF_ENV') ?: '')));
      return in_array($env, ['DEV', 'DEVELOPMENT', 'TEST', 'TESTING', 'PREPRODUCTION'], true)
         && getenv('SIF_REDSYS_PACK_FRACTION_CHECKOUT_ENABLED') === '1'
         && getenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED') === '1'
         && getenv('SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED') === '1';
   }

   /**
    * Validate read-only legacy group/pack totals in integer cents.
    * This is a display safety boundary, never fiscal coverage or permission
    * to allocate another CHARGE. The PAY/SIF intent checks remain mandatory.
    */
   private static function assertDisplayBalance(mixed $due, mixed $paid): void {
      require_once PrismaWebLayout::path('inc/RedsysExactMoney.php');
      if ((!is_string($due) && !is_int($due))
          || (!is_string($paid) && !is_int($paid))) {
         throw new RuntimeException('GROUPED_VIEW_BALANCE_UNAVAILABLE');
      }
      try {
         $dueCents = RedsysExactMoney::cents(
            RedsysExactMoney::canonicalizeRequest((string) $due)
         );
         $paidCents = RedsysExactMoney::cents(
            RedsysExactMoney::canonicalizeRequest((string) $paid)
         );
      } catch (RuntimeException $error) {
         throw new RuntimeException('GROUPED_VIEW_BALANCE_UNAVAILABLE', 0, $error);
      }
      if ($dueCents <= 0 || $paidCents > $dueCents) {
         throw new RuntimeException('GROUPED_VIEW_BALANCE_UNAVAILABLE');
      }
   }

   /**
    * Read one historical PACK|ID_PACK marker from the legacy description.
    * ID_PACK is an INT column. This is display metadata only, not a payer,
    * bank, fiscal-recipient or invoice authorization.
    */
   private static function packIdFromLegacyObservations(string $observacions): int {
      $packId = null;
      foreach (preg_split('/\\s+/', trim($observacions), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $token) {
         if ($token !== 'PACK' && !str_starts_with($token, 'PACK|')) {
            continue;
         }
         if (preg_match('/^PACK\\|([0-9]+)$/D', $token, $match) !== 1) {
            throw new RuntimeException('PACK_VIEW_REFERENCE_MALFORMED');
         }
         $number = ltrim($match[1], '0');
         if ($number === '' || strlen($number) > 10
             || ($number !== '' && (strlen($number) === 10 && strcmp($number, '2147483647') > 0))) {
            throw new RuntimeException('PACK_VIEW_REFERENCE_MALFORMED');
         }
         $current = (int) $number;
         if ($packId !== null && $packId !== $current) {
            throw new RuntimeException('PACK_VIEW_REFERENCE_CONFLICT');
         }
         $packId = $current;
      }
      if ($packId === null) {
         throw new RuntimeException('PACK_VIEW_REFERENCE_NOT_FOUND');
      }
      return $packId;
   }

   /*********************************** FUNCIONS CONSULTAR ATRIBUTS ***********************************/

   /*
   * @brief Obtens el titol del curs
   * @return Si el curs té un titol, retorna el nom del curs. Altrament, null.
   * @throws Si el curs no té un titol, envia l'excepció 2405
   */
   private function obtenirTitol() {
      if ($this->titol==null)
         throw new Exception('',2405);
      return $this->titol;
   }

   /*
   * @brief Obtens les hores del curs
   * @return Les hores del curs
   * @throws Si el curs no té unes hores, envia l'excepció 2406
   */
   private function obtenirHores() {
      if ($this->hores==null)
         throw new Exception('',2406);
      return $this->hores;
   }

   /*
   * @brief Obtens el preu del curs que s'ha de pagar
   * @return Obtens el preu del curs que s'ha de pagar
   * @throws Si el curs no té un preu, envia l'excepció 2409
   */
   private function obtenirPreuAPagar() {
      if ($this->aPagar==null)
         throw new Exception('',2409);
      return $this->aPagar;
   }

   /**
   * @brief Obtens el codi del curs
   * @return El codi del curs.
   * @throws Si el curs no té un codi, envia l'excepció 2404
   */
   public function obtenirCodi() {
      if ($this->curs==null)
         throw new Exception('',2404);
      return $this->curs;
   }

   /**
   * @brief Obtens la data d'inici de l'edició del curs que es vol pagar
   * @return Obtens la data d'inici de l'edició del curs que es vol pagar
   * @throws Si el curs no té un dati, envia l'excepció 2407
   */
   public function obtenirDataIniciEdicio() {
      if ($this->datai==null)
         throw new Exception('',2407);
      return $this->datai;
   }

   /**
   * @brief Obtens la data de fi de l'edició del curs que es vol pagar
   * @return Obtens la data de fi de l'edició del curs que es vol pagar
   * @throws Si el curs no té un dataf, envia l'excepció 2408
   */
   public function obtenirDataFiEdicio() {
      if ($this->dataf==null)
         throw new Exception('',2408);
      return $this->dataf;
   }

   /*
   * @brief Obtens les edicions
   * @return Obtens les edicions del curs
   * @throws Si el curs no té una llista d'edicions, envia l'excepció «No existeixen edicions del curs»
   */
   private function __obtenirEdicions() {
      if ($this->edicions==null)
         throw new Exception('', 2411);
      return $this->edicions;
   }

   /*
   * @brief Obtens una edició del curs
   * @return Obtens l'edicio corresponent a la posicio $posicio de la llista d'edicions
   */
   private function __obtenirEdicio($posicio) {
      if ($this->__obtenirEdicions() == null and count($this->__obtenirEdicions())==0)
         throw new Exception('', 2411);
      else if ($posicio>=0 && $posicio < count($this->__obtenirEdicions()))
         return $this->edicions[$posicio];
      else
         throw new Exception('', 2411);
   }

   /**
   * @brief Obtens el mes de l'edició del curs
   * @return Obtens el mes de l'edició del curs
   * @throws Si el curs no té una edició, envia l'excepció 2412
   */
   public function obtenirMesEdicio() {
      if ($this->mes==null)
         throw new Exception('',2412);
      return $this->mes;
   }

   /*
   * @brief Obtens el preu del curs que s'ha pagat
   * @return Obtens el preu del curs que s'ha pagat
   * @throws Si el curs no té un preu, envia l'excepció 2410
   */
   private function obtenirPreuPagat() {
      if ($this->pagament==null)
         throw new Exception('',2410);
      return $this->pagament;
   }

   /*
   * @brief Obtens el correu de la inscripció
   * @return Obtens el correu de la inscripció
   * @throws Si la inscripció no té un correu, envia l'excepció 2413
   */
   private function obtenirCorreu() {
      if ($this->email==null)
         throw new Exception('',2413);
      return $this->email;
   }

   /*
   * @brief Obtens el dni de la inscripció
   * @return Obtens el dni de la inscripció
   * @throws Si la inscripció no té un DNI, envia l'excepció 2414
   */
   private function obtenirDni() {
      if ($this->dni==null)
         throw new Exception('',2414);
      return $this->dni;
   }
   /*
   * @brief Obtens el idpag de la inscripció
   * @return Obtens el idpag de la inscripció
   */

   private function obtenirIdPag() {
      return $this->idpag;
   }

   /**
   * @brief Obtens el valor de fraccionat de la inscripció
   * @return Obtens el valor de fraccionat de la inscripció. 0 si no vol fraccionar i 1 si vol fraccionar
   * @throws Si el curs no té una edició, envia l'excepció 1510
   */
   public function obtenirFraccionat() {
      return $this->fraccInsc;
   }

   /*
   * @brief Obtens els texts dels cursos dels packs
   * @return Obtens els texts dels cursos dels packs
   */
   private function textInfoPack() {
      $text = "";
      if (!is_array($this->cursos)) {
         return $text;
      }
      foreach ($this->cursos as $course) {
         if (!is_array($course) || !isset($course[0], $course[1])) {
            throw new RuntimeException('PACK_VIEW_COURSE_INFO_UNAVAILABLE');
         }
         $name = htmlspecialchars((string) $course[0],
            ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
         $dates = htmlspecialchars((string) $course[1],
            ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
         $text .= "<li class='dada titol'><span class='font-weight-bold'>"
            . $name . "</span> (" . $dates . ")</li>";
      }
      return $text;
   }
   /*********************************** FUNCIONS MODIFICAR ATRIBUTS ***********************************/
   /*
   * @brief Mostra la pàgina de pagament d'un curs
   * @return Mostra la pàgina de pagament d'un curs
   */
   public function mostrar() {
      $preuAPagar = floatval($this->obtenirPreuAPagar()->obtenirNumero());
      $preuPagat = floatval($this->obtenirPreuPagat()->obtenirNumero());
      $faltaPagar = $preuAPagar - $preuPagat;
      $preumarcat = false;
      // These placeholders are consumed by the shared GRUP/PACK view.
      // They must be defined even when no transfer or group-course loop runs.
      $mostrar = '';
      $vistaPag = '';
      $textDades = '';
      $priceTotalOrig = 0;
      $textPriceCourseOffer = '';
      $dates = '';
      $durada = '';
      $numeroCursosDiff = $this->tipusInsc === 'P' && is_array($this->edicions)
         ? max(1, count($this->edicions)) : 0;
      $fracc = $this->obtenirFraccionat()
          && ($this->tipusInsc !== 'P' || self::packFractionUiEnabled());

      $mostrar .= "<h1 class='mb-4'>Pagament d'inscripci&oacute</h1>";
      $titolPage = "Pagament d'inscripci&oacute";
      $titol = $this->obtenirTitol()->obtenirTextHTML();

      require_once PrismaWebLayout::path('Template.php');
      $templates = new Template();

      if ( $this->tipusInsc == 'G' ) {
         $connexio = new ConnexioBBDDSTMT('READ_ONLY');
         $connexio->connectarBD();

         // Aggregate only active GRUP enrollments, never PACK/inactive rows.
         // Count ALL members (not only distinct courses) before rendering.
         // No unbounded cursor, no arbitrary member selected by GROUP BY.
         $cnsNumCurs = "SELECT COUNT(*) AS member_count,
             COUNT(DISTINCT `ANY`, `MES`, `CURS`) AS course_count
            FROM inscripcions WHERE IDPAG = ? AND TIPUS_INSC = 'G'
             AND `INSC CURS` IN ('0','1','M')";
         if ( $stmt=$connexio->prepare($cnsNumCurs) ) {
            $idPag = $this->idpag;
            if (!$stmt->bind_param("i", $idPag)
               || !$stmt->execute()
               || !$stmt->store_result()
               || !$stmt->bind_result($groupMemberCount, $numeroCursosDiff)
               || $stmt->fetch() !== true) {
               $connexio->closeStmt();
               throw new RuntimeException('GROUP_VIEW_SCOPE_QUERY_UNAVAILABLE');
            }
            $connexio->closeStmt();
         }
         else {
            throw new RuntimeException('GROUP_VIEW_SCOPE_QUERY_UNAVAILABLE');
         }
         $numeroCursosDiff = (int) $numeroCursosDiff;
         if ((int) $groupMemberCount < 1 || (int) $groupMemberCount > 2000
            || $numeroCursosDiff < 1 || $numeroCursosDiff > 2000) {
            throw new RuntimeException('GROUP_VIEW_SCOPE_NOT_FOUND');
         }
         if ( $numeroCursosDiff > 1 ) {
            $cnsNumCurs2 = "SELECT i.any, i.mes, i.curs, a_pagar, c.datai, c.dataf, c.hores, c.id_preu
            FROM inscripcions as i INNER JOIN curs as c
            ON i.any = c.any and i.mes = c.mes and i.curs = c.curs
            WHERE i.IDPAG = ? AND i.TIPUS_INSC = 'G'
              AND i.`INSC CURS` IN ('0','1','M')
            LIMIT 2001";
            $numPersona = 0;
            if ( $stmt=$connexio->prepare($cnsNumCurs2) ) {
               $stmt->bind_param("i", $idPag);
               $stmt->execute();
               $stmt->store_result();
               $numeroCursosDiff = $stmt->num_rows;
               if ($numeroCursosDiff < 1 || $numeroCursosDiff > 2000) {
                  $connexio->closeStmt();
                  throw new RuntimeException('GROUP_VIEW_COURSE_DATA_UNAVAILABLE');
               }
               $priceTotalOrig = 0;
               $priceTotalAct = 0;
               $stmt->bind_result($anyCurs, $mesCurs, $codiCurs, $aPagar, $datai, $dataf, $hores, $idPreu);
               $textDades = '';
               while ( $stmt->fetch() ) {
                  $numPersona++;
                  $nameCourse = $this->__searchNameCourse( $codiCurs );
                  $datesCourse = $this->__obtenirDatesLlarges($datai, $dataf);
                  $priceCourseOrig = $this->__getPriceOriginal( $anyCurs, $mesCurs, $codiCurs );
                  $priceCourseOffer = $aPagar;

                  $priceTotalOrig += $priceCourseOrig;
                  $priceTotalAct += $priceCourseOffer;

                  $textPrice = new Text($priceCourseOffer);
                  $textPriceCourseOffer = $textPrice->replace(".", ",");

                  $msg = $templates->getTemplate_Dades_RequadreDadesCursGrup();
               	$names_template = array("[NUM]", "[TITOL]", "[DATAI_DATAF]", "[HORES]", "[PAY_ORIG]", "[PAY_DESC]");
               	$names_function   = array($numPersona, $nameCourse, $datesCourse, $hores, $priceCourseOrig, $textPriceCourseOffer);
               	$textDades .= str_replace($names_template, $names_function, $msg);
               }
               $preumarcat = 1;
               $textPrice = new Text($priceTotalAct);
               $textPriceCourseOffer = $textPrice->replace(".", ",");
               $connexio->closeStmt();
            }
            else {
               throw new RuntimeException('GROUP_VIEW_COURSE_QUERY_UNAVAILABLE');
            }
         }
         else {
            $durada = $this->obtenirHores()->obtenirNumero();
            $dates = $this->__obtenirEdicio(0)->mostrarEdicio();
         }
         $connexio->desconectarBD();
      }
      else if ( $this->tipusInsc == 'P' ) {
         $textInfoPack = "";
         for ($i=0; $i<count($this->edicions); $i++) {
            $textInfoPack .= "<li>".$this->edicions[$i]->mostrarEdicioPagamentPack()."</li>";
         }
      }
      /* ########      VISTA TARGETA I TRANSFE      ######## */
      if ( $faltaPagar > 0 ) {
         $vistaPag = $this->__mostrarPagamentTargeta(1);
         $vistaPag .= $this->__mostrarPagamentTransferencia(1);
         $vistaPag .= $this->__modalError();
         $vistaPag .= $this->__modalSuccess();
      }
      else {
         $vistaPag .= $this->tipusInsc === 'P'
             ? "<p>El pack està pagat en la seva totalitat.</p>"
             : "<p>L'import del curs està pagat en la seva totalitat</p>";
      }
      $vistaPag .= $this->__modalLoading();

      if ( $this->tipusInsc == 'G'  ) {
         $msg = $templates->getTemplate_Pagament_VistaGrup( $numeroCursosDiff, $this->obtenirFraccionat(), $preuPagat );
         $names_template = array("[TITOL_PAGE]", "[TITOL]", "[DATAI_FATAF]", "[DURADA]",
            "[PAY]", "[PRICE_PAY]", "[FALTA_PAY]", "[PAY_TOTAL_ORIG]", "[PAY_TOTAL_DESC]",
            "[DADES]", "[VISTA_PAY]");
         $groupPercent = $preuAPagar > 0
            ? max(0, min(100, (int) round(100 * $preuPagat / $preuAPagar))) : 100;
         $groupMoney = static fn(float $amount): string =>
            number_format($amount, 2, ',', '.');
         $names_function   = array($titolPage, $titol, $dates, $durada,
            $groupMoney($preuAPagar), $groupMoney($preuPagat), $groupMoney($faltaPagar), $priceTotalOrig, $textPriceCourseOffer,
            $textDades, $vistaPag);
         // Resolve display percentages before inserting the payment form.
         $msg = str_replace(['[PERCENT_PAID]', '[PERCENT_PENDING]'],
            [(string) $groupPercent, (string) (100 - $groupPercent)], $msg);
         $mostrar = str_replace($names_template, $names_function, $msg);
      }
      else if ( $this->tipusInsc == 'P'  ) {
         $msg = $templates->getTemplate_Pagament_VistaPack($numeroCursosDiff, $fracc, $preuPagat);
         $names_template = array("[TITOL_PAGE]", "[TITOL]", "[PAY]", "[VISTA_PAY]",
            "[PREU_PAGAT]", "[FALTA_PAGAR]", "[TEXT_INFO_PACK]");
         // Visual totals only; PAY/SIF independently re-validate the charge.
         $packPercent = $preuAPagar > 0
            ? max(0, min(100, (int) round(100 * $preuPagat / $preuAPagar))) : 100;
         $packMoney = static fn(float $amount): string =>
            number_format(max(0.0, $amount), 2, ',', '.');
         $names_function = array($titolPage, $titol, $packMoney($preuAPagar), $vistaPag,
            $packMoney($preuPagat), $packMoney($faltaPagar), $textInfoPack);
         $mostrar = str_replace($names_template, $names_function, $msg);
         $mostrar = str_replace(
            array('[PERCENT_PAID]', '[PERCENT_PENDING]'),
            array((string) $packPercent, (string) (100 - $packPercent)),
            $mostrar
         );
      }

      return $mostrar;
   }

   /*
   * @brief Mostra les dates en text
   * @return Retorna les dates en text
   */
   private function __obtenirDatesLlarges($datai, $dataf) {
      require_once PrismaWebLayout::path('Date.php');
      $objDataI = new Date($datai);
      $objDataF = new Date($dataf);

      if ( $objDataI->getAny() != $objDataF->getAny() ) {
         //De l'1 de desembre de 2021 al 15 de febrer de 2022
         //De l'1 de desembre de 2021 a l'11 de febrer de 2022
         //Del 2 de desembre de 2021 al 15 de febrer de 2022
         //Del 2 de desembre de 2021 a l'11 de febrer de 2022
         $textDates = $objDataI->getPronomDel()."".$objDataI->getDataLlarga()."
         ".$objDataF->getPronomAl()."".$objDataF->getDataLlarga()."";
      }
      else {
         if ( $objDataI->getMes() != $objDataF->getMes() ) {
            //Del 4 d'abril a l'11 de maig de 2022
            $textDates = $objDataI->getPronomDel()."".intval($objDataI->getDia())."
            ".$objDataI->getNomMesArticle()."
            ".$objDataF->getPronomAl()."".$objDataF->getDataLlarga()."";
         }
         else {
            //Del 4 al 31 de juliol de 2022
            $textDates = $objDataI->getPronomDel()."".intval($objDataI->getDia())."
            ".$objDataF->getPronomAl()."".$objDataF->getDataLlarga()."";
         }
      }

      return $textDates;
   }

   /*
   * @brief Retorna el preu del curs $codiCurs, de l'edicio $mes i de l'any $any
   * @return Retorna el preu del curs $codiCurs, de l'edicio $mes i de l'any $any
   */
   private function __getPriceOriginal($any, $mes, $codiCurs) {
     require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
     $connexio = new ConnexioBBDDSTMT('READ_ONLY');
     $connexio->connectarBD();

     $dadesCurs = "SELECT DATAI, DATAF, ID_PREU FROM curs WHERE
                          ANY = ? AND MES = ? AND CURS LIKE ? AND ESTAT = 1";
     $getPreuCar = "SELECT IMPORT FROM preu WHERE ID = ?
                           AND DATAI <= CURRENT_TIMESTAMP AND
                           (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP)";

     if ( $stmt=$connexio->prepare( $dadesCurs ) ) {
        $stmt->bind_param("iss", $any, $mes, $codiCurs);
        $stmt->execute();
        $stmt->bind_result($datai, $dataf, $idPreu);
        $stmt->fetch();

        $connexio->closeStmt();
     }
     else
        throw new Exception('',2415);

     if ( $stmt=$connexio->prepare( $getPreuCar ) ) {
        $stmt->bind_param("i", $idPreu);

        $stmt->execute();
        $stmt->bind_result($price);
        $stmt->fetch();

        $connexio->closeStmt();
     }
     else
        throw new Exception('',2416);

      $connexio->desconectarBD();

      return $price;

   }

   /*
   * @brief Retorna el nom del curs del curs amb codi $course
   * @return Retorna el nom del curs del curs amb codi $course
   */
   private function __searchNameCourse( $course ) {
     require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
      $connexio = new ConnexioBBDDSTMT('READ_ONLY');
      $connexio->connectarBD();

      $cnsNomCurs = "SELECT TITOL FROM informacio WHERE CODI_CURS LIKE ? AND ESTAT = 1";

      if ( $stmt=$connexio->prepare( $cnsNomCurs ) ) {
         $stmt->bind_param("s", $course);
         $stmt->execute();
         $stmt->bind_result($nomCurs);
         $stmt->fetch();
         $connexio->closeStmt();
      }
      else
         throw new Exception('',2417);

      $connexio->desconectarBD();
      return $nomCurs;
   }


   /*
   * @brief Mostra la pàgina de confirmació d'una inscripció
   * @return Mostra la pàgina de confirmació d'una inscripció
   */
   public function mostrarPaginaConfirmacio() {
      // The confirmation page is also reachable before payment OTP: never
      // show an academic, responsible-person or Secretary payer address.
      $correu = (getenv('SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED') === '1'
         || $this->mixedCourseOtpReceiptOnly())
         ? 'autoritzada per al pagament'
         : $this->obtenirCorreu()->obtenirText();
      $preuAPagar = floatval($this->obtenirPreuAPagar()->obtenirNumero());
      $preuPagat = floatval($this->obtenirPreuPagat()->obtenirNumero());
      $faltaPagar = $preuAPagar - $preuPagat;

      $titolPagina = "Confirmació de la inscripció";
      $rebutConfirmacio = "el missatge de confirmació de la inscripció";

      require_once PrismaWebLayout::path('Template.php');
      $templates = new Template();

      $msg = $templates->getTemplate_Pagament_VistaPagHeader();
   	$names_template = array("[EMAIL]", "[PAY]", "[TITOL_PAGE]", "[REBUT_CONF]");
   	$names_function   = array($correu, $faltaPagar, $titolPagina, $rebutConfirmacio);
   	$mostrar = str_replace($names_template, $names_function, $msg);
      // Resum de només lectura; cap canvi de guarda ni autoritat dels imports.
      if ($faltaPagar > 0) {
         $percent = $preuAPagar > 0 ? (int) round(100 * min($preuAPagar, max(0, $preuPagat)) / $preuAPagar) : 100;
         $percent = max(0, min(100, $percent));
         $balancePercent = 100 - $percent;
         $titlePrice = $this->tipusInsc === 'P' ? 'Preu del pack' : 'Preu del grup';
         $fmt = static fn(float $v): string => number_format(max(0, $v), 2, ',', '.');
         $summary = "<section class='prisma-confirmation-payment-summary' aria-label='Estat del pagament'>"
           . "<h2>Estat del pagament</h2><div class='prisma-installment-figures'>"
           . "<div><span>" . $titlePrice . "</span><strong>" . $fmt($preuAPagar) . " €</strong></div>"
           . "<div><span>Pagat</span><strong>" . $fmt($preuPagat) . " €</strong></div>"
           . "<div><span>Pendent</span><strong>" . $fmt($faltaPagar) . " €</strong></div>"
           . "</div><div class='prisma-installment-track' role='progressbar' aria-label='Percentatge abonat' aria-valuemin='0' aria-valuemax='100' aria-valuenow='" . $percent . "'>"
           . "<span style='width:" . $percent . "%'></span></div>"
           . "<div class='prisma-installment-caption'><span>" . $percent . "% abonat</span><span>" . $balancePercent . "% pendent</span></div></section>";
         $oldAmount = "<p>L'import a pagar és de <span class='font-weight-bold'>" . $faltaPagar . "</span> euros.</p>";
         if (str_contains($mostrar, $oldAmount)) $mostrar = str_replace($oldAmount, $summary, $mostrar);
      }


      $mostrar .= $this->__mostrarPagamentTargeta(2);
      $mostrar .= $this->__modalError();
      $mostrar .= $this->__mostrarPagamentTransferencia(2);

      $mostrar .= $templates->getTemplate_Pagament_VistaPagFooter();
      $mostrar .= $this->__modalLoading();
      return $mostrar;
   }

   /*
   * @brief Mostra l'apartat del pagament amb targeta
   * @return Mostra l'apartat del pagament amb targeta. Si $tipus es 1, llavors mostra
            l'apartat segons la pagina de pagament. Si $tipus és 2, llavors mostra
            l'apartat segons la pagina de la confirmació de pagament
   */
   private function __mostrarPagamentTargeta( $vista ) {
      $aPagar = $this->obtenirPreuAPagar()->obtenirNumero();
      $preuPagat = $this->obtenirPreuPagat()->obtenirNumero();

      $faltaPagar = $aPagar - $preuPagat;
      $editableFraction = $this->obtenirFraccionat()
         && ($this->tipusInsc !== 'P' || self::packFractionUiEnabled());
      if ($this->mixedCourseOtpReceiptOnly()) {
         return '<p role="status">El pagament amb targeta requereix la verificació del destinatari. Contacta amb Secretaria.</p>';
      }
      $otpEnabled = getenv('SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED') === '1';
      $freshProof = $vista === 2
         ? ($GLOBALS['prisma_fresh_confirmation_proof'] ?? null) : null;
      $useFresh = $otpEnabled && is_string($freshProof)
         && preg_match('/^[a-f0-9]{64}$/D', $freshProof) === 1;
      if ($otpEnabled) {
         self::assertGroupedOtpRenderAvailable($this->tipusInsc);
      }
      // Preserve the invitation generation verified by the PAY gateway when
      // issuing the short checkout token. Fresh sessions retain generation 0.
      $verified = $GLOBALS['prisma_payment_verified_payer'] ?? null;
      $proof = is_array($verified) ? ($verified['grouped_payment_access'] ?? null) : null;
      $product = $this->tipusInsc === 'P' ? 'PACK' : 'GRUP';
      $version = is_array($proof) && ($verified['source'] ?? null) === 'PAY_ACCESS_EMAIL_VERIFIED'
          && ($proof['source'] ?? null) === $product && ($proof['idpag'] ?? null) === (int)$this->obtenirIdPag()
          && is_int($proof['version'] ?? null) && $proof['version'] >= 0
          && is_int($proof['verified_until'] ?? null) && $proof['verified_until'] > time()
          ? $proof['version'] : 0;
      if ($otpEnabled && $this->tipusInsc === 'G'
         && !filter_var(getenv('SIF_REDSYS_GROUP_CUTOVER_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN)
         && !RecipientScopedCheckout::enabled()) {
         throw new RuntimeException('GROUPED_OTP_REQUIRES_SIF_GROUP_CHECKOUT');
      }

      require_once PrismaWebLayout::path('Template.php');
      $templates = new Template();
      $urlEfectPagament = PrismaPayUrls::url('/efectPagGrupsAuto/');
      $groupCheckoutToken = '';
      $packCheckoutToken = '';
      if (getenv('SIF_ENV') === 'development' && $this->tipusInsc === 'G'
          && !filter_var(getenv('SIF_REDSYS_GROUP_CUTOVER_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN)
          && !RecipientScopedCheckout::enabled()) {
         return '<p role="status">El pagament amb targeta del grup no està disponible temporalment. Pots consultar les dades de transferència a continuació.</p>';
      }
      if ($this->tipusInsc === 'G'
          && (filter_var(getenv('SIF_REDSYS_GROUP_CUTOVER_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN)
              || RecipientScopedCheckout::enabled())) {
         require_once PrismaWebLayout::path('GroupCheckoutToken.php');
         $groupCheckoutToken = GroupCheckoutToken::issue((int) $this->obtenirIdPag(), $version);
         $urlEfectPagament = PrismaPayUrls::url('/confirmarFacturacioGrup/');
      }

      if ($this->tipusInsc === 'P') {
         // DEC-PAY-BILLING-CONFIRM: no new PACK card payment can skip
         // the editable fiscal confirmation screen while its cutover is OFF.
         if (!filter_var(getenv('SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN)
             && !RecipientScopedCheckout::enabled()) {
            return '<p role="status">El pagament del pack no està disponible temporalment. Contacta amb secretaria.</p>';
         }
         require_once PrismaWebLayout::path('PackCheckoutToken.php');
         $packCheckoutToken = PackCheckoutToken::issue((int) $this->obtenirIdPag(), $version);
         $urlEfectPagament = PrismaPayUrls::url('/confirmarFacturacioPack/');
      }

      $inputNom = $templates->getTemplate_Web_Formulari_Nom();
      $names_template = array("[NOM_LABEL]", "[ID_INPUT]", "[ID_SPAN_ERRONI]");
      $names_function = array($this->tipusInsc === 'P'
         ? 'Nom del pagador declarat' : 'Nom i cognoms del titular de la targeta',
         'nom-titular', 'nom_cognom_titular_erroni');
      $formNom = str_replace($names_template, $names_function, $inputNom);
      if ($this->tipusInsc === 'P') {
         $formNom = str_replace("name='nom-titular'",
            "name='nom-titular' required minlength='2' maxlength='150'", $formNom);
      }

      $inputDni = $templates->getTemplate_Web_Formulari_Dni();
      $names_template = array("[NOM_LABEL]", "[ID_INPUT]", "[ID_SPAN_ERRONI]");
      $names_function = array($this->tipusInsc === 'P'
         ? 'NIF/NIE o document de la matrícula' : 'DNI amb lletra',
         'nif', 'dni_erroni');
      $formDni = str_replace($names_template, $names_function, $inputDni);

      $input = $templates->getTemplate_Web_Formulari_Fraccionat();
      $names_template = array("[NOM_LABEL]", "[ID_INPUT]", "[ID_SPAN_ERRONI]");
      $names_function   = array("Quantitat que vull pagar ara",
      'importPagare', 'import_erroni', 'import', 'importPagat');
      $formFracc = str_replace($names_template, $names_function, $input);
      if ($editableFraction && ($this->tipusInsc === 'P' || $vista === 2)) {
         // El GROUP en vista de confirmació reutilitza el mateix camp que el PACK.
         $helpId = $this->tipusInsc === 'P' ? 'prisma-pack-amount-help' : 'prisma-group-amount-help';
         $formFracc = str_replace("<label>", "<label for='importPagare'>", $formFracc);
         $formFracc = str_replace("id='importPagare' name='importPagare'",
            "id='importPagare' name='importPagare' inputmode='decimal' autocomplete='off' aria-describedby='" . $helpId . " import_erroni'",
            $formFracc);
         $formFracc = str_replace("id='import_erroni'", "id='import_erroni' role='alert' aria-live='polite'", $formFracc);
         $formFracc = "<section class='prisma-installment-amount' data-prisma-pending='[PAY_FALTA]' aria-label='Pagament fraccionat'>"
            . $formFracc
            . "<p id='" . $helpId . "' class='prisma-installment-help'>Pots escriure una quantitat o seleccionar un import ràpid.</p>"
            . "<div class='prisma-installment-shortcuts' role='group' aria-label='Imports ràpids'></div></section>";
      }

      // The installment variant also builds the full replacement array below.
      // Keep this local defined on BOTH form branches (display only).
      $valueInputPayFalta = $faltaPagar;
      if ($editableFraction) {
         $valueInputPayOrig = $this->tipusInsc === 'P' ? $faltaPagar : $aPagar;
         $valueInputPayPayed = $preuPagat;
      }
      else {
         $valueInputPayOrig = $faltaPagar;
         $valueInputPayPayed = $preuPagat;
      }

      $escapedIdpag = htmlspecialchars((string) $this->obtenirIdPag(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
      $textInputs = "<input type='hidden' id='idPag' name='idPag' value='" . $escapedIdpag . "'>";
      if ($packCheckoutToken !== '') {
         $textInputs .= "<input type='hidden' id='pack_checkout_token' name='pack_checkout_token' value='"
            . htmlspecialchars($packCheckoutToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "'>";
      }
      if ($groupCheckoutToken !== '') {
         $textInputs .= "<input type='hidden' id='group_checkout_token' name='group_checkout_token' value='"
            . htmlspecialchars($groupCheckoutToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "'>";
      }
      if ($useFresh) {
         $textInputs .= "<input type='hidden' name='fresh_authorization' id='prisma-fresh-confirmation-authorization' value='"
            . htmlspecialchars($freshProof, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "'>";
         // The authenticated enrollment session supplies payer identity.
         $formNom = '';
         $formDni = '';
      }
      // Academic document and email are never exposed before OTP access.
      if (!$otpEnabled) {
         $escapedDni = htmlspecialchars((string) $this->obtenirDni()->obtenirText(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
         $textInputs .= "<input type='hidden' id='dniInscrit' name='dniInscrit' value=\"" . $escapedDni . "\">";
         $escapedEmail = htmlspecialchars((string) $this->obtenirCorreu()->obtenirText(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
         $textInputs .= "<input type='hidden' id='email' name='email' value='" . $escapedEmail . "'>";

      }

      if ($otpEnabled && !$useFresh) {
         // The exact CURS email-code panel; no name, document or academic email.
            $otpPanel = '<section class="prisma-pay-otp" aria-labelledby="prisma-pay-access-heading">'
               . '<h3 id="prisma-pay-access-heading">Verificació de l\'accés</h3>'
               . '<p class="prisma-pay-otp-description">Per continuar amb el pagament, sol·licita un codi temporal '
               . 'al correu autoritzat per a aquesta matrícula. No cal indicar el nom ni el DNI de l\'alumne.</p>'
               . '<div class="prisma-pay-otp-actions">'
               . '<button type="button" id="prisma-pay-request-code" class="prisma-pay-otp-request">'
               . 'Sol·licita codi d\'accés</button></div>'
               . '<div id="prisma-pay-code-step" class="prisma-pay-otp-code-step" hidden>'
               . '<label for="prisma-pay-code">Introdueix el codi temporal de 6 xifres</label>'
               . '<div class="prisma-pay-otp-code-fields">'
               . '<input type="text" class="form-control" id="prisma-pay-code" maxlength="6"'
               . ' inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}">'
               . '<button type="button" id="prisma-pay-verify-code" class="prisma-pay-otp-confirm">'
               . 'Verifica el codi</button></div></div>'
               . '<p id="prisma-pay-code-status" class="prisma-pay-otp-status"'
               . ' role="status" aria-live="polite"></p>'
               . '<input type="hidden" id="prisma-pay-otp-verified" value="0"></section>';
            // Hidden input slot is placed AFTER the amount selection, so the
            // payment sum is visible/editable before requesting the OTP.
            $textInputs .= $otpPanel;
            $formNom = '';
            $formDni = '';
      }
      $msg = $templates->getTemplate_Web_Pagaments_PagamentAmbTargeta( $vista, "R", 1, $editableFraction );
   	$names_template = array("[PAY_ORIG]", "[PAY_PAGAT]", "[PAY_FALTA]",
         "[URL_PAY]", "[FORM_NOM]", "[FORM_DNI]", "[INPUT_FRACC]", "[INPUTS_HIDDEN]");
   	$names_function   = array($valueInputPayOrig, $valueInputPayPayed, $valueInputPayFalta,
         $urlEfectPagament, $formNom, $formDni, $formFracc, $textInputs);
   	$mostrar = str_replace($names_template, $names_function, $msg);
      if ($otpEnabled && !$useFresh) {
         $mostrar = str_replace(
            "id='form_enviar_dades' role='button'",
            "id='form_enviar_dades' role='button' aria-disabled='true' tabindex='-1' data-otp-locked='1'",
            $mostrar
         );
      }

   	if ($vista === 2 && $this->tipusInsc === 'G' && $editableFraction) {
         $mostrar = str_replace("<div class='form-dades'>",
            "<div class='form-dades prisma-group-confirmation-checkout'>", $mostrar);
      }
      if ($this->tipusInsc === 'P') {
         $mostrar = str_replace("<div class='form-dades'>",
            "<div class='form-dades prisma-pack-card'>", $mostrar);
         if (!$otpEnabled) {
         $payerNotice = "<p class='prisma-pack-payer-note'>Indica el nom de qui fa el pagament. "
            . "Per verificar la matrícula, introdueix el document que figura a la inscripció, "
            . "encara que el pagador sigui una altra persona. Al pas següent podràs revisar "
            . "per separat el pagador declarat i les dades fiscals de la factura.</p>";
         $mostrar = str_replace($formNom, $payerNotice . $formNom, $mostrar);
         }
      }

      return $mostrar;
   }

   /**
    * Keep the grouped view aligned with the authoritative PAY OTP source policy.
    * PROD is allowed only on PAY with the actual SIF policy loaded and qualified.
    * This admits rendering, not access verification, recipient or money.
    */
   private static function assertGroupedOtpRenderAvailable(string $type): void {
      if (getenv('SIF_PAYMENT_ACCESS_OTP_ENABLED') !== '1') {
         throw new RuntimeException('GROUPED_OTP_NOT_AVAILABLE_IN_THIS_ENVIRONMENT', 503);
      }
      $environment = getenv('SIF_ENV');
      if ($environment === 'production') {
         $source = match ($type) {
            'P' => 'PACK',
            'G' => 'GRUP',
            default => null,
         };
         // pay-web.php loads the SIF autoloader; a standalone WEB renderer must
         // fail closed instead of duplicating/replacing the production gate.
         if ($source === null
            || !class_exists(\Prisma\Sif\Service\GroupedPaymentAccessOtpService::class)
            || !\Prisma\Sif\Service\GroupedPaymentAccessOtpService::productionSource($source)) {
            throw new RuntimeException('GROUPED_OTP_PRODUCTION_SOURCE_NOT_READY', 503);
         }
         return;
      }
      if (!in_array($environment, ['development', 'preproduction'], true)) {
         throw new RuntimeException('GROUPED_OTP_NOT_AVAILABLE_IN_THIS_ENVIRONMENT', 503);
      }
   }

   /*
   * @brief Mostra l'apartat del pagament amb targeta
   * @return Mostra l'apartat del pagament amb targeta. Si $tipus es 1, llavors mostra
            l'apartat segons la pagina de pagament. Si $tipus és 2, llavors mostra
            l'apartat segons la pagina de la confirmació de pagament
   */
   private function mixedCourseOtpReceiptOnly(): bool {
      require_once PrismaWebLayout::path('inc/GroupedPaymentAccessToken.php');
      return GroupedPaymentAccessToken::mixedCourseOtpMode();
   }

   private function __mostrarPagamentTransferencia($vista) {
      require_once PrismaWebLayout::path('Template.php');
      $templates = new Template();

      $msg = $templates->getTemplate_Web_Pagaments_PagamentAmbTransferencies( $vista, $this->tipusInsc);
      if ($this->tipusInsc === 'P') {
         // PACK bank references use the verified numeric ID_PACK, not IDPAG or info_pack.CODI.
         if (!is_int($this->idPack) || $this->idPack <= 0) {
            throw new RuntimeException('PACK_TRANSFER_ID_PACK_INVALID');
         }
         $transferCode = htmlspecialchars(
            (string) $this->idPack, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'
         );
         $transferMonth = '';
      }
      else {
         $transferCode = $this->obtenirCodi()->obtenirText();
         $transferMonth = $this->obtenirMesEdicio()->obtenirText();
      }
   	$names_template = array("[CODI]", "[MES]", "[ID_PACK]");
   	$names_function   = array($transferCode, $transferMonth, $transferCode);
   	$mostrar = str_replace($names_template, $names_function, $msg);

      return $mostrar;
   }

   /*
   * @brief Retorna un modal d'error
   * @return Retorna un modal d'error
   */
   private function __modalError() {
      $mostrar = "<div class='modal fade in' id='modalErrors' tabindex='-1' role='dialog' aria-labelledby='modalErrorsTitle' aria-hidden='true'>
   		<div class='modal-dialog modal-dialog-centered modal-notify modal-danger' role='document'>
   			<div class='modal-content w-100'>
   				<div class='modal-header border-0 bg-danger text-white'>
   					<p class='modal-title modal-title-danger text-white float-left' id='modalErrorsTitle'>Errors</p>

   					<button role='button' class='close' data-dismiss='modal' aria-label='Close'><span aria-hidden='true' class='text-white'>×</span></button>
   				</div>
   				<div class='modal-body' id='modalErrorsBody'></div>
   				<div class='modal-footer justify-content-center text-center'>
   					<a role='button' class='btn btn-danger waves-effect waves-light' aria-label='Close' data-dismiss='modal'>Tanca</a>
   				</div>
   			</div>
   		</div>
   	</div>";

   	return $mostrar;
   }

   /*
   * @brief Retorna un modal de success
   * @return Retorna un modal de success
   */
   private function __modalSuccess() {
      $mostrar = "<div class='modal fade in' id='modalSuccess' tabindex='-1' role='dialog' aria-labelledby='modalSuccessTitle' aria-hidden='true'>
   		<div class='modal-dialog modal-dialog-centered modal-notify modal-success' role='document'>
   			<div class='modal-content'>
   				<div class='modal-header border-0 text-white'>
   					<p class='modal-title modal-title-success text-white float-left' id='modalSuccessTitle'>Inscripció realitzada</p>

   					<button role='button' class='close' data-dismiss='modal' aria-label='Close'><span aria-hidden='true' class='text-white'>×</span></button>
   				</div>
   				<div class='modal-body' id='modalSuccessBody'></div>
   				<div class='modal-footer justify-content-center text-center'>
   					<a role='button' class='btn btn-success waves-effect waves-light' id='close-sucess'>Close</a>
   				</div>
   			</div>
   		</div>
   	</div>";

   	return $mostrar;
   }

   /*
   * @brief Retorna un modal de Loading
   * @return Retorna un modal de Loading
   */
   private function __modalLoading() {
      $mostrar = "<div class='modal' id='modalLoading' tabindex='-1' role='dialog'
      aria-labelledby='modalLoading' style='display: none' aria-modal='true'>
         <div class='modal-dialog modal-dialog-centered' role='document'>
            <div class='modal-content w-100 border-0'>
               <div class='modal-body'>
                  <div id='loading-wrapper'>
                     <div id='loading-text'>Enviant...</div>
                     <div id='loading-content'></div>
                  </div>
               </div>
            </div>
         </div>
    	</div>";

   	return $mostrar;
   }

}
?>
