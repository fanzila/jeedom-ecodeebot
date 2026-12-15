'use strict';
/*
 * Eco Deebot - bridge between Jeedom and the Ecovacs cloud (ecovacs-deebot library).
 *
 * Usage: node ecodeebot.js <command> [args]
 *   login                 log in with account/password (may send an e-mail code)
 *   verify <code>         confirm the e-mailed code and store the session
 *   devices               list the robots of the account
 *   status <did>          read the robot state
 *   action <did> <name> [arg...]  send a command, then read the state
 *
 * Settings come from environment variables (never from argv, to keep the
 * password out of the process list):
 *   ECODEEBOT_DATA     directory for session.json / pending.json (required)
 *   ECODEEBOT_ACCOUNT  Ecovacs account (e-mail)
 *   ECODEEBOT_PASSWORD Ecovacs password (plain text, only for "login")
 *   ECODEEBOT_COUNTRY  country code, e.g. FR
 *   ECODEEBOT_CLIENTID stable client device id (32 hex chars)
 *
 * Output: exactly one JSON line on stdout. Diagnostics go to stderr.
 */

const fs = require('fs');
const path = require('path');
const ecovacsDeebot = require('ecovacs-deebot');
const EcoVacsAPI = ecovacsDeebot.EcoVacsAPI;

const STATUS_WAIT_MS = parseInt(process.env.ECODEEBOT_WAIT || '7000', 10);
const GLOBAL_TIMEOUT_MS = 45000;

const env = {
  data: process.env.ECODEEBOT_DATA,
  account: process.env.ECODEEBOT_ACCOUNT || '',
  password: process.env.ECODEEBOT_PASSWORD || '',
  country: (process.env.ECODEEBOT_COUNTRY || 'FR').toUpperCase(),
  clientId: process.env.ECODEEBOT_CLIENTID || ''
};

let finished = false;
function reply(obj, code = 0) {
  if (finished) return;
  finished = true;
  process.stdout.write(JSON.stringify(obj) + '\n');
  // the MQTT/XMPP clients keep the event loop alive: leave explicitly
  setTimeout(() => process.exit(code), 50);
}
function fail(error, extra = {}) {
  reply(Object.assign({ ok: false, error: String(error && error.message ? error.message : error) }, extra), 1);
}
function debug(msg) {
  process.stderr.write(`[${new Date().toISOString()}] ${msg}\n`);
}

setTimeout(() => fail('Timeout: no answer from the Ecovacs cloud or the robot'), GLOBAL_TIMEOUT_MS).unref();

function file(name) {
  return path.join(env.data, name);
}
function readJson(name) {
  try {
    return JSON.parse(fs.readFileSync(file(name), 'utf8'));
  } catch (e) {
    return null;
  }
}
function writeJson(name, obj) {
  fs.mkdirSync(env.data, { recursive: true, mode: 0o700 });
  fs.writeFileSync(file(name), JSON.stringify(obj), { mode: 0o600 });
}
function removeFile(name) {
  try { fs.unlinkSync(file(name)); } catch (e) { /* absent */ }
}

function newApi() {
  if (!env.data) throw new Error('ECODEEBOT_DATA is not set');
  if (!/^[0-9a-f]{32}$/i.test(env.clientId)) throw new Error('Invalid client id');
  if (!ecovacsDeebot.countries[env.country]) throw new Error(`Unknown country code: ${env.country}`);
  const continent = ecovacsDeebot.countries[env.country].continent.toLowerCase();
  return { api: new EcoVacsAPI(env.clientId, env.country, continent, ''), continent };
}

/* ---------- account ---------- */

async function cmdLogin() {
  const { api } = newApi();
  if (!env.account || !env.password) throw new Error('Account or password missing');
  removeFile('pending.json');
  try {
    await api.connect(env.account, env.password);
  } catch (e) {
    if (e instanceof EcoVacsAPI.DeviceVerificationRequired && api.riskTicket) {
      await api.requestDeviceVerificationCode();
      writeJson('pending.json', {
        account: env.account, riskTicket: api.riskTicket, verifyId: api.verifyId,
        clientId: env.clientId, country: env.country, at: Date.now()
      });
      return reply({ ok: true, verify: true, message: 'Verification code sent by e-mail' });
    }
    throw e;
  }
  writeJson('session.json', api.getAccountSession());
  return reply({ ok: true, verify: false, message: 'Logged in' });
}

