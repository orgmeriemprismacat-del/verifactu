<?php
require_once __DIR__ . '/TransitionalLegacyWriterGuard.php';
require_once __DIR__ . '/TransitionalDedicatedWebWriter.php';
/**
* @class LegacyConnexioWeb
* @brief Contó tota la informació relacionada amb la connexió a la base de dades Intranet
*/
class LegacyConnexioWeb {
   public $servidor; /**< string Nom de la maquina on es troba la BD, generalment es localhost */
   public $nomBD; /**< string Nom de la BD  */
   public $nomUsuari; /**< string Nom del usuari autoritzat a entrar a la BD  */
   public $password; /**< string Contrasenyaa de l'usuari */
   public $numRows; /**< string Numero files de la consulta */

   public $connexio; /**< string La connexio a la base de dades. Ex: $connexio = mysqli_connect('localhost',$usuari,$pw,$bbdd);  */
   public $sentencia; /**< string La consultat a la base de dades. Ex: $result_dates = mysqli_query ($connexio, "SELECT XXX");  */

   /*********************************** FUNCIONS CONSTRUCTORS /***********************************/
   /*
   * @brief Constructor de la classe
   * @return Connexió de la base de dades.
   */
   private ?string $writerProfile = null;
   private ?mysqli $verifiedWriter = null;
   private ?int $verifiedWriterThread = null;
   private array $writerBase = [];

   public function __construct(?string $profile = null)
   {
      // Keep the legacy writer credentials private and separate from the read-only DSN.
      $config = dirname(__DIR__) . '/private/config/parametres-connexio-web.php';
      if (!is_file($config) || !is_readable($config) || is_link($config)) {
         throw new RuntimeException('INTRANET_LEGACY_WEB_CONFIG_UNAVAILABLE', 503);
      }
      require $config;

      $this->writerBase = ['host'=>$servidor,'name'=>$bbdd,'user'=>$usuari,'password'=>$pw];
      $this->writerProfile = $profile;
      if ($profile !== null) {
         $settings = TransitionalDedicatedWebWriter::settings($profile,$this->writerBase);
         $usuari=$settings['user']; $pw=$settings['password'];
      }
      $this->servidor=$servidor;
      $this->nomBD=$bbdd;
      $this->nomUsuari=$usuari;
      $this->password=$pw;
      $this->numRows=0;
      TransitionalLegacyWriterGuard::assertWebConfig((string)$this->nomBD,(string)$this->servidor,(string)$this->nomUsuari);
   }

   /*
   * @brief Connexió a la base de dades
   * @return S'ha connectat a la base de dades.
   */
   public function connectarBD()
   {
      /* Obrim la connexió */
      $this->connexio = new mysqli($this->servidor,$this->nomUsuari,$this->password, $this->nomBD);

      /* Comprovem la connexió */
      if (mysqli_connect_errno()) {
         throw new Exception("No es pot connectar: " . mysqli_connect_error());
      }

      $this->verifiedWriter = null;
      $this->verifiedWriterThread = null;
      if (TransitionalDedicatedWebWriter::requested() && $this->writerProfile !== null) {
         try { TransitionalDedicatedWebWriter::assertMysqli($this->connexio,$this->writerProfile); }
         catch (Throwable $e) { $this->connexio->close(); throw $e; }
         $this->verifiedWriter = $this->connexio;
         $this->verifiedWriterThread = (int)$this->connexio->thread_id;
      } else TransitionalLegacyWriterGuard::assertWebSession($this->connexio);
      $this->connexio->set_charset("utf8");
   }

   /*
   * @brief Fer una consulta a la base de dades
   * @param $sentenciaSQL Consulta SQL que es vol fer a la base de dades.
   * @return Realitza la consulta a la base de dades.
   */
   function consultarBD($sentenciaSQL)
   {
      if (TransitionalDedicatedWebWriter::requested() && $this->writerProfile !== null) {
         if ($this->verifiedWriter !== $this->connexio || $this->verifiedWriterThread !== (int)$this->connexio->thread_id)
            throw new RuntimeException('Dedicated WEB session changed',503);
         TransitionalDedicatedWebWriter::assertPrepared($sentenciaSQL,$this->writerProfile);
      } else TransitionalLegacyWriterGuard::assertSql($sentenciaSQL);
      $this->sentencia =$this->connexio->prepare($sentenciaSQL);
      return $this->sentencia;
   }

   /*
   * @brief Fer una consulta a la base de dades
   * @param $sentenciaSQL Consulta SQL que es vol fer a la base de dades.
   * @return Realitza la consulta a la base de dades.
   */
   function prepare($sentenciaSQL)
   {
      if (TransitionalDedicatedWebWriter::requested() && $this->writerProfile !== null) {
         if ($this->verifiedWriter !== $this->connexio || $this->verifiedWriterThread !== (int)$this->connexio->thread_id)
            throw new RuntimeException('Dedicated WEB session changed',503);
         TransitionalDedicatedWebWriter::assertPrepared($sentenciaSQL,$this->writerProfile);
      } else TransitionalLegacyWriterGuard::assertSql($sentenciaSQL);
      $this->sentencia = $this->connexio->prepare($sentenciaSQL);
      return $this->sentencia;
   }

