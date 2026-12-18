<?php

use Symfony\Component\HttpFoundation\Request;

$databases['default']['default'] = [
  'database' => getenv('DRUPAL_DB_NAME'),
  'username' => getenv('DRUPAL_DB_USER'),
  'password' => getenv('DRUPAL_DB_PASS'),
  'prefix' => '',
  'host' => getenv('DRUPAL_DB_HOST'),
  'port' => getenv('DRUPAL_DB_PORT') ?: 3306,
  'namespace' => 'Drupal\mysql\Driver\Database\mysql',
  'autoload' => 'core/modules/mysql/src/Driver/Database/mysql/',
  'driver' => 'mysql',
];

$settings['hash_salt'] = getenv('DRUPAL_HASH_SALT') ?: '000';

if ($ssl_ca_path = getenv('AZURE_SQL_SSL_CA_PATH')) {
  $databases['default']['default']['pdo'] = [
    \PDO::MYSQL_ATTR_SSL_CA => $ssl_ca_path,
    \PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => FALSE,
  ];

  // Azure specific filesystem fixes.
  $settings['php_storage']['twig']['directory'] = '/tmp';
  $settings['php_storage']['twig']['secret'] = $settings['hash_salt'];
  $settings['file_chmod_directory'] = 16895;
  $settings['file_chmod_file'] = 16895;

  $config['system.performance']['cache']['page']['max_age'] = 86400;
}

if ($es_username = getenv('ELASTICSEARCH_USER')) {
  // Unfortunately there apparently aren't sensible ways of fetching this...
  $regexp = '%([a-z]+\.hel\.fi)%';
  preg_match($regexp, getenv('DRUPAL_REVERSE_PROXY_ADDRESS'), $hostname_parts);
  $config['elasticsearch_connector.cluster.search']['url'] = 'https://elasticsearch-hki-kanslia-tyollisyysptv-' . getenv('REDIS_PREFIX') . '.apps.' . $hostname_parts[1] . ':443';
  $config['elasticsearch_connector.cluster.search']['options']['use_authentication'] = TRUE;
  $config['elasticsearch_connector.cluster.search']['options']['username'] = $es_username;
  if ($password = getenv($es_username)) {
    $config['elasticsearch_connector.cluster.search']['options']['password'] = $password;
  }
}

if ($app_env = getenv('APP_ENV')) {
  switch($app_env) {
    case 'development':
      $settings['simple_environment_indicator'] = '#004984 Development';
      break;
    case 'staging':
      $settings['simple_environment_indicator'] = '#e56716 Stage';
      break;
    case 'production':
      $settings['simple_environment_indicator'] = '#d4000f Production';
      break;
  }
}

if (getenv('DRUPAL_TRUSTED_HOST')) {
  $settings['trusted_host_patterns'] = [ '^'. getenv('DRUPAL_TRUSTED_HOST') . '$',];
}

if ($solr_host = getenv('SOLR_SERVICE_HOST')) {
  $config['search_api.server.solr_search']['backend_config']['connector_config']['core'] = 'dev';
  $config['search_api.server.solr_search']['backend_config']['connector_config']['host'] = 'solr';
}

if (getenv('REDIS_HOST')) {
  $settings['redis.connection']['interface'] = 'PhpRedis'; // Can be "Predis".
  $settings['redis.connection']['host']      = [getenv('REDIS_HOST')];
  $settings['redis.connection']['instance']  = getenv('REDIS_INSTANCE');
  $settings['redis.connection']['password'] = getenv('REDIS_PASSWORD');
  $settings['cache']['default'] = 'cache.backend.redis';
  $settings['cache_prefix'] = getenv('REDIS_PREFIX') . '_';
}

