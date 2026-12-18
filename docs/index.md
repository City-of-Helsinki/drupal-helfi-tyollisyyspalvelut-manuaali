# Developer documentation

Developer documentation for the Palvelumanuaali project. See the
[README](../README.md) for the project overview and local environment setup.

- [Development](development.md) – tests, coding standards and other tooling.
- [Themes](themes.md) – the `palvelumanuaali` theme.
- [Modules](modules.md) – custom module details.

## Deploying

Deployments are built with the Azure pipelines in the repository root
(`azure-pipelines-*.yml`), and the container setup and deploy hooks are in
`docker/openshift`. The deploy hook runs the Drupal deploy commands and imports
the interface translations.
