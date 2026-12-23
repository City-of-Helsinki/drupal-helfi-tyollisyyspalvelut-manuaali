#!/usr/bin/env bash
# Runs core's Nightwatch tests in the Lando appserver (lando nightwatch).
#
# Arguments are passed on to nightwatch, e.g. --tag hel_tpm_search. Settings
# come from the appserver environment in .lando.yml.
set -euo pipefail

cd /app/public/core

# Composer replaces public/core, so reinstall core's JS dependencies when
# they are missing.
if [ ! -d node_modules ]; then
  yarn install --immutable
fi

exec node ./node_modules/.bin/nightwatch \
  --config /app/tests/nightwatch/nightwatch.conf.js "$@"