async function cmdVerify(code) {
  const pending = readJson('pending.json');
  if (!pending) throw new Error('No pending verification: start with "login"');
  if (pending.clientId !== env.clientId || pending.country !== env.country) {
    throw new Error('Pending verification belongs to another client id / country: log in again');
  }
  const { api } = newApi();
  api.account = pending.account;
  api.riskTicket = pending.riskTicket;
  api.verifyId = pending.verifyId;
  await api.verifyDevice(code);
  writeJson('session.json', api.getAccountSession());
  removeFile('pending.json');
  return reply({ ok: true, message: 'Device verified, session stored' });
}

async function sessionApi() {
  const { api, continent } = newApi();
  const session = readJson('session.json');
  if (!session) {
    const err = new Error('Not logged in');
    err.needLogin = true;
    throw err;
  }
  try {
    await api.restoreAccountSession(session);
  } catch (e) {
    if (e instanceof EcoVacsAPI.AccountSessionRejected) {
      const err = new Error(e.message);
      err.needLogin = true;
      throw err;
    }
    throw e;
  }
  return { api, continent };
}

/* ---------- devices ---------- */

function describeDevice(d) {
  return {
    did: d.did,
    name: d.nick || d.deviceName || d.name || d.did,
    model: d.deviceName || '',
    class: d.class || '',
    company: d.company || '',
    icon: d.icon || ''
  };
}

async function cmdDevices() {
  const { api } = await sessionApi();
  const devices = await api.devices();
  return reply({ ok: true, devices: devices.map(describeDevice) });
}

/* ---------- robot ---------- */

const EVENTS = {
  BatteryInfo: 'battery',
  ChargeState: 'chargeState',
  CleanReport: 'cleanState',
  CleanSpeed: 'cleanSpeed',
  WaterLevel: 'waterLevel',
  Error: 'error',
  ErrorCode: 'errorCode',
  LifeSpan_main_brush: 'lifeMainBrush',
  LifeSpan_side_brush: 'lifeSideBrush',
  LifeSpan_filter: 'lifeFilter',
  CleanSum_totalSquareMeters: 'totalArea',
  CleanSum_totalSeconds: 'totalSeconds',
  CleanSum_totalNumber: 'totalCleanings',
  CleanLog_lastSquareMeters: 'lastArea',
  CleanLog_lastTotalTimeString: 'lastDuration',
  CleanLog_lastTimestamp: 'lastCleanTs',
  NetInfoWifiSignal: 'wifiSignal',
  Volume: 'volume'
};

const GETTERS = ['GetBatteryState', 'GetChargeState', 'GetCleanState', 'GetCleanSpeed',
  'GetWaterLevel', 'GetLifeSpan', 'GetCleanSum', 'GetCleanLogs', 'GetNetInfo', 'GetVolume', 'GetError'];

// what Jeedom may send; arguments are passed through
const ACTIONS = {
  clean: 'Clean', pause: 'Pause', resume: 'Resume', stop: 'Stop', charge: 'Charge',
  playsound: 'PlaySound', emptydustbin: 'EmptyDustBin', edge: 'Edge', spot: 'Spot',
  setcleanspeed: 'SetCleanSpeed', setwaterlevel: 'SetWaterLevel', spotarea: 'SpotArea'
};

