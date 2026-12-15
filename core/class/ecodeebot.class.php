<?php
/* This file is part of Jeedom.
 *
 * Jeedom is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Jeedom is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Jeedom. If not, see <http://www.gnu.org/licenses/>.
 */

require_once __DIR__ . '/../../../../core/php/core.inc.php';

class ecodeebot extends eqLogic {

  /** Stored encrypted by the Jeedom core */
  public static $_encryptConfigKey = array('password');

  /** logicalId => [name, subType, unit, isVisible, generic_type, template] */
  const INFO_CMDS = array(
    'state'          => array('Etat', 'string', '', 1, 'MODE_STATE', ''),
    'battery'        => array('Batterie', 'numeric', '%', 1, 'BATTERY', ''),
    'charging'       => array('En charge', 'binary', '', 0, 'BATTERY_CHARGING', ''),
    'cleanState'     => array('Etat nettoyage', 'string', '', 0, '', ''),
    'chargeState'    => array('Etat charge', 'string', '', 0, '', ''),
    'error'          => array('Erreur', 'string', '', 1, '', ''),
    'cleanSpeed'     => array('Puissance aspiration', 'numeric', '', 0, '', ''),
    'waterLevel'     => array('Débit eau', 'numeric', '', 0, '', ''),
    'lastArea'       => array('Dernière surface', 'numeric', 'm²', 1, '', ''),
    'lastDuration'   => array('Dernière durée', 'string', '', 0, '', ''),
    'totalArea'      => array('Surface totale', 'numeric', 'm²', 0, '', ''),
    'totalCleanings' => array('Nombre de nettoyages', 'numeric', '', 0, '', ''),
    'lifeMainBrush'  => array('Vie restante brosse principale', 'numeric', '%', 0, '', ''),
    'lifeSideBrush'  => array('Vie restante brosses latérales', 'numeric', '%', 0, '', ''),
    'lifeFilter'     => array('Vie restante filtre', 'numeric', '%', 0, '', ''),
    'wifiSignal'     => array('Signal Wifi', 'numeric', 'dBm', 0, '', ''),
    'online'         => array('Joignable', 'binary', '', 0, '', ''),
  );

  /** logicalId => [name, node action, icon] */
  const ACTION_CMDS = array(
    'clean'        => array('Nettoyer', 'clean', '<i class="fas fa-play"></i>'),
    'pause'        => array('Pause', 'pause', '<i class="fas fa-pause"></i>'),
    'resume'       => array('Reprendre', 'resume', '<i class="fas fa-step-forward"></i>'),
    'stop'         => array('Stop', 'stop', '<i class="fas fa-stop"></i>'),
    'charge'       => array('Retour base', 'charge', '<i class="fas fa-home"></i>'),
    'playsound'    => array('Localiser (son)', 'playsound', '<i class="fas fa-volume-up"></i>'),
    'emptydustbin' => array('Vider le bac', 'emptydustbin', '<i class="fas fa-trash"></i>'),
    'refresh'      => array('Rafraîchir', '', '<i class="fas fa-sync"></i>'),
  );

  /* ---------------- Node bridge ---------------- */

  public static function dataDir() {
    return __DIR__ . '/../../data';
  }

  /** Stable random client id, created once: Ecovacs binds the session to it */
  public static function clientId() {
    $id = config::byKey('clientId', __CLASS__, '');
    if (!preg_match('/^[0-9a-f]{32}$/', $id)) {
      $id = bin2hex(random_bytes(16));
      config::save('clientId', $id, __CLASS__);
    }
    return $id;
  }

