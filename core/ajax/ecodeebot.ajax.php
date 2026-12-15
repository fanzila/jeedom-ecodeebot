<?php
/* This file is part of Jeedom. Licence GPL v3 (see core/class/ecodeebot.class.php). */

try {
  require_once __DIR__ . '/../../../../core/php/core.inc.php';
  include_file('core', 'authentification', 'php');

  if (!isConnect('admin')) {
    throw new Exception(__('401 - Accès non autorisé', __FILE__));
  }
  ajax::init();

  $action = init('action');

  if ($action == 'login') {
    config::save('account', trim(init('account')), 'ecodeebot');
    config::save('country', strtoupper(trim(init('country', 'FR'))), 'ecodeebot');
    if (init('password') != '') {
      config::save('password', init('password'), 'ecodeebot');
    }
    ajax::success(array('state' => ecodeebot::login()));
  }

  if ($action == 'verify') {
    ajax::success(array('state' => ecodeebot::verify(init('code'))));
  }

  if ($action == 'sync') {
    ajax::success(ecodeebot::syncDevices());
  }

  if ($action == 'loginState') {
    ajax::success(array('state' => ecodeebot::loginState()));
  }

  if ($action == 'refreshAll') {
    $errors = array();
    foreach (ecodeebot::byType('ecodeebot', true) as $eqLogic) {
      try {
        $eqLogic->refreshStatus();
      } catch (Exception $e) {
        $errors[] = $eqLogic->getName() . ' : ' . $e->getMessage();
      }
    }
    if (count($errors) > 0) {
      throw new Exception(implode('<br/>', $errors));
    }
    ajax::success();
  }

  throw new Exception(__('Aucune méthode correspondante à', __FILE__) . ' : ' . $action);
} catch (Exception $e) {
  ajax::error(displayException($e), $e->getCode());
}