async function withRobot(did, fn) {
  const { api, continent } = await sessionApi();
  const devices = await api.devices();
  const vacuum = devices.find((d) => d.did === did);
  if (!vacuum) throw new Error(`Robot ${did} not found on this account`);
  const vacbot = api.getVacBot(api.uid, EcoVacsAPI.REALM, api.resource, api.user_access_token, vacuum, continent);
  const state = {};
  Object.keys(EVENTS).forEach((ev) => vacbot.on(ev, (v) => {
    state[EVENTS[ev]] = (v !== null && typeof v === 'object') ? JSON.stringify(v) : v;
  }));
  // combined lifespan event: { filter: 80, side_brush: 60, main_brush: 70, ... }
  vacbot.on('LifeSpan', (v) => {
    if (!v || typeof v !== 'object') return;
    if (v.main_brush !== undefined) state.lifeMainBrush = v.main_brush;
    if (v.side_brush !== undefined) state.lifeSideBrush = v.side_brush;
    if (v.filter !== undefined) state.lifeFilter = v.filter;
  });
  vacbot.on('CleanSum', (v) => {
    if (!v || typeof v !== 'object') return;
    if (v.totalSquareMeters != null) state.totalArea = v.totalSquareMeters;
    if (v.totalSeconds != null) state.totalSeconds = v.totalSeconds;
    if (v.totalNumber != null) state.totalCleanings = v.totalNumber;
  });
  vacbot.on('NetworkInfo', (v) => {
    if (v && v.wifiSignal != null) state.wifiSignal = v.wifiSignal;
  });
  vacbot.on('LastCleanLogs', (v) => {
    if (!v || typeof v !== 'object') return;
    if (v.squareMeters != null) state.lastArea = v.squareMeters;
    if (v.totalTimeFormatted != null) state.lastDuration = v.totalTimeFormatted;
    if (v.timestamp != null) state.lastCleanTs = v.timestamp;
  });
  if (process.env.ECODEEBOT_TRACE && vacbot.ecovacs) {
    const emit = vacbot.ecovacs.emit.bind(vacbot.ecovacs);
    vacbot.ecovacs.emit = (name, ...rest) => {
      debug(`event ${name} ${JSON.stringify(rest[0]).slice(0, 200)}`);
      return emit(name, ...rest);
    };
  }
  vacbot.on('ready', () => {
    Promise.resolve(fn(vacbot, state)).catch((e) => fail(e));
  });
  vacbot.connect();
}

function runSafe(vacbot, cmd, args = []) {
  try {
    vacbot.run(cmd, ...args);
    return true;
  } catch (e) {
    debug(`${cmd}: ${e.message}`);
    return false;
  }
}

function collect(vacbot, state, extra) {
  GETTERS.forEach((g) => runSafe(vacbot, g));
  setTimeout(() => {
    // a worn-out part reports 0, which the library does not emit: read it directly
    const comp = vacbot.components || {};
    const LIFE = { main_brush: 'lifeMainBrush', side_brush: 'lifeSideBrush', filter: 'lifeFilter' };
    Object.keys(LIFE).forEach((k) => {
      if (state[LIFE[k]] === undefined && comp[k] !== undefined && comp[k] !== null) state[LIFE[k]] = Number(comp[k]);
    });
    try { vacbot.disconnect(); } catch (e) { /* ignore */ }
    reply(Object.assign({ ok: true, state }, extra));
  }, STATUS_WAIT_MS);
}

async function cmdStatus(did) {
  await withRobot(did, (vacbot, state) => collect(vacbot, state, {}));
}

async function cmdAction(did, name, args) {
  const cmd = ACTIONS[String(name || '').toLowerCase()];
  if (!cmd) throw new Error(`Unknown action: ${name}`);
  await withRobot(did, (vacbot, state) => {
    const sent = runSafe(vacbot, cmd, args);
    if (!sent) return fail(`The robot refused the command ${cmd}`);
    // give the robot a moment before reading back its state
    setTimeout(() => collect(vacbot, state, { action: cmd }), 1500);
  });
}

/* ---------- main ---------- */

(async () => {
  const [command, ...args] = process.argv.slice(2);
  switch (command) {
    case 'login': return cmdLogin();
    case 'verify': return cmdVerify(args[0]);
    case 'devices': return cmdDevices();
    case 'status': return cmdStatus(args[0]);
    case 'action': return cmdAction(args[0], args[1], args.slice(2));
    case 'version': return reply({ ok: true, library: EcoVacsAPI.version(), node: process.version });
    default: return fail(`Unknown command: ${command}`);
  }
})().catch((e) => fail(e, e && e.needLogin ? { needLogin: true } : {}));
