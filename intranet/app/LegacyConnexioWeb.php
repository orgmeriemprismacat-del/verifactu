<?php
require_once __DIR__ . '/IntranetLegacyDatabaseConfig.php';
require_once __DIR__ . '/IntranetMysqliConnection.php';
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
   public $port;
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
      // Independent legacy writer configuration, with private file compatibility.
      $this->writerBase = IntranetLegacyDatabaseConfig::read('WEB');
      ['host'=>$servidor,'name'=>$bbdd,'user'=>$usuari,'password'=>$pw,'port'=>$port] = $this->writerBase;
      $this->writerProfile = $profile;
      if ($profile !== null) {
         $settings = TransitionalDedicatedWebWriter::settings($profile,$this->writerBase);
         $usuari=$settings['user']; $pw=$settings['password'];
      }
      $this->port=$port;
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
      if (TransitionalDedicatedWebWriter::requested()) {
         if ($this->writerProfile === null) {
            TransitionalLegacyWriterGuard::assertWebConfig((string)$this->nomBD,(string)$this->servidor,(string)$this->nomUsuari);
         } else {
            $expected=TransitionalDedicatedWebWriter::settings($this->writerProfile,$this->writerBase);
            if ($this->nomBD!==$expected['name'] || $this->servidor!==$expected['host']
                || $this->nomUsuari!==$expected['user'] || $this->password!==$expected['password']
                || $this->port!==$expected['port']) throw new RuntimeException('Dedicated WEB configuration changed',503);
         }
      }
      $this->desconectarBD();
      $this->connexio = IntranetMysqliConnection::open($this->servidor, $this->nomUsuari, $this->password, $this->nomBD, $this->port, 'utf8');

      $this->verifiedWriter = null;
      $this->verifiedWriterThread = null;
      try {
         if (TransitionalDedicatedWebWriter::requested() && $this->writerProfile !== null) {
            TransitionalDedicatedWebWriter::assertMysqli($this->connexio,$this->writerProfile);
            $this->verifiedWriter = $this->connexio;
            $this->verifiedWriterThread = (int)$this->connexio->thread_id;
         } else TransitionalLegacyWriterGuard::assertWebSession($this->connexio);
      } catch (Throwable $e) { $this->desconectarBD(); throw $e; }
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
      } else {
         TransitionalLegacyWriterGuard::assertWebSession($this->connexio);
         TransitionalLegacyWriterGuard::assertSql($sentenciaSQL);
      }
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
      } else {
         TransitionalLegacyWriterGuard::assertWebSession($this->connexio);
         TransitionalLegacyWriterGuard::assertSql($sentenciaSQL);
      }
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
         $db = IntranetMysqliConnection::open($allocator['host'],$allocator['user'],$allocator['password'],$allocator['name'],$allocator['port'],'utf8mb4');
      } else {
         $db = IntranetMysqliConnection::open($this->servidor, $this->nomUsuari, $this->password, $this->nomBD, $this->port, 'utf8mb4');
      }
      $lockHeld = false;
      try {
         TransitionalDedicatedWebWriter::assertMysqli($db,'INTRA_ALLOCATOR');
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
      if ($this->sentencia) {
         $statement = $this->sentencia;
         $this->sentencia = null;
         $statement->close();
      }
   }

   /*
   * @brief Desconnexió de la base de dades
   * @return Es desconnecta la connexió a la BD.
   */
   function desconectarBD()
   {
      $this->releaseIdPag();
      $this->verifiedWriter = null;
      $this->verifiedWriterThread = null;
      $this->sentencia = null;
      if ($this->connexio) {
         $connection = $this->connexio;
         $this->connexio = null;
         $connection->close();
      }
   }
}
?>
