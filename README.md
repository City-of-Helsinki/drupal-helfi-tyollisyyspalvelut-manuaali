# Työllisyyspalveluiden Palvelumanuaali – Service Manual of Uusimaa Employment Services

Palvelumanuaali is a Drupal 11 site that collects the employment services
offered in the Uusimaa region into one searchable catalogue. Service providers
maintain their own services through organization-based groups, and the services
go through a moderation workflow before they are published. Professionals can
see additional internal information about the services. The site is available in
Finnish, Swedish and English.

More detailed documentation can be found in the [docs](docs/index.md) directory.

## Development

The project ships configuration for both [Lando](https://lando.dev/)
(`.lando.yml`) and [DDEV](https://ddev.com/) (`.ddev/config.yaml`). Both
environments provide PHP, MariaDB, Node, Solr, Redis and a mail catcher.

### Create and start the environment

#### Lando

```
$ lando start
$ lando composer install
$ lando db-import <database-dump>.sql.gz
$ lando drush deploy
```

Lando-specific database settings are loaded automatically from
`public/sites/default/settings.lando.php`.

#### DDEV

```
$ ddev start
$ ddev composer install
$ ddev import-db --file=<database-dump>.sql.gz
$ ddev drush deploy
```

#### Theme

The custom theme `palvelumanuaali` has to be built after a fresh clone and
after any changes to its assets. See [docs/themes.md](docs/themes.md) for more
information.

### Login to Drupal container

```
$ lando ssh
```

or

```
$ ddev ssh
```

Drush commands can be run without logging in, e.g. `lando drush uli` / `ddev drush uli`.