  /**
   * Runs resources/ecodeebot.js and returns its JSON answer.
   * The password is only passed (by environment) when $_withPassword is true.
   */
  public static function bridge($_args, $_withPassword = false, $_timeout = 60) {
    $script = realpath(__DIR__ . '/../../resources/ecodeebot.js');
    $cmd = 'timeout ' . intval($_timeout) . ' node ' . escapeshellarg($script);
    foreach ($_args as $arg) {
      $cmd .= ' ' . escapeshellarg($arg);
    }
    $env = array(
      'PATH' => '/usr/local/bin:/usr/bin:/bin',
      'HOME' => sys_get_temp_dir(),
      'ECODEEBOT_DATA' => self::dataDir(),
      'ECODEEBOT_ACCOUNT' => trim(config::byKey('account', __CLASS__, '')),
      'ECODEEBOT_COUNTRY' => config::byKey('country', __CLASS__, 'FR'),
      'ECODEEBOT_CLIENTID' => self::clientId(),
    );
    if ($_withPassword) {
      $env['ECODEEBOT_PASSWORD'] = config::byKey('password', __CLASS__, '');
    }
    log::add(__CLASS__, 'debug', 'Appel : ' . implode(' ', $_args));
    $proc = proc_open($cmd, array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes, __DIR__ . '/../../resources', $env);
    if (!is_resource($proc)) {
      throw new Exception(__('Impossible de lancer Node.js', __FILE__));
    }
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($proc);
    if (trim($err) != '') {
      log::add(__CLASS__, 'debug', 'stderr : ' . trim($err));
    }
    $lines = array_filter(explode("\n", trim($out)));
    $result = json_decode(end($lines), true);
    if (!is_array($result)) {
      if ($code == 124) {
        throw new Exception(__('Délai dépassé en attendant le cloud Ecovacs', __FILE__));
      }
      if (strpos($err, 'Cannot find module') !== false) {
        throw new Exception(__('Dépendances non installées : relancez-les depuis la page du plugin', __FILE__));
      }
      throw new Exception(__('Réponse invalide du pont Node.js (code ', __FILE__) . $code . ') : ' . substr(trim($err . ' ' . $out), 0, 300));
    }
    if (empty($result['ok'])) {
      if (!empty($result['needLogin'])) {
        config::save('loginState', 'needLogin', __CLASS__);
        throw new Exception(__('Session Ecovacs absente ou expirée : reconnectez le compte dans la configuration du plugin', __FILE__));
      }
      throw new Exception(isset($result['error']) ? $result['error'] : __('Erreur inconnue', __FILE__));
    }
    return $result;
  }

  /* ---------------- Account ---------------- */

  public static function login() {
    if (trim(config::byKey('account', __CLASS__, '')) == '' || config::byKey('password', __CLASS__, '') == '') {
      throw new Exception(__('Renseignez le compte et le mot de passe Ecovacs puis sauvegardez', __FILE__));
    }
    $result = self::bridge(array('login'), true);
    if (!empty($result['verify'])) {
      config::save('loginState', 'waitCode', __CLASS__);
      log::add(__CLASS__, 'info', 'Code de vérification envoyé par e-mail');
      return 'waitCode';
    }
    config::save('loginState', 'ok', __CLASS__);
    log::add(__CLASS__, 'info', 'Connecté au compte Ecovacs');
    self::syncDevices();
    return 'ok';
  }

  public static function verify($_code) {
    $code = preg_replace('/\s+/', '', $_code);
    if ($code == '') {
      throw new Exception(__('Saisissez le code reçu par e-mail', __FILE__));
    }
    self::bridge(array('verify', $code));
    config::save('loginState', 'ok', __CLASS__);
    log::add(__CLASS__, 'info', 'Appareil validé, session enregistrée');
    self::syncDevices();
    return 'ok';
  }

  public static function loginState() {
    $state = config::byKey('loginState', __CLASS__, '');
    if ($state == 'ok' && !file_exists(self::dataDir() . '/session.json')) {
      $state = 'needLogin';
    }
    return $state;
  }

  /* ---------------- Devices ---------------- */

