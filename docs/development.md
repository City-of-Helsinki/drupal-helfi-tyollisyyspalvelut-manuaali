# Development

See the [README](../README.md) for setting up the local environment with Lando
or DDEV. Here the commands are using Lando.

## Theme

The `palvelumanuaali` theme is built with webpack. See [Themes](themes.md)
for more information.

## Configuration

Configuration is exported to `config/sync`:

Export current site configuration to files:

```
$ lando drush cex
```

Import configuration files to Drupal:

```
$ lando drush cim
```

## Interface translations

Customized interface translations are stored in the `translations` directory as
`.po` files.

Finnish and Swedish translations are imported automatically on deployment
(`docker/openshift/hooks/deploy/20-deploy.sh`) with `--override=none`, so
existing translations are not overwritten.

### Local environment

Drush runs from `public/` inside Lando, so give the absolute path:

```
$ lando drush -y locale:import fi /app/translations/fi-interface-translations.po
$ lando drush -y locale:import sv /app/translations/sv-interface-translations.po
```

## Tests

Run a single test file or directory:

```
$ lando test public/modules/custom/hel_tpm_group/tests
```

Run the whole suite:

```
$ lando test
```

The CI runs the tests with GitHub Actions (`.github/workflows/ci.yml`).

## Coding standards

Check coding standard issues:

```
$ lando phpcs public/modules/custom
```

Automatically fix coding standard issues:

```
$ lando phpcbf public/modules/custom
```
## Custom content types

| Machine name       | Description                                                                                                                                             |
|--------------------|---------------------------------------------------------------------------------------------------------------------------------------------------------|
| `service`          | The core content of the site. Services belong to a group, are edited with a multistep form (`hel_tpm_forms`) and use the `service_moderation` workflow. |
| `service_location` | A place where services are organised. Referenced from the services' time and place information.                                                         |
| `landing_page`     | Landing pages built from paragraphs (hero, lifts, link cards, service lists).                                                                           |
| `basic_page`       | Simple content pages.                                                                                                                                   |

There's also a lot of paragraph types.

## Group types

Access to services is mainly controlled with the
[Group](https://www.drupal.org/project/group) module. There are two group
types: `organisation` and `service_provider`.
