# Themes

## palvelumanuaali

The custom theme is located in `public/themes/custom/palvelumanuaali`.
The theme used to use [Emulsify theme](https://www.drupal.org/project/emulsify)
as a base theme, but this dependency was later removed and now the base theme
is `stable`. However, the theme still depends on
[Emulsify Tools](https://www.drupal.org/project/emulsify_tools) and
[Components!](https://www.drupal.org/project/components).

The theme uses single directory components organized by atomic
design in `components/` (`00-base`, `01-atoms`, `02-molecules`, `03-organisms`,
`04-templates`, `05-pages`).

When using `lando`, `npm` commands can be run using it:

```
cd public/themes/custom/palvelumanuaali
lando npm run build
```

When using local npm, use `nvm` to set the correct node version:

```
nvm use
```

Compiled assets are written to `dist/`. Build them with webpack after cloning
and after changing the theme assets:

```
cd public/themes/custom/palvelumanuaali
npm clean-install
npm run build
```