if ($varnish_host = getenv('DRUPAL_VARNISH_HOST')) {
  // Cache everything for 1 year by default.
  $config['system.performance']['cache']['page']['max_age'] = 31536000;

  // settings.php doesn't know about existing configuration yet so we can't
  // just append new headers to an already existing headers array here.
  // If you have configured any extra headers in your purge settings
  // you must add them in your all.settings.php as well.
  // @todo Replace this with config override service?
  $varnishConfiguration = [
    'default' => [
      [
        'field' => 'Cache-Tags',
        'value' => '[invalidation:expression]',
      ],
    ],
    'assets' => [
      [
        'field' => 'X-VC-Purge-Method',
        'value' => 'regex',
      ],
      [
        'field' => 'Host',
        'value' => $varnish_host,
      ],
    ],
    'varnish_purge_all' => [
      [
        'field' => 'X-VC-Purge-Method',
        'value' => 'regex',
      ],
    ],
  ];

  foreach ($varnishConfiguration as $name => $headers) {
    $config['varnish_purger.settings.' . $name]['hostname'] = $varnish_host;

    if ($varnish_port = getenv('DRUPAL_VARNISH_PORT')) {
      $config['varnish_purger.settings.' . $name]['port'] = $varnish_port;
    }

    foreach ($headers as $header) {
      $config['varnish_purger.settings.' . $name]['headers'][] = $header;
    }

    if ($varnish_purge_key = getenv('VARNISH_PURGE_KEY')) {
      $config['varnish_purger.settings.' . $name]['headers'][] = [
        'field' => 'X-VC-Purge-Key',
        'value' => $varnish_purge_key,
      ];
    }
  }
}

if (getenv('SMTP_HOST')) {
  $config['symfony_mailer.mailer_transport.smtp']['configuration']['host'] = getenv('SMTP_HOST');
  $config['symfony_mailer.mailer_transport.smtp']['configuration']['port'] = 25;
}
$config['user.settings']['password_reset_timeout'] = 1209600;

// Enable css and js preprocessing.
$config['system.performance']['css']['preprocess'] = TRUE;
$config['system.performance']['js']['preprocess'] = TRUE;

// Enable reverse proxy settings.
$settings['reverse_proxy'] = TRUE;
// REMOTE_ADDR is not set on CLI (drush, preflight checks).
if (isset($_SERVER['REMOTE_ADDR'])) {
  $settings['reverse_proxy_addresses'][] = $_SERVER['REMOTE_ADDR'];
}
$settings['reverse_proxy_trusted_headers'] = Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_HOST | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO;
$settings['reverse_proxy_host_header'] = 'X_FORWARDED_HOST';

if (getenv('AUDIT_LOG_ES_URL')) {
  $settings['resilient_logger'] = [
    'sources' => [
      ['class' => \Drupal\hel_tpm_audit_log\AuditLog\Sources\AuditLogSource::class],
    ],
    'targets' => [
      [
        'class' => \ResilientLogger\Targets\ElasticsearchLogTarget::class,
        'es_url' => getenv('AUDIT_LOG_ES_URL'),
        'es_username' => getenv('AUDIT_LOG_ES_USERNAME'),
        'es_password' => getenv('AUDIT_LOG_ES_PASSWORD'),
        'es_index' => getenv('AUDIT_LOG_ES_INDEX'),
        'required' => TRUE,
      ],
    ],
    'origin' => 'palvelumanuaali',
    // Optional: defaults to the PLATFORM_ENVIRONMENT_TYPE env variable.
    'environment' => getenv('APP_ENV'),
    'store_old_entries_days' => 30,
    'batch_limit' => 5000,
    'chunk_size' => 500,
    'schedule_submit_unsent_entries' => '+15min',
    'schedule_clear_sent_entries' => 'first day of next month midnight',
  ];
}

// Disable auto create htaccess.
// Not needed in Nginx environment and stops cron container from spamming logs.
// Enable if environment changes to Apache in the future.
$settings['auto_create_htaccess'] = FALSE;

// Enable redis settings.
include_once $app_root . '/' . $site_path . '/settings.redis.php';
