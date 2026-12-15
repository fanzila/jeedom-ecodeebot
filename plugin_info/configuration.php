<?php
/* This file is part of Jeedom. Licence GPL v3 (see core/class/ecodeebot.class.php). */
require_once __DIR__ . '/../../../core/php/core.inc.php';
include_file('core', 'authentification', 'php');
if (!isConnect()) {
  include_file('desktop', '404', 'php');
  die();
}
$countries = array('FR' => 'France', 'BE' => 'Belgique', 'CH' => 'Suisse', 'LU' => 'Luxembourg', 'DE' => 'Deutschland',
  'ES' => 'España', 'IT' => 'Italia', 'NL' => 'Nederland', 'GB' => 'United Kingdom', 'PT' => 'Portugal',
  'CA' => 'Canada', 'US' => 'United States');
?>
<form class="form-horizontal">
  <fieldset>
    <legend><i class="fas fa-user"></i> {{Compte Ecovacs}}</legend>
    <div class="form-group">
      <label class="col-md-4 control-label">{{E-mail du compte}}</label>
      <div class="col-md-4">
        <input class="configKey form-control" data-l1key="account" id="ecodeebot_account" autocomplete="off"/>
      </div>
    </div>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Mot de passe}}
        <sup><i class="fas fa-question-circle tooltips" title="{{Stocké chiffré. Utilisé seulement pour la connexion initiale : ensuite le plugin utilise une session.}}"></i></sup>
      </label>
      <div class="col-md-4">
        <input type="password" class="configKey form-control" data-l1key="password" id="ecodeebot_password" autocomplete="new-password"/>
      </div>
    </div>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Pays du compte}}</label>
      <div class="col-md-4">
        <select class="configKey form-control" data-l1key="country" id="ecodeebot_country">
          <?php foreach ($countries as $code => $label) {
            echo '<option value="' . $code . '">' . $label . '</option>';
          } ?>
        </select>
      </div>
    </div>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Connexion}}</label>
      <div class="col-md-6">
        <a class="btn btn-success" id="bt_ecodeebotLogin"><i class="fas fa-sign-in-alt"></i> {{Connecter le compte}}</a>
        <span id="ecodeebot_loginState" style="margin-left:10px;"></span>
      </div>
    </div>
    <div class="form-group" id="ecodeebot_codeZone" style="display:none;">
      <label class="col-md-4 control-label">{{Code reçu par e-mail}}</label>
      <div class="col-md-2">
        <input class="form-control" id="ecodeebot_code" autocomplete="one-time-code" inputmode="numeric"/>
      </div>
      <div class="col-md-2">
        <a class="btn btn-primary" id="bt_ecodeebotVerify"><i class="fas fa-check"></i> {{Valider le code}}</a>
      </div>
    </div>

    <legend><i class="fas fa-cog"></i> {{Rafraîchissement}}</legend>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Lire l'état des robots}}</label>
      <div class="col-md-4">
        <select class="configKey form-control" data-l1key="refreshFreq">
          <option value="5">{{Toutes les 5 minutes}}</option>
          <option value="10">{{Toutes les 10 minutes}}</option>
          <option value="15">{{Toutes les 15 minutes}}</option>
          <option value="30">{{Toutes les 30 minutes}}</option>
          <option value="0">{{Jamais (seulement après une commande)}}</option>
        </select>
      </div>
    </div>
  </fieldset>
</form>

<script>
(function () {
  const labels = {
    ok: '<span class="label label-success">{{Connecté}}</span>',
    waitCode: '<span class="label label-warning">{{En attente du code e-mail}}</span>',
    needLogin: '<span class="label label-danger">{{Session expirée : reconnectez le compte}}</span>',
    '': '<span class="label label-default">{{Non connecté}}</span>'
  };

  function call(action, data, done) {
    domUtils.ajax({
      type: 'POST',
      url: 'plugins/ecodeebot/core/ajax/ecodeebot.ajax.php',
      data: Object.assign({ action: action }, data || {}),
      dataType: 'json',
      global: false,
      error: function (request, status, error) { handleAjaxError(request, status, error); },
      success: function (data) {
        if (data.state != 'ok') {
          jeedomUtils.showAlert({ message: data.result, level: 'danger' });
          return;
        }
        done(data.result);
      }
    });
  }

  function showState(state) {
    document.getElementById('ecodeebot_loginState').innerHTML = labels[state] || labels[''];
    document.getElementById('ecodeebot_codeZone').style.display = (state == 'waitCode') ? '' : 'none';
  }

  call('loginState', {}, function (r) { showState(r.state); });

  document.getElementById('bt_ecodeebotLogin').addEventListener('click', function () {
    jeedomUtils.showAlert({ message: '{{Connexion au cloud Ecovacs…}}', level: 'info' });
    call('login', {
      account: document.getElementById('ecodeebot_account').value,
      password: document.getElementById('ecodeebot_password').value,
      country: document.getElementById('ecodeebot_country').value
    }, function (r) {
      showState(r.state);
      if (r.state == 'waitCode') {
        jeedomUtils.showAlert({ message: '{{Ecovacs vient de vous envoyer un code par e-mail : saisissez-le ci-dessous.}}', level: 'warning' });
        document.getElementById('ecodeebot_code').focus();
      } else {
        jeedomUtils.showAlert({ message: '{{Compte connecté, robots synchronisés.}}', level: 'success' });
      }
    });
  });

  document.getElementById('bt_ecodeebotVerify').addEventListener('click', function () {
    call('verify', { code: document.getElementById('ecodeebot_code').value }, function (r) {
      showState(r.state);
      jeedomUtils.showAlert({ message: '{{Appareil validé, robots synchronisés.}}', level: 'success' });
    });
  });
})();
</script>
