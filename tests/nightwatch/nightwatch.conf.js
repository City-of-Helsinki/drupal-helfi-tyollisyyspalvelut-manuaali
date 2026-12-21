/**
 * @file
 * Nightwatch config for Lando: core's config with a W3C-only browser session.
 *
 * Core's config connects in Selenium server mode and sends legacy
 * capabilities (acceptSslCerts, goog:chromeOptions.w3c), which current
 * chromedriver versions reject with "Missing or invalid capabilities". This
 * keeps everything else of core's config: test discovery, commands, globals
 * and reports. Run it from public/core, as core's own script does.
 */
const path = require('node:path');

const coreDir = path.resolve(
  __dirname,
  '../../public/core/tests/Drupal/Nightwatch',
);
// eslint-disable-next-line import/no-dynamic-require
const config = require(path.join(coreDir, 'nightwatch.conf.js'));

const chromeArgs = process.env.DRUPAL_TEST_WEBDRIVER_CHROME_ARGS
  ? process.env.DRUPAL_TEST_WEBDRIVER_CHROME_ARGS.split(' ')
  : [];

// Core's globals path is relative to core's config file.
config.globals_path = path.join(coreDir, 'globals.js');
delete config.selenium;

const defaults = { ...config.test_settings.default };
delete defaults.selenium_host;
delete defaults.selenium_port;
delete defaults.default_path_prefix;

config.test_settings.default = {
  ...defaults,
  webdriver: {
    start_process: false,
    host: process.env.DRUPAL_TEST_WEBDRIVER_HOSTNAME,
    port: Number(process.env.DRUPAL_TEST_WEBDRIVER_PORT),
    default_path_prefix: process.env.DRUPAL_TEST_WEBDRIVER_PATH_PREFIX || '',
  },
  desiredCapabilities: {
    browserName: 'chrome',
    'goog:chromeOptions': { args: chromeArgs },
  },
};

module.exports = config;