   /*
   * @brief Torna el id de l'ultim registre inserit
   * @return Retorna el id de l'ultim registre inserit.
   */
   function lastInsertId()
   {
      return $this->connexio->insert_id;
   }

   /**
   * Reserva independent de transaccions de la inscripcio (connexio dedicada).
   * WEB i INTRANET comparteixen l'UNICA taula WEB idpag_sequence.
   */
   function reserveIdPag($timeoutSeconds = 10)
   {
      if (TransitionalDedicatedWebWriter::requested()) {
         if ($this->writerProfile === null) throw new RuntimeException('IDPAG requires an authorized writer',503);
         $allocator = TransitionalDedicatedWebWriter::settings('INTRA_ALLOCATOR',$this->writerBase);
         $db = new mysqli($allocator['host'],$allocator['user'],$allocator['password'],$allocator['name'],3306);
      } else {
         $db = new mysqli($this->servidor, $this->nomUsuari, $this->password, $this->nomBD);
      }
      if ($db->connect_errno) {
         throw new Exception('No es pot obrir la connexio WEB per reservar IDPAG');
      }
      $lockHeld = false;
      try {
         TransitionalDedicatedWebWriter::assertMysqli($db,'INTRA_ALLOCATOR');
         $db->set_charset('utf8mb4');
         $lockName = 'prisma_inscripcions_idpag_allocator';
         $stmt = $db->prepare('SELECT GET_LOCK(?, ?)');
         if (!$stmt) {
            throw new Exception('No es pot preparar el lock IDPAG');
         }
         try {
            $stmt->bind_param('si', $lockName, $timeoutSeconds);
            $stmt->execute();
            $stmt->bind_result($acquired);
            $stmt->fetch();
         } finally {
            $stmt->close();
         }
         if ((int) $acquired !== 1) {
            throw new Exception('No s\'ha pogut obtenir el lock IDPAG');
         }
         $lockHeld = true;
         // Autocommit per defecte: l'increment persisteix abans dels altres INSERT.
         if (!$db->query(
            'UPDATE idpag_sequence SET LAST_IDPAG = LAST_INSERT_ID(LAST_IDPAG + 1) WHERE ID = 1'
         ) || $db->affected_rows !== 1) {
            throw new Exception('Falta idpag_sequence o no s\'ha pogut reservar IDPAG');
         }
         $result = $db->query('SELECT LAST_INSERT_ID() AS idpag');
         if (!$result) {
            throw new Exception('No es pot recuperar IDPAG reservat');
         }
         try {
            $row = $result->fetch_assoc();
         } finally {
            $result->free();
         }
         $nextIdPag = $row['idpag'] ?? null;
         if (!is_numeric($nextIdPag) || (int) $nextIdPag <= 0) {
            throw new Exception('IDPAG reservat no valid');
         }
         return (int) $nextIdPag;
      } finally {
         if ($lockHeld) {
            // El tancament de la connexio tambe allibera locks de sessio.
            $unlock = $db->prepare('SELECT RELEASE_LOCK(?)');
            if ($unlock) {
               try {
                  $unlock->bind_param('s', $lockName);
                  $unlock->execute();
               } finally {
                  $unlock->close();
               }
            }
         }
         $db->close();
      }
   }

   /** Compatibilitat amb Intranet.php antic: la reserva ja s'ha alliberat. */
   function releaseIdPag()
   {
      // NO-OP: cap lock d'IDPAG no queda a la connexio de negoci.
   }

   /**
   * @brief Obté el nombre de files afectades en l'última operació MySQL
   * @return Un enter més gran que zero indica el nombre de files afectades o recuperades.
   * El zero indica que no hi ha registres en una actualització amb una sentència UPDATE,
   * que no hi ha files que compleixin la clàusula WHERE de la sentència o que cap
   * consulta ha estat executada encara. -1 indica que la consulta ha retornat un error.
   * Un enter més gran que zero indica el nombre de files afectades o recuperades.
   * El zero indica que no hi ha registres en una actualització amb una sentència UPDATE,
   * que no hi ha files que compleixin la clàusula WHERE de la sentència o que cap consulta
   * ha estat executada encara. -1 indica que la consulta ha retornat un error.
   */
   function affectedRows() {
       return $this->connexio->affected_rows;
   }

   /*
   * @brief Tanca la sessió de la base de dades
   * @return Tanca la sessió de la base de dades
   */
   function closeStmt()
   {
      $this->sentencia->close();
   }

   /*
   * @brief Desconnexió de la base de dades
   * @return Es desconnecta la connexió a la BD.
   */
   function desconectarBD()
   {
      $this->releaseIdPag();
      $this->connexio->close();
   }
}
?>