  public static function syncDevices() {
    $result = self::bridge(array('devices'));
    $created = 0;
    foreach ($result['devices'] as $device) {
      $eqLogic = self::byLogicalId($device['did'], __CLASS__);
      if (!is_object($eqLogic)) {
        $eqLogic = new ecodeebot();
        $eqLogic->setEqType_name(__CLASS__);
        $eqLogic->setLogicalId($device['did']);
        $eqLogic->setName(self::uniqueName($device['name']));
        $eqLogic->setIsEnable(1);
        $eqLogic->setIsVisible(1);
        $created++;
      }
      $eqLogic->setConfiguration('model', $device['model']);
      $eqLogic->setConfiguration('class', $device['class']);
      $eqLogic->setConfiguration('company', $device['company']);
      $eqLogic->save();
    }
    log::add(__CLASS__, 'info', count($result['devices']) . ' robot(s) trouvé(s), ' . $created . ' créé(s)');
    return array('found' => count($result['devices']), 'created' => $created);
  }

  private static function uniqueName($_name) {
    $name = $_name;
    $i = 2;
    while (self::nameExists($name)) {
      $name = $_name . ' ' . $i++;
    }
    return $name;
  }

  private static function nameExists($_name) {
    foreach (self::byType(__CLASS__) as $eqLogic) {
      if ($eqLogic->getName() == $_name) {
        return true;
      }
    }
    return false;
  }

  /* ---------------- Cron ---------------- */

  public static function cron5() {
    $freq = intval(config::byKey('refreshFreq', __CLASS__, 15));
    if ($freq <= 0 || self::loginState() != 'ok') {
      return;
    }
    if ((intval(date('i')) % $freq) >= 5) {
      return;
    }
    foreach (self::byType(__CLASS__, true) as $eqLogic) {
      try {
        $eqLogic->refreshStatus();
      } catch (Exception $e) {
        log::add(__CLASS__, 'error', $eqLogic->getHumanName() . ' : ' . $e->getMessage());
      }
    }
  }

  /* ---------------- Dependencies ---------------- */

  public static function dependancy_info() {
    $return = array();
    $return['log'] = log::getPathToLog(__CLASS__ . '_update');
    $return['progress_file'] = jeedom::getTmpFolder(__CLASS__) . '/dependance';
    $return['state'] = 'nok';
    if (file_exists(__DIR__ . '/../../resources/node_modules/ecovacs-deebot/package.json')) {
      $pkg = json_decode(file_get_contents(__DIR__ . '/../../resources/node_modules/ecovacs-deebot/package.json'), true);
      if (isset($pkg['version']) && version_compare($pkg['version'], '0.9.6-beta.14', '>=')) {
        $return['state'] = 'ok';
      }
    }
    return $return;
  }

  public static function dependancy_install() {
    log::remove(__CLASS__ . '_update');
    return array(
      'script' => __DIR__ . '/../../resources/install_deps.sh',
      'log' => log::getPathToLog(__CLASS__ . '_update')
    );
  }

  /* ---------------- Equipment ---------------- */

  public function postSave() {
    $order = 0;
    foreach (self::INFO_CMDS as $logicalId => $def) {
      $cmd = $this->getCmd('info', $logicalId);
      if (!is_object($cmd)) {
        $cmd = new ecodeebotCmd();
        $cmd->setLogicalId($logicalId);
        $cmd->setEqLogic_id($this->getId());
        $cmd->setName(__($def[0], __FILE__));
        $cmd->setType('info');
        $cmd->setSubType($def[1]);
        $cmd->setUnite($def[2]);
        $cmd->setIsVisible($def[3]);
        if ($def[4] != '') {
          $cmd->setGeneric_type($def[4]);
        }
        if ($def[1] == 'numeric' || $def[1] == 'binary') {
          $cmd->setIsHistorized(in_array($logicalId, array('battery')) ? 1 : 0);
        }
      }
      $cmd->setOrder($order++);
      $cmd->save();
    }
    $state = $this->getCmd('info', 'state');
    foreach (self::ACTION_CMDS as $logicalId => $def) {
      $cmd = $this->getCmd('action', $logicalId);
      if (!is_object($cmd)) {
        $cmd = new ecodeebotCmd();
        $cmd->setLogicalId($logicalId);
        $cmd->setEqLogic_id($this->getId());
        $cmd->setName(__($def[0], __FILE__));
        $cmd->setType('action');
        $cmd->setSubType('other');
        $cmd->setDisplay('icon', $def[2]);
        if ($logicalId != 'refresh' && is_object($state)) {
          $cmd->setValue($state->getId());
        }
      }
      $cmd->setOrder($order++);
      $cmd->save();
    }
  }

