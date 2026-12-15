<?php
/* This file is part of Jeedom. Licence GPL v3 (see core/class/ecodeebot.class.php). */
require_once __DIR__ . '/../../../core/php/core.inc.php';

function ecodeebot_install() {
  if (config::byKey('refreshFreq', 'ecodeebot', '') === '') {
    config::save('refreshFreq', 15, 'ecodeebot');
  }
  if (config::byKey('country', 'ecodeebot', '') === '') {
    config::save('country', 'FR', 'ecodeebot');
  }
  ecodeebot::clientId();
}

function ecodeebot_update() {
  ecodeebot_install();
  foreach (eqLogic::byType('ecodeebot') as $eqLogic) {
    $eqLogic->save();
  }
}

function ecodeebot_remove() {
  foreach (array('session.json', 'pending.json') as $file) {
    @unlink(__DIR__ . '/../data/' . $file);
  }
}