  /** Applies the state returned by the bridge to the info commands */
  public function applyState($_state) {
    $map = array('battery', 'cleanState', 'chargeState', 'cleanSpeed', 'waterLevel', 'lastArea', 'lastDuration',
      'totalArea', 'totalCleanings', 'lifeMainBrush', 'lifeSideBrush', 'lifeFilter', 'wifiSignal');
    foreach ($map as $key) {
      if (isset($_state[$key]) && $_state[$key] !== '') {
        $value = $_state[$key];
        if (in_array($key, array('battery', 'lifeMainBrush', 'lifeSideBrush', 'lifeFilter')) && is_numeric($value)) {
          $value = round($value);
        }
        $this->checkAndUpdateCmd($key, $value);
      }
    }
    $error = isset($_state['error']) ? trim($_state['error']) : '';
    $hasError = ($error != '' && stripos($error, 'NoError') !== 0 && $error != '0');
    if (isset($_state['error'])) {
      $this->checkAndUpdateCmd('error', $hasError ? $error : '');
    }
    $clean = strtolower(isset($_state['cleanState']) ? $_state['cleanState'] : $this->getCmdValue('cleanState'));
    $charge = strtolower(isset($_state['chargeState']) ? $_state['chargeState'] : $this->getCmdValue('chargeState'));
    $this->checkAndUpdateCmd('charging', ($charge == 'charging') ? 1 : 0);
    $this->checkAndUpdateCmd('state', self::stateLabel($clean, $charge, $hasError));
    $this->checkAndUpdateCmd('online', 1);
  }

  public static function stateLabel($_clean, $_charge, $_hasError) {
    if ($_hasError) {
      return __('Erreur', __FILE__);
    }
    if ($_clean == 'pause') {
      return __('En pause', __FILE__);
    }
    if ($_clean == 'returning' || $_charge == 'returning') {
      return __('Retour base', __FILE__);
    }
    if (in_array($_clean, array('auto', 'edge', 'spot', 'spot_area', 'custom_area', 'single_room', 'clean', 'area', 'cleaning', 'freeclean', 'mopping'))) {
      return __('Nettoyage', __FILE__);
    }
    if ($_charge == 'charging') {
      return __('En charge', __FILE__);
    }
    if ($_clean == 'emptying' || $_charge == 'emptying') {
      return __('Vidage', __FILE__);
    }
    return __('Inactif', __FILE__);
  }

  private function getCmdValue($_logicalId) {
    $cmd = $this->getCmd('info', $_logicalId);
    return is_object($cmd) ? $cmd->execCmd() : '';
  }

  public function refreshStatus() {
    try {
      $result = self::bridge(array('status', $this->getLogicalId()));
    } catch (Exception $e) {
      $this->checkAndUpdateCmd('online', 0);
      throw $e;
    }
    $this->applyState($result['state']);
    log::add(__CLASS__, 'debug', $this->getHumanName() . ' état : ' . json_encode($result['state']));
  }

  public function sendAction($_action, $_args = array()) {
    log::add(__CLASS__, 'info', $this->getHumanName() . ' commande ' . $_action);
    $result = self::bridge(array_merge(array('action', $this->getLogicalId(), $_action), $_args));
    if (isset($result['state'])) {
      $this->applyState($result['state']);
    }
  }
}

class ecodeebotCmd extends cmd {

  public function dontRemoveCmd() {
    return true;
  }

  public function execute($_options = array()) {
    $eqLogic = $this->getEqLogic();
    if ($this->getLogicalId() == 'refresh') {
      $eqLogic->refreshStatus();
      return;
    }
    if (isset(ecodeebot::ACTION_CMDS[$this->getLogicalId()])) {
      $eqLogic->sendAction(ecodeebot::ACTION_CMDS[$this->getLogicalId()][1]);
    }
  }
}
